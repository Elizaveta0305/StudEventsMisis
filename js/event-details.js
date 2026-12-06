(function(){
  const apiUrl = '../api/events.php';
  const roleLabels = {
    organizers: 'Организаторы',
    volunteers: 'Волонтёры',
    participants: 'Участники'
  };
  const roleAliases = {
    'Организаторы': 'organizers',
    'Волонтёры': 'volunteers',
    'Участники': 'participants'
  };
  let eventTypes = [];
  let eventLevels = [];

  function normalizeName(value){
    return String(value || '').trim().replace(/\s+/g, ' ').toLocaleLowerCase('ru');
  }

  function normalizeTimeValue(value){
    const time = String(value || '').trim();
    return /^[-–—−]$/.test(time) ? '' : time;
  }

  function formatTimeValue(value){
    return normalizeTimeValue(value) || 'Не указано';
  }

  function getEventTypeClass(type){
    return {
      'Научное': 'event-type-scientific',
      'Общественное': 'event-type-public',
      'Спортивное': 'event-type-sport',
      'Творческое': 'event-type-creative'
    }[type] || '';
  }

  async function requestEvent(method = 'GET', body = null, id = null, resource = ''){
    const url = new URL(apiUrl, window.location.href);
    if(id !== null) url.searchParams.set('id', id);
    if(resource) url.searchParams.set('resource', resource);
    const headers = { Accept: 'application/json' };
    if(body !== null) headers['Content-Type'] = 'application/json';
    if(method !== 'GET') headers['X-CSRF-Token'] = window.StudAuth?.csrfToken || '';
    const response = await fetch(url, {
      method,
      credentials: 'same-origin',
      headers,
      body: body === null ? undefined : JSON.stringify(body)
    });
    const result = await response.json().catch(() => ({}));
    if(!response.ok) throw new Error(result.error || 'Не удалось выполнить запрос к мероприятию.');
    return result;
  }

  function formatDate(dateValue){
    if(!dateValue) return 'Не указана';
    const parts = dateValue.split('-').map(Number);
    if(parts.length !== 3 || parts.some(Number.isNaN)) return dateValue;
    return new Date(parts[0], parts[1] - 1, parts[2]).toLocaleDateString('ru-RU', {
      day: 'numeric',
      month: 'long',
      year: 'numeric'
    });
  }

  function formatFileSize(bytes){
    if(bytes < 1024) return `${bytes} Б`;
    const kb = bytes / 1024;
    if(kb < 1024) return `${Math.round(kb)} КБ`;
    return `${(kb / 1024).toFixed(1).replace('.', ',')} МБ`;
  }

  function getFileBadgeExt(filename){
    const parts = String(filename || '').split('.');
    const rawExt = parts.length > 1 ? parts.pop().toUpperCase() : 'FILE';
    if(rawExt === 'DOC' || rawExt === 'DOCX' || rawExt === 'WORD') return 'W';
    return rawExt.slice(0, 4);
  }

  function normalizeRoles(event){
    const source = event.roles || event.studentsByRole || event.students || {};
    if(Array.isArray(source)) return { organizers: [], volunteers: [], participants: [] };

    return Object.entries(source).reduce((roles, [key, people]) => {
      const role = roleLabels[key] ? key : roleAliases[key];
      if(role) roles[role] = Array.isArray(people) ? people : [];
      return roles;
    }, { organizers: [], volunteers: [], participants: [] });
  }

  function getDisplayDate(dateElement, event){
    return event.dateISO || event.date || dateElement.dataset.dateIso || '';
  }

  function renderPeople(roleElement, people){
    const list = roleElement.querySelector('[data-role-list]');
    const count = roleElement.querySelector('h3 span');
    list.replaceChildren();

    if(!Array.isArray(people) || people.length === 0){
      const empty = document.createElement('li');
      empty.className = 'event-role-empty';
      empty.textContent = 'Список пока не заполнен';
      list.appendChild(empty);
      count.textContent = '0';
      return;
    }

    people.forEach(person => {
      if(!person || typeof person !== 'object' || !person.name) return;
      const item = document.createElement('li');
      item.className = 'event-person';

      const initials = document.createElement('span');
      initials.className = 'event-person-avatar';
      initials.setAttribute('aria-hidden', 'true');
      initials.textContent = person.initials || person.name.trim().split(/\s+/).slice(0, 2).map(part => part[0]).join('').toLocaleUpperCase('ru');

      const details = document.createElement('span');
      details.className = 'event-person-details';
      const name = document.createElement('strong');
      name.textContent = person.name;
      const group = document.createElement('small');
      group.textContent = person.group || '';
      details.append(name, group);
      item.append(initials, details);
      list.appendChild(item);
    });

    count.textContent = String(list.children.length);
  }

  function createControl(field, value){
    const control = field === 'description' ? document.createElement('textarea') : document.createElement('input');
    control.className = 'event-inline-control';
    control.dataset.eventEditor = field;

    if(field === 'type' || field === 'level'){
      const select = document.createElement('select');
      select.className = control.className;
      select.dataset.eventEditor = field;
      const availableChoices = field === 'type' ? eventTypes : eventLevels;
      const choices = [...new Set([...availableChoices, value].filter(Boolean))];
      choices.forEach(choice => {
        const option = document.createElement('option');
        option.value = choice;
        option.textContent = choice;
        select.appendChild(option);
      });
      select.value = value;
      return select;
    }

    if(field === 'description'){
      control.rows = 4;
      control.value = value || '';
    }else{
      control.type = field === 'date' ? 'date' : 'text';
      control.value = value || '';
    }

    return control;
  }

  document.addEventListener('DOMContentLoaded', () => {
    const documentCard = document.querySelector('#eventDocument');
    if(!documentCard) return;

    const eventId = documentCard.dataset.eventId;
    let currentEvent = {
      id: eventId,
      dateISO: '',
      roles: { organizers: [], volunteers: [], participants: [] },
      orderFile: null
    };

    let studentDirectory = [];
    const roleEditors = new Map();

    const title = documentCard.querySelector('[data-event-title]');
    const type = documentCard.querySelector('[data-event-type]');
    const level = documentCard.querySelector('[data-event-level]');
    const date = documentCard.querySelector('[data-event-date]');
    const startTime = documentCard.querySelector('[data-event-start-time]');
    const endTime = documentCard.querySelector('[data-event-end-time]');
    const location = documentCard.querySelector('[data-event-location]');
    const signer = documentCard.querySelector('[data-event-signer]');
    const description = documentCard.querySelector('[data-event-description]');
    const descriptionSection = documentCard.querySelector('[data-event-description-section]');
    const descriptionEditOption = documentCard.querySelector('[data-description-edit-option]');
    const descriptionHiddenInput = documentCard.querySelector('[data-description-hidden]');
    const editButton = document.querySelector('#eventEditButton');
    const saveButton = document.querySelector('#eventSaveButton');
    const cancelButton = document.querySelector('#eventCancelButton');

    const memoNameEl = documentCard.querySelector('[data-event-memo-name]');
    const memoMetaEl = documentCard.querySelector('[data-event-memo-meta]');
    const memoDownloadEl = documentCard.querySelector('[data-event-memo-download]');

    const orderCard = documentCard.querySelector('[data-event-order-card]');
    const orderExtEl = orderCard?.querySelector('[data-event-order-ext]');
    const orderNameEl = orderCard?.querySelector('[data-event-order-name]');
    const orderMetaEl = orderCard?.querySelector('[data-event-order-meta]');
    const orderDownloadEl = orderCard?.querySelector('[data-event-order-download]');
    const orderEditActions = orderCard?.querySelector('[data-order-edit-actions]');
    const orderInput = orderCard?.querySelector('[data-event-order-input]');
    const orderBtnText = orderCard?.querySelector('[data-event-order-btn-text]');
    const orderRemoveBtn = orderCard?.querySelector('[data-event-order-remove]');

    let draftOrderFile = null;

    const fields = {
      title: title,
      type: type,
      level: level,
      date: date,
      startTime: startTime,
      endTime: endTime,
      location: location,
      signer: signer,
      description: description
    };

    function renderMemoName(eventTitle, storedName = ''){
      const cleanTitle = (eventTitle || 'Мероприятие').trim();
      const memoFileName = storedName || `Служебная записка — ${cleanTitle}.docx`;
      if(memoNameEl) memoNameEl.textContent = memoFileName;
      if(memoDownloadEl) memoDownloadEl.setAttribute('download', memoFileName);
    }

    function renderOrderCard(orderFile, isEditing){
      if(!orderCard) return;

      if(!orderFile && !isEditing){
        orderCard.hidden = true;
        return;
      }

      orderCard.hidden = false;

      if(orderFile){
        if(orderExtEl) orderExtEl.textContent = orderFile.ext || getFileBadgeExt(orderFile.name);
        if(orderNameEl) orderNameEl.textContent = orderFile.name;
        if(orderMetaEl){
          const status = isEditing && orderFile.isDraft
            ? 'Новый приказ (сохраните изменения)'
            : 'Приказ о мероприятии · Доступен для скачивания';
          orderMetaEl.textContent = `${orderFile.size || ''} · ${status}`.replace(/^ · /, '');
        }
        if(orderDownloadEl){
          orderDownloadEl.href = orderFile.url || '#';
          orderDownloadEl.setAttribute('download', orderFile.name);
          orderDownloadEl.hidden = isEditing;
        }
        if(orderBtnText) orderBtnText.textContent = 'Заменить приказ';
        if(orderRemoveBtn) orderRemoveBtn.hidden = false;
      }else{
        if(orderExtEl) orderExtEl.textContent = '—';
        if(orderNameEl) orderNameEl.textContent = 'Приказ не прикреплён';
        if(orderMetaEl) orderMetaEl.textContent = 'Прикрепите файл приказа (PDF, DOC, DOCX), если он требуется';
        if(orderDownloadEl) orderDownloadEl.hidden = true;
        if(orderBtnText) orderBtnText.textContent = 'Загрузить приказ';
        if(orderRemoveBtn) orderRemoveBtn.hidden = true;
      }

      if(orderEditActions){
        orderEditActions.hidden = !isEditing;
      }
    }

    function renderEvent(event){
      title.textContent = event.title || 'Мероприятие';
      type.className = `event-document-type ${getEventTypeClass(event.type)}`.trim();
      type.textContent = event.type || 'Тип не указан';
      level.className = 'event-level-tag';
      level.textContent = event.level || 'Уровень не указан';
      date.textContent = formatDate(getDisplayDate(date, event));
      date.dataset.dateIso = getDisplayDate(date, event);
      startTime.textContent = formatTimeValue(event.startTime ?? event.time);
      endTime.textContent = formatTimeValue(event.endTime);
      location.textContent = event.location || 'Не указано';
      signer.textContent = event.signer || 'Не указан';
      description.textContent = event.description || 'Описание пока не добавлено.';
      descriptionSection.hidden = Boolean(event.descriptionHidden);
      document.title = `${title.textContent} · Мероприятие`;

      const cover = documentCard.querySelector('[data-event-cover]');
      if(event.cover){
        const image = document.createElement('img');
        image.src = event.cover;
        image.alt = `Обложка: ${title.textContent}`;
        cover.replaceChildren(image);
      }else{
        const placeholder = document.createElement('div');
        placeholder.className = 'event-cover-placeholder';
        placeholder.setAttribute('role', 'img');
        placeholder.setAttribute('aria-label', 'Обложка мероприятия не добавлена');
        const placeholderText = document.createElement('span');
        placeholderText.textContent = 'Обложка мероприятия';
        placeholder.appendChild(placeholderText);
        cover.replaceChildren(placeholder);
      }

      documentCard.querySelectorAll('[data-event-role]').forEach(roleElement => {
        renderPeople(roleElement, event.roles?.[roleElement.dataset.eventRole]);
      });

      renderMemoName(event.title, event.serviceMemo?.name);
      if(memoMetaEl){
        memoMetaEl.textContent = event.serviceMemo
          ? `${event.serviceMemo.size || ''} · Служебная записка сохранена в базе данных`.replace(/^ · /, '')
          : 'Служебная записка · Формируется автоматически из данных мероприятия';
      }
      if(memoDownloadEl){
        memoDownloadEl.href = event.serviceMemo?.url || '#';
        memoDownloadEl.hidden = false;
      }

      renderOrderCard(event.orderFile, false);
    }

    function setEditing(isEditing){
      documentCard.classList.toggle('event-document-editing', isEditing);
      editButton.hidden = isEditing;
      saveButton.hidden = !isEditing;
      cancelButton.hidden = !isEditing;
      descriptionEditOption.hidden = !isEditing;

      if(!isEditing){
        if(orderInput) orderInput.value = '';
        draftOrderFile = null;
        documentCard.querySelectorAll('[data-role-editor]').forEach(editor => editor.remove());
        documentCard.querySelectorAll('[data-role-list]').forEach(list => list.hidden = false);
        renderEvent(currentEvent);
        return;
      }

      draftOrderFile = currentEvent.orderFile ? { ...currentEvent.orderFile, isDraft: false } : null;

      renderMemoName(currentEvent.title, currentEvent.serviceMemo?.name);
      if(memoMetaEl){
        memoMetaEl.textContent = 'Служебная записка · Обновится автоматически при сохранении изменений';
      }
      if(memoDownloadEl){
        memoDownloadEl.hidden = false;
      }
      renderOrderCard(draftOrderFile, true);

      descriptionSection.hidden = false;
      descriptionHiddenInput.checked = Boolean(currentEvent.descriptionHidden);
      descriptionHiddenInput.onchange = () => {
        const editor = descriptionSection.querySelector('[data-event-editor="description"]');
        if(editor) editor.disabled = descriptionHiddenInput.checked;
      };

      const values = {
        title: currentEvent.title,
        type: currentEvent.type,
        level: currentEvent.level,
        date: getDisplayDate(date, currentEvent),
        startTime: currentEvent.startTime ?? currentEvent.time,
        endTime: currentEvent.endTime,
        location: currentEvent.location,
        signer: currentEvent.signer,
        description: currentEvent.description
      };

      Object.entries(fields).forEach(([field, element]) => {
        element.replaceChildren(createControl(field, values[field]));
      });
      type.classList.add('event-document-type-editing');
      level.classList.add('event-level-tag-editing');
      window.enhanceCustomSelect?.(documentCard.querySelector('[data-event-editor="type"]'));
      window.enhanceCustomSelect?.(documentCard.querySelector('[data-event-editor="level"]'));
      const descriptionControl = descriptionSection.querySelector('[data-event-editor="description"]');
      descriptionControl.disabled = descriptionHiddenInput.checked;

      const titleControl = documentCard.querySelector('[data-event-editor="title"]');
      titleControl?.addEventListener('input', () => {
        renderMemoName(titleControl.value);
      });

      documentCard.querySelectorAll('[data-event-role]').forEach(roleElement => {
        const list = roleElement.querySelector('[data-role-list]');
        const role = roleElement.dataset.eventRole;
        const editor = createRoleEditor(role, currentEvent.roles?.[role] || []);
        roleEditors.set(role, editor);
        list.hidden = true;
        list.after(editor);
      });
      refreshRoleHints();
    }

    memoDownloadEl?.addEventListener('click', async (e) => {
      if(currentEvent.serviceMemo?.url) return;
      e.preventDefault();

      try{
        const result = await requestEvent('GET', null, eventId);
        const memo = result.event?.serviceMemo;
        if(!memo?.url) throw new Error('Служебная записка DOCX пока недоступна.');

        currentEvent.serviceMemo = memo;
        renderMemoName(currentEvent.title, memo.name);
        memoDownloadEl.href = memo.url;
        memoDownloadEl.download = memo.name;
        memoDownloadEl.click();
      }catch(error){
        window.showOperationFeedback?.('error', error.message || 'Не удалось загрузить служебную записку DOCX.', documentCard);
      }
    });

    orderInput?.addEventListener('change', (e) => {
      const file = e.target.files?.[0];
      if(!file) return;

      const ext = getFileBadgeExt(file.name);
      const sizeStr = formatFileSize(file.size);

      const applyOrderDraft = (urlValue) => {
        draftOrderFile = {
          name: file.name,
          size: sizeStr,
          ext: ext,
          url: urlValue,
          isDraft: true
        };
        renderOrderCard(draftOrderFile, true);
      };

      if(file.size <= 2.5 * 1024 * 1024){
        const reader = new FileReader();
        reader.onload = () => applyOrderDraft(String(reader.result));
        reader.onerror = () => applyOrderDraft(URL.createObjectURL(file));
        reader.readAsDataURL(file);
      }else{
        applyOrderDraft(URL.createObjectURL(file));
      }
    });

    orderRemoveBtn?.addEventListener('click', () => {
      if(orderInput) orderInput.value = '';
      draftOrderFile = null;
      renderOrderCard(null, true);
    });

    function parsePeople(value){
      return value.split('\n').map(line => line.trim()).filter(Boolean).map(line => {
        const [namePart, ...groupParts] = line.split('|');
        const name = namePart.trim();
        const group = groupParts.join('|').trim();
        return {
          name,
          group,
          initials: name.split(/\s+/).slice(0, 2).map(part => part[0]).join('').toLocaleUpperCase('ru')
        };
      });
    }

    function findRoleConflict(name, currentRole){
      const normalizedName = normalizeName(name);
      for(const [role, editor] of roleEditors){
        if(role === currentRole) continue;
        const duplicate = editor.getPeople().find(person => normalizeName(person.name) === normalizedName);
        if(duplicate) return { name: duplicate.name, role };
      }
      return null;
    }

    function updateRoleHint(role, names = []){
      const editor = roleEditors.get(role);
      if(!editor) return;
      const hint = editor.querySelector('.event-role-editor-footer small');
      const conflicts = names
        .map(name => findRoleConflict(name, role))
        .filter(Boolean);

      hint.classList.toggle('event-role-editor-hint-error', conflicts.length > 0);
      if(conflicts.length){
        const details = [...new Set(conflicts.map(conflict => (
          `${conflict.name} уже выбран(а): ${roleLabels[conflict.role]}.`
        )))];
        hint.textContent = `Один студент не может занимать разные роли. ${details.join(' ')}`;
      }else{
        hint.textContent = 'Выберите человека из списка совпадений.';
      }
    }

    function refreshRoleHints(){
      roleEditors.forEach((editor, role) => {
        updateRoleHint(role, editor.getPeople().map(person => person.name));
      });
    }

    function createRoleEditor(role, initialPeople){
      const editor = document.createElement('div');
      editor.className = 'event-role-editor';
      editor.dataset.roleEditor = role;

      const singleEntry = document.createElement('div');
      singleEntry.className = 'event-role-single-entry';
      const searchWrap = document.createElement('div');
      searchWrap.className = 'event-person-search-wrap';
      const search = document.createElement('input');
      search.className = 'event-person-search';
      search.type = 'search';
      search.autocomplete = 'off';
      search.placeholder = 'Начните вводить фамилию';
      search.setAttribute('role', 'combobox');
      search.setAttribute('aria-autocomplete', 'list');
      search.setAttribute('aria-expanded', 'false');
      search.setAttribute('aria-label', `Поиск: ${roleLabels[role]}`);
      const suggestions = document.createElement('div');
      suggestions.className = 'event-person-suggestions';
      suggestions.setAttribute('role', 'listbox');
      suggestions.hidden = true;
      searchWrap.append(search, suggestions);

      const selectedList = document.createElement('ul');
      selectedList.className = 'event-role-selected-list';
      selectedList.setAttribute('aria-label', `Выбранные: ${roleLabels[role]}`);
      singleEntry.append(searchWrap, selectedList);

      const bulkEntry = document.createElement('div');
      bulkEntry.className = 'event-role-bulk-entry';
      bulkEntry.hidden = true;
      const bulk = document.createElement('textarea');
      bulk.className = 'event-role-editor-textarea';
      bulk.rows = 4;
      bulk.placeholder = 'ФИО, по одному человеку на строку. Группу можно указать после символа |';
      bulk.setAttribute('aria-label', `Массовый ввод: ${roleLabels[role]}`);
      bulkEntry.appendChild(bulk);

      const footer = document.createElement('div');
      footer.className = 'event-role-editor-footer';
      const hint = document.createElement('small');
      hint.textContent = 'Выберите человека из списка совпадений.';
      const modeToggle = document.createElement('button');
      modeToggle.className = 'event-role-mode-toggle';
      modeToggle.type = 'button';
      modeToggle.textContent = 'Добавить списком';
      footer.append(hint, modeToggle);
      editor.append(singleEntry, bulkEntry, footer);

      let people = initialPeople.map(person => ({ ...person }));
      let mode = 'single';

      function renderSelected(){
        selectedList.replaceChildren();
        people.forEach((person, index) => {
          const item = document.createElement('li');
          item.className = 'event-role-selected-item';
          const label = document.createElement('span');
          label.textContent = `${person.name}${person.group ? ` · ${person.group}` : ''}`;
          const remove = document.createElement('button');
          remove.type = 'button';
          remove.className = 'event-role-remove-person';
          remove.setAttribute('aria-label', `Убрать ${person.name}`);
          remove.textContent = '×';
          remove.addEventListener('click', () => {
            people.splice(index, 1);
            renderSelected();
            refreshRoleHints();
          });
          item.append(label, remove);
          selectedList.appendChild(item);
        });
      }

      function renderSuggestions(){
        const query = search.value.trim().replace(/\s+/g, ' ').toLocaleLowerCase('ru');
        suggestions.replaceChildren();
        if(!query){
          suggestions.hidden = true;
          search.setAttribute('aria-expanded', 'false');
          updateRoleHint(role);
          return;
        }

        const exactMatch = studentDirectory.find(person => normalizeName(person.name) === query);
        if(exactMatch){
          const conflict = findRoleConflict(exactMatch.name, role);
          if(conflict){
            updateRoleHint(role, [exactMatch.name]);
          }else{
            updateRoleHint(role);
          }
        }

        const matches = studentDirectory
          .filter(person => person.name.toLocaleLowerCase('ru').includes(query))
          .filter(person => !people.some(selected => selected.name.toLocaleLowerCase('ru') === person.name.toLocaleLowerCase('ru')))
          .slice(0, 6);

        if(!matches.length){
          const empty = document.createElement('p');
          empty.className = 'event-person-suggestions-empty';
          empty.textContent = 'Совпадений нет';
          suggestions.appendChild(empty);
        }else{
          matches.forEach(person => {
            const option = document.createElement('button');
            option.className = 'event-person-suggestion';
            option.type = 'button';
            option.setAttribute('role', 'option');
            const name = document.createElement('strong');
            name.textContent = person.name;
            const group = document.createElement('small');
            group.textContent = person.group || '';
            option.append(name, group);
            option.addEventListener('mousedown', event => event.preventDefault());
            option.addEventListener('click', () => {
              const conflict = findRoleConflict(person.name, role);
              if(conflict){
                updateRoleHint(role, [person.name]);
                suggestions.hidden = true;
                search.setAttribute('aria-expanded', 'false');
                search.focus();
                return;
              }

              people.push({ ...person });
              search.value = '';
              renderSelected();
              renderSuggestions();
              refreshRoleHints();
              search.focus();
            });
            suggestions.appendChild(option);
          });
        }

        suggestions.hidden = false;
        search.setAttribute('aria-expanded', 'true');
      }

      search.addEventListener('input', renderSuggestions);
      search.addEventListener('focus', renderSuggestions);
      bulk.addEventListener('input', () => {
        updateRoleHint(role, parsePeople(bulk.value).map(person => person.name));
      });
      search.addEventListener('blur', () => {
        window.setTimeout(() => {
          suggestions.hidden = true;
          search.setAttribute('aria-expanded', 'false');
        }, 120);
      });

      modeToggle.addEventListener('click', () => {
        if(mode === 'single'){
          mode = 'bulk';
          bulk.value = people.map(person => `${person.name}${person.group ? ` | ${person.group}` : ''}`).join('\n');
          singleEntry.hidden = true;
          bulkEntry.hidden = false;
          hint.textContent = 'Вводите по одному человеку на строку.';
          modeToggle.textContent = 'Выбрать по одному';
          updateRoleHint(role, parsePeople(bulk.value).map(person => person.name));
        }else{
          mode = 'single';
          people = parsePeople(bulk.value);
          singleEntry.hidden = false;
          bulkEntry.hidden = true;
          hint.textContent = 'Выберите человека из списка совпадений.';
          modeToggle.textContent = 'Добавить списком';
          renderSelected();
          refreshRoleHints();
        }
      });

      renderSelected();
      editor.getPeople = () => mode === 'bulk' ? parsePeople(bulk.value) : people;
      return editor;
    }

    async function saveEvent(){
      const controls = Object.fromEntries(Object.keys(fields).map(field => [field, documentCard.querySelector(`[data-event-editor="${field}"]`)]));
      const nextTitle = controls.title.value.trim();

      let finalOrderFile = draftOrderFile ? { ...draftOrderFile } : null;
      if(finalOrderFile) delete finalOrderFile.isDraft;

      const nextEvent = {
        ...currentEvent,
        id: currentEvent.id || eventId,
        title: nextTitle,
        type: controls.type.value,
        level: controls.level.value,
        date: controls.date.value,
        dateISO: controls.date.value,
        startTime: normalizeTimeValue(controls.startTime.value),
        endTime: normalizeTimeValue(controls.endTime.value),
        time: normalizeTimeValue(controls.startTime.value),
        location: controls.location.value.trim(),
        signer: controls.signer.value.trim(),
        description: controls.description.value.trim(),
        descriptionHidden: descriptionHiddenInput.checked,
        orderFile: finalOrderFile,
        roles: Object.fromEntries(Object.keys(roleLabels).map(role => [
          role,
          documentCard.querySelector(`[data-role-editor="${role}"]`).getPeople()
        ]))
      };

      if(!nextEvent.title || !nextEvent.type || !nextEvent.date){
        window.showOperationFeedback?.('error', 'Заполните название, тип и дату мероприятия.', documentCard);
        return;
      }

      const assignedRoles = new Map();
      const conflictingNames = [];
      Object.entries(nextEvent.roles).forEach(([role, people]) => {
        people.forEach(person => {
          const key = normalizeName(person.name);
          if(assignedRoles.has(key) && assignedRoles.get(key) !== role){
            conflictingNames.push(person.name);
          }else{
            assignedRoles.set(key, role);
          }
        });
      });

      if(conflictingNames.length){
        const uniqueNames = [...new Set(conflictingNames)];
        window.showOperationFeedback?.(
          'error',
          `У каждого студента может быть только одна роль в мероприятии: ${uniqueNames.join(', ')}.`,
          documentCard
        );
        return;
      }

      try{
        const result = await requestEvent('PUT', nextEvent, eventId);
        currentEvent = result.event;
        setEditing(false);
        window.showOperationFeedback?.('success', 'Изменения сохранены в базе данных.', documentCard);
      }catch(error){
        window.showOperationFeedback?.('error', error.message || 'Не удалось сохранить изменения в базе данных.', documentCard);
      }
    }

    if(editButton && cancelButton && saveButton){
        editButton.addEventListener('click', () => setEditing(true));
        cancelButton.addEventListener('click', () => setEditing(false));
        saveButton.addEventListener('click', saveEvent);
    }
    renderEvent(currentEvent);
    if(/^\d+$/.test(eventId)){
      Promise.all([
        requestEvent('GET', null, eventId),
        window.StudAuth?.can('create_event')
          ? requestEvent('GET', null, null, 'directory')
          : Promise.resolve(null)
      ]).then(([result, directory]) => {
        currentEvent = result.event;
        currentEvent.roles = normalizeRoles(result.event);
        if(directory){
          studentDirectory = directory.students || [];
          eventTypes = (directory.eventTypes || []).map(item => item.name);
          eventLevels = (directory.eventLevels || []).map(item => item.name);
        }
        renderEvent(currentEvent);
      }).catch(error => {
        window.showOperationFeedback?.('error', error.message || 'Не удалось загрузить мероприятие из базы данных.', documentCard);
      });
    }
  });
})();