(function(){
  const filters = document.querySelector('.profile-event-filters');
  const grid = document.getElementById('profileEventsGrid');
  const counter = document.getElementById('profileEventsCount');
  const empty = document.getElementById('profileEventsEmpty');
  if(!filters || !grid || !counter || !empty) return;

  const months = ['янв', 'фев', 'мар', 'апр', 'май', 'июн', 'июл', 'авг', 'сен', 'окт', 'ноя', 'дек'];
  const typeColors = {
    scientific: '#0643f0',
    sport: '#16a34a',
    public: '#f59e0b',
    creative: '#a855f7',
    city: '#ef4444',
    other: '#64748b'
  };
  let events = [];
  let eventTypes = [];
  let activeType = 'all';
  let loadError = false;

  function categoryFor(type){
    const value = (type || '').toLocaleLowerCase('ru');
    if(value.includes('науч')) return 'scientific';
    if(value.includes('спорт')) return 'sport';
    if(value.includes('обще') || value.includes('государ')) return 'public';
    if(value.includes('твор')) return 'creative';
    if(value.includes('город')) return 'city';
    return 'other';
  }

  function element(tag, className, text){
    const node = document.createElement(tag);
    if(className) node.className = className;
    if(text !== undefined) node.textContent = text;
    return node;
  }

  function createCard(event){
    const category = categoryFor(event.type);
    const card = element('article', 'event-card-block');
    card.dataset.eventType = category;

    const meta = element('div', 'event-card-meta');
    const dateTime = element('time', 'event-card-when');
    const date = new Date(`${event.date}T00:00:00`);
    if(!Number.isNaN(date.getTime())){
      dateTime.dateTime = event.date + (event.startTime ? `T${event.startTime}` : '');
      const day = element('span', 'event-card-day');
      day.append(element('b', '', String(date.getDate())), element('i', '', months[date.getMonth()]));
      dateTime.append(day);
    }
    if(event.startTime){
      const time = element('span', 'event-card-time');
      time.append(element('small', '', 'Начало'), element('b', '', event.startTime.slice(0, 5)));
      dateTime.append(time);
    }
    meta.append(dateTime, element('div', `event-card-type event-type-${category}`, event.type || 'Тип не указан'));
    card.append(meta);

    card.append(
      element('div', 'event-card-title', event.title || 'Без названия'),
      element('div', 'event-card-level', event.level || 'Уровень не указан')
    );
    if(event.roles){
      card.append(element('p', 'event-card-role', `Ваша роль: ${event.roles}`));
    }

    const footer = element('div', 'event-card-footer');
    const details = element('a', 'event-card-link', 'Подробнее');
    details.href = `../pages/event.php?id=${encodeURIComponent(event.id)}`;
    footer.append(details);
    card.append(footer);
    return card;
  }

  function renderFilters(){
    const buttons = [['all', 'Все'], ...eventTypes.map(type => [type.name, type.name])];
    filters.replaceChildren();
    buttons.forEach(([key, label], index) => {
      const button = element('button', `filter-chip${index === 0 ? ' filter-chip-active' : ''}`, label);
      button.type = 'button';
      button.dataset.filter = key;
      if(key !== 'all') button.style.setProperty('--chip-color', typeColors[categoryFor(key)] || typeColors.other);
      button.setAttribute('aria-pressed', String(index === 0));
      button.append(element('span', 'filter-chip-count', '0'));
      filters.append(button);
    });
  }

  function applyFilter(type){
    activeType = type;
    const visible = events.filter(event => type === 'all' || event.type === type);
    grid.replaceChildren(...visible.map(createCard));
    filters.querySelectorAll('.filter-chip').forEach(button => {
      const selected = button.dataset.filter === type;
      button.classList.toggle('filter-chip-active', selected);
      button.setAttribute('aria-pressed', String(selected));
      const filterType = button.dataset.filter;
      const amount = filterType === 'all'
        ? events.length
        : events.filter(event => event.type === filterType).length;
      const count = button.querySelector('.filter-chip-count');
      if(count) count.textContent = String(amount);
    });
    counter.textContent = loadError
      ? 'Не удалось загрузить мероприятия'
      : `Всего мероприятий: ${visible.length}`;
    empty.textContent = loadError
      ? 'Не удалось загрузить список мероприятий. Обновите страницу и попробуйте снова.'
      : events.length ? 'Мероприятий этого типа пока нет' : 'Вы пока не добавлены ни в одно мероприятие.';
    empty.hidden = visible.length > 0;
  }

  filters.addEventListener('click', event => {
    const button = event.target.closest('.filter-chip');
    if(button) applyFilter(button.dataset.filter);
  });
  window.addEventListener('studprofile:loaded', event => {
    loadError = false;
    events = Array.isArray(event.detail.events) ? event.detail.events : [];
    eventTypes = Array.isArray(event.detail.eventTypes) ? event.detail.eventTypes : [];
    renderFilters();
    applyFilter('all');
  });
  window.addEventListener('studprofile:error', () => {
    loadError = true;
    events = [];
    eventTypes = [];
    renderFilters();
    applyFilter('all');
  });
  if(window.StudProfile){
    events = Array.isArray(window.StudProfile.events) ? window.StudProfile.events : [];
    eventTypes = Array.isArray(window.StudProfile.eventTypes) ? window.StudProfile.eventTypes : [];
    renderFilters();
    applyFilter(activeType);
  }
})();
