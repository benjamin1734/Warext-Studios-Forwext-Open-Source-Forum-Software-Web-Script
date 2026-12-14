(() => {
  const link = document.querySelector('[data-wallet-summary-url]');
  const output = link?.querySelector('[data-wallet-balance]');
  if (!link || !output) return;

  const language = document.documentElement.lang === 'en' ? 'en-US' : 'tr-TR';
  const display = (minor, currency) => {
    const amount = new Intl.NumberFormat(language, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
      .format(minor / 100);
    return `${amount} ${currency}`;
  };

  fetch(link.dataset.walletSummaryUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
    .then((response) => response.ok ? response.json() : Promise.reject(new Error('wallet_summary_unavailable')))
    .then((payload) => {
      if (!Array.isArray(payload.balances) || payload.balances.length === 0) {
        output.textContent = new Intl.NumberFormat(language, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(0);
        output.title = language === 'en-US' ? 'No wallet balance yet' : 'Henüz cüzdan bakiyesi yok';
        return;
      }
      const [first, ...other] = payload.balances;
      if (!first || !Number.isFinite(Number(first.balance_minor)) || !/^[A-Z]{3}$/.test(first.currency)) return;
      output.textContent = `${display(Number(first.balance_minor), first.currency)}${other.length ? ` +${other.length}` : ''}`;
      output.title = payload.balances.map((balance) => display(Number(balance.balance_minor), balance.currency)).join(' · ');
    })
    .catch(() => {
      output.textContent = '—';
      output.title = language === 'en-US' ? 'Balance is temporarily unavailable' : 'Bakiye şu anda yüklenemiyor';
    })
    .finally(() => output.removeAttribute('aria-busy'));
})();
