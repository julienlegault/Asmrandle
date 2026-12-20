const mainMenu = document.getElementById('main-menu');
const scoreboard = document.getElementById('scoreboard');
const gameArea = document.getElementById('game');
const result = document.getElementById('result');
const resultText = document.getElementById('result-text');
const timeToNextDaily = document.getElementById('time-to-next-daily');
const copyResultsBtn = document.getElementById('copy-results');
const copyToast = document.getElementById('copy-toast');
const rules = document.getElementById('rules');

let cardData = [];
let currentPair = 0;
let correctCount = 0;
let gameType = 0; // 0 = practice, 1 = daily
let resultToCopy = '';
let hardMode = false;
let resultArray = [];
let communityDataPromise = null;
let firstTen = false;
let gameId = null;
let fastModeAvailable = false;
let previewDate = null;
let currentWelcomeText = '';
let welcomeRequest = 0;
let submissionId = null;
let gameStartedAt = null;
let gameStartTime = null;
let gameDurationMs = null;
let perfectScoreEmojis = null;
let copyToastTimeout = null;
let logoVariant = 'standard';
const logos = {
  standard: { splash: '/images/Logo-Splash.png', play: '/images/Logo-Play.png' },
  pride: { splash: '/images/Logo-Splash-Pride.png', play: '/images/Logo-Play-Pride.png' },
};
const gameError = document.getElementById('game-error');

function getDeviceId() {
  try {
    let id = localStorage.getItem('deviceId');
    if (!id || !/^[0-9a-f-]{36}$/i.test(id)) {
      id = crypto.randomUUID();
      localStorage.setItem('deviceId', id);
    }
    return id;
  } catch {
    return null;
  }
}

async function api(path, options = {}) {
  const deviceId = getDeviceId();
  const response = await fetch(`/api${path}`, {
    ...options,
    headers: {
      'Content-Type': 'application/json',
      ...(deviceId && { 'X-Device-ID': deviceId }),
      ...options.headers,
    },
  });
  if (!response.ok) {
    const error = new Error(`Request failed (${response.status}): ${path}`);
    error.status = response.status;
    throw error;
  }
  return response.json();
}

function setLogo(variant) {
  if (!Object.hasOwn(logos, variant)) throw new Error(`Unknown logo: ${variant}`);
  logoVariant = variant;
  const logo = document.getElementById('main-logo');
  logo.src = logos[variant][logo.classList.contains('logo-play') ? 'play' : 'splash'];
}

async function updatePreviewWelcome() {
  const date = document.getElementById('preview-date').value;
  const request = ++welcomeRequest;
  const text = document.getElementById('welcome-text');
  const errorMessage = document.getElementById('preview-date-error');
  errorMessage.textContent = '';
  text.textContent = date ? '' : currentWelcomeText;
  if (!date) return;
  try {
    const config = await api(`/preview/welcome?date=${encodeURIComponent(date)}`, {
      cache: 'no-store',
    });
    if (request === welcomeRequest) text.textContent = config.welcomeText ?? '';
  } catch (error) {
    if (request === welcomeRequest) {
      console.error(error);
      errorMessage.textContent = 'Could not load the preview welcome text.';
    }
  }
}

document.getElementById('preview-date').addEventListener('change', updatePreviewWelcome);

function refreshConfig() {
  return api('/config', { cache: 'no-store' })
    .then((config) => {
      fastModeAvailable = config.fastModeAvailable;
      document.getElementById('fast-mode-setting').hidden = !fastModeAvailable;
      setLogo(config.logo);
      currentWelcomeText = config.welcomeText ?? '';
      if (!document.getElementById('preview-date').value) {
        document.getElementById('welcome-text').textContent = currentWelcomeText;
      }
    })
    .catch((error) => {
      console.error(error);
      gameError.textContent = 'Could not load site settings.';
    });
}

const configPromise = refreshConfig();

// Use a UTC date offset by 6 hours so the daily challenge resets at 6:00 UTC,
// matching when the play counters are reset.
const now = new Date();
const adjustedNow = new Date(now.getTime() - 6 * 60 * 60 * 1000);
const yyyy = adjustedNow.getUTCFullYear().toString();
const mm = String(adjustedNow.getUTCMonth() + 1).padStart(2, '0');
const dd = String(adjustedNow.getUTCDate()).padStart(2, '0');
const dateStr = `${yyyy}-${mm}-${dd}`;
const dateStrSanatized = `${yyyy}${mm}${dd}`;
const juneFirstPerfectScorePattern = '🟧🟨🟩🟦🟪🟪🟦🟩🟨🟧';

