(() => {
  const script = document.currentScript;
  const endpoint = new URL('visit.php', script.src);
  const page = script.dataset.page;
  function browserId() {
    try {
      const key = 'chicago-rent-visitor';
      const saved = localStorage.getItem(key);
      if (/^[a-f0-9]{32}$/.test(saved)) return saved;
      const bytes = crypto.getRandomValues(new Uint8Array(16));
      const id = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
      localStorage.setItem(key, id);
      return id;
    } catch { return ''; }
  }
  function record() {
    fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ page, visitor: browserId() }), keepalive: true,
      credentials: 'omit', referrerPolicy: 'no-referrer' }).catch(() => {});
  }
  window.addEventListener('pageshow', record);
})();
