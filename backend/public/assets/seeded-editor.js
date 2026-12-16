const seededSlots = [...document.querySelectorAll('.seeded-slot')];
const seededInput = document.getElementById('seeded-card-input');
const seededMessage = document.getElementById('seeded-message');
const seededSuggestions = document.getElementById('playable-cards');
const playableCards = JSON.parse(document.getElementById('eligible-cards-data').textContent).map(
  (card) => ({
    slug: card.slug,
    name: card.name,
    image: card.image_url,
    popularity: (Number(card.inclusion) / Number(card.potential_decks)) * 100,
  })
);
const playableBySlug = new Map(playableCards.map((card) => [card.slug, card]));
const savedCards = new Map(
  JSON.parse(document.getElementById('source-cards-data').textContent).map((card) => [
    card.name,
    card,
  ])
);
const seededValues = seededSlots.map((slot) => slot.querySelector('input').value);
const seededPrintings = seededSlots.map((slot) => {
  const scryfallId = slot.querySelector('[name$="[scryfall_id]"]').value;
  return scryfallId
    ? {
        scryfall_id: scryfallId,
        img: slot.querySelector('[name$="[img]"]').value,
        artImg: slot.querySelector('[name$="[artImg]"]').value,
      }
    : null;
});
const printingDialog = document.getElementById('printing-dialog');
const printingTitle = document.getElementById('printing-title');
const printingStatus = document.getElementById('printing-status');
const printingOptions = document.getElementById('printing-options');
const printingCache = new Map();
let printingIndex = null;

function renderSeededCards() {
  seededSlots.forEach((slot, index) => {
    const slug = seededValues[index];
    const contents = slot.querySelector('.seeded-slot-contents');
    const printing = seededPrintings[index];
    slot.querySelector('input').value = slug;
    slot.querySelector('[name$="[scryfall_id]"]').value = printing?.scryfall_id ?? '';
    slot.querySelector('[name$="[img]"]').value = printing?.img ?? '';
    slot.querySelector('[name$="[artImg]"]').value = printing?.artImg ?? '';
    contents.replaceChildren();
    if (!slug) {
      contents.textContent = 'Empty';
      return;
    }
    const saved = savedCards.get(slug);
    const card =
      playableBySlug.get(slug) ||
      (saved && {
        name: slug,
        image: saved.img,
        popularity: saved.popularity,
      });
    const name = card ? card.name : slug;
    if (card) {
      const drag = document.createElement('div');
      drag.className = 'seeded-drag';
      drag.title = `Drag ${name} to swap positions`;
      const image = document.createElement('img');
      image.src = printing?.img ?? card.image;
      image.alt = name;
      image.draggable = false;
      const popularity = document.createElement('span');
      popularity.className = 'popularity';
      popularity.textContent = `${card.popularity.toFixed(4)}%`;
      popularity.setAttribute('aria-label', `EDHRec inclusion ${card.popularity.toFixed(4)}%`);
      drag.append(image, popularity);
      contents.append(drag);
    } else {
      contents.textContent = name;
    }
    if (!playableBySlug.has(slug)) {
      const warning = document.createElement('div');
      warning.className = 'errors';
      warning.textContent = 'No longer playable; remove this card.';
      contents.append(warning);
    }
    const controls = document.createElement('div');
    controls.className = 'seeded-controls';
    const printingButton = document.createElement('button');
    printingButton.type = 'button';
    printingButton.className = 'seeded-printing';
    printingButton.textContent = '⚙️';
    printingButton.title = 'Choose printing';
    printingButton.setAttribute('aria-label', `Choose printing for ${name}`);
    printingButton.addEventListener('click', () => openPrintingPicker(index));
    const removeButton = document.createElement('button');
    removeButton.type = 'button';
    removeButton.textContent = '×';
    removeButton.setAttribute('aria-label', `Remove ${name}`);
    removeButton.addEventListener('click', () => {
      seededValues[index] = '';
      seededPrintings[index] = null;
      renderSeededCards();
      seededInput.focus();
    });
    controls.append(printingButton, removeButton);
    contents.append(controls);
  });
  seededMessage.textContent = `${seededValues.filter(Boolean).length} of 20 cards selected.`;
}