// Logo switching functions
function switchToPlayLogo() {
  const logo = document.getElementById('main-logo');
  logo.className = 'main-logo logo-play';
  setLogo(logoVariant);
}

function getResultEmojiString() {
  if (resultArray.length === 10 && resultArray.every(Boolean)) {
    if (gameType === 1 && perfectScoreEmojis) return perfectScoreEmojis;
    if (mm === '06' && dd === '01') return juneFirstPerfectScorePattern;
  }
  return resultArray.map((isCorrect) => (isCorrect ? '🟩' : '🟥')).join('');
}

// Cookie utility functions
function setCookie(name, value, days) {
  let expires = '';
  if (days) {
    const date = new Date();
    date.setTime(date.getTime() + days * 24 * 60 * 60 * 1000);
    expires = '; expires=' + date.toUTCString();
  }
  document.cookie = name + '=' + (value || '') + expires + '; path=/; SameSite=Lax';
}

function getCookie(name) {
  const nameEQ = name + '=';
  const ca = document.cookie.split(';');
  for (let i = 0; i < ca.length; i++) {
    let c = ca[i];
    while (c.charAt(0) === ' ') c = c.substring(1, c.length);
    if (c.indexOf(nameEQ) === 0) return c.substring(nameEQ.length, c.length);
  }
  return null;
}

function getDigitLength(card, card2) {
  let found = false;
  let length = 3;
  while (!found && length <= 6) {
    const factor = Math.pow(10, length);
    const pop1 = Math.floor(card.popularity * factor);
    const pop2 = Math.floor(card2.popularity * factor);
    if (pop1 !== pop2 && pop1 !== 0) {
      found = true;
    } else {
      length++;
    }
  }
  return length;
}

function floorToDigits(num, digits) {
  const factor = Math.max(10 ** digits, 10);
  return Math.floor(num * factor) / factor;
}

function getTimeToNextDaily() {
  const now = new Date();
  // Next reset is at 6:00 UTC, matching when the play counters are reset
  const nextDaily = new Date();
  nextDaily.setUTCHours(6, 0, 0, 0);
  if (nextDaily <= now) {
    nextDaily.setUTCDate(nextDaily.getUTCDate() + 1);
  }
  const diffMs = nextDaily - now;
  const hours = Math.floor(diffMs / (1000 * 60 * 60));
  const minutes = Math.floor((diffMs % (1000 * 60 * 60)) / (1000 * 60));
  const seconds = Math.floor((diffMs % (1000 * 60)) / 1000);
  return {
    formatted: `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`,
    milliseconds: diffMs,
  };
}

function refreshLogoAtRollover() {
  setTimeout(() => {
    refreshConfig();
    refreshLogoAtRollover();
  }, getTimeToNextDaily().milliseconds + 100);
}
refreshLogoAtRollover();

function updateCountdown() {
  if (timeToNextDaily) {
    const timeData = getTimeToNextDaily();
    timeToNextDaily.textContent = `Time to next daily: ${timeData.formatted}`;

    // Stop countdown if less than 1 second remaining
    if (timeData.milliseconds <= 1000) {
      stopCountdown();
      document.location.reload();
    }
  }
}

// Start countdown timer
let countdownInterval;
function startCountdown() {
  updateCountdown(); // Update immediately
  countdownInterval = setInterval(updateCountdown, 1000); // Update every second
}

function stopCountdown() {
  if (countdownInterval) {
    clearInterval(countdownInterval);
    countdownInterval = null;
  }
}

async function fetchRoundCards(round) {
  const data = await api(`/games/${encodeURIComponent(gameId)}/rounds/${round}`);
  if (!Array.isArray(data.cards) || data.cards.length !== 2) throw new Error('Invalid card data');
  return data.cards;
}

async function fetchRound(round) {
  const cards = await fetchRoundCards(round);
  cardData.splice(round * 2, 2, ...cards);
}

async function fetchAllCardData() {
  const rounds = await Promise.all(
    Array.from({ length: 10 }, (_, round) => fetchRoundCards(round))
  );
  cardData = rounds.flat();
}

async function fetchCommunityData() {
  const data = await api('/community');
  return { ...data, questionCounts: data.questions[hardMode ? 1 : 0] };
}

