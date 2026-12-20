const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');

const url = 'http://localhost:8765/';
const html = fs.readFileSync(path.join(__dirname, '../frontend/index.html'), 'utf8');

test.beforeEach(async ({ page }) => {
  const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
  await page.route('**/*', (route) => {
    const requestUrl = new URL(route.request().url());
    if (requestUrl.pathname === '/') return route.fulfill({ contentType: 'text/html', body: html });
    if (requestUrl.pathname.startsWith('/game/'))
      return route.fulfill({ path: path.join(__dirname, '../frontend', requestUrl.pathname) });
    if (requestUrl.pathname === '/api/config')
      return route.fulfill({ json: { fastModeAvailable: true, logo: 'standard' } });
    if (requestUrl.pathname === '/api/games')
      return route.fulfill({
        json: {
          id: route.request().postDataJSON().mode === 'daily' ? date : 'practice-id',
          date,
          logo: 'standard',
          startedAt: new Date().toISOString(),
          answers: [],
        },
      });
    if (requestUrl.pathname === '/api/results/today')
      return route.fulfill({
        json: {
          score: 8,
          hardMode: false,
          firstTen: false,
          answers: Array(10).fill(true),
          submissionId: '00000000-0000-4000-8000-000000000001',
          elapsedSeconds: 100,
          cards: Array.from({ length: 10 }, () => [
            {
              name: 'first',
              popularity: 80,
              img: '/image.png',
              artImg: '/image.png',
              flavorText: '',
            },
            {
              name: 'second',
              popularity: 20,
              img: '/image.png',
              artImg: '/image.png',
              flavorText: '',
            },
          ]).flat(),
        },
      });
    if (requestUrl.pathname.startsWith('/api/games/') && requestUrl.pathname.includes('/rounds/')) {
      return route.fulfill({
        json: {
          cards: [
            {
              name: 'first',
              popularity: 80,
              img: '/image.png',
              artImg: '/image.png',
              flavorText: '',
            },
            {
              name: 'second',
              popularity: 20,
              img: '/image.png',
              artImg: '/image.png',
              flavorText: '',
            },
          ],
        },
      });
    }
    if (requestUrl.pathname === '/api/community')
      return route.fulfill({
        json: {
          counts: Array(11).fill(1),
          hardModeCounts: Array(11).fill(1),
          questions: [Array(10).fill(1), Array(10).fill(1)],
        },
      });
    if (requestUrl.pathname === '/api/results') return route.fulfill({ json: { firstTen: false } });
    return route.abort();
  });
});

test('completed daily results use the returned snapshot without round requests', async ({
  page,
}) => {
  let roundRequests = 0;
  await page.route('**/api/games/*/rounds/*', (route) => {
    roundRequests++;
    return route.abort();
  });
  await page.goto(url);
  await page.click('#start-daily');
  await expect(page.locator('#result-text')).toContainText('already played');
  await expect(page.locator('#result-breakdown .result-item')).toHaveCount(10);
  await expect(
    page.locator('#result-breakdown .result-item').first().locator('.result-winner img')
  ).toHaveAttribute('src', '/image.png');
  expect(roundRequests).toBe(0);
});

test('a malformed completed snapshot shows an error instead of starting another game', async ({
  page,
}) => {
  await page.route('**/api/results/today', (route) =>
    route.fulfill({
      json: {
        hardMode: false,
        firstTen: false,
        answers: Array(10).fill(true),
        cards: [],
      },
    })
  );
  await page.goto(url);
  await page.click('#start-daily');
  await expect(page.locator('#game-error')).toContainText('Could not start the game');
  await expect(page.locator('#result')).toBeHidden();
});