function swapSeededCards(from, to) {
  [seededValues[from], seededValues[to]] = [seededValues[to], seededValues[from]];
  [seededPrintings[from], seededPrintings[to]] = [seededPrintings[to], seededPrintings[from]];
  renderSeededCards();
}

function shuffleCards(items) {
  for (let i = items.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [items[i], items[j]] = [items[j], items[i]];
  }
}

function organizeSeededCards(mode) {
  const slots = seededValues.map((slug, index) => ({
    slug,
    printing: seededPrintings[index],
    popularity: playableBySlug.get(slug)?.popularity ?? savedCards.get(slug)?.popularity,
  }));
  const selected = slots.filter((card) => card.slug);
  if (mode === 'shuffle' && selected.length === 0) {
    seededMessage.textContent = 'Select at least one card to shuffle.';
    return;
  }
  if (mode !== 'shuffle' && selected.length < 2) {
    seededMessage.textContent = 'Select at least two cards to organize.';
    return;
  }
  const cards = mode === 'shuffle' ? slots : selected;
  if (mode === 'shuffle') {
    shuffleCards(cards);
  } else {
    if (cards.some((card) => !Number.isFinite(card.popularity))) {
      seededMessage.textContent = 'Cannot organize cards without inclusion percentages.';
      return;
    }
    cards.sort((a, b) => a.popularity - b.popularity);
    if (mode === 'easy') {
      const paired = [];
      let low = 0;
      let high = cards.length - 1;
      while (low <= high) {
        paired.push(cards[low++]);
        if (low <= high) paired.push(cards[high--]);
      }
      cards.splice(0, cards.length, ...paired);
    } else if (cards.length % 2) {
      let bestIndex = 0;
      let bestDifference = Infinity;
      // In sorted order, an optimal unpaired card has an even index.
      for (let index = 0; index < cards.length; index += 2) {
        const paired = cards.filter((_, i) => i !== index);
        let difference = 0;
        for (let i = 0; i < paired.length; i += 2) {
          difference += paired[i + 1].popularity - paired[i].popularity;
        }
        if (difference < bestDifference) {
          bestDifference = difference;
          bestIndex = index;
        }
      }
      cards.push(cards.splice(bestIndex, 1)[0]);
    }
    const unpaired = cards.length % 2 ? cards.pop() : null;
    const pairs = [];
    for (let i = 0; i < cards.length; i += 2) {
      pairs.push([cards[i], cards[i + 1]]);
    }
    shuffleCards(pairs);
    cards.splice(0, cards.length, ...pairs.flat());
    if (unpaired) cards.push(unpaired);
  }
  seededSlots.forEach((slot, index) => {
    seededValues[index] = cards[index]?.slug ?? '';
    seededPrintings[index] = cards[index]?.printing ?? null;
  });
  renderSeededCards();
}

for (const mode of ['shuffle', 'easy', 'hard']) {
  document
    .getElementById(`seeded-${mode}`)
    .addEventListener('click', () => organizeSeededCards(mode));
}

async function openPrintingPicker(index) {
  const slug = seededValues[index];
  printingIndex = index;
  printingTitle.textContent = `Choose a printing of ${playableBySlug.get(slug)?.name ?? slug}`;
  printingOptions.replaceChildren();
  printingStatus.textContent = 'Loading printings…';
  printingDialog.showModal();
  let printings = printingCache.get(slug);
  try {
    if (!printings) {
      const response = await fetch(`/admin/cards/${encodeURIComponent(slug)}/printings`, {
        headers: { Accept: 'application/json' },
      });
      if (!response.ok) throw new Error(`Request failed with ${response.status}`);
      printings = (await response.json()).printings;
      printingCache.set(slug, printings);
    }
  } catch (error) {
    console.error('Unable to load printings:', error);
    if (printingIndex === index)
      printingStatus.textContent = 'Could not load printings. Please try again.';
    return;
  }
  if (printingIndex !== index || !printingDialog.open) return;
  printingStatus.textContent = printings.length ? '' : 'No printings found for this card.';
  for (const printing of printings) {
    const label = `${printing.set_name} #${printing.collector_number}`;
    const option = document.createElement('button');
    option.type = 'button';
    option.className = 'printing-option';
    option.setAttribute(
      'aria-pressed',
      String(seededPrintings[index]?.scryfall_id === printing.scryfall_id)
    );
    const image = document.createElement('img');
    image.src = printing.img;
    image.alt = '';
    image.loading = 'lazy';
    const text = document.createElement('span');
    text.textContent = label;
    option.append(image, text);
    option.addEventListener('click', () => choosePrinting(index, printing));
    printingOptions.append(option);
  }
}