async function getTodayResult() {
  try {
    const result = await api('/results/today');
    return result;
  } catch (error) {
    if (error.status !== 404) console.error("Could not load today's result:", error);
    return null;
  }
}

async function showCommunityResults() {
  const communityResults = document.getElementById('community-results');
  communityResults.innerHTML = '';

  try {
    const data = await communityDataPromise;
    if (!data) return;

    // Copy arrays so the shared promise data is never mutated across calls
    const counts = [...data.counts];
    const hardModeCounts = [...data.hardModeCounts];
    const questionCounts = data.questionCounts ? [...data.questionCounts] : null;

    // Calculate total players (normal + hard mode); failed fetches are null
    let totalPlayers = 0;
    for (let i = 0; i <= 10; i++) {
      totalPlayers += (counts[i] || 0) + (hardModeCounts[i] || 0);
    }
    let isFirst10 = false;
    if (firstTen) {
      resultText.textContent = `${dateStr} | ✨ Today's first 10 ✨`;
      resultToCopy = `${perfectScoreEmojis || '✨✨✨✨✨✨✨✨✨✨'} | Today's First 10 ${hardMode ? '| Hard Mode ' : ''}| ${dateStr} | https://asmrandle.com`;
      isFirst10 = true;
    }
    if (totalPlayers !== 0) {
      communityResults.style.display = 'block'; // Show if data exists
    }

    // Create header with toggle functionality
    const header = document.createElement('button');
    header.type = 'button';
    header.className = 'community-header';
    header.setAttribute('aria-expanded', 'false');
    header.setAttribute('aria-controls', 'community-content');
    header.onclick = toggleCommunityResults;

    const title = document.createElement('span');
    title.className = 'dropdown-title';
    title.textContent = "Today's Community Results";

    const arrow = document.createElement('span');
    arrow.className = 'toggle-arrow';
    arrow.setAttribute('aria-hidden', 'true');
    arrow.textContent = '▶';

    header.appendChild(title);
    header.appendChild(arrow);
    communityResults.appendChild(header);

    // Create content container
    const content = document.createElement('div');
    content.className = 'community-content dropdown-content';
    content.id = 'community-content';
    content.inert = true;
    const contentBody = document.createElement('div');
    contentBody.className = 'dropdown-content-body';
    content.appendChild(contentBody);

    // Find max count for scaling bars (total of normal + hard mode)
    const totalCounts = counts.map((count, i) => (count || 0) + (hardModeCounts[i] || 0));
    const maxCount = Math.max(...totalCounts, 1); // Ensure at least 1 to avoid division by zero

    // Create bar graph container
    const barGraph = document.createElement('div');
    barGraph.className = 'bar-graph';

    // Create bars for scores 0-10
    for (let i = 0; i < 11; i++) {
      const score = i;
      const normalCount = counts[i] || 0;
      const hardCount = hardModeCounts[i] || 0;
      const totalCount = normalCount + hardCount;
      const percentage = maxCount > 0 ? (totalCount / maxCount) * 100 : 0;

      // Create bar item container
      const barItem = document.createElement('div');
      barItem.className = 'bar-item';

      // Create label
      const barLabel = document.createElement('div');
      barLabel.className = 'bar-label';
      barLabel.textContent = `${score}`;

      // Create bar container
      const barContainer = document.createElement('div');
      barContainer.className = 'bar-container';

      // Create bar fill (total plays)
      const barFill = document.createElement('div');
      // Only apply user color to normal plays if user played normal mode
      const isUserNormalPlay = score === correctCount && !hardMode;
      barFill.className = `bar-fill ${isUserNormalPlay ? 'bar-fill-user' : ''} ${isFirst10 ? 'bar-fill-first10' : ''}`;
      barFill.style.width = `${percentage}%`;

      // Create hard mode fill (purple section at the end)
      if (hardCount > 0 && totalCount > 0) {
        const hardPercentage = (hardCount / totalCount) * 100;
        const hardFill = document.createElement('div');
        // Only apply user color to hard mode plays if user played hard mode
        const isUserHardPlay = score === correctCount && hardMode;
        hardFill.className = `bar-fill-hard ${isUserHardPlay ? 'bar-fill-hard-user' : ''} ${isFirst10 ? 'bar-fill-hard-first10' : ''}`;
        hardFill.style.width = `${hardPercentage}%`;
        barFill.appendChild(hardFill);
      }

      // Create count text
      const barCount = document.createElement('span');
      barCount.className = 'bar-count';
      barCount.textContent = totalCount > 0 ? totalCount.toString() : '';

      // Assemble the bar
      barFill.appendChild(barCount);
      barContainer.appendChild(barFill);
      barItem.appendChild(barLabel);
      barItem.appendChild(barContainer);
      barGraph.appendChild(barItem);
    }

    // Add legend for normal vs hard mode
    const legend = document.createElement('div');
    legend.className = 'mode-legend';

    const normalLegend = document.createElement('div');
    normalLegend.className = 'legend-item';
    const normalColor = document.createElement('div');
    normalColor.className = 'legend-color legend-normal';
    const normalText = document.createElement('span');
    normalText.textContent = 'Normal plays';
    normalLegend.appendChild(normalColor);
    normalLegend.appendChild(normalText);

    const hardLegend = document.createElement('div');
    hardLegend.className = 'legend-item';
    const hardColor = document.createElement('div');
    hardColor.className = 'legend-color legend-hard';
    const hardText = document.createElement('span');
    hardText.textContent = 'Hard mode plays';
    hardLegend.appendChild(hardColor);
    hardLegend.appendChild(hardText);

    const userLegend = document.createElement('div');
    userLegend.className = 'legend-item';
    const userColor = document.createElement('div');
    userColor.className = 'legend-color legend-user';
    const userText = document.createElement('span');
    userText.textContent = 'Your score';
    userLegend.appendChild(userColor);
    userLegend.appendChild(userText);

    legend.appendChild(normalLegend);
    legend.appendChild(hardLegend);
    legend.appendChild(userLegend);

    contentBody.appendChild(legend);

    contentBody.appendChild(barGraph);

    // Add total players count
    const totalDiv = document.createElement('div');
    totalDiv.className = 'total-players';
    let betterThan = 0;
    for (let i = 0; i < correctCount; i++) {
      betterThan += (counts[i] || 0) + (hardModeCounts[i] || 0);
    }
    totalDiv.textContent = `Total players today: ${totalPlayers} | You scored better than ${((betterThan / totalPlayers) * 100).toFixed(2)}% of players`;
    contentBody.appendChild(totalDiv);

    // Append content to community results
    communityResults.appendChild(content);

    const normalModePlayers = counts.reduce((sum, count) => sum + (count || 0), 0);
    const hardModePlayers = hardModeCounts.reduce((sum, count) => sum + (count || 0), 0);

    // Display per-question correct percentages under each pair of cards
    if (questionCounts && totalPlayers > 0) {
      const resultBreakdown = document.getElementById('result-breakdown');
      const resultItems = resultBreakdown ? resultBreakdown.querySelectorAll('.result-item') : [];
      for (let i = 0; i < questionCounts.length; i++) {
        let qCount = questionCounts[i];
        if (qCount === null || !resultItems[i]) continue;
        const playersForMode = hardMode ? hardModePlayers : normalModePlayers;
        const pct =
          playersForMode > 0 ? Math.min(100, ((qCount / playersForMode) * 100).toFixed(1)) : 0;
        const pctDiv = document.createElement('div');
        pctDiv.className = 'question-correct-pct';
        pctDiv.textContent = hardMode
          ? `${pct}% of hard mode players got this question correct`
          : `${pct}% of players got this question correct`;
        resultItems[i].appendChild(pctDiv);
      }
    }
  } catch (error) {
    console.error(error);
    communityResults.textContent = 'Community results are temporarily unavailable.';
    communityResults.style.display = 'block';
  }
}

