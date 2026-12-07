// Copy a server address without leaving the detail page or contacting a service.
(() => {
  "use strict";

  const copyText = async (value) => {
    try {
      if (navigator.clipboard && typeof navigator.clipboard.writeText === "function") {
        await navigator.clipboard.writeText(value);
        return true;
      }
    } catch {
      // Use the browser's local selection fallback if clipboard access is denied.
    }

    const field = document.createElement("textarea");
    field.value = value;
    field.readOnly = true;
    field.setAttribute("aria-hidden", "true");
    field.style.cssText = "position:fixed;left:-9999px;top:0;opacity:0";
    document.body.append(field);
    let copied = false;
    try {
      field.focus();
      field.select();
      copied = document.execCommand("copy");
    } catch {
      copied = false;
    } finally {
      field.remove();
    }
    return copied;
  };

  document.addEventListener("click", async (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const button = target.closest("[data-minecraft-server-copy-button]");
    if (!(button instanceof HTMLButtonElement) || button.disabled) return;
    const card = button.closest("[data-minecraft-server-copy]");
    const address = card?.querySelector("[data-minecraft-server-address]")?.textContent?.trim();
    const feedback = card?.querySelector("[data-minecraft-server-copy-status]");
    if (!address || !(feedback instanceof HTMLElement)) return;

    button.disabled = true;
    feedback.textContent = "";
    const copied = await copyText(address);
    feedback.textContent = copied
      ? "Sunucu adresi kopyalandı."
      : "Kopyalanamadı. Sunucu adresini seçip kopyalayabilirsin.";
    button.disabled = false;
  });
})();