test('legacy cookie results fetch rounds concurrently and preserve their order', async ({
  page,
  context,
}) => {
  const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
  await context.addCookies([
    {
      name: date.replaceAll('-', ''),
      value: `${Array(10).fill(true).join(',')}|10`,
      url,
    },
  ]);
  await page.route('**/api/results/today', (route) => route.fulfill({ status: 404 }));
  let release;
  let allRequested;
  const blocked = new Promise((resolve) => {
    release = resolve;
  });
  const requested = new Promise((resolve) => {
    allRequested = resolve;
  });
  let requests = 0;
  await page.route('**/api/games/*/rounds/*', async (route) => {
    const round = Number(new URL(route.request().url()).pathname.split('/').pop());
    requests++;
    if (requests === 10) allRequested();
    await blocked;
    await new Promise((resolve) => setTimeout(resolve, (9 - round) * 5));
    return route.fulfill({
      json: {
        cards: [
          { name: `first-${round}`, popularity: 80, img: `/first-${round}.png` },
          { name: `second-${round}`, popularity: 20, img: `/second-${round}.png` },
        ],
      },
    });
  });
  await page.goto(url);
  await page.click('#start-daily');
  await requested;
  release();
  await expect(page.locator('#result-breakdown .result-item')).toHaveCount(10);
  for (let round = 0; round < 10; round++) {
    await expect(
      page.locator('.result-item').nth(round).locator('.result-winner img')
    ).toHaveAttribute('src', `/first-${round}.png`);
  }
});

test('history shows daily points, gaps, modes and both special markers', async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 800 });
  let requests = 0;
  await page.route('**/api/results/history', (route) => {
    requests++;
    expect(route.request().headers()['x-device-id']).toBeTruthy();
    return route.fulfill({
      json: {
        startDate: '2026-02-14',
        endDate: '2026-03-15',
        results: [
          { date: '2026-02-14', score: 5, hardMode: false, firstTen: false, speedy: false },
          { date: '2026-02-15', score: 10, hardMode: true, firstTen: true, speedy: false },
          { date: '2026-02-17', score: 8, hardMode: false, firstTen: false, speedy: true },
          { date: '2026-02-18', score: 10, hardMode: true, firstTen: true, speedy: true },
          { date: '2026-02-18', score: 6, hardMode: false, firstTen: false, speedy: null },
        ],
      },
    });
  });
  await page.goto(url);
  await page.click('#start-daily');
  await expect(page.locator('#result')).toBeVisible();
  await expect.poll(() => requests).toBe(1);
  const toggle = page.getByRole('button', { name: 'Your Score History' });
  await toggle.click();
  await expect(toggle).toHaveAttribute('aria-expanded', 'true');
  await expect(page.locator('.history-marker')).toHaveCount(5);
  await expect(page.locator('.history-line')).toHaveCount(3);
  await expect(
    page.locator('.history-line[data-from="2026-02-15"][data-to="2026-02-17"]')
  ).toHaveCount(0);
  await expect(
    page.locator('.history-line[data-from="2026-02-17"][data-to="2026-02-18"]')
  ).toHaveCount(1);
  await expect(page.locator('circle.history-marker').first()).toHaveAttribute('fill', '#62a451');
  await expect(page.locator('circle.history-marker').nth(1)).toHaveAttribute('fill', '#c42757');
  await expect(page.locator('rect.history-marker')).toHaveCount(0);
  expect(
    await page
      .locator('.history-emoji')
      .evaluateAll((nodes) => nodes.map((node) => node.firstChild.textContent))
  ).toEqual(['✨', '🏃🏻', '✨🏃🏻']);
  expect(
    await page.locator('.history-scroll').evaluate((el) => el.scrollWidth > el.clientWidth)
  ).toBe(true);
  expect(await page.locator('.history-scroll').evaluate((el) => el.scrollLeft)).toBeGreaterThan(0);
  for (const date of ['2026-02-15', '2026-02-17', '2026-02-18']) {
    const dot = page.locator(`circle.history-marker[data-date="${date}"]`).first();
    const emoji = page.locator(`.history-emoji[data-date="${date}"]`);
    const dotBox = await dot.boundingBox();
    const emojiBox = await emoji.boundingBox();
    expect(emojiBox.y + emojiBox.height).toBeLessThan(dotBox.y);
    await emoji.hover();
    await expect(emoji).toHaveCSS('user-select', 'none');
    await expect(emoji.locator('title')).toHaveText(await dot.locator('title').textContent());
  }
  const emojiBox = await page.locator('.history-emoji').last().boundingBox();
  await page.evaluate(() => window.getSelection().removeAllRanges());
  await page.mouse.move(emojiBox.x + 2, emojiBox.y + emojiBox.height / 2);
  await page.mouse.down();
  await page.mouse.move(emojiBox.x + emojiBox.width - 2, emojiBox.y + emojiBox.height / 2, {
    steps: 5,
  });
  await page.mouse.up();
  expect(await page.evaluate(() => window.getSelection().toString())).toBe('');
  await expect(page.locator('.history-average')).toHaveText('Average score: 7.8');
  await expect(page.locator('.history-average')).toHaveCSS('text-align', 'center');
  await expect(page.locator('.history-scroll + .history-average')).toHaveCount(1);
  await expect(page.locator('#history-graph details')).toHaveCount(0);
  await expect(page.getByText('View scores as a list')).toHaveCount(0);
  await expect(page.locator('.history-chart')).toHaveAttribute(
    'aria-label',
    /2026-02-18: 6\/10, regular, speed not recorded/
  );
  await expect(page.locator('.history-legend')).toHaveText('Normal plays Hard mode plays');
  for (const mode of ['normal', 'hard']) {
    const historyColor = await page
      .locator(`.history-legend .legend-${mode}`)
      .evaluate((el) => getComputedStyle(el).backgroundImage);
    const communityColor = await page
      .locator(`#community-results .legend-${mode}`)
      .evaluate((el) => getComputedStyle(el).backgroundImage);
    expect(historyColor).toBe(communityColor);
  }
  await toggle.click();
  await expect(page.locator('#history-content')).toBeHidden();
});

