(() => {
  'use strict';
  const menuButton = document.querySelector('.menu-toggle');
  const nav = document.getElementById('primary-nav');
  if (menuButton && nav) {
    menuButton.addEventListener('click', () => {
      const open = menuButton.getAttribute('aria-expanded') !== 'true';
      menuButton.setAttribute('aria-expanded', String(open));
      menuButton.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
      nav.classList.toggle('is-open', open);
    });
    nav.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => {
      nav.classList.remove('is-open');
      menuButton.setAttribute('aria-expanded', 'false');
      menuButton.setAttribute('aria-label', 'Open navigation');
    }));
  }
  document.querySelectorAll('[data-year]').forEach((node) => { node.textContent = new Date().getFullYear(); });

  const forms = document.querySelectorAll('form[data-uri-form]');
  if (!forms.length) return;
  const siteKeyMeta = document.querySelector('meta[name="recaptcha-site-key"]');
  const siteKey = siteKeyMeta ? siteKeyMeta.content.trim() : '';
  let recaptchaPromise;
  const loadRecaptcha = () => {
    if (!siteKey || siteKey === 'YOUR_RECAPTCHA_V3_SITE_KEY') {
      return Promise.reject(new Error('Online form security is not configured yet. Please email Info@uniready.co.za or call 010 017 4637.'));
    }
    if (window.grecaptcha && window.grecaptcha.execute) return Promise.resolve(window.grecaptcha);
    if (!recaptchaPromise) {
      recaptchaPromise = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = `https://www.google.com/recaptcha/api.js?render=${encodeURIComponent(siteKey)}`;
        script.async = true;
        script.defer = true;
        script.onload = () => window.grecaptcha ? window.grecaptcha.ready(() => resolve(window.grecaptcha)) : reject(new Error('Could not initialise form security.'));
        script.onerror = () => reject(new Error('Could not load form security. Please try again or contact URI directly.'));
        document.head.appendChild(script);
      });
    }
    return recaptchaPromise;
  };

  forms.forEach((form) => {
    const status = form.querySelector('.form-status');
    const button = form.querySelector('button[type="submit"]');
    const announce = (message, kind) => {
      status.textContent = message;
      status.className = `form-status ${kind || ''}`;
    };
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      announce('', '');
      if (!form.reportValidity()) return;
      if (!form.querySelector('[name="consent"]').checked) {
        announce('Please confirm the privacy notice before submitting.', 'error');
        return;
      }
      const originalLabel = button.textContent;
      button.disabled = true;
      button.textContent = 'Submitting securely…';
      try {
        const captcha = await loadRecaptcha();
        const token = await captcha.execute(siteKey, { action: 'uri_form' });
        const tokenResponse = await fetch('/api/token.php', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
        const tokenData = await tokenResponse.json();
        if (!tokenResponse.ok || !tokenData.csrf_token) throw new Error(tokenData.message || 'Could not start a secure session. Please refresh and try again.');
        const data = new FormData(form);
        data.set('csrf_token', tokenData.csrf_token);
        data.set('recaptcha_token', token);
        const response = await fetch('/api/submit.php', {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
          body: new URLSearchParams(data)
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Your message could not be submitted. Please try again.');
        form.reset();
        announce(result.message || 'Thank you. Your message has been sent to URI.', 'success');
      } catch (error) {
        announce(error.message || 'Something went wrong. Please contact URI directly.', 'error');
      } finally {
        button.disabled = false;
        button.textContent = originalLabel;
      }
    });
  });
})();
