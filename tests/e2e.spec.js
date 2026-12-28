const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const BASE_URL = process.env.ASMRANDLE_BASE_URL || 'http://localhost:8000';

test.describe('Asmrandle E2E Tests', () => {
  test.beforeEach(async ({ page }) => {
    await page.addInitScript(() => {
      document.addEventListener('DOMContentLoaded', () => {
        document.querySelector('#fast-mode').checked = true;
      });
    });
    // Avoid depending on the image CDN in browser tests.
    await page.route('**/{api.scryfall.com,cards.scryfall.io}/**', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'image/svg+xml',
        body: '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="140"/>',
      })
    );
    await page.route('**/api/community', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          counts: Array(11).fill(5),
          hardModeCounts: Array(11).fill(5),
          questions: [Array(10).fill(5), Array(10).fill(5)],
        }),
      })
    );
    await page.route('**/api/preview/welcome?*', (route) =>
      route.fulfill({ json: { welcomeText: null } })
    );
  });

  test('Fast Mode is optional and changes the card delay', async ({ page }) => {
    await page.goto(BASE_URL);
    await expect(page.locator('#fast-mode-setting')).toBeVisible();
    await expect(page.getByRole('switch', { name: 'Fast Mode (development)' })).toBeChecked();
    expect(await page.locator('#main-menu #fast-mode-setting').count()).toBe(0);
    const bounds = await page.locator('#fast-mode-setting').boundingBox();
    expect(bounds.y).toBeLessThan(30);
    expect(bounds.x).toBeLessThan(30);
    await page.uncheck('#fast-mode');
    await page.click('#play-random');
    await expect(page.locator('#fast-mode-setting')).toBeVisible();
    await page.waitForSelector('.card img');

    let started = Date.now();
    await page.click('.card:first-child');
    await page.waitForSelector('.overlay', { state: 'hidden' });
    expect(Date.now() - started).toBeGreaterThanOrEqual(2600);

    await page.reload();
    await expect(page.locator('#fast-mode-setting')).toBeVisible();
    await page.check('#fast-mode');
    await page.click('#play-random');
    await page.waitForSelector('.card img');
    started = Date.now();
    await page.click('.card:first-child');
    await page.waitForSelector('.overlay', { state: 'hidden' });
    const fastElapsed = Date.now() - started;
    expect(fastElapsed).toBeGreaterThanOrEqual(150);
    expect(fastElapsed).toBeLessThan(1500);
  });

  test('A card image that fails to load shows the card name instead', async ({ page }) => {
    await page.route('**/api/games/*/rounds/*', (route) =>
      route.fulfill({
        json: {
          cards: [
            {
              name: 'first-card',
              popularity: 80,
              img: '/images/missing-one.png',
              artImg: '',
              flavorText: '',
            },
            {
              name: 'second-card',
              popularity: 20,
              img: '/images/missing-two.png',
              artImg: '',
              flavorText: '',
            },
          ],
        },
      })
    );
    await page.route('**/images/missing-*.png', (route) => route.fulfill({ status: 404 }));
    await page.goto(BASE_URL);
    await page.click('#play-random');
    await expect(page.locator('.card .card-fallback')).toHaveText(['First Card', 'Second Card']);
    await expect(page.locator('.card img')).toHaveCount(0);
  });

  test('Each choice is announced to screen readers', async ({ page }) => {
    await page.goto(BASE_URL);
    await page.click('#play-random');
    await page.waitForSelector('.card img');
    await page.click('.card:first-child');
    await expect(page.locator('#reveal-status')).toHaveText(
      /^Round 1 of 10: (correct|incorrect)\. [0-1] correct so far\.$/
    );
  });

  test('Fast Mode is hidden when unavailable', async ({ page }) => {
    await page.route('**/api/config', (route) =>
      route.fulfill({ json: { fastModeAvailable: false, logo: 'standard' } })
    );
    await page.goto(BASE_URL);
    await expect(page.locator('#fast-mode-setting')).toBeHidden();
    await expect(page.getByLabel('Preview daily run')).toBeHidden();
  });

  test('Selected daily run can be previewed without recording a result', async ({ page }) => {
    await page.route('**/api/config', (route) =>
      route.fulfill({ json: { fastModeAvailable: true, logo: 'standard' } })
    );
    await page.route('**/api/games/preview', (route) => {
      expect(route.request().postDataJSON()).toEqual({ date: '2099-12-30' });
      return route.fulfill({ json: { id: 'preview-id', date: '2099-12-30', logo: 'pride' } });
    });
    await page.route('**/api/games/*/rounds/*', (route) =>
      route.fulfill({
        json: {
          cards: [
            {
              name: 'first',
              popularity: 80,
              img: '/images/Logo-Play.png',
              artImg: '',
              flavorText: '',
            },
            {
              name: 'second',
              popularity: 20,
              img: '/images/Logo-Play.png',
              artImg: '',
              flavorText: '',
            },
          ],
        },
      })
    );
    const unexpectedRequests = [];
    await page.route('**/api/results**', (route) => {
      unexpectedRequests.push(route.request().url());
      return route.abort();
    });
    await page.goto(BASE_URL);
    await page.getByLabel('Preview daily run').fill('2099-12-30');
    await page.click('#start-daily');
    await expect(page.locator('#main-logo')).toHaveAttribute('src', '/images/Logo-Play-Pride.png');
    await expect(page.getByLabel('Preview daily run')).toBeDisabled();
    for (let i = 0; i < 10; i++) {
      await page.locator('.card').first().click();
      await page.waitForSelector('.overlay', { state: 'hidden' });
    }
    await expect(page.locator('#result-text')).toHaveText('2099-12-30 preview | 10/10 correct');
    await expect(page.locator('#copy-results')).toBeHidden();
    expect(unexpectedRequests).toEqual([]);
    expect(await page.evaluate(() => document.cookie)).not.toContain('20991230=');
  });

  test('Missing preview date reports an error and allows retry', async ({ page }) => {
    await page.route('**/api/config', (route) =>
      route.fulfill({
        json: { fastModeAvailable: true, logo: 'standard', welcomeText: 'Welcome!' },
      })
    );
    await page.route('**/api/preview/welcome?*', (route) =>
      route.fulfill({ json: { welcomeText: 'Preview welcome' } })
    );
    await page.route('**/api/games/preview', (route) => route.fulfill({ status: 404 }));
    await page.goto(BASE_URL);
    await page.getByLabel('Preview daily run').fill('2099-12-30');
    await page.click('#start-daily');
    await expect(page.locator('#game-error')).toHaveText('No daily run exists for that date.');
    await expect(page.getByLabel('Preview daily run')).toBeEnabled();
    await expect(page.locator('#start-daily')).toBeVisible();
    await expect(page.locator('#welcome-text')).toBeVisible();
    await expect(page.locator('#welcome-text')).toHaveText('Preview welcome');
  });

  test('Preview date updates welcome text and clearing it restores the current day', async ({
    page,
  }) => {
    await page.clock.install({ time: new Date('2026-03-16T05:59:58Z') });
    let currentText = 'Today';
    await page.route('**/api/config', (route) =>
      route.fulfill({
        json: { fastModeAvailable: true, logo: 'standard', welcomeText: currentText },
      })
    );
    await page.route('**/api/preview/welcome?*', (route) => {
      const date = new URL(route.request().url()).searchParams.get('date');
      return route.fulfill({
        json: { welcomeText: date === '2099-12-30' ? 'Future <welcome>' : null },
      });
    });
    await page.goto(BASE_URL);
    const picker = page.getByLabel('Preview daily run');
    const text = page.locator('#welcome-text');
    await expect(text).toHaveText('Today');
    await picker.fill('2099-12-30');
    await expect(text).toHaveText('Future <welcome>');
    await expect(text.locator('welcome')).toHaveCount(0);
    currentText = 'Tomorrow';
    await page.clock.fastForward(3000);
    await expect(text).toHaveText('Future <welcome>');
    await picker.fill('2099-12-31');
    await expect(text).toBeEmpty();
    await picker.fill('');
    await expect(text).toHaveText('Tomorrow');
  });

  test('Preview welcome ignores stale responses and reports lookup errors', async ({ page }) => {
    await page.route('**/api/config', (route) =>
      route.fulfill({ json: { fastModeAvailable: true, logo: 'standard', welcomeText: 'Today' } })
    );
    let release;
    const blocked = new Promise((resolve) => {
      release = resolve;
    });
    let requested;
    const received = new Promise((resolve) => {
      requested = resolve;
    });
    await page.route('**/api/preview/welcome?*', async (route) => {
      const date = new URL(route.request().url()).searchParams.get('date');
      if (date === '2099-12-30') {
        requested();
        await blocked;
        return route.fulfill({ json: { welcomeText: 'Old' } });
      }
      if (date === '2099-12-31') return route.fulfill({ json: { welcomeText: 'New' } });
      return route.fulfill({ status: 500 });
    });
    await page.goto(BASE_URL);
    const picker = page.getByLabel('Preview daily run');
    const text = page.locator('#welcome-text');
    await picker.fill('2099-12-30');
    await received;
    await picker.fill('2099-12-31');
    await expect(text).toHaveText('New');
    release();
    await page.waitForResponse((response) => response.url().includes('date=2099-12-30'));
    await expect(text).toHaveText('New');
    await picker.fill('2099-12-29');
    await expect(page.locator('#preview-date-error')).toHaveText(
      'Could not load the preview welcome text.'
    );
    await expect(text).toBeEmpty();
    await picker.fill('');
    await expect(text).toHaveText('Today');
    await expect(page.locator('#preview-date-error')).toBeEmpty();
  });

  test('Practice ignores the selected preview date', async ({ page }) => {
    const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
    await page.route('**/api/config', (route) =>
      route.fulfill({ json: { fastModeAvailable: true, logo: 'standard' } })
    );
    await page.route('**/api/games', (route) => {
      expect(route.request().postDataJSON()).toEqual({ mode: 'practice' });
      return route.fulfill({ json: { id: 'practice-id', date, logo: 'standard' } });
    });
    await page.route('**/api/games/*/rounds/*', (route) =>
      route.fulfill({
        json: {
          cards: [
            {
              name: 'first',
              popularity: 80,
              img: '/images/Logo-Play.png',
              artImg: '',
              flavorText: '',
            },
            {
              name: 'second',
              popularity: 20,
              img: '/images/Logo-Play.png',
              artImg: '',
              flavorText: '',
            },
          ],
        },
      })
    );
    await page.goto(BASE_URL);
    await page.getByLabel('Preview daily run').fill('2099-12-30');
    await page.click('#play-random');
    await expect(page.locator('#game .card')).toHaveCount(2);
  });

  test.afterEach(async ({ page }, testInfo) => {
    if (testInfo.status !== testInfo.expectedStatus) {
      // Get a unique place for the screenshot.
      const screenshotPath = testInfo.outputPath(`failure.png`);
      // Add it to the report.
      testInfo.attachments.push({
        name: 'screenshot',
        path: screenshotPath,
        contentType: 'image/png',
      });
      // Take the screenshot itself.
      await page.screenshot({ path: screenshotPath, timeout: 5000 });
    }
  });

  test('Homepage loads correctly', async ({ page }) => {
    await page.goto(BASE_URL);

    // Check that main menu buttons are present
    await expect(page.locator('#start-daily')).toBeVisible();
    await expect(page.locator('#play-random')).toBeVisible();

    // Check footer elements
    await expect(page.locator('.footer')).toBeVisible();
    await expect(page.locator('#linkedin-link img')).toBeVisible(); // LinkedIn icon
    await expect(page.locator('#github-link img')).toBeVisible(); // Github icon
  });

  test('Game-day logo is used on the menu and in practice, and updates at rollover', async ({
    page,
  }) => {
    await page.clock.install({ time: new Date('2026-03-16T05:59:58Z') });
    let logo = 'pride';
    await page.route('**/api/config', (route) =>
      route.fulfill({ json: { fastModeAvailable: false, logo } })
    );
    await page.route('**/api/games', (route) =>
      route.fulfill({ json: { id: 'practice', date: '2026-03-15', logo } })
    );
    await page.route('**/api/games/*/rounds/*', (route) =>
      route.fulfill({
        json: {
          cards: [
            {
              name: 'first',
              popularity: 80,
              img: '/images/Logo-Play.png',
              artImg: '',
              flavorText: '',
            },
            {
              name: 'second',
              popularity: 20,
              img: '/images/Logo-Play.png',
              artImg: '',
              flavorText: '',
            },
          ],
        },
      })
    );
    await page.goto(BASE_URL);
    const image = page.locator('#main-logo');
    await expect(image).toHaveAttribute('src', '/images/Logo-Splash-Pride.png');
    await page.click('#play-random');
    await expect(image).toHaveAttribute('src', '/images/Logo-Play-Pride.png');
    await expect(page.locator('#game')).toBeVisible();
    logo = 'standard';
    await page.clock.fastForward(3000);
    await expect(image).toHaveAttribute('src', '/images/Logo-Play.png');
  });

  test('Welcome text appears on the landing logo, updates at rollover and hides during play', async ({
    page,
  }) => {
    await page.clock.install({ time: new Date('2026-03-16T05:59:58Z') });
    let welcomeText = 'Welcome <friends>!';
    await page.route('**/api/config', (route) =>
      route.fulfill({ json: { fastModeAvailable: false, logo: 'standard', welcomeText } })
    );
    await page.route('**/api/games', (route) => route.fulfill({ status: 500 }));
    await page.goto(BASE_URL);
    const text = page.locator('#welcome-text');
    await expect(text).toHaveText(welcomeText);
    await expect(text.locator('friends')).toHaveCount(0);
    await expect(text).toHaveCSS('color', 'rgb(231, 137, 28)');
    await expect(text).toHaveCSS('-webkit-text-stroke-width', '2px');
    const angle = await text.evaluate((element) => {
      const matrix = new DOMMatrix(getComputedStyle(element).transform);
      return (Math.atan2(matrix.b, matrix.a) * 180) / Math.PI;
    });
    expect(angle).toBeCloseTo(-45, 1);
    const logoBounds = await page.locator('#main-logo').boundingBox();
    const textBounds = await text.boundingBox();
    expect(textBounds.x + textBounds.width / 2).toBeGreaterThan(
      logoBounds.x + logoBounds.width / 2
    );
    expect(textBounds.y + textBounds.height / 2).toBeGreaterThan(
      logoBounds.y + logoBounds.height / 2
    );
    await page.click('#play-random');
    await expect(page.locator('#game-error')).toContainText('Could not start');
    await expect(text).toBeVisible();
    welcomeText = null;
    await page.clock.fastForward(3000);
    await expect(text).toBeEmpty();
  });

  test('Welcome text is hidden after starting a game', async ({ page }) => {
    const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
    await page.route('**/api/config', (route) =>
      route.fulfill({ json: { fastModeAvailable: false, logo: 'pride', welcomeText: 'Welcome!' } })
    );
    await page.route('**/api/games', (route) =>
      route.fulfill({ json: { id: 'practice', date, logo: 'pride' } })
    );
    await page.route('**/api/games/*/rounds/*', (route) =>
      route.fulfill({
        json: {
          cards: [
            {
              name: 'first',
              popularity: 80,
              img: '/images/Logo-Play.png',
              artImg: '',
              flavorText: '',
            },
            {
              name: 'second',
              popularity: 20,
              img: '/images/Logo-Play.png',
              artImg: '',
              flavorText: '',
            },
          ],
        },
      })
    );
    await page.goto(BASE_URL);
    await expect(page.locator('#welcome-text')).toHaveText('Welcome!');
    await page.click('#play-random');
    await expect(page.locator('#game')).toBeVisible();
    await expect(page.locator('#welcome-text')).toBeHidden();
  });

  test('Welcome text breathes and glows together unless reduced motion is requested', async ({
    page,
  }) => {
    await page.route('**/api/config', (route) =>
      route.fulfill({
        json: { fastModeAvailable: false, logo: 'standard', welcomeText: 'Welcome!' },
      })
    );
    await page.goto(BASE_URL);
    const text = page.locator('#welcome-text');
    await expect(text).toHaveText('Welcome!');
    const frames = await text.evaluate((element) => {
      const animation = element.getAnimations()[0];
      animation.pause();
      return [0, 750, 1500, 2250].map((time) => {
        animation.currentTime = time;
        const style = getComputedStyle(element);
        const matrix = new DOMMatrix(style.transform);
        const blur = Number(style.textShadow.match(/ ([\d.]+)px$/)[1]);
        return { scale: Math.hypot(matrix.a, matrix.b), blur, shadow: style.textShadow };
      });
    });
    expect(frames[1].scale).toBeGreaterThan(frames[0].scale);
    expect(frames[2].scale).toBeGreaterThan(frames[1].scale);
    expect(frames[3].scale).toBeLessThan(frames[2].scale);
    expect(frames[3].scale).toBeGreaterThan(frames[0].scale);
    expect(frames[1].blur).toBeGreaterThan(frames[0].blur);
    expect(frames[2].blur).toBeGreaterThan(frames[1].blur);
    expect(frames[3].blur).toBeLessThan(frames[2].blur);
    expect(frames[3].blur).toBeGreaterThan(frames[0].blur);
    expect(frames[2].shadow).toContain('rgba(255, 230, 0, 0.9)');
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await expect(text).toHaveCSS('animation-name', 'none');
    await expect(text).toHaveCSS('text-shadow', 'none');
  });

  test('Longest welcome text fits on a narrow landing page', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 700 });
    await page.route('**/api/config', (route) =>
      route.fulfill({
        json: { fastModeAvailable: false, logo: 'standard', welcomeText: 'W'.repeat(40) },
      })
    );
    await page.goto(BASE_URL);
    const text = page.locator('#welcome-text');
    await expect(text).toHaveText('W'.repeat(40));
    const bounds = await text.boundingBox();
    expect(bounds.x).toBeGreaterThanOrEqual(0);
    expect(bounds.y).toBeGreaterThanOrEqual(0);
    expect(bounds.x + bounds.width).toBeLessThanOrEqual(320);
  });

  test('Daily game applies a logo scheduled after the page was opened', async ({ page }) => {
    const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
    await page.route('**/api/config', (route) =>
      route.fulfill({ json: { fastModeAvailable: false, logo: 'standard' } })
    );
    await page.route('**/api/games', (route) =>
      route.fulfill({
        json: { id: date, date, logo: 'pride', perfectScoreEmojis: null, answers: [] },
      })
    );
    await page.route('**/api/games/*/rounds/*', (route) =>
      route.fulfill({
        json: {
          cards: [
            {
              name: 'first',
              popularity: 80,
              img: '/images/Logo-Play.png',
              artImg: '',
              flavorText: '',
            },
            {
              name: 'second',
              popularity: 20,
              img: '/images/Logo-Play.png',
              artImg: '',
              flavorText: '',
            },
          ],
        },
      })
    );
    await page.goto(BASE_URL);
    const image = page.locator('#main-logo');
    await expect(image).toHaveAttribute('src', '/images/Logo-Splash.png');
    await page.click('#start-daily');
    await expect(image).toHaveAttribute('src', '/images/Logo-Play-Pride.png');
    await expect(page.locator('#game')).toBeVisible();
  });

  test('Daily game button functionality', async ({ page }) => {
    await page.goto(BASE_URL);

    // Click daily game button
    await page.click('#start-daily');

    // Wait for game to load
    await page.waitForSelector('#game', { timeout: 10000 });

    // Check that game area is visible and main menu is hidden
    await expect(page.locator('#main-menu')).toBeHidden();
    await expect(page.locator('#game')).toBeVisible();

    // Check that scoreboard dots are present
    await expect(page.locator('.scoreboard .dot')).toHaveCount(10);
  });

  test('Custom perfect score emojis are shared for first ten and replay, but not imperfect scores', async ({
    page,
  }) => {
    const pattern = '🟧🟨🟩🟦🟪🟪🟦🟩🟨🟧';
    const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
    await page.route('**/api/games', (route) =>
      route.fulfill({
        json: { id: date, date, logo: 'standard', perfectScoreEmojis: pattern, answers: [] },
      })
    );
    await page.route('**/api/games/*/rounds/*', (route) =>
      route.fulfill({
        json: {
          cards: [
            {
              name: 'first',
              popularity: 80,
              img: '/images/test.png',
              artImg: '/images/test.png',
              flavorText: '',
            },
            {
              name: 'second',
              popularity: 20,
              img: '/images/test.png',
              artImg: '/images/test.png',
              flavorText: '',
            },
          ],
        },
      })
    );
    await page.route('**/api/results', (route) => route.fulfill({ json: { firstTen: true } }));
    await page.goto(BASE_URL);
    await page.click('#start-daily');
    for (let i = 0; i < 10; i++) {
      await page.locator('.card').first().click();
      await page.waitForSelector('.overlay', { state: 'hidden', timeout: 5000 });
    }
    await expect(page.locator('#result-text')).toContainText("Today's first 10");
    expect(await page.evaluate(() => resultToCopy)).toContain(pattern);

    await page.reload();
    await page.click('#start-daily');
    await expect(page.locator('#result')).toBeVisible();
    await expect(page.locator('#result-text')).toContainText("Today's first 10");
    expect(await page.evaluate(() => resultToCopy)).toContain(pattern);

    await page.context().addCookies([
      {
        name: date.replaceAll('-', ''),
        value: 'false,true,true,true,true,true,true,true,true,true|9',
        url: BASE_URL,
      },
    ]);
    await page.reload();
    await page.click('#start-daily');
    await expect(page.locator('#result')).toBeVisible();
    expect(await page.evaluate(() => resultToCopy)).toContain('🟥🟩🟩🟩🟩🟩🟩🟩🟩🟩');
  });

  test('Cards use their assigned printing, including its art crop in hard mode', async ({
    page,
  }) => {
    const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
    await page.route('**/api/games', (route) =>
      route.fulfill({ json: { id: date, date, logo: 'standard', perfectScoreEmojis: '' } })
    );
    await page.route('**/api/games/*/rounds/*', (route) =>
      route.fulfill({
        json: {
          cards: [
            {
              name: 'first',
              popularity: 80,
              img: '/images/default.png',
              artImg: '/images/default-art.png',
              flavorText: '',
              printing: { img: '/images/printing.png', artImg: '/images/printing-art.png' },
            },
            {
              name: 'second',
              popularity: 20,
              img: '/images/default.png',
              artImg: '/images/default-art.png',
              flavorText: '',
            },
          ],
        },
      })
    );
    await page.route('**/images/**', (route) =>
      route.fulfill({
        contentType: 'image/svg+xml',
        body: '<svg xmlns="http://www.w3.org/2000/svg" width="250" height="350"/>',
      })
    );
    await page.goto(BASE_URL);
    await page.click('#play-random');
    await page.waitForSelector('.card img');
    await expect(page.locator('.card img').nth(0)).toHaveAttribute('src', '/images/printing.png');
    await expect(page.locator('.card img').nth(1)).toHaveAttribute('src', '/images/default.png');

    await page.reload();
    await page.check('#hard-mode');
    await page.click('#play-random');
    await page.waitForSelector('.card img');
    await expect(page.locator('.card img').nth(0)).toHaveAttribute(
      'src',
      '/images/printing-art.png'
    );
    await expect(page.locator('.card img').nth(1)).toHaveAttribute(
      'src',
      '/images/default-art.png'
    );
  });

  test('Practice game button functionality', async ({ page }) => {
    await page.goto(BASE_URL);

    // Click practice button
    await page.click('#play-random');

    // Wait for game to load
    await page.waitForSelector('#game', { timeout: 10000 });

    // Check that game area is visible and main menu is hidden
    await expect(page.locator('#main-menu')).toBeHidden();
    await expect(page.locator('#game')).toBeVisible();

    // Check that scoreboard dots are present
    await expect(page.locator('.scoreboard .dot')).toHaveCount(10);
  });

  for (const mode of ['daily', 'practice']) {
    test(`${mode} run reports its completion time and preserves it on retry`, async ({ page }) => {
      const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
      const submissions = [];
      await page.route(BASE_URL + '/', (route) =>
        route.fulfill({
          contentType: 'text/html',
          body: fs.readFileSync(path.join(__dirname, '../frontend/index.html'), 'utf8'),
        })
      );
      await page.route('**/api/config', (route) =>
        route.fulfill({ json: { fastModeAvailable: true, logo: 'standard' } })
      );
      await page.route('**/api/games', (route) =>
        route.fulfill({
          json: { id: mode === 'daily' ? date : 'practice', date, logo: 'standard', answers: [] },
        })
      );
      await page.route('**/api/results/today', (route) => route.fulfill({ status: 404 }));
      await page.route('**/api/games/*/rounds/*', (route) =>
        route.fulfill({
          json: {
            cards: [
              {
                name: 'first',
                popularity: 80,
                img: '/images/Logo-Play.png',
                artImg: '',
                flavorText: '',
              },
              {
                name: 'second',
                popularity: 20,
                img: '/images/Logo-Play.png',
                artImg: '',
                flavorText: '',
              },
            ],
          },
        })
      );
      await page.route('**/api/results', (route) => {
        submissions.push(route.request().postDataJSON());
        return submissions.length === 1
          ? route.fulfill({ status: 500 })
          : route.fulfill({ json: { firstTen: false } });
      });
      await page.goto(BASE_URL + '/');
      await page.click(mode === 'daily' ? '#start-daily' : '#play-random');
      for (let i = 0; i < 10; i++) {
        await page.locator('#game .card').first().click();
        await page.waitForSelector('.overlay', { state: 'hidden' });
      }
      await expect(page.getByText('Could not save your results.')).toBeVisible();
      await page.getByRole('button', { name: 'Retry' }).click();
      await expect(page.locator('#result')).toBeVisible();
      expect(submissions).toHaveLength(2);
      expect(submissions[0].mode).toBe(mode);
      expect(submissions[0].durationMs).toBeGreaterThanOrEqual(0);
      expect(submissions[0].durationMs).toBeLessThan(60000);
      expect(submissions[1].durationMs).toBe(submissions[0].durationMs);
    });
  }

  test('Game cards load and are clickable', async ({ page }) => {
    await page.goto(BASE_URL);

    // Start a practice game
    await page.click('#play-random');

    // Wait for cards to load
    await page.waitForSelector('.card img', { timeout: 15000 });

    // Check that exactly 2 cards are present
    await expect(page.locator('.card')).toHaveCount(2);

    // Check that cards have images
    const cardImages = page.locator('.card img');
    await expect(cardImages).toHaveCount(2);

    // Verify images have src attributes (cards loaded)
    const firstCard = cardImages.first();
    const firstCardSrc = await firstCard.getAttribute('src');
    expect(firstCardSrc).toBeTruthy();
    expect(firstCardSrc).toContain('http'); // Should be a valid URL
  });

  test('Card click functionality and game progression', async ({ page }) => {
    await page.goto(BASE_URL);

    // Start a practice game
    await page.click('#play-random');

    // Wait for cards to load
    await page.waitForSelector('.card img', { timeout: 15000 });

    // Click on the first card
    await page.click('.card:first-child');

    // Wait for overlay to appear and disappear
    await page.waitForSelector('.overlay', { timeout: 5000 });
    await page.waitForSelector('.overlay', { state: 'hidden', timeout: 5000 });

    // Check that first dot in scoreboard has changed color (red or green)
    const firstDot = page.locator('.scoreboard .dot:first-child');
    const backgroundColor = await firstDot.evaluate((el) => getComputedStyle(el).backgroundColor);
    expect(backgroundColor).not.toBe('rgb(128, 128, 128)'); // Should not be gray anymore
  });

  test('Cookie retrieved correctly and used', async ({ page }) => {
    await page.goto(BASE_URL);

    // Use a UTC date offset by 6 hours so the daily challenge resets at 6:00 UTC
    const now = new Date();
    const adjustedNow = new Date(now.getTime() - 6 * 60 * 60 * 1000);
    const yyyy = adjustedNow.getUTCFullYear().toString();
    const mm = String(adjustedNow.getUTCMonth() + 1).padStart(2, '0');
    const dd = String(adjustedNow.getUTCDate()).padStart(2, '0');
    const todaysDate = `${yyyy}${mm}${dd}`;

    // Set daily cookie to a known value
    await page.context().addCookies([
      {
        name: todaysDate,
        value: 'true,true,true,true,true,false,false,false,false,false|5',
        domain: 'localhost',
        path: '/',
      },
    ]);

    // Reload page to pick up cookie
    await page.reload();

    // Start daily game
    await page.click('#start-daily');

    await page.waitForSelector('#result', { timeout: 20000 });

    // Check that results reflect cookie values
    const resultsText = await page.locator('#result').innerText();
    expect(resultsText).toContain(
      "You have already played today's Asmrandle! Your score was 5/10."
    );
  });

  test('Play full game', async ({ page }) => {
    test.setTimeout(2 * 60 * 1000); // Extend timeout to 2 minutes
    await page.goto(BASE_URL);

    // Start a practice game
    await page.click('#play-random');

    // Wait for game to load
    await page.waitForSelector('#game', { timeout: 10000 });

    for (let i = 0; i < 10; i++) {
      // Wait for cards to load
      await page.waitForSelector('.card img', { timeout: 15000 });

      // Click on the first card
      await page.click('.card:first-child');

      // Wait for overlay to appear and disappear
      await page.waitForSelector('.overlay', { state: 'visible', timeout: 2000 });
      await page.waitForSelector('.overlay', { state: 'hidden', timeout: 5000 });
    }

    // After 10 cards, check that results are shown
    await page.waitForSelector('#result', { timeout: 20000 });
    const resultsText = await page.locator('#result').innerText();
    expect(resultsText).toMatch(/\d+\/10/); // Should show score out of 10
  });

  test('Daily results are saved and included in community totals', async ({ page }) => {
    await page.unroute('**/api/community');
    await page.goto(BASE_URL);
    const before = await (await page.request.get(`${BASE_URL}/api/community`)).json();
    const total = (data) =>
      [...data.counts, ...data.hardModeCounts].reduce((sum, count) => sum + count, 0);
    await page.click('#start-daily');
    for (let i = 0; i < 10; i++) {
      await page.waitForSelector('.card img');
      await page.click('.card:first-child');
      await page.waitForSelector('.overlay', { state: 'hidden', timeout: 5000 });
    }
    await expect(page.locator('#result')).toBeVisible();
    await expect(page.locator('#community-results')).toBeVisible();
    const after = await (await page.request.get(`${BASE_URL}/api/community`)).json();
    expect(total(after)).toBe(total(before) + 1);
  });

  test('Hard mode results are recorded and shown after finishing and replaying', async ({
    page,
  }) => {
    await page.unroute('**/api/community');
    await page.goto(BASE_URL);
    const game = await (
      await page.request.post(`${BASE_URL}/api/games`, { data: { mode: 'daily' } })
    ).json();
    const oldSubmissionId = await page.evaluate(() => {
      const id = crypto.randomUUID();
      sessionStorage.setItem(`submission-${dateStrSanatized}`, id);
      return id;
    });
    const oldResult = await page.request.post(`${BASE_URL}/api/results`, {
      data: {
        mode: 'daily',
        date: game.date,
        hardMode: false,
        answers: Array(10).fill(true),
        submissionId: oldSubmissionId,
      },
    });
    expect(oldResult.ok()).toBeTruthy();
    const before = await (await page.request.get(`${BASE_URL}/api/community`)).json();
    await page.check('#hard-mode');
    await page.click('#start-daily');
    for (let i = 0; i < 10; i++) {
      await page.waitForSelector('.card img');
      const choice = await page.evaluate(() =>
        cardData[currentPair * 2].popularity >= cardData[currentPair * 2 + 1].popularity ? 0 : 1
      );
      await page.locator('.card').nth(choice).click();
      await page.waitForSelector('.overlay', { state: 'hidden', timeout: 5000 });
    }

    await expect(page.locator('#result-text')).toContainText('10');
    const after = await (await page.request.get(`${BASE_URL}/api/community`)).json();
    expect(after.hardModeCounts[10]).toBe(before.hardModeCounts[10] + 1);
    expect(after.questions[1]).toEqual(before.questions[1].map((count) => count + 1));
    const hardPlayers = after.hardModeCounts.reduce((sum, count) => sum + count, 0);
    const expected = `${Math.min(100, ((after.questions[1][0] / hardPlayers) * 100).toFixed(1))}% of hard mode players got this question correct`;
    await expect(page.locator('.question-correct-pct').first()).toHaveText(expected);
    await page.click('#community-results .community-header');
    await expect(page.locator('.bar-item').nth(10).locator('.bar-fill-hard-user')).toBeVisible();

    await page.reload();
    await page.click('#start-daily');
    await expect(page.locator('.question-correct-pct').first()).toHaveText(expected);
    await page.click('#community-results .community-header');
    await expect(page.locator('.bar-item').nth(10).locator('.bar-fill-hard-user')).toBeVisible();
  });

  test('Retrying a lost result response does not duplicate the hard-mode play', async ({
    page,
  }) => {
    await page.unroute('**/api/community');
    await page.goto(BASE_URL);
    const before = await (await page.request.get(`${BASE_URL}/api/community`)).json();
    const submissions = [];
    await page.route('**/api/results', async (route) => {
      submissions.push(route.request().postDataJSON().submissionId);
      if (submissions.length === 1) {
        await route.fetch();
        await route.abort();
      } else {
        await route.continue();
      }
    });
    await page.check('#hard-mode');
    await page.click('#start-daily');
    for (let i = 0; i < 10; i++) {
      await page.waitForSelector('.card img');
      await page.locator('.card').first().click();
      await page.waitForSelector('.overlay', { state: 'hidden', timeout: 5000 });
    }
    await page.getByRole('button', { name: 'Retry' }).click();
    await expect(page.locator('#result')).toBeVisible();
    expect(submissions).toHaveLength(2);
    expect(submissions[1]).toBe(submissions[0]);
    const after = await (await page.request.get(`${BASE_URL}/api/community`)).json();
    const total = (counts) => counts.reduce((sum, count) => sum + count, 0);
    expect(total(after.hardModeCounts)).toBe(total(before.hardModeCounts) + 1);
  });

  test('Hard mode cookie retrieved correctly and used', async ({ page, context }) => {
    // Grant clipboard permissions
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await page.goto(BASE_URL);

    // Use a UTC date offset by 6 hours so the daily challenge resets at 6:00 UTC
    const now = new Date();
    const adjustedNow = new Date(now.getTime() - 6 * 60 * 60 * 1000);
    const yyyy = adjustedNow.getUTCFullYear().toString();
    const mm = String(adjustedNow.getUTCMonth() + 1).padStart(2, '0');
    const dd = String(adjustedNow.getUTCDate()).padStart(2, '0');
    const todaysDate = `${yyyy}${mm}${dd}`;

    // Set daily cookie to a known value
    await page.context().addCookies([
      {
        name: todaysDate,
        value: 'true,true,true,true,true,false,false,false,false,false|5|HM',
        domain: 'localhost',
        path: '/',
      },
    ]);

    // Reload page to pick up cookie
    await page.reload();

    // Start daily game
    await page.click('#start-daily');

    await page.waitForSelector('#result', { timeout: 10000 });

    // Check that results reflect cookie values
    const resultsText = await page.locator('#result').innerText();
    expect(resultsText).toContain(
      "You have already played today's Asmrandle! Your score was 5/10."
    );
    // Check the copy indicates hard mode
    await page.click('#copy-results');
    const clipboardText = await page.evaluate(() => navigator.clipboard.readText());
    expect(clipboardText).toContain('| Hard Mode |');
  });

  test('copying a non-first daily score records only successful clipboard writes', async ({
    page,
  }) => {
    const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
    const submissionId = 'c0d0ab90-6ed0-491b-8447-000000000001';
    let marks = 0;
    await page.addInitScript(() => {
      window.failCopy = true;
      Object.defineProperty(navigator, 'clipboard', {
        value: {
          writeText: async () => {
            if (window.failCopy) throw new Error('denied');
          },
        },
      });
    });
    await page.route(BASE_URL + '/', (route) =>
      route.fulfill({
        contentType: 'text/html',
        body: fs.readFileSync(path.join(__dirname, '../frontend/index.html'), 'utf8'),
      })
    );
    await page.route('**/api/**', (route) => {
      const pathname = new URL(route.request().url()).pathname;
      if (pathname === '/api/config')
        return route.fulfill({ json: { fastModeAvailable: true, logo: 'standard' } });
      if (pathname === '/api/games')
        return route.fulfill({ json: { id: date, date, logo: 'standard', answers: [] } });
      if (pathname === '/api/results/today')
        return route.fulfill({
          json: {
            firstTen: false,
            hardMode: false,
            answers: Array(10).fill(false),
            submissionId,
            elapsedSeconds: null,
            cards: Array.from({ length: 10 }, () => [
              { name: 'one', popularity: 80, img: '/images/Logo-Play.png' },
              { name: 'two', popularity: 20, img: '/images/Logo-Play.png' },
            ]).flat(),
          },
        });
      if (pathname.includes('/rounds/'))
        return route.fulfill({
          json: {
            cards: [
              { name: 'one', popularity: 80, img: '/images/Logo-Play.png' },
              { name: 'two', popularity: 20, img: '/images/Logo-Play.png' },
            ],
          },
        });
      if (pathname === '/api/community')
        return route.fulfill({
          json: {
            counts: Array(11).fill(0),
            hardModeCounts: Array(11).fill(0),
            questions: [Array(10).fill(0), Array(10).fill(0)],
          },
        });
      if (pathname === `/api/results/${submissionId}/mark-copied`) {
        marks++;
        return marks === 1
          ? route.fulfill({ status: 500 })
          : route.fulfill({ json: { success: true } });
      }
      return route.fulfill({ status: 404 });
    });
    await page.goto(BASE_URL);
    await page.click('#start-daily');
    await expect(page.locator('#result')).toBeVisible();
    await page.click('#copy-results');
    await expect(page.locator('#copy-error')).toContainText('Could not copy');
    expect(marks).toBe(0);
    await page.evaluate(() => {
      window.failCopy = false;
    });
    await page.click('#copy-results');
    await expect(page.locator('#copy-error')).toContainText('sharing could not be recorded');
    await page.click('#copy-results');
    await expect(page.locator('#copy-error')).toHaveText('');
    await expect.poll(() => marks).toBe(2);
  });

  test('Community results page loads correctly', async ({ page }) => {
    await page.goto(BASE_URL);

    // Use a UTC date offset by 6 hours so the daily challenge resets at 6:00 UTC
    const now = new Date();
    const adjustedNow = new Date(now.getTime() - 6 * 60 * 60 * 1000);
    const yyyy = adjustedNow.getUTCFullYear().toString();
    const mm = String(adjustedNow.getUTCMonth() + 1).padStart(2, '0');
    const dd = String(adjustedNow.getUTCDate()).padStart(2, '0');
    const todaysDate = `${yyyy}${mm}${dd}`;

    // Set daily cookie to a known value
    await page.context().addCookies([
      {
        name: todaysDate,
        value: 'true,true,true,true,true,false,false,false,false,false|5',
        domain: 'localhost',
        path: '/',
      },
    ]);

    // Reload page to pick up cookie
    await page.reload();

    // Start daily game
    await page.click('#start-daily');

    await page.waitForSelector('#result', { timeout: 10000 });

    // Check that community results section is visible
    const communitySection = page.locator('#community-results');
    await expect(communitySection).toBeVisible({ timeout: 15000 });

    // Scroll until community results section is in view
    const totalPlayers = communitySection.locator('.total-players');
    await totalPlayers.scrollIntoViewIfNeeded();
    await expect(totalPlayers).toBeVisible();

    // Check that at least one bar on the graph is present
    const bars = communitySection.locator('.bar-item');
    const barCount = await bars.count();
    expect(barCount).toBeGreaterThan(0);
    // Check that user's score is shown (either normal or hard mode)
    const userNormal = communitySection.locator('.bar-fill-user');
    const userHard = communitySection.locator('.bar-fill-hard-user');

    // Check if either user normal or user hard bar is visible
    const userNormalCount = await userNormal.count();
    const userHardCount = await userHard.count();

    if (userNormalCount > 0) {
      await expect(userNormal).toBeVisible();
    } else if (userHardCount > 0) {
      await expect(userHard).toBeVisible();
    } else {
      throw new Error('Neither normal nor hard mode user bar is present');
    }
  });

  test('Page performance and loading', async ({ page }) => {
    const startTime = Date.now();
    await page.goto(BASE_URL);

    // Wait for page to be fully loaded
    await page.waitForLoadState('networkidle');
    const loadTime = Date.now() - startTime;

    // Page should load within 5 seconds
    expect(loadTime).toBeLessThan(5000);

    // Check that critical CSS is loaded
    const bodyBg = await page
      .locator('body')
      .evaluate((el) => getComputedStyle(el).backgroundColor);
    expect(bodyBg).toBe('rgb(17, 17, 17)'); // Should be dark background
  });
});
