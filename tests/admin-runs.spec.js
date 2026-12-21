const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

test.beforeEach(async ({ page }) => {
  await page.route('http://admin.test/assets/*', (route) =>
    route.fulfill({
      path: path.join(
        __dirname,
        '../backend/public/assets',
        new URL(route.request().url()).pathname.split('/').pop()
      ),
    })
  );
});

function renderDashboard(query = '', page = 'seeded', setup = '') {
  const php = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        Illuminate\\Support\\Facades\\Artisan::call('migrate', ['--force' => true]);
        view()->share('errors', new Illuminate\\Support\\ViewErrorBag());
        ${setup}
        $gameDate = Illuminate\\Support\\Carbon::now('UTC')->subHours(6)->startOfDay();
        $cards = array_fill(0, 20, [
            'name' => 'an-extraordinarily-long-card-name-without-spaces',
            'img' => 'https://example.test/card.jpg', 'popularity' => 50,
        ]);
        Illuminate\\Support\\Facades\\DB::table('cards')->insert([
            'scryfall_id' => 'test-card', 'slug' => 'an-extraordinarily-long-card-name-without-spaces',
            'name' => 'an-extraordinarily-long-card-name-without-spaces', 'image_url' => 'https://example.test/current.jpg',
            'art_url' => 'https://example.test/current-art.jpg', 'inclusion' => 1,
            'potential_decks' => 100, 'legal' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([1, 4, 5, 9, 10, 100] as $i => $inclusion) {
            Illuminate\\Support\\Facades\\DB::table('cards')->insert([
                'scryfall_id' => "sort-$i", 'slug' => "sort-$i", 'name' => "Sort card $i",
                'image_url' => 'https://example.test/current.jpg', 'art_url' => 'https://example.test/art.jpg',
                'inclusion' => $inclusion, 'potential_decks' => 100, 'legal' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $cards[0]['printing'] = ['img' => 'https://example.test/printing.jpg'];
        $cards[2]['img'] = null;
        foreach (range(-6, 5) as $offset) {
            Illuminate\\Support\\Facades\\DB::table('daily_challenges')->insert([
                'date' => $gameDate->copy()->addDays($offset)->toDateString(),
                'cards' => json_encode($cards), 'seeded' => true,
                'perfect_score_emojis' => $offset % 2 ? json_encode(str_repeat('😀', 10)) : null,
                'welcome_text' => $offset % 2 ? 'Welcome <friends>!' : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach (($skipDefaultResults ?? false) ? [] : [-1, -2] as $offset) {
            Illuminate\\Support\\Facades\\DB::table('game_results')->insert([
                'submission_id' => (string) Illuminate\\Support\\Str::uuid(),
                'date' => $gameDate->copy()->addDays($offset)->toDateString(),
                'hard_mode' => false, 'score' => $offset === -1 ? 10 : 9,
                'first_ten' => $offset === -1, 'score_copied' => true,
                'duration_ms' => $offset === -1 ? 42000 : 65000,
                'answers' => json_encode(array_merge([$offset === -1], array_fill(0, 9, true))),
                'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $page = $argv[2] ?? 'seeded';
        $request = Illuminate\\Http\\Request::create('http://admin.test/admin'.($page === 'stats' ? '' : '/seeded-runs').($argv[1] ? '?'.$argv[1] : ''));
        $app->instance('request', $request);
        $response = $app->make(App\\Http\\Controllers\\AdminDashboardController::class)($request, $app->make(App\\Services\\AdminDashboardService::class), $page);
        echo $response->getContent();
    `;
  return execFileSync('php', ['-r', php, query, page], {
    cwd: path.join(__dirname, '../backend'),
    env: {
      ...process.env,
      APP_ENV: 'testing',
      APP_KEY: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
      DB_CONNECTION: 'sqlite',
      DB_DATABASE: ':memory:',
      DB_URL: '',
      CACHE_STORE: 'array',
      SESSION_DRIVER: 'array',
    },
    encoding: 'utf8',
  });
}

test('seeded editor safely receives card data containing HTML', async ({ page }) => {
  const html = renderDashboard(
    '',
    'seeded',
    `Illuminate\\Support\\Facades\\DB::table('cards')->insert([
      'scryfall_id' => 'html-card', 'slug' => 'html-card',
      'name' => '</script><img src=x onerror=alert(1)>',
      'image_url' => 'https://example.test/card.jpg', 'art_url' => 'https://example.test/art.jpg',
      'inclusion' => 1, 'potential_decks' => 100, 'legal' => true,
      'created_at' => now(), 'updated_at' => now(),
    ]);`
  );
  await page.route('http://admin.test/admin/seeded-runs', (route) =>
    route.fulfill({ contentType: 'text/html', body: html })
  );
  await page.goto('http://admin.test/admin/seeded-runs');
  await page.locator('#seeded-card-input').fill('</script>');
  await expect(page.locator('#playable-cards [role="option"]')).toHaveText(
    '</script><img src=x onerror=alert(1)>'
  );
  await expect(page.locator('img[onerror]')).toHaveCount(0);
});

test('deleting a seeded run still requires confirmation', async ({ page }) => {
  const html = renderDashboard();
  await page.route('http://admin.test/admin/seeded-runs', (route) =>
    route.fulfill({ contentType: 'text/html', body: html })
  );
  await page.goto('http://admin.test/admin/seeded-runs');
  let submitted = false;
  await page.route('http://admin.test/admin/seeded-runs/*', (route) => {
    submitted = true;
    return route.fulfill({ status: 200, body: 'Deleted' });
  });
  page.once('dialog', (dialog) => dialog.dismiss());
  await page.locator('.delete-seeded-run button').first().click();
  expect(submitted).toBe(false);
  page.once('dialog', (dialog) => dialog.accept());
  await page.locator('.delete-seeded-run button').first().click();
  await expect.poll(() => submitted).toBe(true);
});

test('desktop admin pages use the screen and stats graphs retain a clickable backdrop', async ({
  page,
}) => {
  const statsHtml = renderDashboard('', 'stats');
  const seededHtml = renderDashboard('', 'seeded');
  await page.route('http://admin.test/admin/stat-history?*', (route) =>
    route.fulfill({
      json: { data: [{ date: '2026-03-18', value: 2 }] },
    })
  );
  await page.route('http://admin.test/admin', (route) =>
    route.fulfill({ contentType: 'text/html', body: statsHtml })
  );
  await page.route('http://admin.test/admin/seeded-runs', (route) =>
    route.fulfill({ contentType: 'text/html', body: seededHtml })
  );
  await page.route('https://example.test/**', (route) => route.abort());

  await page.setViewportSize({ width: 1600, height: 900 });
  await page.goto('http://admin.test/admin');
  const main = page.locator('main');
  expect((await main.boundingBox()).width).toBe(1600);
  const daily = await page.locator('.daily-stats').boundingBox();
  const insights = await page.locator('.insights').boundingBox();
  expect(insights.y).toBeGreaterThanOrEqual(daily.y + daily.height);
  expect(insights.width).toBeCloseTo(daily.width, 0);

  const overlay = page.locator('#stat-graph-modal');
  const graph = page.locator('.stat-graph-container');
  await page.locator('[data-metric="games"]').click();
  await expect(page.locator('#stat-graph-loading')).toBeHidden();
  const backdrop = await overlay.boundingBox();
  const dialog = await page.locator('.stat-graph-modal-content').boundingBox();
  const graphBox = await graph.boundingBox();
  expect(backdrop).toMatchObject({ x: 0, y: 0, width: 1600, height: 900 });
  expect(dialog.width).toBeGreaterThan(1400);
  expect(graphBox.width).toBeGreaterThan(1300);
  expect(graphBox.height).toBeGreaterThan(500);
  await overlay.locator('.stat-graph-modal-close').click();
  await expect(overlay).toBeHidden();

  await page.locator('[data-metric="games"]').click();
  await expect(page.locator('#stat-graph-loading')).toBeHidden();
  await page.mouse.click(2, 2);
  await expect(overlay).toBeHidden();

  await page.goto('http://admin.test/admin/seeded-runs');
  expect((await main.boundingBox()).width).toBe(1600);
  expect((await page.locator('#seeded-editor').boundingBox()).width).toBeCloseTo(
    (await page.locator('.admin-content').boundingBox()).width,
    0
  );

  await page.setViewportSize({ width: 360, height: 800 });
  await page.goto('http://admin.test/admin');
  await expect(main).toHaveCSS('padding-left', '24px');
  await page.locator('[data-metric="games"]').click();
  await expect(page.locator('#stat-graph-loading')).toBeHidden();
  await expect(graph).toHaveCSS('height', '350px');
  await page.mouse.click(2, 2);
  await expect(overlay).toBeHidden();
});

test('admin navigation and seeded controls remain usable on small screens', async ({ page }) => {
  const statsHtml = renderDashboard('', 'stats');
  const seededHtml = renderDashboard();
  await page.route('http://admin.test/admin', (route) =>
    route.fulfill({ contentType: 'text/html', body: statsHtml })
  );
  await page.route('http://admin.test/admin/seeded-runs', (route) =>
    route.fulfill({ contentType: 'text/html', body: seededHtml })
  );
  await page.setViewportSize({ width: 360, height: 800 });
  await page.goto('http://admin.test/admin');
  const nav = page.getByRole('navigation');
  await expect(nav.getByRole('link', { name: 'Stats' })).toBeVisible();
  await expect(nav.getByRole('link', { name: 'Seeded runs' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Menu' })).toHaveCount(0);
  expect((await nav.boundingBox()).y).toBeLessThan(
    (await page.locator('.admin-content').boundingBox()).y
  );
  await nav.getByRole('link', { name: 'Seeded runs' }).click();
  await expect(nav.getByRole('link', { name: 'Seeded runs' })).toHaveClass('active');

  const editor = page.locator('#seeded-editor');
  const fields = editor.locator('.schedule-run-top input, .schedule-run-top select');
  await expect(fields).toHaveCount(4);
  for (const field of await fields.all()) {
    const box = await field.boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(360);
    await expect(field).toHaveCSS('background-color', 'rgb(26, 29, 38)');
  }
  await expect(editor.getByRole('button', { name: 'Fill missing' })).toHaveCSS(
    'background-color',
    'rgb(99, 164, 82)'
  );
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(360);
});

test('clickable stat cards have a visual cue on desktop and mobile', async ({ page }) => {
  const html = renderDashboard('', 'stats');
  await page.route('http://admin.test/admin', (route) =>
    route.fulfill({ contentType: 'text/html', body: html })
  );
  await page.goto('http://admin.test/admin');
  for (const width of [360, 1600]) {
    await page.setViewportSize({ width, height: 800 });
    const styles = await page.locator('.stat').evaluateAll((cards) =>
      cards.map((card) => ({
        clickable: card.hasAttribute('data-metric') || card.hasAttribute('data-detail-dialog'),
        border: getComputedStyle(card).boxShadow,
        cursor: getComputedStyle(card).cursor,
      }))
    );
    expect(styles.some((card) => card.clickable)).toBe(true);
    expect(styles.some((card) => !card.clickable)).toBe(true);
    for (const card of styles) {
      expect(card.border === 'none').toBe(!card.clickable);
      expect(card.cursor === 'pointer').toBe(card.clickable);
    }
  }
});

const insightsSetup = `
    Illuminate\\Support\\Carbon::setTestNow('2026-03-20 12:00:00 UTC');
    foreach ([['2026-03-15 10:15:00', 6], ['2026-03-07 11:15:00', 4]] as [$time, $count]) {
        for ($i = 0; $i < $count; $i++) {
            Illuminate\\Support\\Facades\\DB::table('practice_plays')->insert(['created_at' => $time]);
        }
    }
    foreach ([
        ['2026-03-19', 'fast', false, 10, 20000],
        ['2026-03-18', 'repeat', true, 10, 20000],
        ['2026-03-18', 'repeat', false, 7, 40000],
    ] as [$date, $device, $hard, $score, $duration]) {
        Illuminate\\Support\\Facades\\DB::table('game_results')->insert([
            'submission_id' => (string) Illuminate\\Support\\Str::uuid(), 'device_id' => $device,
            'date' => $date, 'hard_mode' => $hard, 'score' => $score,
            'answers' => json_encode(array_fill(0, 10, true)), 'duration_ms' => $duration,
            'completed_at' => $date.' 12:00:00', 'created_at' => $date.' 12:00:00', 'updated_at' => $date.' 12:00:00',
        ]);
    }
`;

test('independent date ranges update panel data and graph requests', async ({ page }) => {
  await page.route(/^http:\/\/admin\.test\/admin(?:\?.*)?$/, (route) => {
    const query = new URL(route.request().url()).searchParams.toString();
    return route.fulfill({
      contentType: 'text/html',
      body: renderDashboard(query, 'stats', insightsSetup),
    });
  });
  await page.route('http://admin.test/admin/stat-history?*', (route) =>
    route.fulfill({ json: { data: [{ date: '2026-03-19', value: 1 }] } })
  );
  await page.route('https://example.test/**', (route) => route.abort());
  await page.goto('http://admin.test/admin?date=2026-03-18');

  const stats = page.locator('.all-time-stats');
  const insights = page.locator('.insights');
  await expect(page.locator('.range-form button')).toHaveCount(6);
  await stats.getByLabel('Start date').fill('2026-03-18');
  await expect(page).toHaveURL(/stats_from=2026-03-18/);
  await stats.getByLabel('End date').fill('2026-03-19');
  await expect(page).toHaveURL(/stats_to=2026-03-19/);
  await expect(stats.locator('[data-metric="games"] strong')).toHaveText('5');
  await expect(page.locator('#date-selector')).toHaveValue('2026-03-18');

  await insights.getByLabel('Start date').fill('2026-03-19');
  await expect(page).toHaveURL(/insights_from=2026-03-19/);
  await insights.getByLabel('End date').fill('2026-03-19');
  await expect(page).toHaveURL(/insights_to=2026-03-19/);
  await expect(page.locator('.range-form [aria-pressed="true"]')).toHaveCount(0);
  await expect(
    insights.locator('.stat').filter({ hasText: 'Unique devices' }).locator('strong')
  ).toHaveText('1');
  await expect(stats.getByLabel('Start date')).toHaveValue('2026-03-18');
  await expect(page.locator('#date-selector')).toHaveValue('2026-03-18');

  for (const [card, from, to] of [
    [stats.locator('[data-metric="games"]'), '2026-03-18', '2026-03-19'],
    [insights.locator('[data-metric="returningDevices"]'), '2026-03-19', '2026-03-19'],
  ]) {
    const request = page.waitForRequest((req) => req.url().includes('/admin/stat-history?'));
    await card.click();
    const url = new URL((await request).url());
    expect(url.searchParams.get('from')).toBe(from);
    expect(url.searchParams.get('to')).toBe(to);
    await expect(page.locator('#stat-graph-title')).toContainText(`${from} to ${to}`);
    await page.locator('#stat-graph-modal .stat-graph-modal-close').click();
  }

  await stats.getByLabel('Start date').fill('2026-03-20');
  await expect(stats.locator('.range-error')).toBeVisible();
  await expect(page).toHaveURL(/stats_from=2026-03-18/);
  await stats.getByLabel('End date').fill('2026-03-20');
  await expect(page).toHaveURL(/stats_from=2026-03-20/);
  await expect(page).toHaveURL(/stats_to=2026-03-20/);
  await expect(insights.getByLabel('Start date')).toHaveValue('2026-03-19');
  await expect(page.locator('#date-selector')).toHaveValue('2026-03-18');
});

test('range presets select inclusive periods independently', async ({ page }) => {
  await page.route(/^http:\/\/admin\.test\/admin(?:\?.*)?$/, (route) => {
    const query = new URL(route.request().url()).searchParams.toString();
    return route.fulfill({
      contentType: 'text/html',
      body: renderDashboard(query, 'stats', insightsSetup),
    });
  });
  await page.route('http://admin.test/admin/stat-history?*', (route) =>
    route.fulfill({ json: { data: [{ date: '2026-03-20', value: 1 }] } })
  );
  await page.route('https://example.test/**', (route) => route.abort());
  await page.goto('http://admin.test/admin?date=2026-03-18');

  const stats = page.locator('.all-time-stats');
  const insights = page.locator('.insights');
  for (const width of [360, 1600]) {
    await page.setViewportSize({ width, height: 800 });
    for (const panel of [stats, insights]) {
      const form = await panel.locator('.range-form').boundingBox();
      const cards = await panel.locator('.stats-grid').boundingBox();
      expect(cards.y - (form.y + form.height)).toBeGreaterThanOrEqual(12);
    }
  }
  for (const panel of [stats, insights]) {
    await expect(panel.getByLabel('Start date')).toHaveValue('2026-02-19');
    await expect(panel.getByLabel('End date')).toHaveValue('2026-03-20');
    await expect(panel.getByRole('button', { name: '30 days' })).toHaveAttribute(
      'aria-pressed',
      'true'
    );
    await expect(panel.getByRole('button', { name: '60 days' })).toHaveAttribute(
      'aria-pressed',
      'false'
    );
    const buttons = panel.locator('.range-presets button');
    const first = await buttons.nth(0).boundingBox();
    const second = await buttons.nth(1).boundingBox();
    expect(first.x + first.width).toBeCloseTo(second.x, 0);
    const colors = await buttons.evaluateAll((items) =>
      items.map((item) => getComputedStyle(item).backgroundColor)
    );
    expect(colors[0]).not.toBe(colors[1]);
  }

  await stats.getByRole('button', { name: '60 days' }).click();
  await expect(stats.getByLabel('Start date')).toHaveValue('2026-01-20');
  await expect(stats.getByRole('button', { name: '60 days' })).toHaveAttribute(
    'aria-pressed',
    'true'
  );
  await expect(insights.getByRole('button', { name: '30 days' })).toHaveAttribute(
    'aria-pressed',
    'true'
  );
  const graphRequest = page.waitForRequest((req) => req.url().includes('/admin/stat-history?'));
  await stats.locator('[data-metric="games"]').click();
  const graphUrl = new URL((await graphRequest).url());
  expect(graphUrl.searchParams.get('from')).toBe('2026-01-20');
  expect(graphUrl.searchParams.get('to')).toBe('2026-03-20');
  await page.locator('#stat-graph-modal .stat-graph-modal-close').click();

  await insights.getByRole('button', { name: '365 days' }).click();
  await expect(insights.getByLabel('Start date')).toHaveValue('2025-03-21');
  await expect(insights.getByRole('button', { name: '365 days' })).toHaveAttribute(
    'aria-pressed',
    'true'
  );
  await expect(stats.getByRole('button', { name: '60 days' })).toHaveAttribute(
    'aria-pressed',
    'true'
  );
  await expect(page.locator('#date-selector')).toHaveValue('2026-03-18');
  await stats.getByRole('button', { name: '365 days' }).click();
  await expect(stats.getByLabel('Start date')).toHaveValue('2025-03-21');
  await expect(stats.getByRole('button', { name: '365 days' })).toHaveAttribute(
    'aria-pressed',
    'true'
  );
  await stats.getByRole('button', { name: '30 days' }).click();
  await expect(stats.getByRole('button', { name: '30 days' })).toHaveAttribute(
    'aria-pressed',
    'true'
  );
  await expect(insights.getByRole('button', { name: '365 days' })).toHaveAttribute(
    'aria-pressed',
    'true'
  );
});

for (const { zone, width, reset, peak, peakCount } of [
  { zone: 'America/New_York', width: 360, reset: '02:00', peak: '06:00–07:00', peakCount: 10 },
  { zone: 'Asia/Kathmandu', width: 1600, reset: '11:45', peak: '15:45–16:45', peakCount: 6 },
]) {
  test.describe(`insights in ${zone}`, () => {
    test.use({ timezoneId: zone });

    test('cards show local play times and open their corresponding details', async ({ page }) => {
      const html = renderDashboard('', 'stats', insightsSetup);
      await page.route('http://admin.test/admin', (route) =>
        route.fulfill({ contentType: 'text/html', body: html })
      );
      await page.route('https://example.test/**', (route) => route.abort());
      await page.setViewportSize({ width, height: 800 });
      await page.goto('http://admin.test/admin');
      const insights = page.locator('.insights');
      await expect(insights.locator('h3')).toHaveCount(0);
      await expect(insights.locator('> p')).toHaveCount(0);
      await expect(insights.getByRole('button', { name: /Most Common Playtime/ })).toContainText(
        peak
      );
      await expect(insights.getByRole('button', { name: /Most Common Day/ })).toContainText(
        'Sunday'
      );
      await expect(insights.getByRole('button', { name: /Score Gap/ })).toContainText('+1.00');
      await expect(insights.getByRole('button', { name: /Most Accurate Speed/ })).toContainText(
        'Under 33 s'
      );

      const open = async (card, title) => {
        await insights.getByRole('button', { name: new RegExp(card) }).click();
        const dialog = page.getByRole('dialog', { name: title, exact: true });
        await expect(dialog).toBeVisible();
        return dialog;
      };
      const close = async (dialog) => {
        await dialog.getByRole('button', { name: 'Close' }).click();
        await expect(dialog).toBeHidden();
      };
      let dialog = await open('7-day retention', 'Days played per device');
      await expect(dialog.locator('tbody tr')).toHaveCount(5);
      await close(dialog);
      dialog = await open('Most Common Playtime', 'Play times');
      await expect(dialog.locator('.hour-bar')).toHaveCount(24);
      await expect(dialog.locator('.hour-bar').first()).toHaveAttribute('title', new RegExp(reset));
      await expect(
        dialog.locator('.hour-bar').filter({ hasText: peak.slice(0, 5) })
      ).toHaveAttribute('title', `${peak}: ${peakCount} plays`);
      await page.keyboard.press('Escape');
      await expect(dialog).toBeHidden();
      dialog = await open('Most Common Day', 'Average plays by game day');
      await expect(dialog.locator('tr').filter({ hasText: 'Sunday' })).toContainText('1.5');
      await expect(dialog.locator('tbody tr')).toHaveCount(7);
      await close(dialog);
      dialog = await open('Score Gap', 'Regular vs Hard');
      await expect(dialog.locator('tbody tr')).toHaveCount(2);
      await close(dialog);
      dialog = await open('Most Accurate Speed', 'Speed vs accuracy');
      await expect(dialog.locator('tbody tr td:first-child')).toHaveText([
        'Under 33 s',
        '33–40 s',
        '41–49 s',
        '50–55 s',
        '56–59 s',
        '60–70 s',
        '71 s–<2 min',
        '2–<3 min',
        '3–<5 min',
        '5 min+',
      ]);
      await close(dialog);
      dialog = await open('Flagged submissions', 'Flagged submissions');
      await expect(dialog.locator('tbody tr')).toHaveCount(3);
      await close(dialog);
      dialog = await open('Perfect under 33 s', 'Perfect under 33 s');
      await expect(dialog.locator('tbody tr')).toHaveCount(2);
      for (const row of await dialog.locator('tbody tr').all())
        await expect(row).toContainText('Perfect under 33 s');
      await close(dialog);
      dialog = await open('Repeat submissions on a day', 'Repeat submissions on a day');
      await expect(dialog.locator('tbody tr')).toHaveCount(2);
      for (const row of await dialog.locator('tbody tr').all())
        await expect(row).toContainText('Repeat submission that day');
      await page.mouse.click(1, 1);
      await expect(dialog).toBeHidden();
    });
  });
}

test('insight cards handle an empty data window', async ({ page }) => {
  const html = renderDashboard('', 'stats', '$skipDefaultResults = true;');
  await page.route('http://admin.test/admin', (route) =>
    route.fulfill({ contentType: 'text/html', body: html })
  );
  await page.goto('http://admin.test/admin');
  const insights = page.locator('.insights');
  for (const card of [
    'Most Common Playtime',
    'Most Common Day',
    'Score Gap',
    'Most Accurate Speed',
  ]) {
    await expect(insights.getByRole('button', { name: new RegExp(card) })).toContainText('—');
  }
  await insights.getByRole('button', { name: /Flagged submissions/ }).click();
  await expect(page.getByRole('dialog', { name: 'Flagged submissions' })).toContainText(
    'No submissions in this category.'
  );
});

test('card suggestions support keyboard and pointer selection without covering controls', async ({
  page,
}) => {
  const html = renderDashboard('', 'seeded');
  await page.route('http://admin.test/admin/seeded-runs', (route) =>
    route.fulfill({ contentType: 'text/html', body: html })
  );
  await page.goto('http://admin.test/admin/seeded-runs');
  const editor = page.locator('#seeded-editor');
  const input = editor.getByRole('combobox', { name: 'Add a card' });
  const list = editor.getByRole('listbox', { name: 'Card suggestions' });
  const options = list.getByRole('option');
  await expect(editor.getByRole('button', { name: 'Add card', exact: true })).toHaveCount(0);
  await input.fill('sort card');
  await expect(input).toHaveAttribute('aria-expanded', 'true');
  await expect(options).toHaveCount(6);
  expect((await list.boundingBox()).y).toBeGreaterThanOrEqual(
    (await input.boundingBox()).y + (await input.boundingBox()).height
  );
  expect(
    (await editor.getByRole('button', { name: 'Fill missing' }).boundingBox()).y
  ).toBeGreaterThanOrEqual((await list.boundingBox()).y + (await list.boundingBox()).height);
  await expect(list).toHaveCSS('background-color', 'rgb(26, 29, 38)');

  await input.press('ArrowDown');
  await expect(input).toHaveAttribute('aria-activedescendant', 'card-suggestion-0');
  await expect(options.nth(0)).toHaveAttribute('aria-selected', 'true');
  await input.press('ArrowDown');
  await expect(input).toHaveAttribute('aria-activedescendant', 'card-suggestion-1');
  await expect(options.nth(0)).toHaveAttribute('aria-selected', 'false');
  await input.press('Enter');
  await expect(editor.locator('.seeded-slot').first().locator('input').first()).toHaveValue(
    'sort-1'
  );
  await expect(input).toHaveValue('');
  await expect(input).toHaveAttribute('aria-expanded', 'false');
  await expect(input).not.toHaveAttribute('aria-activedescendant');

  await input.fill('sort card');
  await options.filter({ hasText: 'Sort card 3' }).click();
  await expect(editor.locator('.seeded-slot').nth(1).locator('input').first()).toHaveValue(
    'sort-3'
  );
  await expect(input).toHaveValue('');
  await expect(input).toBeFocused();
  await expect(list).toBeHidden();

  await input.fill('sort card 3');
  await options.filter({ hasText: 'Sort card 3' }).click();
  await expect(editor.locator('#seeded-message')).toHaveText('That card is already selected.');
  await expect(input).toHaveValue('Sort card 3');

  await input.fill('sort');
  await input.press('ArrowUp');
  await expect(input).toHaveAttribute('aria-activedescendant', 'card-suggestion-5');
  await input.press('Escape');
  await expect(input).toHaveAttribute('aria-expanded', 'false');
  await expect(input).not.toHaveAttribute('aria-activedescendant');
  await input.press('ArrowDown');
  await expect(list).toBeVisible();
  await input.press('Tab');
  await expect(list).toBeHidden();

  await input.fill('sort');
  await editor.getByRole('button', { name: 'Fill missing' }).click();
  await expect(editor.locator('#seeded-message')).toHaveText(
    'Not enough distinct playable cards are available to fill the missing slots.'
  );
  await expect(list).toBeHidden();
  await input.fill('no matching cards');
  await expect(input).toHaveAttribute('aria-expanded', 'false');
  await expect(list).toBeHidden();
  await input.press('Enter');
  await expect(editor.locator('#seeded-message')).toHaveText(
    'Choose a playable card from the suggestions.'
  );
  await page.evaluate(() => {
    for (let i = 0; i < 51; i++) playableCards.push({ name: `Suggestion ${i}` });
  });
  await input.fill('suggestion');
  await expect(options).toHaveCount(50);
  await input.fill('');
  await expect(list).toBeHidden();

  await page.evaluate(() => {
    for (let i = 0; i < 18; i++) {
      const card = {
        slug: `extra-${i}`,
        name: `Extra ${i}`,
        image: 'https://example.test/card.jpg',
        popularity: 1,
      };
      playableCards.push(card);
      playableBySlug.set(card.slug, card);
    }
  });
  await editor.getByRole('button', { name: 'Bulk Input' }).click();
  await page
    .getByLabel('Card names, one per line')
    .fill(Array.from({ length: 18 }, (_, i) => `Extra ${i}`).join('\n'));
  await page
    .getByRole('dialog', { name: 'Bulk Input' })
    .getByRole('button', { name: 'Save' })
    .click();
  await input.fill('Sort card 4');
  await input.press('ArrowDown');
  await input.press('Enter');
  await expect(editor.locator('#seeded-message')).toHaveText(
    'All 20 slots are filled. Remove a card first.'
  );
  await expect(input).toHaveValue('Sort card 4');
  expect(
    await editor
      .locator('.seeded-slot input[name^="cards"]')
      .evaluateAll((inputs) => inputs.map((input) => input.value))
  ).toEqual(['sort-1', 'sort-3', ...Array.from({ length: 18 }, (_, i) => `extra-${i}`)]);
});

test.describe('touch card suggestions', () => {
  test.use({ hasTouch: true });

  test('selects a suggestion by touch', async ({ page }) => {
    const html = renderDashboard();
    await page.route('http://admin.test/admin/seeded-runs', (route) =>
      route.fulfill({ contentType: 'text/html', body: html })
    );
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto('http://admin.test/admin/seeded-runs');
    const input = page.getByRole('combobox', { name: 'Add a card' });
    await input.fill('sort card');
    const list = page.getByRole('listbox', { name: 'Card suggestions' });
    expect((await list.boundingBox()).y).toBeGreaterThanOrEqual(
      (await input.boundingBox()).y + (await input.boundingBox()).height
    );
    expect((await list.boundingBox()).width).toBeLessThanOrEqual(320);
    await page.getByRole('option', { name: 'Sort card 2' }).tap();
    await expect(page.locator('.seeded-slot').first().locator('input').first()).toHaveValue(
      'sort-2'
    );
    await expect(input).toHaveValue('');
    await expect(input).toHaveAttribute('aria-expanded', 'false');
  });
});

test('bulk input adds valid cards and retains only errors for correction', async ({ page }) => {
  const html = renderDashboard();
  await page.route('http://admin.test/admin/seeded-runs', (route) =>
    route.fulfill({ contentType: 'text/html', body: html })
  );
  await page.goto('http://admin.test/admin/seeded-runs');
  const editor = page.locator('#seeded-editor');
  const slots = editor.locator('.seeded-slot');
  const values = () =>
    slots
      .locator('input[name^="cards"]')
      .evaluateAll((inputs) => inputs.map((input) => input.value));
  const dialog = page.getByRole('dialog', { name: 'Bulk Input' });
  const input = dialog.getByLabel('Card names, one per line');
  const errors = dialog.locator('#seeded-bulk-errors');
  await expect(editor.locator('.seeded-picker')).toContainText('Bulk Input');
  await expect(editor.locator('.seeded-picker')).not.toContainText('Fill missing');
  await expect(editor.locator('.actions').first()).toContainText('Fill missing');
  await expect(editor.locator('.actions').first()).toContainText('Shuffle');

  await editor.getByLabel('Add a card').fill('Sort card 0');
  await editor.getByLabel('Add a card').press('Enter');
  await editor.getByRole('button', { name: 'Bulk Input' }).click();
  await expect(input).toBeFocused();
  await input.fill(' sort CARD 1 \nMissing card\n\nSort card 2\nSort card 0\nSort card 1');
  await dialog.getByRole('button', { name: 'Save' }).click();
  await expect(dialog).toBeVisible();
  await expect(input).toHaveValue('Missing card\nSort card 0\nSort card 1');
  await expect(errors.locator('li')).toHaveText([
    'Sort card 0: already selected.',
    'Sort card 1: already selected.',
  ]);
  expect((await values()).slice(0, 3)).toEqual(['sort-0', 'sort-1', 'sort-2']);

  await input.fill('Missing card');
  await dialog.getByRole('button', { name: 'Save' }).click();
  await expect(dialog).toBeVisible();
  await expect(input).toHaveValue('Missing card');
  await expect(errors.locator('li')).toHaveCount(0);

  await input.fill('Sort card 3\nSort card 4');
  await dialog.getByRole('button', { name: 'Save' }).click();
  await expect(dialog).toBeHidden();
  expect((await values()).slice(0, 5)).toEqual(['sort-0', 'sort-1', 'sort-2', 'sort-3', 'sort-4']);

  await page.evaluate(() => {
    for (let i = 0; i < 16; i++) {
      const card = {
        slug: `extra-${i}`,
        name: `Extra ${i}`,
        image: 'https://example.test/card.jpg',
        popularity: 1,
      };
      playableCards.push(card);
      playableBySlug.set(card.slug, card);
    }
  });
  await editor.getByRole('button', { name: 'Bulk Input' }).click();
  await expect(input).toHaveValue('');
  await input.fill(
    [...Array.from({ length: 16 }, (_, i) => `Extra ${i}`), 'Missing card'].join('\n')
  );
  await dialog.getByRole('button', { name: 'Save' }).click();
  await expect(dialog).toBeVisible();
  await expect(input).toHaveValue('Extra 15\nMissing card');
  await expect(errors.locator('li')).toHaveText(['Extra 15: no empty slots remain.']);
  expect((await values()).filter(Boolean)).toHaveLength(20);
  await dialog.getByRole('button', { name: 'Cancel' }).click();
  await editor.getByRole('button', { name: 'Bulk Input' }).click();
  await expect(input).toHaveValue('Extra 15\nMissing card');
  await dialog.getByRole('button', { name: 'Cancel' }).click();
});

test('bulk input resolves specific printings and retains failed lines', async ({ page }) => {
  const html = renderDashboard();
  await page.route('http://admin.test/admin/seeded-runs', (route) =>
    route.fulfill({ contentType: 'text/html', body: html })
  );
  await page.route('http://admin.test/admin/cards/*/printings/*/*', (route) => {
    if (route.request().url().includes('/sort-1/')) {
      return route.fulfill({
        json: {
          printing: {
            scryfall_id: '11111111-2222-4333-8444-555555555555',
            img: 'https://cards.scryfall.io/normal/test.jpg',
            artImg: 'https://cards.scryfall.io/art_crop/test.jpg',
          },
        },
      });
    }
    return route.fulfill({ status: route.request().url().includes('/sort-2/') ? 404 : 503 });
  });
  await page.goto('http://admin.test/admin/seeded-runs');
  await page.getByRole('button', { name: 'Bulk Input' }).click();
  const dialog = page.getByRole('dialog', { name: 'Bulk Input' });
  const input = dialog.getByLabel('Card names, one per line');
  await input.fill(
    'Sort card 0\nsort card 1 (2X2) 13a\nSort card 2 (ABC) 2\nSort card 3 (ABC) 3\nSort card 1 (2X2) 13a\nMissing (ABC) 1'
  );
  await dialog.getByRole('button', { name: 'Save' }).click();
  await expect(input).toHaveValue(
    'Sort card 2 (ABC) 2\nSort card 3 (ABC) 3\nSort card 1 (2X2) 13a\nMissing (ABC) 1'
  );
  await expect(dialog.locator('#seeded-bulk-errors li')).toHaveText([
    'Sort card 2 (ABC) 2: printing not found for this card.',
    'Sort card 3 (ABC) 3: could not load printing; please try again.',
    'Sort card 1 (2X2) 13a: already selected.',
  ]);
  const slots = page.locator('.seeded-slot');
  await expect(slots.nth(0).locator('[name$="[scryfall_id]"]')).toHaveValue('');
  await expect(slots.nth(1).locator('[name$="[scryfall_id]"]')).toHaveValue(
    '11111111-2222-4333-8444-555555555555'
  );
  await expect(slots.nth(1).locator('[name$="[artImg]"]')).toHaveValue(
    'https://cards.scryfall.io/art_crop/test.jpg'
  );
  await expect(slots.nth(1).locator('img')).toHaveAttribute(
    'src',
    'https://cards.scryfall.io/normal/test.jpg'
  );
});

test('organizes selected cards and keeps their printings', async ({ page }) => {
  const html = renderDashboard();
  await page.route('http://admin.test/admin/seeded-runs', (route) =>
    route.fulfill({ contentType: 'text/html', body: html })
  );
  await page.route('http://admin.test/admin/cards/sort-1/printings', (route) =>
    route.fulfill({
      json: {
        printings: [
          {
            scryfall_id: '11111111-2222-4333-8444-555555555555',
            img: 'https://cards.scryfall.io/normal/test.jpg',
            artImg: 'https://cards.scryfall.io/art_crop/test.jpg',
            set_name: 'Test set',
            collector_number: '1',
          },
        ],
      },
    })
  );
  await page.goto('http://admin.test/admin/seeded-runs');
  const editor = page.locator('#seeded-editor');
  const slots = editor.locator('.seeded-slot');
  const values = () =>
    slots
      .locator('input[name^="cards"]')
      .evaluateAll((inputs) => inputs.map((input) => input.value));
  const message = editor.locator('#seeded-message');
  await editor.getByRole('button', { name: 'Easy', exact: true }).click();
  await expect(message).toHaveText('Select at least two cards to organize.');
  await editor.getByRole('button', { name: 'Shuffle', exact: true }).click();
  await expect(message).toHaveText('Select at least one card to shuffle.');
  await page.evaluate(() => {
    Math.random = () => 0;
  });

  for (const i of [3, 0, 5, 1, 4, 2]) {
    await editor.getByLabel('Add a card').fill(`Sort card ${i}`);
    await editor.getByLabel('Add a card').press('Enter');
    if (i === 3) {
      await editor.getByRole('button', { name: 'Shuffle', exact: true }).click();
      expect(await values()).toEqual([...Array(19).fill(''), 'sort-3']);
    }
  }
  await editor.getByRole('button', { name: 'Choose printing for Sort card 1' }).click();
  await page.getByRole('button', { name: 'Test set #1' }).click();
  const assertPrinting = async (index) => {
    await expect(slots.nth(index).locator('[name$="[scryfall_id]"]')).toHaveValue(
      '11111111-2222-4333-8444-555555555555'
    );
    await expect(slots.nth(index).locator('img')).toHaveAttribute(
      'src',
      'https://cards.scryfall.io/normal/test.jpg'
    );
  };

  await editor.getByRole('button', { name: 'Easy', exact: true }).click();
  expect((await values()).slice(0, 6)).toEqual([
    'sort-1',
    'sort-4',
    'sort-2',
    'sort-3',
    'sort-0',
    'sort-5',
  ]);
  await assertPrinting(0);
  await editor.getByRole('button', { name: 'Hard', exact: true }).click();
  expect((await values()).slice(0, 6)).toEqual([
    'sort-2',
    'sort-3',
    'sort-4',
    'sort-5',
    'sort-0',
    'sort-1',
  ]);
  await assertPrinting(5);

  await editor.getByRole('button', { name: 'Remove Sort card 5' }).click();
  await editor.getByRole('button', { name: 'Hard', exact: true }).click();
  expect((await values()).slice(0, 5)).toEqual(['sort-3', 'sort-4', 'sort-1', 'sort-2', 'sort-0']);
  await assertPrinting(2);
  await editor.getByLabel('Add a card').fill('Sort card 5');
  await editor.getByLabel('Add a card').press('Enter');
  await editor.getByRole('button', { name: 'Remove Sort card 2' }).click();
  await editor.getByRole('button', { name: 'Easy', exact: true }).click();
  expect(await values()).toEqual([
    'sort-1',
    'sort-4',
    'sort-0',
    'sort-5',
    'sort-3',
    ...Array(15).fill(''),
  ]);
  await assertPrinting(0);
  await editor.getByRole('button', { name: 'Shuffle', exact: true }).click();
  expect(await values()).toEqual([
    'sort-4',
    'sort-0',
    'sort-5',
    'sort-3',
    ...Array(15).fill(''),
    'sort-1',
  ]);
  await assertPrinting(19);

  await page.evaluate(() => {
    playableBySlug.delete('sort-1');
  });
  const before = await values();
  await editor.getByRole('button', { name: 'Hard', exact: true }).click();
  await expect(message).toHaveText('Cannot organize cards without inclusion percentages.');
  expect(await values()).toEqual(before);
  await assertPrinting(19);
  await page.evaluate(() => {
    savedCards.set('sort-1', { popularity: 4 });
  });
  await editor.getByRole('button', { name: 'Hard', exact: true }).click();
  expect((await values()).slice(0, 5)).toEqual(['sort-3', 'sort-4', 'sort-0', 'sort-1', 'sort-5']);
  await assertPrinting(3);
});

for (const width of [360, 1600]) {
  test(`daily result cards open current details at ${width}px`, async ({ page }) => {
    const todayPage = renderDashboard('', 'stats');
    const today = todayPage.match(/id="date-selector" value="([^"]+)"/)[1];
    const date = new Date(`${today}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() - 2);
    const previousDate = date.toISOString().slice(0, 10);
    const previousPage = renderDashboard(`date=${previousDate}`, 'stats');
    await page.route('http://admin.test/admin**', (route) =>
      route.fulfill({
        contentType: 'text/html',
        body: new URL(route.request().url()).searchParams.has('date') ? previousPage : todayPage,
      })
    );
    await page.route('https://example.test/**', (route) => route.abort());
    await page.setViewportSize({ width, height: 800 });
    await page.goto('http://admin.test/admin');
    const daily = page.locator('.daily-stats');
    const games = daily.getByRole('button', { name: /Daily games/ });
    const hardest = daily.getByRole('button', { name: /Hardest Question/ });
    const scoresDialog = page.getByRole('dialog', { name: `Daily games — ${today}` });
    await expect(daily.locator('#daily-scores-dialog .chart')).toBeHidden();
    await expect(daily.locator('#daily-abandoned-dialog .chart')).toBeHidden();
    await expect(daily.locator('.pairs')).toBeHidden();
    await expect(hardest.locator('strong')).toHaveText('—');
    await games.focus();
    await page.keyboard.press('Enter');
    await expect(scoresDialog).toBeVisible();
    await expect(scoresDialog.locator('.chart > .bar-group')).toHaveCount(11);
    await expect(scoresDialog.locator('.chart')).toHaveAttribute(
      'aria-label',
      /10: 0 regular, 0 hard/
    );
    expect((await scoresDialog.boundingBox()).width).toBeLessThan(width);
    await page.keyboard.press('Escape');
    await expect(scoresDialog).toBeHidden();
    await expect(games).toBeFocused();
    await hardest.click();
    const emptyRun = page.getByRole('dialog', { name: `Daily Run — ${today}` });
    await expect(emptyRun.locator('.pair').first().locator('.combined')).toHaveText('N/A');
    const pair = emptyRun.locator('.pair').first();
    const cards = pair.locator('.card');
    await expect(cards).toHaveCount(2);
    const pairBox = await pair.boundingBox();
    for (const card of await cards.all()) {
      const box = await card.boundingBox();
      expect(box.width).toBeGreaterThan(85);
      expect(box.x + box.width).toBeLessThanOrEqual(pairBox.x + pairBox.width);
    }
    await emptyRun.getByRole('button', { name: 'Close' }).click();

    await page.locator('#date-selector').fill(previousDate);
    await expect(hardest.locator('strong')).toHaveText('1: 0.0%');
    await games.click();
    const historicalScores = page.getByRole('dialog', { name: `Daily games — ${previousDate}` });
    await expect(historicalScores.locator('.chart')).toHaveAttribute(
      'aria-label',
      /9: 1 regular, 0 hard/
    );
    await page.mouse.click(1, 1);
    await expect(historicalScores).toBeHidden();
    await hardest.click();
    const run = page.getByRole('dialog', { name: `Daily Run — ${previousDate}` });
    await expect(run).toBeVisible();
    await expect(run.locator('.pair')).toHaveCount(10);
    await expect(run.locator('.pair').first().locator('.combined')).toHaveText('0.0%');
    await run.getByRole('button', { name: 'Close' }).click();
    await expect(run).toBeHidden();
    await expect(hardest).toBeFocused();
  });
}

test('changing dates updates daily results without losing editor state and supports history', async ({
  page,
}) => {
  const todayPage = renderDashboard('', 'stats');
  const today = todayPage.match(/id="date-selector" value="([^"]+)"/)[1];
  const earlier = (offset) => {
    const date = new Date(`${today}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() - offset);
    return date.toISOString().slice(0, 10);
  };
  const yesterday = earlier(1);
  const older = earlier(2);
  const pages = {
    [yesterday]: renderDashboard(`date=${yesterday}`, 'stats'),
    [older]: renderDashboard(`date=${older}`, 'stats'),
  };
  let fail = false;
  let hold = false;
  let release;
  const pending = new Promise((resolve) => {
    release = resolve;
  });
  await page.route('http://admin.test/admin**', async (route) => {
    if (hold) {
      hold = false;
      await pending;
    }
    if (fail) {
      fail = false;
      return route.fulfill({ status: 500, body: 'Server error' });
    }
    const date = new URL(route.request().url()).searchParams.get('date');
    return route.fulfill({ contentType: 'text/html', body: pages[date] || todayPage });
  });
  await page.goto('http://admin.test/admin');
  await page.setViewportSize({ width: 1200, height: 800 });
  const daily = page.locator('.daily-stats');
  const cards = daily.locator('.daily-summary .stat');
  const labels = [
    'Daily games',
    'Practice games',
    'First 10 copied',
    'Scores Shared',
    'Speedy Runs',
    'Fastest Run',
    'Average Run Duration',
    'Hardest Question',
    'Abandoned runs',
  ];
  await expect(cards.locator('.stat-label')).toHaveText(labels);
  await expect(cards.locator('strong')).toHaveText(['0', '0', '—', '0', '0', '—', '—', '—', '0']);
  await expect(daily.locator('#daily-scores-dialog .chart')).toBeHidden();
  await expect(daily.locator('#daily-abandoned-dialog .chart')).toBeHidden();
  await expect(page.locator('.all-time-stats .stat-label')).toHaveText([
    'Completed games',
    'Scores Shared',
    'Speedy Runs',
    'Fastest Run',
    'Average Run Duration',
    'Days with no perfect 10s',
    'Daily plays per day',
    'Average score',
    'Abandoned runs',
  ]);
  await expect(
    page.locator('.all-time-stats .stat').filter({ hasText: 'Fastest Run' }).locator('strong')
  ).toHaveText('42.0 s');
  await expect(
    page
      .locator('.all-time-stats .stat')
      .filter({ hasText: 'Average Run Duration' })
      .locator('strong')
  ).toHaveText('53.5 s');
  await expect(daily.locator('#daily-scores-dialog .chart > .bar-group')).toHaveCount(11);
  await expect(
    daily.locator('#daily-scores-dialog .chart > .bar-group > .bars > .bar.regular')
  ).toHaveCount(11);
  await expect(
    daily.locator('#daily-scores-dialog .chart > .bar-group > .bars > .bar.hard')
  ).toHaveCount(11);
  await expect(daily.locator('.daily-content .pairs .pair')).toHaveCount(10);
  await page.evaluate(() => {
    window.dashboardMarker = true;
  });
  await page.locator('#date-selector').fill(yesterday);
  await expect(cards.locator('.stat-label')).toHaveText(labels);
  await expect(cards.locator('strong')).toHaveText([
    '1',
    '0',
    '✓',
    '1',
    '1',
    '42.0 s',
    '42.0 s',
    '1: 100.0%',
    '0',
  ]);
  await expect(
    page
      .locator('.all-time-stats .stat')
      .filter({ hasText: 'Average Run Duration' })
      .locator('strong')
  ).toHaveText('53.5 s');
  await expect(page.locator('#current-date')).toHaveText(yesterday);
  await expect(daily.locator('#daily-scores-dialog .chart > .bar-group')).toHaveCount(11);
  await expect(daily.locator('.daily-content .pairs .pair')).toHaveCount(10);
  expect(await page.evaluate(() => window.dashboardMarker)).toBe(true);

  await page.locator('#date-selector').fill(older);
  await expect(cards.locator('.stat-label')).toHaveText(labels);
  await expect(cards.locator('strong')).toHaveText([
    '1',
    '0',
    '—',
    '1',
    '0',
    '65.0 s',
    '65.0 s',
    '1: 0.0%',
    '0',
  ]);
  await page.goBack();
  await expect(page.locator('#date-selector')).toHaveValue(yesterday);
  await expect(cards.locator('strong')).toHaveText([
    '1',
    '0',
    '✓',
    '1',
    '1',
    '42.0 s',
    '42.0 s',
    '1: 100.0%',
    '0',
  ]);
  await page.goForward();
  await expect(page.locator('#date-selector')).toHaveValue(older);
  await expect(cards.locator('strong')).toHaveText([
    '1',
    '0',
    '—',
    '1',
    '0',
    '65.0 s',
    '65.0 s',
    '1: 0.0%',
    '0',
  ]);

  fail = true;
  await page.locator('#date-selector').fill(today);
  await expect(page.locator('#daily-load-error')).toHaveText(
    'Could not load daily results. Please try again.'
  );
  await expect(page.locator('#date-selector')).toHaveValue(older);

  await page.goBack();
  await expect(page.locator('#date-selector')).toHaveValue(yesterday);
  hold = true;
  const request = page.waitForRequest(
    (request) => new URL(request.url()).searchParams.get('date') === older
  );
  await page.locator('#date-selector').fill(older);
  await request;
  try {
    await page.goBack();
    await expect(page.locator('#date-selector')).toHaveValue(today);
    await expect(cards.locator('strong')).toHaveText(['0', '0', '—', '0', '0', '—', '—', '—', '0']);
  } finally {
    release();
  }
  await expect(page.locator('#current-date')).toHaveText(today);
});

test('seeded runs fit on mobile, including expanded matchups', async ({ page }) => {
  const html = renderDashboard();
  await page.route('http://admin.test/admin/seeded-runs', (route) =>
    route.fulfill({ contentType: 'text/html', body: html })
  );
  await page.setViewportSize({ width: 320, height: 800 });
  await page.goto('http://admin.test/admin/seeded-runs');
  const rows = page.locator('.manage-runs-row');
  await expect(rows).toHaveCount(10);
  await expect(page.locator('.runs-sort-mobile')).toBeVisible();
  await expect(page.getByRole('navigation', { name: 'Seeded runs pages' })).toContainText(
    'Page 1 of 2'
  );
  const next = page.getByRole('link', { name: 'Next page' });
  await expect(next).toHaveText('→');
  await expect(next).toHaveCSS('text-decoration-line', 'none');
  await expect(rows.first()).toHaveCSS('border-bottom-width', '2px');
  const locked = page.locator('.manage-runs-row.is-locked').first();
  const scheduled = page.locator('.manage-runs-row:not(.is-locked)').first();
  expect(await locked.evaluate((row) => getComputedStyle(row).backgroundColor)).not.toBe(
    await scheduled.evaluate((row) => getComputedStyle(row).backgroundColor)
  );
  for (const row of [locked, scheduled]) {
    expect(
      await row.locator('td').evaluateAll((cells) =>
        cells.map((cell) => ({
          display: getComputedStyle(cell).display,
          label: getComputedStyle(cell, '::before').content,
        }))
      )
    ).toEqual(Array(6).fill({ display: 'block', label: 'none' }));
    await expect(row.locator('.run-emojis')).toBeHidden();
    await expect(row.locator('.run-logo')).toBeVisible();
    await expect(row.locator('a[title="Copy"]')).toBeVisible();
  }
  await expect(scheduled.locator('a[title="Edit"]')).toBeVisible();

  await locked.getByRole('button', { name: 'View all matchups' }).click();
  await expect(locked.getByRole('button', { name: 'View all matchups' })).toHaveAttribute(
    'aria-expanded',
    'true'
  );
  await expect(locked.locator('.run-matchups-list')).toBeVisible();
  await expect(locked.locator('.run-emojis')).toHaveText('😀'.repeat(10));
  await expect(locked.locator('.run-emojis')).toBeVisible();
  const previews = locked.locator('.run-matchups-list .preview');
  await expect(previews.nth(0)).toHaveAttribute('src', 'https://example.test/printing.jpg');
  await expect(previews.nth(1)).toHaveAttribute('src', 'https://example.test/card.jpg');
  await expect(previews.nth(2)).toHaveAttribute('src', 'https://example.test/current.jpg');
  await locked.locator('.run-name').first().hover();
  await expect(previews.first()).toBeVisible();
  await expect(scheduled.locator('.run-welcome')).toHaveText('Welcome <friends>!');
  await expect(rows.nth(1).locator('.run-welcome')).toHaveText('—');
  await rows.nth(1).getByRole('button', { name: 'View all matchups' }).click();
  await expect(rows.nth(1).locator('.run-emojis')).toHaveText('—');
  await page.addStyleTag({ content: '#date-selector { min-width: 180px; }' });

  await page.setViewportSize({ width: 1200, height: 800 });
  await expect(page.locator('.manage-runs-table thead')).toBeVisible();
  await expect(page.locator('.manage-runs-table th')).toHaveText([
    /Date/,
    'Matchups',
    'Welcome text',
    'Site logo',
    'Status',
    'Actions',
  ]);
});

test('pagination updates only seeded runs and supports browser history', async ({ page }) => {
  const firstPage = renderDashboard();
  const secondPage = renderDashboard('runs_page=2');
  const ascendingPage = renderDashboard('runs_order=asc&runs_page=1');
  let failNext = false;
  let holdNext = false;
  let releaseNext;
  const pending = new Promise((resolve) => {
    releaseNext = resolve;
  });
  await page.route('http://admin.test/admin/seeded-runs**', async (route) => {
    const url = new URL(route.request().url());
    if (holdNext) {
      holdNext = false;
      await pending;
    }
    if (failNext) {
      failNext = false;
      await route.fulfill({ status: 500, body: 'Server error' });
    } else {
      await route.fulfill({
        contentType: 'text/html',
        body:
          url.searchParams.get('runs_order') === 'asc'
            ? ascendingPage
            : url.searchParams.get('runs_page') === '2'
              ? secondPage
              : firstPage,
      });
    }
  });
  await page.goto('http://admin.test/admin/seeded-runs');
  await page.locator('#seeded-card-input').fill('unfinished selection');
  await page.evaluate(() => {
    window.dashboardMarker = true;
  });
  const firstDate = await page.locator('.manage-runs-row').first().getAttribute('data-date');

  holdNext = true;
  await page.getByRole('link', { name: 'Next page' }).click();
  try {
    await expect(
      page.getByRole('status').filter({ hasText: 'Loading seeded runs…' })
    ).toBeVisible();
    await expect(
      page.getByRole('status').filter({ hasText: 'Loading seeded runs…' })
    ).toBeInViewport();
    await expect(page.locator('.runs-content')).toHaveAttribute('aria-busy', 'true');
    await expect(page.getByRole('navigation', { name: 'Seeded runs pages' })).toContainText(
      'Page 1 of 2'
    );
  } finally {
    releaseNext();
  }
  await expect(page.getByRole('navigation', { name: 'Seeded runs pages' })).toContainText(
    'Page 2 of 2'
  );
  await expect(page.locator('#runs-loading')).toBeHidden();
  await expect(page.locator('.runs-content')).not.toHaveAttribute('aria-busy');
  await expect(page.locator('.manage-runs-row')).toHaveCount(2);
  await expect(page.locator('#seeded-card-input')).toHaveValue('unfinished selection');
  expect(await page.evaluate(() => window.dashboardMarker)).toBe(true);
  expect(await page.locator('.manage-runs-row').first().getAttribute('data-date')).not.toBe(
    firstDate
  );
  const toggle = page
    .locator('.manage-runs-row')
    .first()
    .getByRole('button', { name: 'View all matchups' });
  await toggle.click();
  await expect(toggle).toHaveAttribute('aria-expanded', 'true');

  await page.goBack();
  await expect(page.getByRole('navigation', { name: 'Seeded runs pages' })).toContainText(
    'Page 1 of 2'
  );
  await expect(page.locator('.manage-runs-row').first()).toHaveAttribute('data-date', firstDate);
  await page.goForward();
  await expect(page.getByRole('navigation', { name: 'Seeded runs pages' })).toContainText(
    'Page 2 of 2'
  );
  await expect(page.locator('#seeded-card-input')).toHaveValue('unfinished selection');

  failNext = true;
  await page.getByRole('link', { name: 'Previous page' }).click();
  await expect(page.getByRole('alert')).toHaveText('Could not load seeded runs. Please try again.');
  await expect(page.locator('#runs-loading')).toBeHidden();
  await expect(page.getByRole('navigation', { name: 'Seeded runs pages' })).toContainText(
    'Page 2 of 2'
  );
  await page.getByRole('link', { name: 'Previous page' }).click();
  await expect(page.getByRole('navigation', { name: 'Seeded runs pages' })).toContainText(
    'Page 1 of 2'
  );
  await expect(page.getByRole('alert')).toBeHidden();
  await page.locator('#sort-date').click();
  await expect(page.locator('.manage-runs-table th.sortable')).toHaveAttribute(
    'aria-sort',
    'ascending'
  );
  expect(await page.locator('.manage-runs-row').first().getAttribute('data-date')).not.toBe(
    firstDate
  );
  await expect(page.locator('#seeded-card-input')).toHaveValue('unfinished selection');
});
