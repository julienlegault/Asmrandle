const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');

const url = 'http://localhost:8765/';
const html = fs.readFileSync(path.join(__dirname, '../frontend/index.html'), 'utf8');

test.beforeEach(async ({ page }) => {
    const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
    await page.route('**/*', route => {
        const requestUrl = new URL(route.request().url());
        if (requestUrl.pathname === '/') return route.fulfill({ contentType: 'text/html', body: html });
        if (requestUrl.pathname === '/api/config') return route.fulfill({ json: { fastModeAvailable: true, logo: 'standard' } });
        if (requestUrl.pathname === '/api/games') return route.fulfill({ json: {
            id: route.request().postDataJSON().mode === 'daily' ? date : 'practice-id',
            date, logo: 'standard', startedAt: new Date().toISOString(),
        } });
        if (requestUrl.pathname === '/api/results/today') return route.fulfill({ json: {
            score: 8, hardMode: false, firstTen: false, answers: Array(10).fill(true),
            submissionId: '00000000-0000-4000-8000-000000000001', elapsedSeconds: 100,
        } });
        if (requestUrl.pathname.startsWith('/api/games/') && requestUrl.pathname.includes('/rounds/')) {
            return route.fulfill({ json: { cards: [
                { name: 'first', popularity: 80, img: '/image.png', artImg: '/image.png', flavorText: '' },
                { name: 'second', popularity: 20, img: '/image.png', artImg: '/image.png', flavorText: '' },
            ] } });
        }
        if (requestUrl.pathname === '/api/community') return route.fulfill({ json: {
            counts: Array(11).fill(1), hardModeCounts: Array(11).fill(1), questions: [Array(10).fill(1), Array(10).fill(1)],
        } });
        if (requestUrl.pathname === '/api/results') return route.fulfill({ json: { firstTen: false } });
        return route.abort();
    });
});

test('history loads on demand and shows daily points, gaps, modes and both special markers', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 800 });
    let requests = 0;
    await page.route('**/api/results/history', route => {
        requests++;
        expect(route.request().headers()['x-device-id']).toBeTruthy();
        return route.fulfill({ json: {
            startDate: '2026-02-14', endDate: '2026-03-15',
            results: [
                { date: '2026-02-14', score: 5, hardMode: false, firstTen: false, speedy: false },
                { date: '2026-02-15', score: 10, hardMode: true, firstTen: true, speedy: false },
                { date: '2026-02-17', score: 8, hardMode: false, firstTen: false, speedy: true },
                { date: '2026-02-18', score: 10, hardMode: true, firstTen: true, speedy: true },
                { date: '2026-02-18', score: 6, hardMode: false, firstTen: false, speedy: null },
            ],
        } });
    });
    await page.goto(url);
    await page.click('#start-daily');
    await expect(page.locator('#result')).toBeVisible();
    expect(requests).toBe(0);
    const toggle = page.getByRole('button', { name: 'Your Score History' });
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('.history-marker')).toHaveCount(5);
    await expect(page.locator('.history-line')).toHaveCount(3);
    await expect(page.locator('.history-line[data-from="2026-02-15"][data-to="2026-02-17"]')).toHaveCount(0);
    await expect(page.locator('.history-line[data-from="2026-02-17"][data-to="2026-02-18"]')).toHaveCount(1);
    await expect(page.locator('circle.history-marker').first()).toHaveAttribute('fill', '#5bbcff');
    await expect(page.locator('rect.history-marker').first()).toHaveAttribute('stroke', '#ffae42');
    expect(await page.locator('.history-emoji').evaluateAll(nodes => nodes.map(node => node.firstChild.textContent)))
        .toEqual(['✨', '🏃🏻', '✨🏃🏻']);
    await page.getByText('View scores as a list').click();
    await expect(page.locator('.history-scores li')).toHaveCount(5);
    await expect(page.locator('.history-scores li').last()).toContainText('speed not recorded');
    expect(await page.locator('.history-scroll').evaluate(el => el.scrollWidth > el.clientWidth)).toBe(true);
    expect(await page.locator('.history-scroll').evaluate(el => el.scrollLeft)).toBeGreaterThan(0);
    await toggle.click();
    await expect(page.locator('#history-content')).toBeHidden();
});

