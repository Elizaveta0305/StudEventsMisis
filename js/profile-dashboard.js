(function(){
  const status = document.getElementById('profileLoadStatus');
  if(!status) return;

  function setField(name, value){
    document.querySelectorAll(`[data-profile-field="${name}"]`).forEach(element => {
      element.textContent = value || 'Не указано';
    });
  }

  function setStatus(message, isError = false){
    status.textContent = message;
    status.classList.toggle('is-error', isError);
    status.hidden = !message;
  }

  function displayDate(value){
    if(!value) return '';
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
    if(!match) return '';
    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    const birthDate = new Date(Date.UTC(year, month - 1, day));
    if(birthDate.getUTCFullYear() !== year
      || birthDate.getUTCMonth() !== month - 1
      || birthDate.getUTCDate() !== day) return '';

    const today = new Date();
    let age = today.getFullYear() - year;
    if(today.getMonth() + 1 < month
      || (today.getMonth() + 1 === month && today.getDate() < day)) age -= 1;
    if(age < 0) return `${match[3]}.${match[2]}.${match[1]}`;

    const remainder = age % 100;
    const ending = remainder >= 11 && remainder <= 14
      ? 'лет'
      : age % 10 === 1 ? 'год' : age % 10 >= 2 && age % 10 <= 4 ? 'года' : 'лет';
    const ageText = age === 0 ? 'меньше года' : `${age} ${ending}`;
    return `${match[3]}.${match[2]}.${match[1]} (${ageText})`;
  }

  function renderProfile(profile){
    const fullName = profile.fullName
      || [profile.lastName, profile.firstName, profile.patronymic].filter(Boolean).join(' ');
    setField('fullName', fullName);
    setField('login', profile.login || '');
    setField('faculty', profile.faculty);
    setField('group', profile.group);
    setField('studentTicket', profile.studentTicket);
    setField('email', profile.email);
    setField('phone', profile.phone);
    setField('birth', profile.birth ? displayDate(profile.birth) : '');
    setField('department', profile.department);
    setField('position', profile.position);

    const avatar = document.querySelector('[data-profile-avatar]');
    if(avatar) avatar.textContent = (profile.firstName || fullName.split(/\s+/)[1] || fullName).charAt(0).toUpperCase();
    const headerName = document.querySelector('[data-user-name]');
    if(headerName && fullName){
      const parts = fullName.trim().split(/\s+/);
      headerName.textContent = parts.length > 1
        ? `${parts[0]} ${parts.slice(1, 3).map(part => `${part.charAt(0)}.`).join('')}`
        : fullName;
    }
  }

  function renderEventTotals(events){
    const total = document.getElementById('profileEventsTotal');
    const upcoming = document.getElementById('profileUpcomingTotal');
    if(!total || !upcoming) return;
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    total.textContent = String(events.length);
    upcoming.textContent = String(events.filter(event => {
      const eventDate = new Date(`${event.date}T00:00:00`);
      return !Number.isNaN(eventDate.getTime()) && eventDate >= today;
    }).length);
  }

  window.addEventListener('studprofile:loaded', event => {
    renderProfile(event.detail.profile);
    renderEventTotals(Array.isArray(event.detail.events) ? event.detail.events : []);
    setStatus('');
  });

  fetch('../api/profile.php', {
    headers: { Accept: 'application/json' },
    credentials: 'same-origin'
  })
    .then(async response => {
      const data = await response.json();
      if(!response.ok) throw new Error(data.error || 'Не удалось загрузить данные профиля.');
      return data;
    })
    .then(data => {
      renderProfile(data.profile);
      renderEventTotals(Array.isArray(data.events) ? data.events : []);
      window.StudProfile = data;
      setStatus('');
      window.dispatchEvent(new CustomEvent('studprofile:loaded', { detail: data }));
    })
    .catch(error => {
      setStatus(error.message || 'Не удалось загрузить данные профиля.', true);
      window.dispatchEvent(new CustomEvent('studprofile:error', { detail: error }));
    });
})();
