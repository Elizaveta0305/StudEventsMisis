document.addEventListener('DOMContentLoaded', () => {
  const facultySelect = document.getElementById('faculty');
  const groupSelect = document.getElementById('group');
  if(!(facultySelect instanceof HTMLSelectElement) || !(groupSelect instanceof HTMLSelectElement)) return;

  const groups = Array.from(groupSelect.options)
    .filter(option => option.dataset.facultyId)
    .map(option => ({
      value: option.value,
      facultyId: option.dataset.facultyId,
      label: option.textContent
    }));

  function updateGroups(){
    const facultyId = facultySelect.value;
    const availableGroups = groups.filter(group => group.facultyId === facultyId);
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.disabled = true;
    placeholder.selected = true;
    placeholder.textContent = facultyId
      ? (availableGroups.length ? 'Выберите группу' : 'Для факультета нет групп')
      : 'Сначала выберите факультет';

    groupSelect.replaceChildren(
      placeholder,
      ...availableGroups.map(group => {
        const option = document.createElement('option');
        option.value = group.value;
        option.textContent = group.label;
        return option;
      })
    );
    groupSelect.disabled = availableGroups.length === 0;
  }

  facultySelect.addEventListener('change', updateGroups);
  updateGroups();
});