test('history averages all recorded plays and rounds to one decimal', async ({ page }) => {
  await page.route('**/api/results/history', (route) =>
    route.fulfill({
      json: {
        startDate: '2026-02-14',
        endDate: '2026-03-15',
        results: [
          { date: '2026-02-14', score: 0, hardMode: false, firstTen: false, speedy: null },
          { date: '2026-03-15', score: 1, hardMode: false, firstTen: false, speedy: false },
          { date: '2026-03-15', score: 1, hardMode: true, firstTen: false, speedy: true },
        ],
      },
    })
  );
  await page.goto(url);
  await page.click('#start-daily');
  await page.click('#history-toggle');
  await expect(page.locator('.history-average')).toHaveText('Average score: 0.7');
});

test('history fits larger screens without a horizontal scrollbar', async ({ page }) => {
  await page.route('**/api/results/history', (route) =>
    route.fulfill({
      json: {
        startDate: '2026-02-14',
        endDate: '2026-03-15',
        results: [
          { date: '2026-02-14', score: 5, hardMode: false, firstTen: false, speedy: false },
          { date: '2026-03-15', score: 10, hardMode: true, firstTen: true, speedy: true },
        ],
      },
    })
  );
  await page.goto(url);
  await page.click('#start-daily');
  await page.click('#history-toggle');
  await expect(page.locator('.history-marker')).toHaveCount(2);
  for (const width of [551, 768, 1920, 3840]) {
    await page.setViewportSize({ width, height: width === 3840 ? 2160 : 1080 });
    await expect(page.locator('.history-scroll-hint')).toBeHidden();
    expect(
      await page.locator('.history-scroll').evaluate((el) => el.scrollWidth <= el.clientWidth)
    ).toBe(true);
  }
  await page.setViewportSize({ width: 550, height: 800 });
  await expect(page.locator('.history-scroll-hint')).toBeVisible();
  expect(
    await page.locator('.history-scroll').evaluate((el) => el.scrollWidth > el.clientWidth)
  ).toBe(true);
});

