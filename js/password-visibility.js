(function(){
  'use strict';

  function initializePasswordVisibility(){
    document.querySelectorAll('input[type="password"]').forEach(input => {
      if(input.closest('.password-toggle-wrap')) return;

      const wrapper = document.createElement('span');
      wrapper.className = 'password-toggle-wrap';
      input.before(wrapper);
      wrapper.appendChild(input);

      const toggle = document.createElement('button');
      toggle.className = 'password-toggle-button';
      toggle.type = 'button';
      toggle.textContent = 'Показать';
      toggle.setAttribute('aria-label', 'Показать пароль');
      toggle.setAttribute('aria-pressed', 'false');
      toggle.addEventListener('click', () => {
        const isVisible = input.type === 'text';
        input.type = isVisible ? 'password' : 'text';
        toggle.textContent = isVisible ? 'Показать' : 'Скрыть';
        toggle.setAttribute('aria-label', `${isVisible ? 'Показать' : 'Скрыть'} пароль`);
        toggle.setAttribute('aria-pressed', String(!isVisible));
        input.focus();
      });

      wrapper.appendChild(toggle);
    });
  }

  if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', initializePasswordVisibility, { once: true });
  }else{
    initializePasswordVisibility();
  }
})();
