const historyToggle = document.getElementById('history-toggle');
const historyContent = document.getElementById('history-content');
const historyStatus = document.getElementById('history-status');
const historyGraph = document.getElementById('history-graph');
const scoreHistoryPanel = document.getElementById('score-history');
let historyRequest = 0;
let historyPromise = null;

function loadScoreHistory() {
  if (!historyPromise) {
    historyPromise = api('/results/history').then(
      (data) => ({ data }),
      (error) => {
        console.error(error);
        return { error };
      }
    );
  }
  return historyPromise;
}

function prefetchScoreHistory() {
  setTimeout(loadScoreHistory, 0);
}

historyToggle.addEventListener('click', async () => {
  const expanded = historyToggle.getAttribute('aria-expanded') !== 'true';
  historyToggle.setAttribute('aria-expanded', String(expanded));
  historyToggle.querySelector('.toggle-arrow').classList.toggle('expanded', expanded);
  historyContent.classList.toggle('expanded', expanded);
  historyContent.inert = !expanded;
  const request = ++historyRequest;
  if (!expanded) return;

  historyStatus.textContent = 'Loading score history...';
  historyGraph.replaceChildren();
  try {
    const response = await loadScoreHistory();
    if (request !== historyRequest) return;
    if (response.error) {
      historyPromise = null;
      historyStatus.textContent =
        'Could not load score history. Check that browser storage is enabled, then close and reopen to retry.';
      return;
    }
    renderScoreHistory(response.data);
    historyStatus.textContent = response.data.results.length
      ? ''
      : 'No daily scores recorded on this device in the last 30 days.';
  } catch (error) {
    if (request !== historyRequest) return;
    console.error(error);
    historyPromise = null;
    historyGraph.replaceChildren();
    historyStatus.textContent =
      'Could not load score history. Check that browser storage is enabled, then close and reopen to retry.';
  }
});

function renderScoreHistory(data) {
  const dayMs = 24 * 60 * 60 * 1000;
  const start = Date.parse(`${data.startDate}T00:00:00Z`);
  const end = Date.parse(`${data.endDate}T00:00:00Z`);
  if (!Array.isArray(data.results) || !Number.isFinite(start) || end - start !== 29 * dayMs) {
    throw new Error('Invalid score history');
  }
  if (!data.results.length) return;

  const points = data.results.map((entry) => {
    const day = (Date.parse(`${entry.date}T00:00:00Z`) - start) / dayMs;
    if (
      !Number.isInteger(day) ||
      day < 0 ||
      day > 29 ||
      !Number.isInteger(entry.score) ||
      entry.score < 0 ||
      entry.score > 10 ||
      typeof entry.hardMode !== 'boolean' ||
      typeof entry.firstTen !== 'boolean' ||
      ![true, false, null].includes(entry.speedy)
    ) {
      throw new Error('Invalid score history result');
    }
    const description = `${entry.date}: ${entry.score}/10, ${entry.hardMode ? 'hard mode' : 'regular'}${entry.firstTen ? ', first 10 of the day' : ''}${entry.speedy ? ', speedy' : entry.speedy === null ? ', speed not recorded' : ''}`;
    return { ...entry, day, x: 45 + day * 17, y: 250 - entry.score * 21, description };
  });

  const hint = document.createElement('p');
  hint.className = 'history-scroll-hint';
  hint.textContent = 'Scroll to see all 30 days.';

  const svgNS = 'http://www.w3.org/2000/svg';
  const svg = document.createElementNS(svgNS, 'svg');
  svg.setAttribute('viewBox', '0 0 580 300');
  svg.setAttribute('class', 'history-chart');
  svg.setAttribute('role', 'img');
  svg.setAttribute(
    'aria-label',
    `Daily score history from ${data.startDate} to ${data.endDate}. ${points.map((point) => point.description).join('. ')}`
  );
  const element = (tag, attributes, text) => {
    const node = document.createElementNS(svgNS, tag);
    for (const [key, value] of Object.entries(attributes)) node.setAttribute(key, value);
    if (text !== undefined) node.textContent = text;
    svg.appendChild(node);
    return node;
  };
  for (const score of [0, 5, 10]) {
    const y = 250 - score * 21;
    element('line', { x1: 45, y1: y, x2: 538, y2: y, stroke: '#555' });
    element('text', { x: 35, y: y + 4, 'text-anchor': 'end' }, String(score));
  }
  for (const day of [0, 7, 14, 21, 29]) {
    const date = new Date(start + day * dayMs).toISOString().slice(0, 10);
    element('text', { x: 45 + day * 17, y: 280, 'text-anchor': 'middle' }, date.slice(5));
  }
  points.forEach((point, index) => {
    const previous = points[index - 1];
    if (previous && point.day - previous.day >= 0 && point.day - previous.day <= 1) {
      element('line', {
        x1: previous.x,
        y1: previous.y,
        x2: point.x,
        y2: point.y,
        stroke: '#ccc',
        'stroke-width': 2,
        class: 'history-line',
        'data-from': previous.date,
        'data-to': point.date,
      });
    }
  });

  for (const point of points) {
    const color = point.hardMode ? '#c42757' : '#62a451';
    const marker = `${point.firstTen ? '✨' : ''}${point.speedy ? '🏃🏻' : ''}`;
    element('circle', {
      cx: point.x,
      cy: point.y,
      r: 5,
      fill: color,
      class: 'history-marker',
      'data-date': point.date,
    }).appendChild(document.createElementNS(svgNS, 'title')).textContent = point.description;
    if (marker) {
      element(
        'text',
        {
          x: point.x,
          y: point.y - 12,
          'text-anchor': 'middle',
          class: 'history-emoji',
          'data-date': point.date,
        },
        marker
      ).appendChild(document.createElementNS(svgNS, 'title')).textContent = point.description;
    }
  }
  const scroll = document.createElement('div');
  scroll.className = 'history-scroll';
  scroll.appendChild(svg);
  const average = document.createElement('p');
  average.className = 'history-average';
  average.textContent = `Average score: ${(points.reduce((sum, point) => sum + point.score, 0) / points.length).toFixed(1)}`;
  historyGraph.replaceChildren(hint, scroll, average);
  scroll.scrollLeft = scroll.scrollWidth;
}
