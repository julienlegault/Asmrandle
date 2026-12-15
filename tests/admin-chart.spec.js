const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');

test('daily chart labels sit above and centered on their bars', async ({ page }) => {
  const template = fs.readFileSync(
    path.join(__dirname, '../backend/resources/views/admin/dashboard.blade.php'),
    'utf8'
  );
  const styles = template.match(/<style>([\s\S]*?)<\/style>/)[1];

  for (const width of [1200, 360]) {
    await page.setViewportSize({ width, height: 800 });
    await page.setContent(`
            <style>${styles}</style>
            <main><div class="panel daily-stats">
                <div class="chart">
                    <div class="bar-group"><div class="bars">
                        <div class="bar regular" style="height: 100%"><span class="bar-label">100</span></div>
                        <div class="bar hard" style="height: 1%"><span class="bar-label">1</span></div>
                    </div><div>0</div></div>
                    <div class="bar-group"><div class="bars">
                        <div class="bar regular" style="height: 50%"><span class="bar-label">50</span></div>
                        <div class="bar hard" style="height: 0%"></div>
                    </div><div>1</div></div>
                    ${Array.from(
                      { length: 9 },
                      (_, i) => `
                        <div class="bar-group"><div class="bars">
                            <div class="bar regular" style="height: 0%"></div>
                            <div class="bar hard" style="height: 0%"></div>
                        </div><div>${i + 2}</div></div>
                    `
                    ).join('')}
                </div>
            </div></main>
        `);

    const chart = await page.locator('.chart').boundingBox();
    const labels = page.locator('.bar-label');
    await expect(labels).toHaveCount(3);
    for (const label of await labels.all()) {
      const labelBox = await label.boundingBox();
      const barBox = await label.locator('..').boundingBox();
      expect(labelBox.y).toBeGreaterThanOrEqual(chart.y);
      expect(labelBox.y + labelBox.height).toBeLessThanOrEqual(barBox.y);
      expect(
        Math.abs(labelBox.x + labelBox.width / 2 - (barBox.x + barBox.width / 2))
      ).toBeLessThan(1);
    }
  }
});

test('shares history replaces first-ten copied dots with clickable checkboxes', async ({
  page,
}) => {
  const template = fs.readFileSync(
    path.join(__dirname, '../backend/resources/views/admin/dashboard.blade.php'),
    'utf8'
  );
  const graphScript = template
    .split('// Stat graph functionality')[1]
    .split('</script>')[0]
    .replace("{{ route('admin.stat-history', absolute: false) }}", '/admin/stat-history');

  await page.setContent(`
    <div class="all-time-stats" data-from="2026-03-18" data-to="2026-03-20">
      <button class="stat" data-metric="shares" data-label="Scores Shared"></button>
      <button class="stat" data-metric="games" data-label="Games"></button>
    </div>
    <div id="stat-graph-modal">
      <button class="stat-graph-modal-close"></button>
      <div id="stat-graph-title"></div><div id="stat-graph-loading"></div>
      <div id="stat-graph-tooltip"></div>
      <div style="width: min(600px, 100%); height: 250px"><canvas id="stat-graph-canvas"></canvas></div>
    </div>
  `);
  await page.evaluate(() => {
    window.graphDraws = [];
    const fillText = CanvasRenderingContext2D.prototype.fillText;
    const arc = CanvasRenderingContext2D.prototype.arc;
    CanvasRenderingContext2D.prototype.fillText = function (text, x, y) {
      if (text === '☑️') window.graphDraws.push({ type: 'emoji', x, y, font: this.font });
      return fillText.apply(this, arguments);
    };
    CanvasRenderingContext2D.prototype.arc = function (x, y, radius) {
      window.graphDraws.push({ type: 'dot', x, y, radius });
      return arc.apply(this, arguments);
    };
    window.fetch = async () => ({
      ok: true,
      json: async () => ({
        data: [
          { date: '2026-03-18', value: 2, firstTenCopied: true },
          { date: '2026-03-19', value: 1, firstTenCopied: false },
          { date: '2026-03-20', value: 0, firstTenCopied: false },
        ],
      }),
    });
  });
  await page.addScriptTag({ content: graphScript });
  await page.locator('[data-metric="shares"]').click();
  await expect.poll(() => page.evaluate(() => window.graphDraws.length)).toBe(3);
  const draws = await page.evaluate(() => window.graphDraws);
  expect(draws.map((draw) => draw.type)).toEqual(['emoji', 'dot', 'dot']);
  expect(draws[0].font).toMatch(/^14px /);

  await page.locator('#stat-graph-canvas').click({ position: { x: draws[0].x, y: draws[0].y } });
  await expect(page.locator('#stat-graph-tooltip')).toHaveText('2026-03-18: 2');
  await expect(page.locator('#stat-graph-tooltip')).toHaveClass(/visible/);
  expect(
    (await page.evaluate(() => window.graphDraws)).filter((draw) => draw.type === 'emoji').at(-1)
      .font
  ).toMatch(/^18px /);
  await page.locator('#stat-graph-canvas').click({ position: { x: draws[0].x, y: draws[0].y } });
  await expect(page.locator('#stat-graph-tooltip')).not.toHaveClass(/visible/);

  await page.evaluate(() => (window.graphDraws = []));
  await page.setViewportSize({ width: 360, height: 800 });
  await expect.poll(() => page.evaluate(() => window.graphDraws.length)).toBe(3);
  expect((await page.evaluate(() => window.graphDraws))[0].font).toMatch(/^14px /);
  const mobilePoint = (await page.evaluate(() => window.graphDraws))[0];
  await page
    .locator('#stat-graph-canvas')
    .click({ position: { x: mobilePoint.x, y: mobilePoint.y } });
  expect(
    (await page.evaluate(() => window.graphDraws)).filter((draw) => draw.type === 'emoji').at(-1)
      .font
  ).toMatch(/^18px /);

  await page.evaluate(() => (window.graphDraws = []));
  await page.locator('[data-metric="games"]').click();
  await expect.poll(() => page.evaluate(() => window.graphDraws.length)).toBe(3);
  expect((await page.evaluate(() => window.graphDraws)).map((draw) => draw.type)).toEqual([
    'dot',
    'dot',
    'dot',
  ]);
});