function choosePrinting(index, printing) {
  seededPrintings[index] = printing
    ? {
        scryfall_id: printing.scryfall_id,
        img: printing.img,
        artImg: printing.artImg,
      }
    : null;
  printingIndex = null;
  printingDialog.close();
  renderSeededCards();
  seededSlots[index].querySelector('.seeded-printing')?.focus();
}

document
  .getElementById('printing-default')
  .addEventListener('click', () => choosePrinting(printingIndex, null));
document.getElementById('printing-close').addEventListener('click', () => printingDialog.close());
printingDialog.addEventListener('close', () => {
  printingIndex = null;
});

function findPlayableCards(name) {
  const search = name.trim().toLowerCase();
  return playableCards.filter((card) => card.name.toLowerCase() === search);
}

let activeSuggestion = -1;

function closeSeededSuggestions() {
  seededSuggestions.hidden = true;
  seededInput.setAttribute('aria-expanded', 'false');
  seededInput.removeAttribute('aria-activedescendant');
  activeSuggestion = -1;
}

function updateSeededSuggestions() {
  const search = seededInput.value.trim().toLowerCase();
  const matches = search
    ? playableCards.filter((card) => card.name.toLowerCase().includes(search)).slice(0, 50)
    : [];
  const options = document.createDocumentFragment();
  matches.forEach((card, index) => {
    const option = document.createElement('li');
    option.id = `card-suggestion-${index}`;
    option.setAttribute('role', 'option');
    option.setAttribute('aria-selected', 'false');
    option.tabIndex = -1;
    option.textContent = card.name;
    options.append(option);
  });
  seededSuggestions.replaceChildren(options);
  closeSeededSuggestions();
  if (matches.length) {
    seededSuggestions.hidden = false;
    seededInput.setAttribute('aria-expanded', 'true');
  }
}

function selectSeededSuggestion(option) {
  seededInput.value = option.textContent;
  addSeededCard();
}

function addSeededCard() {
  const matches = findPlayableCards(seededInput.value);
  if (matches.length !== 1) {
    seededMessage.textContent = 'Choose a playable card from the suggestions.';
  } else if (seededValues.includes(matches[0].slug)) {
    seededMessage.textContent = 'That card is already selected.';
  } else if (!seededValues.includes('')) {
    seededMessage.textContent = 'All 20 slots are filled. Remove a card first.';
  } else {
    seededValues[seededValues.indexOf('')] = matches[0].slug;
    seededInput.value = '';
    seededSuggestions.replaceChildren();
    renderSeededCards();
  }
  closeSeededSuggestions();
  seededInput.focus();
}

