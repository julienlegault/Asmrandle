const statGraphModal = document.getElementById('stat-graph-modal');
const statGraphTitle = document.getElementById('stat-graph-title');
const statGraphCanvas = document.getElementById('stat-graph-canvas');
const statGraphTooltip = document.getElementById('stat-graph-tooltip');
const statGraphMessage = document.getElementById('stat-graph-loading');
const closeModalBtn = statGraphModal.querySelector('.stat-graph-modal-close');
const graphPadding = { left: 55, right: 25, top: 25, bottom: 40 };
let graphState = null;
let graphRequest = 0;
let graphPointer = null;

function formatGraphValue(metric, value) {
  if (value === null || value === undefined) return 'No data';
  if (['avgDuration', 'fastest'].includes(metric)) return (value / 1000).toFixed(1) + ' s';
  if (metric === 'avgScore') return value.toFixed(2);
  return String(Math.round(value));
}

function formatAxisValue(metric, value) {
  if (['avgDuration', 'fastest'].includes(metric)) return (value / 1000).toFixed(1);
  if (metric === 'avgScore') return value.toFixed(1);
  return String(Math.round(value));
}

function drawGraph() {
  const { data, metric, selected } = graphState;
  const canvas = statGraphCanvas;
  const ctx = canvas.getContext('2d');
  const rect = canvas.parentElement.getBoundingClientRect();
  canvas.width = rect.width;
  canvas.height = rect.height;

  const { left, right, top, bottom } = graphPadding;
  const graphWidth = canvas.width - left - right;
  const graphHeight = canvas.height - top - bottom;
  const values = data.map((d) => d.value).filter((v) => v !== null);
  const maxValue = values.reduce((max, value) => Math.max(max, value), 0) || 1;

  ctx.clearRect(0, 0, canvas.width, canvas.height);
  ctx.font = '12px system-ui, sans-serif';
  ctx.lineWidth = 1;
  for (let i = 0; i <= 5; i++) {
    const y = top + (graphHeight / 5) * i;
    ctx.strokeStyle = '#3a3f4f';
    ctx.beginPath();
    ctx.moveTo(left, y);
    ctx.lineTo(canvas.width - right, y);
    ctx.stroke();
    ctx.fillStyle = '#c3c6d1';
    ctx.textAlign = 'right';
    ctx.fillText(formatAxisValue(metric, maxValue - (maxValue / 5) * i), left - 8, y + 4);
  }

  const points = data.map((d, i) => ({
    x: left + (graphWidth / (data.length - 1 || 1)) * i,
    y: d.value === null ? null : top + graphHeight - (d.value / maxValue) * graphHeight,
    value: d.value,
    date: d.date,
    firstTenCopied: d.firstTenCopied,
  }));

  ctx.strokeStyle = '#8bb9ff';
  ctx.lineWidth = 2;
  ctx.beginPath();
  let drawing = false;
  points.forEach((point) => {
    if (point.y === null) {
      drawing = false;
      return;
    }
    if (drawing) ctx.lineTo(point.x, point.y);
    else ctx.moveTo(point.x, point.y);
    drawing = true;
  });
  ctx.stroke();

  const selectedPoint = points.find((point) => point.date === selected?.date);
  if (data.length > 40) {
    if (selectedPoint) {
      ctx.strokeStyle = 'rgba(190, 190, 190, 0.55)';
      ctx.lineWidth = 1;
      ctx.beginPath();
      ctx.moveTo(selectedPoint.x, top);
      ctx.lineTo(selectedPoint.x, top + graphHeight);
      ctx.stroke();
    }
  } else {
    points.forEach((point) => {
      if (point.y === null) return;
      const isSelected = point.date === selected?.date;
      if (metric === 'shares' && point.firstTenCopied) {
        ctx.font = `${isSelected ? 18 : 14}px system-ui, sans-serif`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('☑️', point.x, point.y);
        ctx.textBaseline = 'alphabetic';
      } else {
        ctx.fillStyle = isSelected ? '#ffffff' : '#8bb9ff';
        ctx.beginPath();
        ctx.arc(point.x, point.y, isSelected ? 7 : 4, 0, Math.PI * 2);
        ctx.fill();
        if (isSelected) {
          ctx.strokeStyle = '#8bb9ff';
          ctx.lineWidth = 3;
          ctx.stroke();
        }
      }
    });
  }

  ctx.fillStyle = '#c3c6d1';
  ctx.textAlign = 'center';
  ctx.font = '11px system-ui, sans-serif';
  const step = Math.max(1, Math.floor(data.length / 8));
  const multipleYears = data[0].date.slice(0, 4) !== data[data.length - 1].date.slice(0, 4);
  points.forEach((point, i) => {
    if (i % step === 0 || i === data.length - 1) {
      const [year, month, day] = point.date.split('-');
      const label = `${Number(month)}/${Number(day)}${multipleYears ? '/' + year.slice(-2) : ''}`;
      ctx.fillText(label, point.x, canvas.height - bottom + 20);
    }
  });

  graphState.points = points;
  if (selectedPoint) {
    statGraphTooltip.textContent = `${selectedPoint.date}: ${formatGraphValue(metric, selectedPoint.value)}`;
    if (data.length > 40 && metric === 'shares' && selectedPoint.firstTenCopied) {
      statGraphTooltip.textContent += ' (first 10 copied)';
    }
    statGraphTooltip.style.left = Math.min(Math.max(selectedPoint.x, 70), canvas.width - 70) + 'px';
    statGraphTooltip.style.top = Math.max((selectedPoint.y ?? top + 40) - 40, 0) + 'px';
    statGraphTooltip.style.transform = 'translateX(-50%)';
    statGraphTooltip.classList.add('visible');
  } else {
    statGraphTooltip.classList.remove('visible');
  }
}