test('long histories hide points and support click and drag selection', async ({ page }) => {
  const template = fs.readFileSync(
    path.join(__dirname, '../backend/resources/views/admin/dashboard.blade.php'),
    'utf8'
  );
  const graphScript = template
    .split('// Stat graph functionality')[1]
    .split('</script>')[0]
    .replace("{{ route('admin.stat-history', absolute: false) }}", '/admin/stat-history');
  await page.setContent(`
    <style>.scrubbable { touch-action: none; }</style>
    <div class="all-time-stats" data-from="2026-01-01" data-to="2026-02-10">
      <button class="stat" data-metric="games" data-label="Games"></button>
      <button class="stat" data-metric="shares" data-label="Shares"></button>
    </div>
    <div id="stat-graph-modal">
      <button class="stat-graph-modal-close"></button>
      <div id="stat-graph-title"></div><div id="stat-graph-loading"></div>
      <div id="stat-graph-tooltip"></div>
      <div style="width: 600px; height: 250px"><canvas id="stat-graph-canvas"></canvas></div>
    </div>
  `);
  await page.evaluate(() => {
    window.pointCount = 40;
    window.arcs = 0;
    window.emojis = 0;
    window.guides = [];
    const proto = CanvasRenderingContext2D.prototype;
    const { arc, beginPath, moveTo, lineTo, stroke, fillText } = proto;
    proto.arc = function (...args) {
      window.arcs++;
      return arc.apply(this, args);
    };
    proto.beginPath = function (...args) {
      this.testPath = [];
      return beginPath.apply(this, args);
    };
    proto.moveTo = function (x, y) {
      this.testPath.push([x, y]);
      return moveTo.call(this, x, y);
    };
    proto.lineTo = function (x, y) {
      this.testPath.push([x, y]);
      return lineTo.call(this, x, y);
    };
    proto.stroke = function (...args) {
      if (this.strokeStyle.startsWith('rgba(190, 190, 190,')) {
        window.guides.push({ path: this.testPath, width: this.lineWidth });
      }
      return stroke.apply(this, args);
    };
    proto.fillText = function (text, ...args) {
      if (text === '☑️') window.emojis++;
      return fillText.call(this, text, ...args);
    };
    window.fetch = async () => ({
      ok: true,
      json: async () => ({
        data: Array.from({ length: window.pointCount }, (_, index) => {
          const date = new Date(Date.UTC(2026, 0, index + 1)).toISOString().slice(0, 10);
          return { date, value: index === 0 ? null : index, firstTenCopied: index === 20 };
        }),
      }),
    });
  });
  await page.addScriptTag({ content: graphScript });
  await page.locator('[data-metric="games"]').click();
  await expect.poll(() => page.evaluate(() => window.arcs)).toBe(39);
  await expect(page.locator('#stat-graph-canvas')).not.toHaveClass(/scrubbable/);

  await page.evaluate(() => {
    window.pointCount = 41;
    window.arcs = 0;
    window.emojis = 0;
  });
  await page.locator('[data-metric="shares"]').click();
  const canvas = page.locator('#stat-graph-canvas');
  const tooltip = page.locator('#stat-graph-tooltip');
  await expect(canvas).toHaveClass(/scrubbable/);
  expect(await page.evaluate(() => [window.arcs, window.emojis])).toEqual([0, 0]);

  const box = await canvas.boundingBox();
  await page.mouse.click(box.x + 55, box.y + 100);
  await expect(tooltip).toHaveText('2026-01-01: No data');
  await expect(tooltip).toHaveClass(/visible/);
  const guide = await page.evaluate(() => window.guides.at(-1));
  expect(guide).toEqual({
    path: [
      [55, 25],
      [55, 210],
    ],
    width: 1,
  });

  await page.mouse.move(box.x + 55, box.y + 100);
  await page.mouse.down();
  await page.mouse.move(box.x + 315, box.y + 120);
  await expect(tooltip).toHaveText('2026-01-21: 20 (first 10 copied)');
  await page.mouse.move(box.x + box.width + 50, box.y + 120);
  await expect(tooltip).toHaveText('2026-02-10: 40');
  await page.mouse.up();
  await page.mouse.move(box.x + 55, box.y + 100);
  await expect(tooltip).toHaveText('2026-02-10: 40');
  expect(await page.evaluate(() => [window.arcs, window.emojis])).toEqual([0, 0]);

  const cdp = await page.context().newCDPSession(page);
  await cdp.send('Emulation.setTouchEmulationEnabled', { enabled: true });
  await cdp.send('Input.dispatchTouchEvent', {
    type: 'touchStart',
    touchPoints: [{ x: box.x + 55, y: box.y + 100 }],
  });
  await cdp.send('Input.dispatchTouchEvent', {
    type: 'touchMove',
    touchPoints: [{ x: box.x + 315, y: box.y + 120 }],
  });
  await expect(tooltip).toHaveText('2026-01-21: 20 (first 10 copied)');
  await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
});