function toggleCommunityResults() {
  const content = document.getElementById('community-content');
  const header = document.querySelector('#community-results .community-header');

  if (content && header) {
    const expanded = !content.classList.contains('expanded');
    content.classList.toggle('expanded', expanded);
    content.inert = !expanded;
    header.setAttribute('aria-expanded', String(expanded));
    header.querySelector('.toggle-arrow').classList.toggle('expanded', expanded);
  }
}

function showResultBreakdown() {
  const resultBreakdown = document.getElementById('result-breakdown');
  for (let i = 0; i < 10; i++) {
    const correct = resultArray[i];
    const div = document.createElement('div');
    div.className = 'result-item';
    div.classList.add(correct ? 'result-item-winner' : 'result-item-loser');
    div.style.position = 'relative';

    // Create pair number element
    const pairNumber = document.createElement('div');
    pairNumber.className = 'result-pair-number';
    pairNumber.textContent = `#${i + 1}`;
    div.appendChild(pairNumber);

    const card = cardData[i * 2];
    const card2 = cardData[i * 2 + 1];

    // Create first card container
    const card1Container = document.createElement('div');
    card1Container.className = 'result-card';
    const img1 = document.createElement('img');
    img1.src = cardImageUrl(card, false);
    const winner = card.popularity >= card2.popularity;
    if (winner) {
      card1Container.classList.add('result-winner');
    } else {
      card1Container.classList.add('result-loser');
    }
    const overlay1 = document.createElement('div');
    overlay1.className = 'result-popularity-overlay';
    overlay1.textContent = `${floorToDigits(card.popularity, getDigitLength(card, card2))}%`;
    card1Container.appendChild(img1);
    card1Container.appendChild(overlay1);

    // Create second card container
    const card2Container = document.createElement('div');
    card2Container.className = 'result-card';
    const img2 = document.createElement('img');
    img2.src = cardImageUrl(card2, false);
    if (!winner) {
      card2Container.classList.add('result-winner');
    } else {
      card2Container.classList.add('result-loser');
    }
    const overlay2 = document.createElement('div');
    overlay2.className = 'result-popularity-overlay';
    overlay2.textContent = `${floorToDigits(card2.popularity, getDigitLength(card2, card))}%`;
    card2Container.appendChild(img2);
    card2Container.appendChild(overlay2);

    div.appendChild(card1Container);
    div.appendChild(card2Container);
    resultBreakdown.appendChild(div);
  }
}