test('history reports errors, retries and handles an empty history', async ({ page }) => {
    let requests = 0;
    await page.route('**/api/results/history', route => {
        requests++;
        return requests === 1 ? route.fulfill({ status: 500 }) : route.fulfill({ json: {
            startDate: '2026-02-14', endDate: '2026-03-15', results: [],
        } });
    });
    await page.goto(url);
    await page.click('#start-daily');
    await page.click('#history-toggle');
    await expect(page.locator('#history-status')).toContainText('Could not load');
    await page.click('#history-toggle');
    await page.click('#history-toggle');
    await expect(page.locator('#history-status')).toContainText('No daily scores');
    await expect(page.locator('.history-marker')).toHaveCount(0);
    expect(requests).toBe(2);
});

test('invalid saved device IDs are repaired without breaking an existing daily cookie', async ({ page, context }) => {
    const date = new Date(Date.now() - 6 * 60 * 60 * 1000).toISOString().slice(0, 10);
    await context.addCookies([{
        name: date.replaceAll('-', ''), value: `${Array(10).fill(true).join(',')}|10`, url,
    }]);
    await page.addInitScript(() => localStorage.setItem('deviceId', 'invalid-old-id'));
    let todayDevice;
    let historyDevice;
    await page.route('**/api/results/today', route => {
        todayDevice = route.request().headers()['x-device-id'];
        return route.fulfill({ status: 404 });
    });
    await page.route('**/api/results/history', route => {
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
    await page.addInitScript(value => localStorage.setItem('deviceId', value), device);
    let historyDevice;
    await page.route('**/api/results/history', route => {
        historyDevice = route.request().headers()['x-device-id'];
        return route.fulfill({ json: {
            startDate: '2026-02-14', endDate: '2026-03-15',
            results: [{ date: '2026-03-15', score: 9, hardMode: false, firstTen: false, speedy: null }],
        } });
    });
    await page.goto(url);
    await page.click('#start-daily');
    await page.click('#history-toggle');
    await expect(page.locator('.history-marker')).toHaveCount(1);
    expect(historyDevice).toBe(device);
    expect(await page.evaluate(() => localStorage.getItem('deviceId'))).toBe(device);
});

test('a late response cannot replace a newer history request', async ({ page }) => {
    let release;
    let requested;
    const blocked = new Promise(resolve => { release = resolve; });
    const received = new Promise(resolve => { requested = resolve; });
    let requests = 0;
    await page.route('**/api/results/history', async route => {
        requests++;
        if (requests === 1) {
            requested();
            await blocked;
            return route.fulfill({ json: {
                startDate: '2026-02-14', endDate: '2026-03-15',
                results: [{ date: '2026-03-15', score: 9, hardMode: false, firstTen: false, speedy: false }],
            } });
        }
        return route.fulfill({ json: { startDate: '2026-02-14', endDate: '2026-03-15', results: [] } });
    });
    await page.goto(url);
    await page.click('#start-daily');
    await page.click('#history-toggle');
    await received;
    await page.click('#history-toggle');
    await page.click('#history-toggle');
    await expect(page.locator('#history-status')).toContainText('No daily scores');
    const response = page.waitForResponse('**/api/results/history');
    release();
    await response;
    await expect(page.locator('#history-status')).toContainText('No daily scores');
    await expect(page.locator('.history-marker')).toHaveCount(0);
});

test('practice results can open daily history without including the practice score', async ({ page }) => {
    let requests = 0;
    await page.route('**/api/results/history', route => {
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
    expect(requests).toBe(0);
    await page.click('#history-toggle');
    await expect(page.locator('#history-status')).toContainText('No daily scores');
    expect(requests).toBe(1);
});
