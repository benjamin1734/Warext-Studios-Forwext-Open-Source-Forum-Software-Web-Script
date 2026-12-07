(() => {
  "use strict";

  const openDirectoryTarget = (hash) => {
    if (typeof hash !== "string" || !hash.startsWith("#acp-section-")) return;
    const target = document.getElementById(hash.slice(1));
    if (!(target instanceof HTMLElement) || target.localName !== "details") return;
    target.open = true;
    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    window.requestAnimationFrame(() => target.scrollIntoView({ block: "start", behavior: reducedMotion ? "auto" : "smooth" }));
  };

  document.addEventListener("click", (event) => {
    const link = event.target instanceof Element ? event.target.closest("a.acp-launchpad-tile[href^='#acp-section-']") : null;
    if (!(link instanceof HTMLAnchorElement)) return;
    openDirectoryTarget(link.hash);
  });
  window.addEventListener("hashchange", () => openDirectoryTarget(window.location.hash));
  if (window.location.hash) openDirectoryTarget(window.location.hash);

  const permissionEditor = document.querySelector(".ac-permission-rule-editor");
  const permissionSearch = permissionEditor?.querySelector("[data-permission-search]");
  if (permissionEditor instanceof HTMLElement && permissionSearch instanceof HTMLInputElement) {
    const rows = [...permissionEditor.querySelectorAll("[data-permission-row]")];
    const groups = [...permissionEditor.querySelectorAll(".ac-permission-group")];
    const status = permissionEditor.querySelector("[data-permission-search-status]");
    const empty = permissionEditor.querySelector("[data-permission-no-results]");
    const fold = (value) => value.toLocaleLowerCase("tr");
    const searchable = new Map(rows.map((row) => [row, fold(row.textContent ?? "")]));
    permissionSearch.addEventListener("input", () => {
      const terms = fold(permissionSearch.value.trim()).split(/\s+/u).filter(Boolean);
      const filtering = terms.length > 0;
      let visibleTotal = 0;
      for (const group of groups) {
        let visibleInGroup = 0;
        for (const row of group.querySelectorAll("[data-permission-row]")) {
          const text = searchable.get(row) ?? "";
          const visible = !filtering || terms.every((term) => text.includes(term));
          row.hidden = !visible;
          if (visible) visibleInGroup += 1;
        }
        group.hidden = visibleInGroup === 0;
        visibleTotal += visibleInGroup;
        if (filtering && visibleInGroup > 0) {
          if (!group.open) {
            group.dataset.permissionSearchOpened = "true";
            group.open = true;
          }
        } else if (!filtering && group.dataset.permissionSearchOpened === "true") {
          group.open = false;
          delete group.dataset.permissionSearchOpened;
        }
      }
      if (status instanceof HTMLElement) {
        status.textContent = filtering ? `${visibleTotal} / ${rows.length} izin gösteriliyor` : `${rows.length} izin`;
      }
      if (empty instanceof HTMLElement) empty.hidden = visibleTotal > 0;
    });
  }

  const host = document.querySelector("[data-acp-navigation-list][data-acp-navigation-url]");
  if (!(host instanceof HTMLElement)) return;

  const navToggle = document.querySelector("[data-acp-navigation-toggle]");
  const sidebar = navToggle instanceof HTMLButtonElement
    ? navToggle.closest(".acp-app-sidebar")
    : null;
  if (navToggle instanceof HTMLButtonElement && sidebar instanceof HTMLElement) {
    sidebar.dataset.acpNavEnhanced = "true";
    navToggle.addEventListener("click", () => {
      const expanded = navToggle.getAttribute("aria-expanded") === "true";
      navToggle.setAttribute("aria-expanded", expanded ? "false" : "true");
      if (expanded) {
        delete sidebar.dataset.acpNavOpen;
        navToggle.focus();
      } else {
        sidebar.dataset.acpNavOpen = "true";
      }
    });
    sidebar.addEventListener("keydown", (event) => {
      if (event.key !== "Escape" || sidebar.dataset.acpNavOpen !== "true") return;
      delete sidebar.dataset.acpNavOpen;
      navToggle.setAttribute("aria-expanded", "false");
      navToggle.focus();
    });
  }

  const title = document.querySelector("[data-acp-current-page]");
  const sectionTitle = document.querySelector("[data-acp-current-section]");
  const search = document.querySelector("[data-acp-navigation-search]");
  const pageHeading = document.querySelector("main h1");
  const headingText = pageHeading instanceof HTMLElement && pageHeading.textContent.trim()
    ? pageHeading.textContent.trim()
    : document.title.replace(/\s*[·|—-]\s*Forwext\s*$/i, "").trim();
  if (title instanceof HTMLElement && headingText) {
    title.textContent = headingText;
  }

  let endpoint;
  try {
    endpoint = new URL(host.dataset.acpNavigationUrl ?? "", window.location.href);
  } catch (_error) {
    return;
  }
  if (endpoint.origin !== window.location.origin || endpoint.protocol !== window.location.protocol) return;

  const currentPath = window.location.pathname.replace(/\/+$/, "") || "/";
  const safeLink = (value) => {
    if (typeof value !== "string" || !value.startsWith("/")) return null;
    try {
      const url = new URL(value, window.location.origin);
      if (url.origin !== window.location.origin || url.search || url.hash) return null;
      return url;
    } catch (_error) {
      return null;
    }
  };

  const populate = async () => {
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 10000);
    let response;
    try {
      response = await fetch(endpoint, {
        method: "GET",
        credentials: "same-origin",
        cache: "no-store",
        headers: { Accept: "application/json" },
        signal: controller.signal,
      });
    } finally {
      window.clearTimeout(timeout);
    }
    if (!response.ok) throw new Error("ACP navigation unavailable");

    const payload = await response.json();
    if (!Array.isArray(payload?.sections)) throw new Error("Invalid ACP navigation response");

    const groups = [];
    const anchors = [];
    let firstGroup = null;

    for (const section of payload.sections) {
      if (!section || typeof section.label !== "string" || !Array.isArray(section.items)) continue;
      const details = document.createElement("details");
      details.className = "acp-app-nav-group";
      const summary = document.createElement("summary");
      summary.textContent = section.label;
      const nav = document.createElement("nav");
      nav.setAttribute("aria-label", section.label);

      for (const item of section.items) {
        const url = safeLink(item?.href);
        if (!url || typeof item.label !== "string" || item.label.trim() === "") continue;
        const link = document.createElement("a");
        link.href = url.href;
        link.textContent = item.label;
        nav.appendChild(link);
        anchors.push({
          link,
          details,
          path: url.pathname.replace(/\/+$/, "") || "/",
          searchable: [section.label, item.label, item.description, url.pathname, ...(Array.isArray(item.keywords) ? item.keywords : [])]
            .filter((value) => typeof value === "string" && value.trim() !== "")
            .join(" ")
            .toLocaleLowerCase("tr"),
        });
      }

      if (nav.childElementCount === 0) continue;
      details.append(summary, nav);
      firstGroup ??= details;
      groups.push(details);
    }

    if (groups.length === 0) {
      host.dataset.acpNavigationLoaded = "1";
      host.removeAttribute("aria-busy");
      const fallbackGroups = [...host.children].filter((child) =>
        child instanceof HTMLElement && child.classList.contains("acp-app-nav-group"),
      );
      const status = document.createElement("p");
      status.className = "acp-app-nav-empty";
      status.setAttribute("role", "status");
      status.textContent = fallbackGroups.length > 0
        ? "Ek yönetim bölümü bulunamadı. Görüntüleme iznin olan temel bağlantılar kullanılabilir."
        : "Bu hesap için görüntülenebilir yönetim bölümü yok. Erişim izinlerini kontrol et.";
      const dashboard = document.querySelector(".acp-app-dashboard-link");
      const returnLink = document.createElement("a");
      returnLink.className = "acp-app-nav-error-link";
      if (dashboard instanceof HTMLAnchorElement) returnLink.href = dashboard.href;
      returnLink.textContent = "Kontrol panelini aç";
      host.replaceChildren(...fallbackGroups, status, returnLink);
      return;
    }

    // Prefer the most specific existing authorized route; nested screens inherit
    // its active section without painting multiple parent links as current.
    let active = anchors
      .filter(({ path }) => currentPath === path || currentPath.startsWith(path + "/"))
      .sort((left, right) => right.path.length - left.path.length)[0];
    if (!active) {
      const breadcrumbPaths = new Set(
        [...document.querySelectorAll("nav.breadcrumbs a[href]")]
          .map((link) => {
            try {
              return new URL(link.href, window.location.origin).pathname.replace(/\/+$/, "") || "/";
            } catch (_error) {
              return "";
            }
          })
          .filter(Boolean),
      );
      active = anchors
        .filter(({ path }) => breadcrumbPaths.has(path))
        .sort((left, right) => right.path.length - left.path.length)[0];
    }
    if (active) {
      active.link.setAttribute("aria-current", "page");
      active.details.open = true;
      if (sectionTitle instanceof HTMLElement) {
        sectionTitle.textContent = active.details.querySelector("summary")?.textContent?.trim() ?? "Yönetim";
      }
    } else if (firstGroup) {
      firstGroup.open = true;
    }

    // Keep a working server-rendered directory link until the authorized payload
    // has been validated and rendered. No unauthorized links are guessed.
    host.replaceChildren(...groups);
    host.dataset.acpNavigationLoaded = "1";
    host.removeAttribute("aria-busy");

    if (search instanceof HTMLInputElement) {
      const applyFilter = () => {
        const query = search.value.trim().toLocaleLowerCase("tr").split(/\s+/u).filter(Boolean);
        const searching = query.length > 0;
        for (const group of groups) {
          let visibleCount = 0;
          for (const entry of anchors.filter(({ details }) => details === group)) {
            const visible = query.length === 0 || query.every((term) => entry.searchable.includes(term));
            entry.link.hidden = !visible;
            if (visible) visibleCount += 1;
          }
          group.hidden = visibleCount === 0;
          if (searching && visibleCount > 0) {
            if (!group.open) {
              group.dataset.openedBySearch = "true";
              group.open = true;
            }
          } else if (!searching && group.dataset.openedBySearch === "true") {
            group.open = false;
            delete group.dataset.openedBySearch;
          }
        }
      };
      search.addEventListener("input", applyFilter);
      search.disabled = false;
      applyFilter();
    }
  };

  const showNavigationFailure = () => {
    host.dataset.acpNavigationFailed = "1";
    host.removeAttribute("aria-busy");
    if (search instanceof HTMLInputElement) search.disabled = true;

    const status = document.createElement("p");
    status.className = "acp-app-nav-error";
    status.setAttribute("role", "status");
    const fallbackGroups = [...host.children].filter((child) =>
      child instanceof HTMLElement && child.classList.contains("acp-app-nav-group"),
    );
    status.textContent = fallbackGroups.length > 0
      ? "Menü güncellenemedi. Görüntüleme iznin olan yönetim bağlantıları kullanılabilir."
      : "Yönetim menüsü yüklenemedi. Oturum veya erişim iznini kontrol et.";

    const actions = document.createElement("div");
    actions.className = "acp-app-nav-error-actions";
    const dashboard = document.querySelector(".acp-app-dashboard-link");
    if (dashboard instanceof HTMLAnchorElement) {
      const returnLink = document.createElement("a");
      returnLink.className = "acp-app-nav-error-link";
      returnLink.href = dashboard.href;
      returnLink.textContent = "Kontrol paneline dön";
      actions.appendChild(returnLink);
    }

    const retry = document.createElement("button");
    retry.className = "acp-app-nav-retry";
    retry.type = "button";
    retry.textContent = "Yeniden dene";
    retry.addEventListener("click", () => {
      retry.disabled = true;
      retry.textContent = "Yükleniyor…";
      host.setAttribute("aria-busy", "true");
      void populate().catch(showNavigationFailure);
    });
    actions.appendChild(retry);
    host.replaceChildren(...fallbackGroups, status, actions);
  };

  void populate().catch(showNavigationFailure);
})();