test('community and history dropdowns share responsive headers and independent keyboard controls', async ({
  page,
}) => {
  await page.route('**/api/results/history', (route) =>
    route.fulfill({
      json: {
        startDate: '2026-02-14',
        endDate: '2026-03-15',
        results: [],
      },
    })
  );
  await page.goto(url);
  await page.click('#start-daily');
  const community = page.getByRole('button', { name: "Today's Community Results" });
  const history = page.getByRole('button', { name: 'Your Score History' });
  await expect(community).toBeVisible();
  await expect(history).toBeVisible();
  for (const [width, height] of [
    [320, 800],
    [550, 800],
    [551, 800],
    [1024, 800],
    [2400, 1250],
    [3840, 2160],
  ]) {
    await page.setViewportSize({ width, height });
    const styles = await page.evaluate(() => {
      const read = (selector) => {
        const button = document.querySelector(selector);
        const title = button.querySelector('.dropdown-title');
        const arrow = button.querySelector('.toggle-arrow');
        const buttonRect = button.getBoundingClientRect();
        const arrowRect = arrow.getBoundingClientRect();
        const select = (el, properties) => {
          const style = getComputedStyle(el);
          return properties.map((property) => style.getPropertyValue(property));
        };
        return {
          structure: [
            button.tagName,
            ...Array.from(button.children, (child) => `${child.tagName}.${child.className}`),
          ],
          button: select(button, [
            'width',
            'height',
            'padding',
            'margin',
            'border',
            'border-radius',
            'font-family',
            'font-size',
            'background-color',
          ]),
          title: select(title, ['font-family', 'font-size', 'font-weight', 'line-height', 'color']),
          arrow: select(arrow, ['font-size', 'font-weight', 'color']),
          arrowFits: arrowRect.left >= buttonRect.left && arrowRect.right <= buttonRect.right,
        };
      };
      return [read('#community-results .community-header'), read('#history-toggle')];
    });
    expect(styles[0]).toEqual(styles[1]);
    expect(styles[0].arrowFits).toBe(true);
  }

  await community.hover();
  await expect(community).toHaveCSS('background-color', 'rgba(255, 255, 255, 0.05)');
  await history.hover();
  await expect(history).toHaveCSS('background-color', 'rgba(255, 255, 255, 0.05)');
  await expect(community).toHaveAttribute('aria-controls', 'community-content');
  await expect(history).toHaveAttribute('aria-controls', 'history-content');
  await community.focus();
  await page.keyboard.press('Enter');
  await expect(community).toHaveAttribute('aria-expanded', 'true');
  await expect(history).toHaveAttribute('aria-expanded', 'false');
  await expect(community.locator('.toggle-arrow')).toHaveClass(/expanded/);
  await expect(history.locator('.toggle-arrow')).not.toHaveClass(/expanded/);
  await history.focus();
  await page.keyboard.press('Space');
  await expect(history).toHaveAttribute('aria-expanded', 'true');
  await expect(page.locator('#history-content')).toBeVisible();
  await community.focus();
  await page.keyboard.press('Enter');
  await expect(community).toHaveAttribute('aria-expanded', 'false');
  await expect(history).toHaveAttribute('aria-expanded', 'true');
  await expect(page.locator('#history-content')).toBeVisible();
});