const bulkDialog = document.getElementById('seeded-bulk-dialog');
const bulkInput = document.getElementById('seeded-bulk-input');
const bulkErrors = document.getElementById('seeded-bulk-errors');
document.getElementById('seeded-bulk-open').addEventListener('click', () => {
  bulkDialog.showModal();
  bulkInput.focus();
});
document.getElementById('seeded-bulk-cancel').addEventListener('click', () => bulkDialog.close());
bulkInput.addEventListener('input', () => bulkErrors.replaceChildren());
const bulkSave = document.getElementById('seeded-bulk-save');
const bulkCancel = document.getElementById('seeded-bulk-cancel');
bulkDialog.addEventListener('cancel', (event) => {
  if (bulkSave.disabled) event.preventDefault();
});
bulkSave.addEventListener('click', async () => {
  const remaining = [];
  bulkErrors.replaceChildren();
  bulkSave.disabled = true;
  bulkCancel.disabled = true;
  bulkInput.disabled = true;
  for (const line of bulkInput.value.split(/\r?\n/)) {
    const text = line.trim();
    if (!text) continue;
    const printingMatch = text.match(/^(.+?)\s+\(([a-z0-9]+)\)\s+(\S+)$/i);
    let matches = findPlayableCards(text);
    const requestedPrinting = matches.length === 0 && printingMatch;
    if (requestedPrinting) matches = findPlayableCards(printingMatch[1]);
    if (matches.length === 0) {
      remaining.push(line);
      continue;
    }
    let error;
    if (matches.length > 1) {
      error = 'matches multiple playable cards';
    } else if (seededValues.includes(matches[0].slug)) {
      error = 'already selected';
    } else if (!seededValues.includes('')) {
      error = 'no empty slots remain';
    } else {
      let printing = null;
      if (requestedPrinting) {
        try {
          const [, , set, number] = printingMatch;
          const response = await fetch(
            `/admin/cards/${encodeURIComponent(matches[0].slug)}/printings/${encodeURIComponent(set)}/${encodeURIComponent(number)}`,
            { headers: { Accept: 'application/json' } }
          );
          if (response.status === 404) {
            error = 'printing not found for this card';
          } else {
            if (!response.ok) throw new Error(`Request failed with ${response.status}`);
            printing = (await response.json()).printing;
            if (!printing?.scryfall_id || !printing.img || !printing.artImg)
              throw new Error('Invalid printing response');
          }
        } catch (exception) {
          console.error('Unable to load printing:', exception);
          error = 'could not load printing; please try again';
        }
      }
      if (!error) {
        const index = seededValues.indexOf('');
        seededValues[index] = matches[0].slug;
        seededPrintings[index] = printing;
        continue;
      }
    }
    remaining.push(line);
    const item = document.createElement('li');
    item.textContent = `${text}: ${error}.`;
    bulkErrors.append(item);
  }
  bulkInput.value = remaining.join('\n');
  renderSeededCards();
  bulkSave.disabled = false;
  bulkCancel.disabled = false;
  bulkInput.disabled = false;
  if (remaining.length) bulkInput.focus();
  else bulkDialog.close();
});

seededInput.addEventListener('input', updateSeededSuggestions);
seededInput.addEventListener('focus', updateSeededSuggestions);
seededSuggestions.addEventListener('mousedown', (event) => event.preventDefault());
seededSuggestions.addEventListener('click', (event) => {
  const option = event.target.closest('[role="option"]');
  if (option) selectSeededSuggestion(option);
});
let suggestionPointerDown = false;
document.addEventListener('pointerdown', () => {
  suggestionPointerDown = true;
});
document.addEventListener('pointerup', () => {
  suggestionPointerDown = false;
});
document.addEventListener('pointercancel', () => {
  suggestionPointerDown = false;
});
document.addEventListener('click', (event) => {
  if (event.target !== seededInput && !seededSuggestions.contains(event.target))
    closeSeededSuggestions();
});
document.addEventListener('focusin', (event) => {
  if (
    !suggestionPointerDown &&
    event.target !== seededInput &&
    !seededSuggestions.contains(event.target)
  )
    closeSeededSuggestions();
});
document.getElementById('seeded-fill-missing').addEventListener('click', () => {
  const missing = seededValues.filter((value) => !value).length;
  if (!missing) {
    seededMessage.textContent = 'All 20 slots are already filled.';
    return;
  }
  const selected = new Set(seededValues);
  const candidates = playableCards.filter((card) => !selected.has(card.slug));
  if (candidates.length < missing) {
    seededMessage.textContent =
      'Not enough distinct playable cards are available to fill the missing slots.';
    return;
  }
  for (let i = 0; i < missing; i++) {
    const randomIndex = i + Math.floor(Math.random() * (candidates.length - i));
    [candidates[i], candidates[randomIndex]] = [candidates[randomIndex], candidates[i]];
    seededValues[seededValues.indexOf('')] = candidates[i].slug;
  }
  renderSeededCards();
  seededMessage.textContent = `Filled ${missing} missing ${missing === 1 ? 'slot' : 'slots'} with random cards.`;
});
seededInput.addEventListener('keydown', (event) => {
  if (event.isComposing) return;
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    if (seededSuggestions.hidden) updateSeededSuggestions();
    const options = seededSuggestions.children;
    if (!options.length || seededSuggestions.hidden) return;
    event.preventDefault();
    if (activeSuggestion >= 0) options[activeSuggestion].setAttribute('aria-selected', 'false');
    activeSuggestion =
      event.key === 'ArrowDown'
        ? (activeSuggestion + 1) % options.length
        : activeSuggestion < 0
          ? options.length - 1
          : (activeSuggestion - 1 + options.length) % options.length;
    const option = options[activeSuggestion];
    option.setAttribute('aria-selected', 'true');
    seededInput.setAttribute('aria-activedescendant', option.id);
    option.scrollIntoView({ block: 'nearest' });
  } else if (event.key === 'Escape' && !seededSuggestions.hidden) {
    event.preventDefault();
    closeSeededSuggestions();
  } else if (event.key === 'Tab') {
    closeSeededSuggestions();
  } else if (event.key === 'Enter') {
    event.preventDefault();
    if (!seededSuggestions.hidden && activeSuggestion >= 0) {
      selectSeededSuggestion(seededSuggestions.children[activeSuggestion]);
    } else {
      addSeededCard();
    }
  }
});
document.querySelector('.seeded-form').addEventListener('submit', (event) => {
  if (
    seededValues.some((value) => !value || !playableBySlug.has(value)) ||
    new Set(seededValues).size !== 20
  ) {
    event.preventDefault();
    seededMessage.textContent = 'Select 20 distinct playable cards before saving.';
    seededInput.focus();
  }
});