async function loadCards(type) {
  hardMode = document.querySelector('#hard-mode').checked;
  cardData = [];
  resultArray = [];
  submissionId = null;
  gameStartedAt = null;
  gameStartTime = null;
  gameDurationMs = null;
  currentPair = 0;
  correctCount = 0;
  gameType = 0;
  perfectScoreEmojis = null;
  previewDate = null;
  scoreboard.innerHTML = '';
  gameError.textContent = '';
  mainMenu.style.display = 'none';
  document.getElementById('logo-container').classList.add('is-playing');
  switchToPlayLogo();
  let selectedDate = '';
  try {
    await configPromise;
    selectedDate =
      type === 'daily' && fastModeAvailable ? document.getElementById('preview-date').value : '';
    const game = await api(selectedDate ? '/games/preview' : '/games', {
      method: 'POST',
      body: JSON.stringify(
        selectedDate
          ? { date: selectedDate }
          : type === 'daily'
            ? { mode: 'daily', hardMode }
            : { mode: 'practice' }
      ),
    });
    if (game.date !== (selectedDate || dateStr))
      throw new Error('The daily challenge changed. Reload the page.');
    setLogo(game.logo);
    gameId = game.id;
    gameStartedAt = game.startedAt;
    previewDate = selectedDate || null;
    document.getElementById('preview-date').disabled = true;
    if (type === 'daily') {
      gameType = 1;
      perfectScoreEmojis = game.perfectScoreEmojis;
      // Server-created run used to track abandonment; null when today's run is already completed.
      if (!previewDate && game.submissionId) submissionId = game.submissionId;

      // Resume today's unfinished run: restore the saved picks and keep the original start time and hard mode.
      if (!previewDate && game.answers.length > 0) {
        hardMode = game.hardMode;
        resultArray = game.answers.slice();
        correctCount = resultArray.filter(Boolean).length;
        currentPair = resultArray.length;
        resultToCopy = resultArray.map((isCorrect) => (isCorrect ? '🟩' : '🟥')).join('');
        await fetchAllCardData();
        for (let i = 0; i < 10; i++) {
          const dot = document.createElement('div');
          dot.className = 'dot';
          if (i < currentPair) dot.style.background = resultArray[i] ? '#63a452' : '#af1b02';
          scoreboard.appendChild(dot);
        }
        // Count the time away from the original start so resumed runs match the server's elapsed time.
        gameStartTime = performance.now() - (Date.now() - Date.parse(gameStartedAt));
        showNextPair();
        return;
      }

      // Try to retrieve today's result with device-based lookup first
      let todayResult = previewDate ? null : await getTodayResult();

      if (todayResult) {
        // Successfully retrieved from server
        hardMode = todayResult.hardMode;
        firstTen = todayResult.firstTen;
        resultArray = todayResult.answers;
        submissionId = todayResult.submissionId;
        if (!Array.isArray(todayResult.cards) || todayResult.cards.length !== 20) {
          throw new Error('Invalid completed game card data');
        }
        cardData = todayResult.cards;
        communityDataPromise = fetchCommunityData();
        correctCount = resultArray.filter((item) => item).length;
        resultToCopy = getResultEmojiString();
        resultToCopy += ` ${correctCount}/10`;

        let resultLine = `You have already played today's Asmrandle! Your score was ${correctCount}/10.`;

        // Add speedy indicator if applicable
        if (todayResult.elapsedSeconds !== null && todayResult.elapsedSeconds < 60) {
          resultLine += ` Speedy! ${todayResult.elapsedSeconds.toFixed(1)} seconds!`;
          resultToCopy += ` | 🏃🏻 ${todayResult.elapsedSeconds.toFixed(1)}sec`;
        }

        resultText.textContent = resultLine;
        startCountdown();
        resultToCopy += ` ${hardMode ? '| Hard Mode ' : ''}| ${dateStr} | https://asmrandle.com`;
        gameArea.style.display = 'none';
        result.style.display = 'block';
        scoreHistoryPanel.hidden = false;
        showCommunityResults();
        showResultBreakdown();
        prefetchScoreHistory();
        return;
      }

      // Fall back to cookie-based lookup
      const todayCookie = previewDate ? null : getCookie(`${dateStrSanatized}`);
      if (todayCookie !== null) {
        const cookieParts = todayCookie.split('|');
        hardMode = cookieParts.includes('HM');
        firstTen = cookieParts.includes('FT');
        await fetchAllCardData();
        communityDataPromise = fetchCommunityData();
        resultArray = cookieParts[0].split(',').map((item) => item === 'true');
        if (resultArray.length !== 10) {
          resultArray = Array(10).fill(false);
        }
        correctCount = resultArray.filter((item) => item).length;
        resultToCopy = getResultEmojiString();
        resultToCopy += ` ${correctCount}/10`;
        resultText.textContent = `You have already played today's Asmrandle! Your score was ${correctCount}/10.`;
        startCountdown(); // Start the live countdown timer
        resultToCopy += ` ${hardMode ? '| Hard Mode ' : ''}| ${dateStr} | https://asmrandle.com`;
        gameArea.style.display = 'none';
        result.style.display = 'block';
        scoreHistoryPanel.hidden = false;
        showCommunityResults();
        showResultBreakdown();
        prefetchScoreHistory();
        return;
      }
    }
    await fetchRound(0);
    for (let i = 0; i < 10; i++) {
      const dot = document.createElement('div');
      dot.className = 'dot';
      scoreboard.appendChild(dot);
    }
    gameStartTime = performance.now();
    showNextPair();
  } catch (error) {
    console.error(error);
    mainMenu.style.display = '';
    document.getElementById('logo-container').classList.remove('is-playing');
    document.getElementById('preview-date').disabled = false;
    gameError.textContent =
      selectedDate && error.status === 404
        ? 'No daily run exists for that date.'
        : 'Could not start the game. Please try again or reload the page.';
  }
}

