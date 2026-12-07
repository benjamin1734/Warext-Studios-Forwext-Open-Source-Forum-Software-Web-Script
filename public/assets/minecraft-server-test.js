(() => {
  document.querySelectorAll('[data-server-connection-test]').forEach((button) => {
    button.addEventListener('click', async () => {
      const form = button.closest('form');
      const output = form?.querySelector('[data-server-connection-result]');
      if (!form || !output) return;
      const values = new URLSearchParams(new FormData(form));
      values.set('action', 'test_connection');
      button.disabled = true;
      output.dataset.state = 'pending';
      output.textContent = 'Bağlantı kontrol ediliyor…';
      try {
        const response = await fetch(form.action, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', Accept: 'application/json' },
          body: values,
          credentials: 'same-origin',
        });
        const result = await response.json();
        output.textContent = result.message || 'Bağlantı testi tamamlandı.';
        output.dataset.state = result.ok ? 'success' : 'error';
      } catch {
        output.textContent = 'Test isteği tamamlanamadı. Tekrar deneyin.';
        output.dataset.state = 'error';
      } finally {
        button.disabled = false;
      }
    });
  });
})();
