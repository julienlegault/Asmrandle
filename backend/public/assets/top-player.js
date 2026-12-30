(() => {
  const container = document.getElementById('top-player');
  if (!container) return;

  const canvas = document.getElementById('top-player-canvas');
  const ctx = canvas.getContext('2d');
  const dates = JSON.parse(container.dataset.dates);
  const players = JSON.parse(container.dataset.players);
  const buttons = container.querySelectorAll('[data-player-index]');
  let selected = 0;

  const draw = () => {
    const player = players[selected];
    const ratio = window.devicePixelRatio || 1;
    const width = canvas.clientWidth;
    const height = canvas.clientHeight;
    canvas.width = width * ratio;
    canvas.height = height * ratio;
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.clearRect(0, 0, width, height);

    const left = 36;
    const right = width - 20;
    const top = 36; // Leaves room for markers above a score of 10.
    const bottom = height - 28;
    const xFor = (index) =>
      dates.length === 1
        ? (left + right) / 2
        : left + (index / (dates.length - 1)) * (right - left);
    const yFor = (score) => bottom - (score / 10) * (bottom - top);

    ctx.font = '12px sans-serif';
    ctx.fillStyle = '#c3c6d1';
    ctx.strokeStyle = '#343a4f';
    ctx.lineWidth = 1;
    for (const tick of [0, 5, 10]) {
      ctx.beginPath();
      ctx.moveTo(left, yFor(tick));
      ctx.lineTo(right, yFor(tick));
      ctx.stroke();
      ctx.fillText(String(tick), 6, yFor(tick) + 4);
    }
    ctx.fillText(dates[0], left, height - 8);
    ctx.textAlign = 'right';
    ctx.fillText(dates[dates.length - 1], right, height - 8);
    ctx.textAlign = 'start';

    // Connect consecutive days that were played; a missing day breaks the line.
    ctx.strokeStyle = '#6aa9ff';
    ctx.lineWidth = 2;
    ctx.beginPath();
    let drawing = false;
    dates.forEach((date, index) => {
      const score = player.scores[date];
      if (score === undefined) {
        drawing = false;
        return;
      }
      if (drawing) ctx.lineTo(xFor(index), yFor(score));
      else ctx.moveTo(xFor(index), yFor(score));
      drawing = true;
    });
    ctx.stroke();

    ctx.font = '14px system-ui, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    dates.forEach((date, index) => {
      const score = player.scores[date];
      if (score === undefined) return;
      const x = xFor(index);
      const y = yFor(score);
      const { speedy, firstTen, copied } = player.marks[date];
      ctx.fillStyle = '#6aa9ff';
      if (copied) {
        ctx.fillText('☑️', x, y);
      } else {
        ctx.beginPath();
        ctx.arc(x, y, 3.5, 0, Math.PI * 2);
        ctx.fill();
      }
      const marker = `${firstTen ? '✨' : ''}${speedy ? '🏃🏻' : ''}`;
      if (marker) ctx.fillText(marker, x, y - 18);
    });
    ctx.textAlign = 'start';
    ctx.textBaseline = 'alphabetic';
  };

  const select = (index) => {
    selected = index;
    buttons.forEach((button) => {
      button.setAttribute('aria-pressed', String(Number(button.dataset.playerIndex) === index));
    });
    draw();
  };

  buttons.forEach((button) => {
    button.addEventListener('click', () => select(Number(button.dataset.playerIndex)));
  });

  // The dialog is hidden until opened, so the canvas must be drawn after the opening click has run.
  document.querySelectorAll('[data-detail-dialog="top-player-dialog"]').forEach((trigger) => {
    trigger.addEventListener('click', () => requestAnimationFrame(draw));
  });

  window.addEventListener('resize', () => {
    if (document.getElementById('top-player-dialog').open) draw();
  });

  select(0);
})();