async function saveResults() {
  if (previewDate) {
    copyResultsBtn.style.display = 'none';
    showResults();
    return;
  }
  try {
    const submissionKey = `submission-${dateStrSanatized}-${hardMode ? 1 : 0}-${resultArray.map(Number).join('')}`;
    if (!submissionId) {
      submissionId =
        (gameType === 1 && sessionStorage.getItem(submissionKey)) || crypto.randomUUID();
      if (gameType === 1) sessionStorage.setItem(submissionKey, submissionId);
    }
    const response = await api('/results', {
      method: 'POST',
      body: JSON.stringify({
        mode: gameType === 1 ? 'daily' : 'practice',
        date: dateStr,
        hardMode,
        answers: resultArray,
        submissionId,
        durationMs: gameDurationMs,
        startedAt: gameStartedAt,
      }),
    });
    if (gameType === 1) {
      firstTen = response.firstTen;
      communityDataPromise = fetchCommunityData();
      copyResultsBtn.style.display = 'inline-block';
      setCookie(
        `${dateStrSanatized}`,
        `${resultArray}|${correctCount}${hardMode ? '|HM' : ''}${firstTen ? '|FT' : ''}`,
        30
      ); // Set cookie for 30 days
      sessionStorage.removeItem(submissionKey);
      sessionStorage.removeItem(`submission-${dateStrSanatized}`);
      showResults();
    } else {
      copyResultsBtn.style.display = 'none';
      showResults();
    }
  } catch (error) {
    console.error(error);
    if (error.status === 409) {
      showRetry(
        'The daily challenge changed or this result conflicts with an earlier submission. Reload to continue.',
        () => location.reload(),
        'Reload'
      );
    } else {
      showRetry('Could not save your results.', saveResults);
    }
  }
}