let seededDrag = null;
document.getElementById('seeded-pairs').addEventListener('pointerdown', (event) => {
  const image = event.target.closest('.seeded-drag');
  if (!image || seededDrag || event.button !== 0) return;
  event.preventDefault();
  const rect = image.getBoundingClientRect();
  seededDrag = {
    pointerId: event.pointerId,
    image,
    from: Number(image.closest('.seeded-slot').dataset.index),
    x: event.clientX,
    y: event.clientY,
    width: rect.width,
    target: null,
    ghost: null,
    frame: null,
  };
  image.setPointerCapture(event.pointerId);
});
function updateSeededDragTarget() {
  seededDrag.target?.classList.remove('is-target');
  seededDrag.target = document
    .elementFromPoint(seededDrag.x, seededDrag.y)
    ?.closest('.seeded-slot');
  seededDrag.target?.classList.add('is-target');
}
function scrollSeededDrag() {
  if (!seededDrag || !seededDrag.ghost) return;
  const edge = 64;
  const speed = seededDrag.y < edge ? -12 : seededDrag.y > window.innerHeight - edge ? 12 : 0;
  if (speed) {
    window.scrollBy(0, speed);
    updateSeededDragTarget();
  }
  seededDrag.frame = requestAnimationFrame(scrollSeededDrag);
}
document.getElementById('seeded-pairs').addEventListener('pointermove', (event) => {
  if (!seededDrag || event.pointerId !== seededDrag.pointerId) return;
  if (
    !seededDrag.ghost &&
    Math.hypot(event.clientX - seededDrag.x, event.clientY - seededDrag.y) > 5
  ) {
    seededDrag.ghost = seededDrag.image.cloneNode(true);
    seededDrag.ghost.classList.add('seeded-ghost');
    seededDrag.ghost.style.width = `${seededDrag.width}px`;
    document.body.append(seededDrag.ghost);
    seededDrag.frame = requestAnimationFrame(scrollSeededDrag);
  }
  if (!seededDrag.ghost) return;
  seededDrag.x = event.clientX;
  seededDrag.y = event.clientY;
  seededDrag.ghost.style.left = `${seededDrag.x - seededDrag.width / 2}px`;
  seededDrag.ghost.style.top = `${seededDrag.y - 30}px`;
  updateSeededDragTarget();
});
function finishSeededDrag(event, cancelled = false) {
  if (!seededDrag || event.pointerId !== seededDrag.pointerId) return;
  const from = seededDrag.from;
  const to = seededDrag.ghost && seededDrag.target ? Number(seededDrag.target.dataset.index) : null;
  seededDrag.target?.classList.remove('is-target');
  seededDrag.ghost?.remove();
  cancelAnimationFrame(seededDrag.frame);
  seededDrag = null;
  if (!cancelled && to !== null && from !== to) swapSeededCards(from, to);
}
document.getElementById('seeded-pairs').addEventListener('pointerup', finishSeededDrag);
document
  .getElementById('seeded-pairs')
  .addEventListener('pointercancel', (event) => finishSeededDrag(event, true));
document
  .getElementById('seeded-pairs')
  .addEventListener('lostpointercapture', (event) => finishSeededDrag(event, true));
renderSeededCards();
document.getElementById('seeded-save').disabled = false;
