(() => {
  'use strict';

  const links = document.querySelectorAll('[data-bug-report-link]');
  if (!links.length) return;

  const english = document.documentElement.lang.toLowerCase().startsWith('en');
  const ui = english ? {
    brand: 'FORWEXT SUPPORT', title: 'Report a bug', close: 'Close bug report panel',
    loading: 'Loading the bug report form…', fallback: 'Open the form in a new tab',
    loadError: 'The form could not be opened in this panel. You can open it in a new tab.',
    received: 'REPORT RECEIVED', success: 'Your bug report was submitted successfully',
    successDetail: 'The administration team will review it. You can check its status later in notifications.',
    reference: 'Reference ID', viewReports: 'View my reports', openReport: 'Open report',
  } : {
    brand: 'FORWEXT DESTEK', title: 'Hata bildir', close: 'Hata bildirim panelini kapat',
    loading: 'Hata bildirim formu yükleniyor…', fallback: 'Formu yeni sekmede aç',
    loadError: 'Form şu anda panel içinde açılamadı. Formu yeni sekmede açabilirsin.',
    received: 'BİLDİRİM ALINDI', success: 'Hata bildirimin başarıyla gönderildi',
    successDetail: 'Yönetim ekibi bildirimi inceleyecek. Durumunu daha sonra bildirimler sayfasından takip edebilirsin.',
    reference: 'Kayıt kimliği', viewReports: 'Bildirimlerimi gör', openReport: 'Bildirimi aç',
  };

  let dialog = document.querySelector('[data-bug-report-dialog]');
  if (!(dialog instanceof HTMLDialogElement)) {
    dialog = document.createElement('dialog');
    dialog.className = 'bug-report-dialog';
    dialog.dataset.bugReportDialog = '1';
    dialog.setAttribute('aria-labelledby', 'bug-report-dialog-title');
    dialog.innerHTML = '<div class="bug-report-dialog-head"><div><span>' + ui.brand + '</span><h2 id="bug-report-dialog-title">' + ui.title + '</h2></div>'
      + '<button type="button" data-bug-report-close aria-label="' + ui.close + '">×</button></div>'
      + '<div class="bug-report-dialog-frame"><div class="bug-report-dialog-loading" data-bug-report-loading role="status">'
      + '<span data-bug-report-loading-message>' + ui.loading + '</span>'
      + '<a data-bug-report-fallback hidden target="_blank" rel="noopener">' + ui.fallback + '</a>'
      + '</div><div data-bug-report-frame-container></div></div>';
    document.body.append(dialog);
  }
  const frameContainer = dialog.querySelector('[data-bug-report-frame-container]');
  const loading = dialog.querySelector('[data-bug-report-loading]');
  const loadingMessage = dialog.querySelector('[data-bug-report-loading-message]');
  const fallback = dialog.querySelector('[data-bug-report-fallback]');
  const close = dialog.querySelector('[data-bug-report-close]');
  if (!(frameContainer instanceof HTMLElement)
    || !(loading instanceof HTMLElement)
    || !(loadingMessage instanceof HTMLElement)
    || !(fallback instanceof HTMLAnchorElement)
    || !(close instanceof HTMLButtonElement)) return;

  let loadTimer = null;
  let frame = null;
  let activeFrameUrl = null;
  const stopLoading = () => {
    if (loadTimer !== null) window.clearTimeout(loadTimer);
    loadTimer = null;
    loading.hidden = true;
    dialog.removeAttribute('aria-busy');
  };
  const showLoadError = () => {
    if (!dialog.open) return;
    if (loadTimer !== null) window.clearTimeout(loadTimer);
    loadTimer = null;
    loading.dataset.state = 'error';
    loadingMessage.textContent = ui.loadError;
    fallback.href = activeFrameUrl || '/bugs/report';
    fallback.hidden = false;
    dialog.removeAttribute('aria-busy');
  };
  let opener = null;
  const cleanupDialog = () => {
    if (loadTimer !== null) window.clearTimeout(loadTimer);
    loadTimer = null;
    if (frame instanceof HTMLIFrameElement) frame.remove();
    frame = null;
    activeFrameUrl = null;
    loading.hidden = true;
    dialog.removeAttribute('aria-busy');
    if (opener instanceof HTMLElement && opener.isConnected) {
      opener.focus({ preventScroll: true });
    }
    opener = null;
  };

  const createFrame = (url) => {
    const nextFrame = document.createElement('iframe');
    nextFrame.title = 'Hata bildirim formu';
    nextFrame.dataset.bugReportFrame = '1';
    nextFrame.setAttribute('loading', 'eager');
    nextFrame.addEventListener('load', () => {
      if (frame !== nextFrame || !dialog.open) return;
      try {
        const frameLocation = nextFrame.contentWindow?.location;
        if (!frameLocation || frameLocation.href === 'about:blank') return;
        if (frameLocation.origin !== window.location.origin) {
          showLoadError();
          return;
        }
        const submittedId = nextFrame.contentDocument?.body?.dataset.bugReportSubmitted || '';
        if (/^[a-f0-9]{32}$/.test(submittedId)) {
          const reportHref = nextFrame.contentDocument.body.dataset.bugReportHref || '';
          const listHref = nextFrame.contentDocument.body.dataset.bugReportListHref || '';
          const safeHref = (value) => {
            try {
              const parsed = new URL(value, window.location.origin);
              return parsed.origin === window.location.origin ? parsed.pathname + parsed.search + parsed.hash : null;
            } catch (_) {
              return null;
            }
          };
          const reportPath = safeHref(reportHref);
          const listPath = safeHref(listHref);
          if (reportPath && listPath) {
            stopLoading();
            nextFrame.remove();
            frame = null;
            const result = document.createElement('section');
            result.className = 'bug-report-dialog-success';
            result.setAttribute('role', 'status');
            result.setAttribute('aria-live', 'polite');

            const icon = document.createElement('span');
            icon.className = 'bug-report-dialog-success-icon';
            icon.setAttribute('aria-hidden', 'true');
            icon.textContent = '✓';
            const eyebrow = document.createElement('span');
            eyebrow.className = 'bug-report-dialog-success-eyebrow';
            eyebrow.textContent = ui.received;
            const title = document.createElement('h3');
            title.textContent = ui.success;
            const description = document.createElement('p');
            description.textContent = ui.successDetail;
            const reference = document.createElement('p');
            reference.className = 'bug-report-dialog-success-reference';
            const referenceLabel = document.createElement('span');
            referenceLabel.textContent = ui.reference;
            const referenceCode = document.createElement('code');
            referenceCode.textContent = submittedId;
            reference.append(referenceLabel, referenceCode);
            const actions = document.createElement('div');
            actions.className = 'bug-report-dialog-success-actions';
            const reportsLink = document.createElement('a');
            reportsLink.className = 'fx-btn fx-btn--primary';
            reportsLink.href = listPath;
            reportsLink.textContent = ui.viewReports;
            const detailLink = document.createElement('a');
            detailLink.className = 'fx-btn';
            detailLink.href = reportPath;
            detailLink.textContent = ui.openReport;
            actions.append(reportsLink, detailLink);
            result.append(icon, eyebrow, title, description, reference, actions);
            frameContainer.replaceChildren(result);
            return;
          }
        }
        stopLoading();
      } catch (_) {
        showLoadError();
      }
    });
    nextFrame.addEventListener('error', showLoadError);
    frame = nextFrame;
    nextFrame.src = url;
    frameContainer.append(nextFrame);
  };

  const path = window.location.pathname || '/';
  for (const link of links) {
    try {
      const url = new URL(link.getAttribute('href') || '/bugs/report', window.location.origin);
      if (!url.searchParams.has('source')) url.searchParams.set('source', path);
      link.setAttribute('href', url.pathname + url.search);
    } catch (_) {
      // Keep the server-provided safe fallback URL.
    }

    link.addEventListener('click', (event) => {
      if (!(dialog instanceof HTMLDialogElement) || typeof dialog.showModal !== 'function') return;
      event.preventDefault();
      if (dialog.open) return;
      opener = link;
      const panelUrl = new URL(link.getAttribute('href') || '/bugs/report', window.location.origin);
      panelUrl.searchParams.set('panel', '1');
      panelUrl.searchParams.set('theme', document.documentElement.dataset.forwextTheme === 'dark' ? 'dark' : 'light');
      loading.dataset.state = 'loading';
      loadingMessage.textContent = ui.loading;
      fallback.hidden = true;
      loading.hidden = false;
      dialog.setAttribute('aria-busy', 'true');
      activeFrameUrl = panelUrl.href;
      dialog.showModal();
      loadTimer = window.setTimeout(showLoadError, 20000);
      createFrame(panelUrl.href);
      close.focus();
    });
  }

  close.addEventListener('click', () => {
    dialog.close();
    cleanupDialog();
  });
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) {
      dialog.close();
      cleanupDialog();
    }
  });
  dialog.addEventListener('cancel', () => {
    window.setTimeout(() => {
      if (!dialog.open) cleanupDialog();
    }, 0);
  });
  dialog.addEventListener('close', () => {
    if (!dialog.open) cleanupDialog();
  });
})();
