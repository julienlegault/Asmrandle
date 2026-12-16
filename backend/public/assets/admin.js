const adminMenuToggle = document.querySelector('.admin-menu-toggle');
const adminNav = document.getElementById('admin-nav');
adminMenuToggle.addEventListener('click', () => {
  const open = adminNav.classList.toggle('open');
  adminMenuToggle.setAttribute('aria-expanded', String(open));
});

function bindCardPreviews() {
  document.querySelectorAll('.daily-content .card').forEach((card) => {
    let timer;
    let start;
    const cancel = () => {
      clearTimeout(timer);
      timer = null;
      start = null;
      card.classList.remove('is-pressed');
    };
    card.addEventListener('pointerdown', (event) => {
      if (event.pointerType !== 'touch') return;
      start = { x: event.clientX, y: event.clientY };
      card.setPointerCapture(event.pointerId);
      timer = setTimeout(() => card.classList.add('is-pressed'), 450);
    });
    card.addEventListener('pointermove', (event) => {
      if (start && Math.hypot(event.clientX - start.x, event.clientY - start.y) > 10) cancel();
    });
    card.addEventListener('pointerup', cancel);
    card.addEventListener('pointercancel', cancel);
    card.addEventListener('lostpointercapture', cancel);
    card.addEventListener('contextmenu', (event) => event.preventDefault());
  });
}
bindCardPreviews();

// Countdown timer for game day
function updateCountdown() {
  const now = new Date();
  const currentDateStr = document.getElementById('current-date').textContent.trim();
  const nextDay = new Date(currentDateStr);
  nextDay.setUTCDate(nextDay.getUTCDate() + 1);
  nextDay.setUTCHours(6, 0, 0, 0);

  const diff = nextDay - now;
  if (diff > 0) {
    const hours = Math.floor(diff / (1000 * 60 * 60));
    const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
    const seconds = Math.floor((diff % (1000 * 60)) / 1000);
    document.getElementById('countdown-timer').textContent =
      `(${hours}h ${minutes}m ${seconds}s until next)`;
  } else {
    document.getElementById('countdown-timer').textContent = '';
  }
}
updateCountdown();
setInterval(updateCountdown, 1000);

let manageRuns, runsLoadError, runsLoading, displayedRunsUrl, runsRequest;
let dateSelector, dailyPanel, dailyLoadError, displayedDate, dailyRequest;
let loadDaily, loadRuns;
const pageType = document.body.dataset.page;
const gameDate = document.body.dataset.gameDate;
const dashboardUrl = document.body.dataset.dashboardUrl;
if (pageType === 'seeded') {
  manageRuns = document.getElementById('manage-runs');
  runsLoadError = document.getElementById('runs-load-error');
  runsLoading = document.getElementById('runs-loading');
  displayedRunsUrl = new URL(location.href);
  runsRequest = null;
} else {
  dateSelector = document.getElementById('date-selector');
  dailyPanel = document.querySelector('.daily-stats');
  dailyLoadError = document.getElementById('daily-load-error');
  displayedDate = dateSelector.value;
  dailyRequest = null;
}
history.replaceState({ ...history.state, adminPartial: true }, '', location.href);