function showRetry(message, action, label = 'Retry') {
  gameArea.innerHTML = '';
  const text = document.createElement('p');
  text.textContent = message;
  const button = document.createElement('button');
  button.textContent = label;
  button.onclick = action;
  gameArea.append(text, button);
}

function showResults() {
  gameArea.style.display = 'none';
  result.style.display = 'block';
  scoreHistoryPanel.hidden = gameType !== 1 || Boolean(previewDate);
  if (previewDate) {
    resultText.textContent = `${previewDate} preview | ${correctCount}/10 correct`;
  } else if (gameType === 1) {
    // Calculate elapsed time
    let elapsedSeconds = null;
    if (gameStartedAt) {
      const startTime = new Date(gameStartedAt).getTime();
      const endTime = new Date().getTime();
      elapsedSeconds = (endTime - startTime) / 1000;
    }

    let resultLine = `${dateStr} | ${correctCount}/10 correct`;

    // Add speedy score if under 60 seconds
    if (elapsedSeconds !== null && elapsedSeconds < 60) {
      resultLine += ` | 🏃🏻 ${elapsedSeconds.toFixed(1)}sec`;
    }

    resultText.textContent = resultLine;
    startCountdown(); // Start the live countdown timer
    resultToCopy = getResultEmojiString();
    resultToCopy += ` ${correctCount}/10`;

    // Add speedy indicator to copied score
    if (elapsedSeconds !== null && elapsedSeconds < 60) {
      resultToCopy += ` | 🏃🏻 ${elapsedSeconds.toFixed(1)}sec`;
    }

    resultToCopy += ` ${hardMode ? '| Hard Mode ' : ''}| ${dateStr} | https://asmrandle.com`;

    showCommunityResults();

    // Show speedy message if applicable
    if (elapsedSeconds !== null && elapsedSeconds < 60) {
      const speedyMsg = document.createElement('div');
      speedyMsg.style.textAlign = 'center';
      speedyMsg.style.marginTop = '1rem';
      speedyMsg.style.marginBottom = '1rem';
      speedyMsg.style.fontSize = '1.2em';
      speedyMsg.textContent = `🏃🏻 Speedy! ${elapsedSeconds.toFixed(1)} seconds!`;
      result.insertBefore(speedyMsg, result.querySelector('#community-results'));
    }
  } else {
    resultText.textContent = `You got ${correctCount}/10 correct.`;
  }
  showResultBreakdown();
  if (gameType === 1 && !previewDate) prefetchScoreHistory();
}

// Runs may assign a specific printing to a card; fall back to the default printing otherwise.
function cardImageUrl(card, useArt) {
  const printing = card.printing ?? {};
  return useArt ? (printing.artImg ?? card.artImg) : (printing.img ?? card.img);
}

// Preload the next round's images so they are ready when the round is shown.
function preloadPair(pair) {
  pair.forEach((card) => {
    if (card) new Image().src = cardImageUrl(card, hardMode);
  });
}

// Slugs such as "rumbling-sentry" become "Rumbling Sentry".
function cardDisplayName(card) {
  return card.name
    .split('-')
    .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
    .join(' ');
}

// Shown in place of a card image that fails to load.
function createCardFallback(card) {
  const fallback = document.createElement('div');
  fallback.className = 'card-fallback';
  fallback.textContent = hardMode ? 'Card image unavailable' : cardDisplayName(card);
  return fallback;
}