test('both dropdowns animate open and closed, including history loaded after opening', async ({
  page,
}) => {
  let release;
  const blocked = new Promise((resolve) => {
    release = resolve;
  });
  await page.route('**/api/results/history', async (route) => {
    await blocked;
    return route.fulfill({
      json: {
        startDate: '2026-02-14',
        endDate: '2026-03-15',
        results: [
          { date: '2026-03-15', score: 9, hardMode: false, firstTen: false, speedy: false },
        ],
      },
    });
  });
  await page.goto(url);
  await page.click('#start-daily');
  await expect(page.getByRole('button', { name: "Today's Community Results" })).toBeVisible();

  const toggleAndMeasure = () =>
    page.evaluate(async () => {
      const content = [
        document.querySelector('#community-content'),
        document.querySelector('#history-content'),
      ];
      document.querySelector('#community-results .community-header').click();
      document.querySelector('#history-toggle').click();
      await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
      return content.map((element) => {
        const animation = element
          .getAnimations()
          .find((item) => item.transitionProperty === 'grid-template-rows');
        return animation
          ? {
              property: animation.transitionProperty,
              duration: animation.effect.getTiming().duration,
              easing: animation.effect.getTiming().easing,
              state: animation.playState,
            }
          : null;
      });
    });
  const opening = await toggleAndMeasure();
  expect(opening[0]).toEqual(opening[1]);
  expect(opening[0]).toMatchObject({
    property: 'grid-template-rows',
    duration: 400,
    state: 'running',
  });
  await page
    .locator('#history-content')
    .evaluate((el) => Promise.all(el.getAnimations().map((animation) => animation.finished)));
  await expect(page.locator('#history-status')).toContainText('Loading');
  release();
  await expect(page.locator('.history-average')).toHaveText('Average score: 9.0');
  await page.locator('#history-graph').evaluate((el) => {
    const tallContent = document.createElement('div');
    tallContent.style.height = '700px';
    el.appendChild(tallContent);
  });
  await expect
    .poll(() => page.locator('#history-content').evaluate((el) => el.clientHeight))
    .toBeGreaterThan(700);
  const closing = await toggleAndMeasure();
  expect(closing[0]).toEqual(closing[1]);
  expect(closing[0]).toMatchObject({
    property: 'grid-template-rows',
    duration: 400,
    state: 'running',
  });
  await expect(page.locator('#community-content')).toHaveAttribute('inert', '');
  await expect(page.locator('#history-content')).toHaveAttribute('inert', '');
  await expect(page.locator('#history-content')).toBeHidden();
});

test('history reports errors, retries and handles an empty history', async ({ page }) => {
  let requests = 0;
  await page.route('**/api/results/history', (route) => {
    requests++;
    return requests === 1
      ? route.fulfill({ status: 500 })
      : route.fulfill({
          json: {
            startDate: '2026-02-14',
            endDate: '2026-03-15',
            results: [],
          },
        });
  });
  await page.goto(url);
  await page.click('#start-daily');
  await page.click('#history-toggle');
  await expect(page.locator('#history-status')).toContainText('Could not load');
  await page.click('#history-toggle');
  await page.click('#history-toggle');
  await expect(page.locator('#history-status')).toContainText('No daily scores');
  await expect(page.locator('.history-marker')).toHaveCount(0);
  await expect(page.locator('.history-average')).toHaveCount(0);
  expect(requests).toBe(2);
});

test('invalid saved device IDs are repaired without breaking an existing daily cookie', async ({
  page,
  context,
}) => {
  const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
  await context.addCookies([
    {
      name: date.replaceAll('-', ''),
      value: `${Array(10).fill(true).join(',')}|10`,
      url,
    },
  ]);
  await page.addInitScript(() => localStorage.setItem('deviceId', 'invalid-old-id'));
  let todayDevice;
  let historyDevice;
  await page.route('**/api/results/today', (route) => {
    todayDevice = route.request().headers()['x-device-id'];
    return route.fulfill({ status: 404 });
  });
  await page.route('**/api/results/history', (route) => {
    historyDevice = route.request().headers()['x-device-id'];
    return route.fulfill({ json: { startDate: '2026-02-14', endDate: '2026-03-15', results: [] } });
  });
  await page.goto(url);
  await page.click('#start-daily');
  await expect(page.locator('#result-text')).toContainText('already played');
  await page.click('#history-toggle');
  await expect(page.locator('#history-status')).toContainText('No daily scores');
  expect(todayDevice).toMatch(/^[0-9a-f-]{36}$/i);
  expect(historyDevice).toBe(todayDevice);
  expect(await page.evaluate(() => localStorage.getItem('deviceId'))).toBe(todayDevice);
});

test('an existing valid device ID is preserved for score history', async ({ page }) => {
  const device = '12345678-1234-4234-8234-123456789abc';
  await page.addInitScript((value) => localStorage.setItem('deviceId', value), device);
  let historyDevice;
  await page.route('**/api/results/history', (route) => {
    historyDevice = route.request().headers()['x-device-id'];
    return route.fulfill({
      json: {
        startDate: '2026-02-14',
        endDate: '2026-03-15',
        results: [{ date: '2026-03-15', score: 9, hardMode: false, firstTen: false, speedy: null }],
      },
    });
  });
  await page.goto(url);
  await page.click('#start-daily');
  await page.click('#history-toggle');
  await expect(page.locator('.history-marker')).toHaveCount(1);
  await expect(page.locator('.history-average')).toHaveText('Average score: 9.0');
  expect(historyDevice).toBe(device);
  expect(await page.evaluate(() => localStorage.getItem('deviceId'))).toBe(device);
});

