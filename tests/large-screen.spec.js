const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');

test('hard mode preserves artwork proportions and does not reveal names', async ({ page }) => {
  const html = fs.readFileSync(path.join(__dirname, '../frontend/index.html'), 'utf8');
  const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
  const cards = [
    { name: 'secret-first', popularity: 80, img: '/card.svg', artImg: '/wide.svg' },
    { name: 'secret-second', popularity: 20, img: '/card.svg', artImg: '/tall.svg' },
  ];
  let failArtwork = false;

  await page.route('http://artwork.test/**', (route) => {
    const pathname = new URL(route.request().url()).pathname;
    if (pathname === '/') return route.fulfill({ contentType: 'text/html', body: html });
    if (pathname.startsWith('/game/'))
      return route.fulfill({ path: path.join(__dirname, '../frontend', pathname) });
    if (pathname === '/api/config')
      return route.fulfill({ json: { fastModeAvailable: false, logo: 'standard' } });
    if (pathname === '/api/games')
      return route.fulfill({ json: { id: 'game', date, logo: 'standard' } });
    if (pathname.startsWith('/api/games/')) return route.fulfill({ json: { cards } });
    if (pathname === '/wide.svg' || pathname === '/tall.svg') {
      if (failArtwork) return route.fulfill({ status: 404 });
      const [width, height] = pathname === '/wide.svg' ? [300, 100] : [100, 200];
      return route.fulfill({
        contentType: 'image/svg+xml',
        body: `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}"/>`,
      });
    }
    return route.fulfill({
      contentType: 'image/svg+xml',
      body: '<svg xmlns="http://www.w3.org/2000/svg" width="250" height="350"/>',
    });
  });

  await page.goto('http://artwork.test/');
  await page.locator('#play-random').click();
  await expect(page.locator('.card img').first()).toHaveAttribute('alt', 'Secret First');

  await page.reload();
  await page.locator('#hard-mode').check();
  await page.locator('#play-random').click();
  const images = page.locator('.card img');
  await expect(images).toHaveCount(2);
  for (const [index, ratio] of [3, 0.5].entries()) {
    const image = images.nth(index);
    await expect(image).toHaveAttribute('alt', 'Card artwork');
    await expect.poll(() => image.evaluate((img) => img.naturalWidth)).toBeGreaterThan(0);
    const bounds = await image.boundingBox();
    expect(bounds.width / bounds.height).toBeCloseTo(ratio, 2);
  }

  failArtwork = true;
  await page.reload();
  await page.locator('#hard-mode').check();
  await page.locator('#play-random').click();
  await expect(page.locator('.card-fallback')).toHaveText([
    'Card image unavailable',
    'Card image unavailable',
  ]);
});

test('large screens scale the desktop game without clipping its content', async ({ page }) => {
  const html = fs.readFileSync(path.join(__dirname, '../frontend/index.html'), 'utf8');
  const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
  const cards = [
    { name: 'first', popularity: 80, img: '/card.svg' },
    { name: 'second', popularity: 20, img: '/card.svg' },
  ];

  await page.route('http://large-screen.test/**', (route) => {
    const pathname = new URL(route.request().url()).pathname;
    if (pathname === '/') return route.fulfill({ contentType: 'text/html', body: html });
    if (pathname.startsWith('/game/'))
      return route.fulfill({ path: path.join(__dirname, '../frontend', pathname) });
    if (pathname === '/api/config')
      return route.fulfill({ json: { fastModeAvailable: false, logo: 'standard' } });
    if (pathname === '/api/games')
      return route.fulfill({ json: { id: 'game', date, logo: 'standard', answers: [] } });
    if (pathname === '/api/results/today')
      return route.fulfill({
        json: {
          hardMode: false,
          firstTen: false,
          answers: Array(10).fill(true),
          elapsedSeconds: null,
          cards: Array.from({ length: 10 }, () => cards).flat(),
        },
      });
    if (pathname === '/api/community')
      return route.fulfill({
        json: {
          counts: Array(11).fill(5),
          hardModeCounts: Array(11).fill(5),
          questions: [Array(10).fill(5), Array(10).fill(5)],
        },
      });
    if (pathname.startsWith('/api/games/')) return route.fulfill({ json: { cards } });
    if (pathname.startsWith('/images/'))
      return route.fulfill({
        contentType: 'image/png',
        body: fs.readFileSync(path.join(__dirname, '../frontend', pathname)),
      });
    return route.fulfill({
      contentType: 'image/svg+xml',
      body: '<svg xmlns="http://www.w3.org/2000/svg" width="250" height="350"/>',
    });
  });

  for (const { width, height, scale } of [
    { width: 1920, height: 1080, scale: 1 },
    { width: 2399, height: 1440, scale: 1 },
    { width: 2560, height: 1080, scale: 1 },
    { width: 2400, height: 1250, scale: 4 / 3 },
    { width: 2560, height: 1440, scale: 4 / 3 },
    { width: 3440, height: 1440, scale: 4 / 3 },
    { width: 3600, height: 1899, scale: 4 / 3 },
    { width: 3600, height: 1900, scale: 2 },
    { width: 3840, height: 2160, scale: 2 },
  ]) {
    await page.setViewportSize({ width, height });
    await page.goto('http://large-screen.test/');
    await expect(page.locator('#main-logo')).toHaveJSProperty('complete', true);
    expect((await page.locator('#main-logo').boundingBox()).width).toBeCloseTo(600 * scale, 0);
    expect((await page.locator('#start-daily').boundingBox()).height).toBeGreaterThan(35 * scale);

    await page.locator('#play-random').click();
    await expect(page.locator('#game .card img')).toHaveCount(2);
    expect((await page.locator('#game .card img').first().boundingBox()).width).toBeCloseTo(
      250 * scale,
      0
    );
    const rules = await page.locator('#rules').boundingBox();
    const footer = await page.locator('.footer').boundingBox();
    expect(rules.y + rules.height).toBeLessThan(footer.y);
    expect(footer.y + footer.height).toBeLessThanOrEqual(height + 1);
    expect(
      await page.evaluate(
        () => document.documentElement.scrollWidth <= document.documentElement.clientWidth
      )
    ).toBe(true);
    await page.locator('#game .card').first().click();
    await expect(page.locator('#game .overlay').first()).toHaveText('80%');

    await page.reload();
    await page.locator('#start-daily').click();
    await expect(page.locator('.result-item')).toHaveCount(10);
    const resultWidth = (await page.locator('.result-card img').first().boundingBox()).width;
    expect(Math.abs(resultWidth - 206 * scale)).toBeLessThan(3);
    await page.locator('#community-results .community-header').click();
    await expect
      .poll(() =>
        page.locator('#community-content').evaluate((el) => el.scrollHeight <= el.clientHeight)
      )
      .toBe(true);
    await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
    const bottomRules = await page.locator('#rules').boundingBox();
    const bottomFooter = await page.locator('.footer').boundingBox();
    expect(bottomRules.y + bottomRules.height).toBeLessThan(bottomFooter.y);
  }
});