if (pageType === 'stats') {
  document.querySelectorAll('.range-form').forEach((form) => {
    const [from, to] = form.querySelectorAll('input[type="date"]');
    const error = form.querySelector('.range-error');
    const validRange = () => {
      const valid =
        from.value &&
        to.value &&
        from.value <= to.value &&
        from.checkValidity() &&
        to.checkValidity();
      error.hidden = Boolean(valid);
      return valid;
    };
    const updatePresets = () => {
      form.querySelectorAll('[data-range-days]').forEach((button) => {
        button.setAttribute(
          'aria-pressed',
          String(from.value === button.dataset.rangeStart && to.value === to.max)
        );
      });
    };
    form.querySelectorAll('[data-range-days]').forEach((button) => {
      button.addEventListener('click', () => {
        from.value = button.dataset.rangeStart;
        to.value = to.max;
        updatePresets();
        if (validRange()) form.requestSubmit();
      });
    });
    form.addEventListener('change', () => {
      updatePresets();
      if (validRange()) form.requestSubmit();
    });
    form.addEventListener('submit', (event) => {
      if (!validRange()) event.preventDefault();
    });
  });
  document.querySelector('.admin-content').addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-detail-dialog]');
    if (trigger) {
      document.getElementById(trigger.dataset.detailDialog).showModal();
      return;
    }
    const dialog = event.target.closest('.detail-dialog');
    if (!dialog) return;
    if (event.target.closest('[data-close-detail-dialog]')) {
      dialog.close();
    } else if (event.target === dialog) {
      const rect = dialog.getBoundingClientRect();
      if (
        event.clientX < rect.left ||
        event.clientX > rect.right ||
        event.clientY < rect.top ||
        event.clientY > rect.bottom
      )
        dialog.close();
    }
  });

  const localHourChart = document.getElementById('local-hour-chart');
  const resetTime = new Date(`${localHourChart.dataset.endDate}T06:00:00Z`);
  const resetMinute = resetTime.getHours() * 60 + resetTime.getMinutes();
  const localHours = Array(24).fill(0);
  for (const [minute, count] of Object.entries(JSON.parse(localHourChart.dataset.minutes))) {
    const time = new Date(Number(minute) * 60000);
    const localMinute = time.getHours() * 60 + time.getMinutes();
    const index = Math.floor(((localMinute - resetMinute + 1440) % 1440) / 60);
    localHours[index] += count;
  }
  const formatLocalHour = (index) => {
    const minute = (resetMinute + index * 60) % 1440;
    return `${String(Math.floor(minute / 60)).padStart(2, '0')}:${String(minute % 60).padStart(2, '0')}`;
  };
  const maxLocalHour = Math.max(...localHours);
  const hourDescriptions = [];
  localHours.forEach((count, index) => {
    const label = formatLocalHour(index);
    const description = `${label}–${formatLocalHour(index + 1)}: ${count} plays`;
    hourDescriptions.push(description);
    const bar = document.createElement('div');
    bar.className = 'hour-bar';
    bar.title = description;
    const fill = document.createElement('span');
    fill.style.height = `${maxLocalHour ? (count / maxLocalHour) * 100 : 0}%`;
    const text = document.createElement('small');
    text.textContent = label;
    bar.append(fill, text);
    localHourChart.append(bar);
  });
  localHourChart.setAttribute('aria-label', `Plays by local time: ${hourDescriptions.join('; ')}`);
  if (maxLocalHour > 0) {
    const peak = localHours.indexOf(maxLocalHour);
    document.getElementById('most-common-playtime').textContent =
      `${formatLocalHour(peak)}–${formatLocalHour(peak + 1)}`;
  }

  loadDaily = async function (url, addHistory) {
    dailyRequest?.abort();
    const request = new AbortController();
    dailyRequest = request;
    dailyLoadError.hidden = true;
    dailyPanel.querySelector('.daily-content').setAttribute('aria-busy', 'true');
    try {
      const fetchUrl = new URL(dashboardUrl, location.origin);
      if (url.searchParams.has('date'))
        fetchUrl.searchParams.set('date', url.searchParams.get('date'));
      const response = await fetch(fetchUrl, { signal: request.signal });
      if (!response.ok) throw new Error(`Request failed (${response.status})`);
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      const content = page.querySelector('.daily-content');
      const selector = page.querySelector('#date-selector');
      if (!content || !selector) throw new Error('Daily results are missing from the response');
      if (request.signal.aborted) return;
      dailyPanel.querySelector('.daily-content').replaceWith(content);
      displayedDate = selector.value;
      dateSelector.value = displayedDate;
      document.querySelectorAll('.range-form input[name="date"]').forEach((input) => {
        input.value = displayedDate;
      });
      document.getElementById('current-date').textContent = displayedDate;
      document.getElementById('historical-label').hidden = displayedDate === gameDate;
      updateCountdown();
      bindCardPreviews();
      if (addHistory) {
        const currentUrl = new URL(location.href);
        if (displayedDate === gameDate) currentUrl.searchParams.delete('date');
        else currentUrl.searchParams.set('date', displayedDate);
        history.pushState({ ...history.state, adminPartial: true }, '', currentUrl);
      }
    } catch (error) {
      if (error.name === 'AbortError') return;
      console.error('Unable to load daily results:', error);
      dateSelector.value = displayedDate;
      dailyLoadError.textContent = 'Could not load daily results. Please try again.';
      dailyLoadError.hidden = false;
    } finally {
      if (dailyRequest === request) {
        dailyRequest = null;
        dailyPanel.querySelector('.daily-content').removeAttribute('aria-busy');
      }
    }
  };

  dateSelector.addEventListener('change', () => {
    if (!dateSelector.value || !dateSelector.checkValidity()) {
      dateSelector.value = displayedDate;
      return;
    }
    const url = new URL(location.href);
    if (dateSelector.value === gameDate) url.searchParams.delete('date');
    else url.searchParams.set('date', dateSelector.value);
    loadDaily(url, true);
  });
}
if (pageType === 'seeded') {
  manageRuns.addEventListener('submit', (event) => {
    if (event.target.matches('.delete-seeded-run') && !confirm('Delete this seeded run?')) {
      event.preventDefault();
    }
  });
  loadRuns = async function (url, addHistory) {
    runsRequest?.abort();
    const request = new AbortController();
    runsRequest = request;
    runsLoadError.hidden = true;
    runsLoading.hidden = false;
    manageRuns.querySelector('.runs-content').setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(url, { signal: request.signal });
      if (!response.ok) throw new Error(`Request failed (${response.status})`);
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      const content = page.querySelector('#manage-runs .runs-content');
      if (!content) throw new Error('Seeded runs are missing from the response');
      if (request.signal.aborted) return;
      manageRuns.querySelector('.runs-content').replaceWith(content);
      displayedRunsUrl = new URL(url, location.href);
      if (addHistory) {
        const currentDate = new URL(location.href).searchParams.get('date');
        if (currentDate) displayedRunsUrl.searchParams.set('date', currentDate);
        else displayedRunsUrl.searchParams.delete('date');
        history.pushState({ ...history.state, adminPartial: true }, '', displayedRunsUrl);
        manageRuns.querySelector('.runs-pagination')?.focus({ preventScroll: true });
      }
    } catch (error) {
      if (error.name === 'AbortError') return;
      console.error('Unable to load seeded runs:', error);
      runsLoadError.textContent = 'Could not load seeded runs. Please try again.';
      runsLoadError.hidden = false;
    } finally {
      if (runsRequest === request) {
        runsRequest = null;
        runsLoading.hidden = true;
        manageRuns.querySelector('.runs-content').removeAttribute('aria-busy');
      }
    }
  };

  manageRuns.addEventListener('click', (event) => {
    const toggle = event.target.closest('.run-matchups-toggle');
    if (toggle) {
      const list = document.getElementById(toggle.getAttribute('aria-controls'));
      toggle.classList.toggle('open');
      list.classList.toggle('open');
      toggle.setAttribute('aria-expanded', String(list.classList.contains('open')));
      return;
    }
    const link = event.target.closest('.runs-pagination a, .runs-sort-mobile, #sort-date');
    if (
      !link ||
      event.button !== 0 ||
      event.metaKey ||
      event.ctrlKey ||
      event.shiftKey ||
      event.altKey
    )
      return;
    event.preventDefault();
    const url = new URL(link.href);
    const currentDate = new URL(location.href).searchParams.get('date');
    if (currentDate) url.searchParams.set('date', currentDate);
    else url.searchParams.delete('date');
    loadRuns(url.href, true);
  });
}

window.addEventListener('popstate', (event) => {
  if (!event.state?.adminPartial) {
    location.reload();
    return;
  }
  const url = new URL(location.href);
  if (pageType === 'stats') {
    if ((url.searchParams.get('date') || gameDate) !== displayedDate) {
      loadDaily(url, false);
    } else {
      dailyRequest?.abort();
      dateSelector.value = displayedDate;
    }
  } else {
    if (
      ['runs_page', 'runs_order'].some(
        (key) => url.searchParams.get(key) !== displayedRunsUrl.searchParams.get(key)
      )
    ) {
      loadRuns(url.href, false);
    } else {
      runsRequest?.abort();
    }
  }
});