function showNextPair() {
  if (currentPair >= 10) {
    saveResults();
    return;
  }

  gameArea.innerHTML = '';
  const card1 = cardData[currentPair * 2];
  const card2 = cardData[currentPair * 2 + 1];

  [card1, card2].forEach((card, i) => {
    const div = document.createElement('div');
    div.className = hardMode ? 'card card-art' : 'card';
    const img = document.createElement('img');
    img.alt = hardMode ? 'Card artwork' : cardDisplayName(card);
    img.onerror = () => img.replaceWith(createCardFallback(card));
    img.src = cardImageUrl(card, hardMode);
    div.appendChild(img);
    if (hardMode) {
      const overlay = document.createElement('div');
      overlay.className = 'flavorOverlay';
      overlay.textContent = `${card.flavorText}`;
      div.appendChild(overlay);
    }
    div.onclick = () => handleChoice(i === 0 ? card1 : card2, i === 0 ? card2 : card1, div);
    gameArea.appendChild(div);
  });
}

async function copyToKeyboard() {
  const copyError = document.getElementById('copy-error');
  copyError.textContent = '';
  copyToast.classList.remove('visible');
  clearTimeout(copyToastTimeout);
  try {
    await navigator.clipboard.writeText(resultToCopy);
  } catch (error) {
    console.error('Failed to copy score:', error);
    copyError.textContent = 'Could not copy your score. Please try again.';
    return;
  }
  copyToast.textContent = 'Results Copied!';
  copyToast.classList.add('visible');
  copyToastTimeout = setTimeout(() => copyToast.classList.remove('visible'), 2000);
  if (submissionId && gameType === 1) {
    try {
      await api('/results/' + submissionId + '/mark-copied', { method: 'POST' });
    } catch (error) {
      console.error('Failed to record copied score:', error);
      copyError.textContent =
        'Your score was copied, but sharing could not be recorded. Please try again.';
    }
  }
}

async function handleChoice(chosen, other, div) {
  gameArea.querySelectorAll('.card').forEach((c) => (c.onclick = null));
  const overlays = [];
  const cards = document.querySelectorAll('.card');

  cards.forEach((c, i) => {
    const overlay = document.createElement('div');
    overlay.className = 'overlay';
    const isChosen =
      (i === 0 && chosen === cardData[currentPair * 2]) ||
      (i === 1 && chosen === cardData[currentPair * 2 + 1]);
    const card = isChosen ? chosen : other;
    const higherPopularity =
      cardData[currentPair * 2].popularity > cardData[currentPair * 2 + 1].popularity;
    const color =
      (higherPopularity && card === cardData[currentPair * 2]) ||
      (!higherPopularity && card === cardData[currentPair * 2 + 1])
        ? 'rgba(0,128,0,0.6)'
        : 'rgba(128,0,0,0.6)';
    overlay.style.background = color;
    overlay.textContent = `${floorToDigits(card.popularity, getDigitLength(card, cardData[currentPair * 2 + (i === 0 ? 1 : 0)]))}%`;
    c.appendChild(overlay);
    overlays.push(overlay);
  });

  const correct = chosen.popularity >= other.popularity;
  scoreboard.children[currentPair].style.background = correct ? '#63a452' : '#af1b02';
  if (correct) {
    correctCount++;
    resultToCopy += '🟩';
    resultArray[currentPair] = true;
  } else {
    resultToCopy += '🟥';
    resultArray[currentPair] = false;
  }

  currentPair++;
  // Progress is best-effort; the final result is still saved on submit.
  if (gameType === 1 && submissionId && !previewDate && currentPair < 10) {
    api(`/results/${submissionId}/rounds`, {
      method: 'POST',
      body: JSON.stringify({ answers: resultArray.slice(0, currentPair) }),
    }).catch(() => {});
  }
  document.getElementById('reveal-status').textContent =
    `Round ${currentPair} of 10: ${correct ? 'correct' : 'incorrect'}. ${correctCount} correct so far.`;
  if (currentPair === 10) {
    gameDurationMs = Math.min(Math.floor(performance.now() - gameStartTime), 2147483647);
  }
  const startWait = Date.now();
  const next = async () => {
    try {
      if (currentPair < 10) {
        await fetchRound(currentPair);
        preloadPair([cardData[currentPair * 2], cardData[currentPair * 2 + 1]]);
      }
      const elapsed = Date.now() - startWait;
      const displayTime =
        fastModeAvailable && document.getElementById('fast-mode').checked ? 200 : 2800;
      setTimeout(
        () => {
          overlays.forEach((o) => o.remove());
          showNextPair();
        },
        Math.max(displayTime - elapsed, 0)
      );
    } catch (error) {
      console.error(error);
      showRetry('Could not load the next cards.', next);
    }
  };
  await next();
}
