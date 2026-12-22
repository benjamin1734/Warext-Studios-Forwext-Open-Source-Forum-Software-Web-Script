import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import vm from "node:vm";

const source = readFileSync(new URL("../../public/assets/page-loader.js", import.meta.url), "utf8");

test("navigation loader restores cached pages without beforeunload", () => {
  const events = new Map();
  const classes = new Set();
  const loader = { setAttribute(name, value) { this[name] = value; } };
  const listen = (name, fn) => events.set(name, fn);
  const window = { addEventListener: listen, setTimeout: () => 1, clearTimeout() {} };
  const document = {
    documentElement: { classList: { add: x => classes.add(x), remove: x => classes.delete(x) } },
    querySelector: () => loader, readyState: "complete", addEventListener: listen,
  };
  vm.runInNewContext(source, { window, document, performance: { now: () => 0 } });
  assert.equal(events.has("beforeunload"), false);
  events.get("pagehide")();
  assert.equal(classes.has("fx-loader-active"), true);
  assert.equal(loader["aria-hidden"], "false");
  events.get("pageshow")({ persisted: true });
  assert.equal(classes.has("fx-loader-active"), false);
  assert.equal(loader["aria-hidden"], "true");
});