function pointAt(event) {
  if (!graphState?.points) return null;
  const rect = statGraphCanvas.getBoundingClientRect();
  const x = event.clientX - rect.left;
  const y = event.clientY - rect.top;
  let closest = null;
  let closestDistance = 16;
  graphState.points.forEach((point) => {
    if (point.y === null) return;
    const distance = Math.hypot(point.x - x, point.y - y);
    if (distance <= closestDistance) {
      closest = point;
      closestDistance = distance;
    }
  });
  return closest;
}

statGraphCanvas.addEventListener('mousemove', (event) => {
  statGraphCanvas.style.cursor =
    graphState?.data.length > 40 ? 'crosshair' : pointAt(event) ? 'pointer' : 'default';
});
statGraphCanvas.addEventListener('click', (event) => {
  if (!graphState || graphState.data.length > 40) return;
  const point = pointAt(event);
  graphState.selected = point && point.date !== graphState.selected?.date ? point : null;
  drawGraph();
});

function selectGraphDay(event) {
  const rect = statGraphCanvas.getBoundingClientRect();
  const width = statGraphCanvas.width - graphPadding.left - graphPadding.right;
  const fraction = Math.min(
    1,
    Math.max(0, (event.clientX - rect.left - graphPadding.left) / width)
  );
  const point = graphState.points[Math.round(fraction * (graphState.points.length - 1))];
  if (point.date !== graphState.selected?.date) {
    graphState.selected = point;
    drawGraph();
  }
}

statGraphCanvas.addEventListener('pointerdown', (event) => {
  if (!graphState || graphState.data.length <= 40 || !event.isPrimary || event.button !== 0) return;
  event.preventDefault();
  graphPointer = event.pointerId;
  statGraphCanvas.setPointerCapture(event.pointerId);
  selectGraphDay(event);
});
statGraphCanvas.addEventListener('pointermove', (event) => {
  if (graphState && graphPointer === event.pointerId) selectGraphDay(event);
});
for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) {
  statGraphCanvas.addEventListener(type, (event) => {
    if (graphPointer === event.pointerId) graphPointer = null;
  });
}

async function openStatGraph(metric, label, from, to) {
  const request = ++graphRequest;
  graphState = null;
  graphPointer = null;
  statGraphCanvas.classList.remove('scrubbable');
  statGraphTitle.textContent = `${label} — ${from} to ${to}`;
  statGraphMessage.textContent = 'Loading...';
  statGraphMessage.hidden = false;
  statGraphTooltip.classList.remove('visible');
  statGraphCanvas.getContext('2d').clearRect(0, 0, statGraphCanvas.width, statGraphCanvas.height);
  statGraphModal.classList.add('open');

  try {
    const params = new URLSearchParams({ metric, from, to });
    const response = await fetch(`${statGraphModal.dataset.historyUrl}?${params}`, {
      headers: { Accept: 'application/json' },
    });
    if (!response.ok) throw new Error(`Request failed (${response.status})`);
    const { data } = await response.json();
    if (request !== graphRequest) return;
    if (data.every((d) => d.value === null)) {
      statGraphMessage.textContent = 'No data for the selected date range.';
      return;
    }
    statGraphMessage.hidden = true;
    graphState = { data, metric, selected: null, points: [] };
    statGraphCanvas.classList.toggle('scrubbable', data.length > 40);
    drawGraph();
  } catch (error) {
    if (request !== graphRequest) return;
    console.error('Error loading stat graph:', error);
    statGraphMessage.textContent = 'Error loading data';
  }
}

function closeStatGraph() {
  graphRequest++;
  graphState = null;
  graphPointer = null;
  statGraphCanvas.classList.remove('scrubbable');
  statGraphModal.classList.remove('open');
  statGraphTooltip.classList.remove('visible');
}

document
  .querySelectorAll('.all-time-stats .stat[data-metric], .insights .stat[data-metric]')
  .forEach((card) => {
    card.addEventListener('click', () => {
      const panel = card.closest('.all-time-stats, .insights');
      openStatGraph(card.dataset.metric, card.dataset.label, panel.dataset.from, panel.dataset.to);
    });
  });
closeModalBtn.addEventListener('click', closeStatGraph);
statGraphModal.addEventListener('click', (event) => {
  if (event.target === statGraphModal) closeStatGraph();
});
document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape' && statGraphModal.classList.contains('open')) closeStatGraph();
});
window.addEventListener('resize', () => {
  if (graphState) drawGraph();
});
