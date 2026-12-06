(function(){
  const openButton = document.getElementById('profileEditButton');
  const modal = document.getElementById('profileModal');
  const overlay = document.getElementById('profileModalOverlay');
  const form = document.getElementById('profileForm');
  if(!openButton || !modal || !overlay || !form) return;

  const closeButton = document.getElementById('profileModalClose');
  const cancelButton = document.getElementById('profileCancel');
  const submitButton = form.querySelector('[type="submit"]');
  const status = document.getElementById('profileLoadStatus');
  const inputs = {
    lastName: document.getElementById('profileLastName'),
    firstName: document.getElementById('profileFirstName'),
    patronymic: document.getElementById('profilePatronymic'),
    faculty: document.getElementById('profileFaculty'),
    group: document.getElementById('profileGroup'),
    email: document.getElementById('profileEmail'),
    phone: document.getElementById('phone'),
    birth: document.getElementById('profileBirth')
  };
  let profileData = null;
  let faculties = [];
  let groups = [];

  function setStatus(message, isError = false){
    if(!status) return;
    status.textContent = message;
    status.classList.toggle('is-error', isError);
    status.hidden = !message;
  }

  function fillOptions(select, options, placeholder){
    select.replaceChildren(new Option(placeholder, ''));
    options.forEach(item => select.add(new Option(item.name, String(item.id))));
    select.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function updateGroups(selectedId = ''){
    const facultyId = inputs.faculty.value;
    const options = groups.filter(group => String(group.facultyId) === facultyId);
    fillOptions(inputs.group, options, 'Выберите группу');
    inputs.group.value = String(selectedId);
    inputs.group.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function setProfile(data){
    profileData = data.profile;
    faculties = data.faculties || [];
    groups = data.groups || [];
    fillOptions(inputs.faculty, faculties, 'Выберите факультет');
    inputs.faculty.value = String(profileData.facultyId);
    inputs.faculty.dispatchEvent(new Event('change', { bubbles: true }));
    updateGroups(profileData.groupId);
    openButton.disabled = false;
  }

  function openModal(){
    if(!profileData || !window.StudProfile) return;
    inputs.lastName.value = profileData.lastName || '';
    inputs.firstName.value = profileData.firstName || '';
    inputs.patronymic.value = profileData.patronymic || '';
    inputs.email.value = profileData.email || '';
    inputs.phone.value = profileData.phone || '';
    inputs.birth.value = profileData.birth || '';
    inputs.faculty.value = String(profileData.facultyId);
    inputs.faculty.dispatchEvent(new Event('change', { bubbles: true }));
    updateGroups(profileData.groupId);
    overlay.classList.add('open');
    modal.classList.add('open');
    inputs.lastName.focus();
  }

  function closeModal(){
    overlay.classList.remove('open');
    modal.classList.remove('open');
    openButton.focus();
  }

  function validate(values){
    if(!values.lastName || !values.firstName) return 'Укажите фамилию и имя.';
    if(!values.facultyId || !values.groupId) return 'Выберите факультет и группу.';
    if(values.email && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(values.email)) return 'Проверьте адрес электронной почты.';
    if(values.phone && !/^[0-9+()\-\s]{1,20}$/.test(values.phone)) return 'Проверьте номер телефона.';
    return '';
  }

  async function submit(event){
    event.preventDefault();
    const values = {
      lastName: inputs.lastName.value.trim(),
      firstName: inputs.firstName.value.trim(),
      patronymic: inputs.patronymic.value.trim(),
      facultyId: inputs.faculty.value,
      groupId: inputs.group.value,
      email: inputs.email.value.trim(),
      phone: inputs.phone.value.trim(),
      birth: inputs.birth.value
    };
    const problem = validate(values);
    if(problem){
      window.showOperationFeedback?.('warning', problem, modal);
      return;
    }

    submitButton.disabled = true;
    try{
      const response = await fetch('../api/profile.php', {
        method: 'PUT',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-Token': window.StudAuth?.csrfToken || ''
        },
        body: JSON.stringify(values)
      });
      const result = await response.json();
      if(!response.ok) throw new Error(result.error || 'Не удалось сохранить профиль.');

      closeModal();
      setStatus('Данные профиля обновлены.');
      window.showOperationFeedback?.('success', result.message || 'Данные профиля обновлены.');
      const refreshed = await fetch('../api/profile.php', {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin'
      });
      const data = await refreshed.json();
      if(!refreshed.ok) throw new Error(data.error || 'Данные сохранены, но не удалось обновить профиль на странице.');
      window.StudProfile = data;
      window.dispatchEvent(new CustomEvent('studprofile:loaded', { detail: data }));
    }catch(error){
      window.showOperationFeedback?.('error', error.message || 'Не удалось сохранить профиль.', modal);
    }finally{
      submitButton.disabled = false;
    }
  }

  openButton.disabled = true;
  window.addEventListener('studprofile:loaded', event => setProfile(event.detail));
  window.addEventListener('studprofile:error', () => { openButton.disabled = true; });
  inputs.faculty.addEventListener('change', () => updateGroups());
  openButton.addEventListener('click', openModal);
  form.addEventListener('submit', submit);
  [closeButton, cancelButton, overlay].forEach(element => element?.addEventListener('click', closeModal));
  document.addEventListener('keydown', event => {
    if(event.key === 'Escape' && modal.classList.contains('open') && !document.querySelector('.custom-select.open')) closeModal();
  });
  if(window.StudProfile) setProfile(window.StudProfile);
})();