test('a pending history request does not block the rest of the results page and is shared on reopen', async ({
  page,
}) => {
  let release;
  let requested;
  const blocked = new Promise((resolve) => {
    release = resolve;
  });
  const received = new Promise((resolve) => {
    requested = resolve;
  });
  let requests = 0;
  await page.route('**/api/results/history', async (route) => {
    requests++;
    requested();
    await blocked;
    return route.fulfill({
      json: {
        startDate: '2026-02-14',
        endDate: '2026-03-15',
        results: [
          { date: '2026-03-15', score: 9, hardMode: false, firstTen: false, speedy: false },
        ],
      },
    });
  });
  await page.goto(url);
  await page.click('#start-daily');
  await received;
  await expect(page.locator('#result-text')).toContainText('already played');
  await expect(page.locator('#result-breakdown .result-item')).toHaveCount(10);
  await expect(page.locator('#play-again')).toBeVisible();
  await page.locator('#community-results .community-header').click();
  await expect(page.locator('#community-content')).toHaveClass(/expanded/);
  await page.click('#history-toggle');
  await expect(page.locator('#history-status')).toContainText('Loading');
  await expect(page.locator('.history-legend')).toBeVisible();
  await expect(page.locator('.history-chart')).toHaveCount(0);
  await page.click('#history-toggle');
  await page.click('#history-toggle');
  expect(requests).toBe(1);
  const response = page.waitForResponse('**/api/results/history');
  release();
  await response;
  await expect(page.locator('.history-marker')).toHaveCount(1);
  await expect(page.locator('#history-status')).toBeEmpty();
});

test('daily history is fetched only after the new result is saved', async ({ page }) => {
  let releaseSave;
  let saveRequested;
  const saveBlocked = new Promise((resolve) => {
    releaseSave = resolve;
  });
  const saveReceived = new Promise((resolve) => {
    saveRequested = resolve;
  });
  let historyRequests = 0;
  await page.route('**/api/results/today', (route) => route.fulfill({ status: 404 }));
  await page.route('**/api/results', async (route) => {
    saveRequested();
    await saveBlocked;
    return route.fulfill({ json: { firstTen: true } });
  });
  await page.route('**/api/results/history', (route) => {
    historyRequests++;
    return route.fulfill({
      json: {
        startDate: '2026-02-14',
        endDate: '2026-03-15',
        results: [{ date: '2026-03-15', score: 10, hardMode: false, firstTen: true, speedy: true }],
      },
    });
  });
  await page.goto(url);
  await page.check('#fast-mode');
  await page.click('#start-daily');
  for (let i = 0; i < 10; i++) {
    await page.locator('#game .card').first().click();
    await page.waitForSelector('.overlay', { state: 'hidden' });
  }
  await saveReceived;
  expect(historyRequests).toBe(0);
  releaseSave();
  await expect(page.locator('#result')).toBeVisible();
  await expect.poll(() => historyRequests).toBe(1);
  await page.click('#history-toggle');
  await expect(page.locator('.history-marker')).toHaveCount(1);
});

test('practice results hide daily history and do not request it', async ({ page }) => {
  let requests = 0;
  await page.route('**/api/results/history', (route) => {
    requests++;
    return route.fulfill({ json: { startDate: '2026-02-14', endDate: '2026-03-15', results: [] } });
  });
  await page.goto(url);
  await page.check('#fast-mode');
  await page.click('#play-random');
  for (let i = 0; i < 10; i++) {
    await page.locator('#game .card').first().click();
    await page.waitForSelector('.overlay', { state: 'hidden' });
  }
  await expect(page.locator('#result')).toBeVisible();
  await expect(page.locator('#score-history')).toBeHidden();
  await expect.poll(() => requests).toBe(0);
});
