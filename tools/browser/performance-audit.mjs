import { spawn } from "node:child_process";
import { mkdtemp, readFile, rm } from "node:fs/promises";
import os from "node:os";
import path from "node:path";

// Uses a single isolated Chrome process and the built-in DevTools protocol.
const url = process.argv[2] ?? "https://forwext.warext.com/";
const chrome = process.env.CHROME_PATH ?? "C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe";
const profile = await mkdtemp(path.join(os.tmpdir(), "forwext-audit-"));
const browser = spawn(chrome, [
  "--headless=new", "--disable-gpu", "--no-first-run", "--no-default-browser-check",
  "--remote-debugging-port=0", `--user-data-dir=${profile}`, "about:blank",
], { windowsHide: true, stdio: "ignore" });
let socket;
const delay = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
try {
  let port;
  for (let i = 0; i < 100; i++) {
    try {
      port = Number((await readFile(path.join(profile, "DevToolsActivePort"), "utf8")).split("\n")[0]);
      if (port) break;
    } catch {}
    if (browser.exitCode !== null) throw new Error(`Chrome exited: ${browser.exitCode}`);
    await delay(100);
  }
  if (!port) throw new Error("Chrome DevTools did not start");
  const targets = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
  socket = new WebSocket(targets.find((target) => target.type === "page").webSocketDebuggerUrl);
  await new Promise((resolve, reject) => {
    socket.addEventListener("open", resolve, { once: true });
    socket.addEventListener("error", reject, { once: true });
  });
  let id = 0;
  const pending = new Map();
  const errors = [];
  const sheets = new Map();
  socket.addEventListener("message", ({ data }) => {
    const message = JSON.parse(data);
    if (message.id) {
      const entry = pending.get(message.id);
      if (!entry) return;
      pending.delete(message.id);
      if (message.error) entry.reject(new Error(message.error.message));
      else entry.resolve(message.result);
    } else if (message.method === "Network.responseReceived" && message.params.response.status >= 400) {
      errors.push({ status: message.params.response.status, url: message.params.response.url });
    } else if (message.method === "Network.loadingFailed") {
      errors.push({ type: "loadingFailed", requestId: message.params.requestId, error: message.params.errorText });
    } else if (message.method === "Runtime.exceptionThrown") {
      errors.push({ type: "exception", error: message.params.exceptionDetails.text });
    } else if (message.method === "CSS.styleSheetAdded") {
      sheets.set(message.params.header.styleSheetId, message.params.header.sourceURL);
    }
  });
  const send = (method, params = {}) => new Promise((resolve, reject) => {
    const key = ++id;
    pending.set(key, { resolve, reject });
    socket.send(JSON.stringify({ id: key, method, params }));
  });
  await send("Page.enable");
  await send("Network.enable");
  await send("Runtime.enable");
  await send("DOM.enable");
  await send("CSS.enable");
  await send("Page.addScriptToEvaluateOnNewDocument", { source: `
    window.forwextLcp = null;
    new PerformanceObserver(list => {
      for (const entry of list.getEntries()) window.forwextLcp = {
        time: entry.startTime, url: entry.url, element: entry.element?.className
      };
    }).observe({ type: "largest-contentful-paint", buffered: true });
  ` });
  await send("CSS.startRuleUsageTracking");
  await send("Page.navigate", { url });
  await delay(8000);
  const metrics = await send("Runtime.evaluate", {
    expression: `JSON.stringify({
      title: document.title, lcp: window.forwextLcp,
      paint: performance.getEntriesByType("paint").map(e => ({name:e.name, time:e.startTime})),
      resources: performance.getEntriesByType("resource").length,
      colors: [...document.querySelectorAll(".forum-home-meta .breadcrumbs a,.forum-category-count,.forum-side-copy")].slice(0,12)
        .map(e => ({text:e.textContent.trim().slice(0,60), color:getComputedStyle(e).color,
          background:getComputedStyle(e).backgroundColor}))
    })`, returnByValue: true,
  });
  const coverage = await send("CSS.stopRuleUsageTracking");
  const used = new Map();
  for (const rule of coverage.ruleUsage) {
    if (rule.used) used.set(rule.styleSheetId, (used.get(rule.styleSheetId) ?? 0) + rule.endOffset - rule.startOffset);
  }
  const css = [];
  for (const [sheetId, source] of sheets) {
    const { text } = await send("CSS.getStyleSheetText", { styleSheetId: sheetId });
    css.push({ source, characters: text.length, usedRuleCharacters: used.get(sheetId) ?? 0 });
  }
  console.log(JSON.stringify({ url, metrics: JSON.parse(metrics.result.value), errors, css }, null, 2));
} finally {
  socket?.close();
  browser.kill();
  await delay(1000);
  if (path.dirname(path.resolve(profile)) === path.resolve(os.tmpdir())
    && path.basename(profile).startsWith("forwext-audit-")) {
    await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 300 }).catch(() => {});
  }
}
