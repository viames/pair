const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const test = require("node:test");
const vm = require("node:vm");

const skeletonJs = fs.readFileSync(path.join(__dirname, "../../assets/PairSkeleton.js"), "utf8");
const pairUiJs = fs.readFileSync(path.join(__dirname, "../../assets/PairUI.js"), "utf8");

/** Provide the DOM operations used by both assets without installing a browser shim. */
function fixture() {
  const timers = new Map();
  const windowListeners = new Map();
  const documentListeners = new Map();
  let tick = 0;
  let nextRegion;
  const media = {
    matches: true,
    addEventListener(type, handler) { this.handler = handler; },
    removeEventListener() { this.handler = null; },
  };

  class Element {
    /** Model a node's own attributes, parent and class state. */
    constructor(attributes = {}, parent = null) {
      this.attributes = new Map(Object.entries(attributes));
      this.parent = parent;
      this.children = [];
      this.isConnected = true;
      this.classes = new Set();
      this.classList = {
        toggle: (name, value) => value ? this.classes.add(name) : this.classes.delete(name),
      };
      parent?.children.push(this);
    }

    matches(selector) { return selector === "[data-pair-skeleton]" && this.hasAttribute("data-pair-skeleton"); }
    closest(selector) { return this.matches(selector) ? this : this.parent?.closest(selector) ?? null; }
    hasAttribute(name) { return this.attributes.has(name); }
    getAttribute(name) { return this.attributes.get(name) ?? null; }
    setAttribute(name, value) { this.attributes.set(name, value); }
    removeAttribute(name) { this.attributes.delete(name); }
    querySelectorAll(selector) {
      const name = selector.slice(1, -1);
      return this.children.flatMap(child => [
        ...(child.hasAttribute(name) ? [child] : []),
        ...child.querySelectorAll(selector),
      ]);
    }
    contains() { return false; }
    dispatchEvent() {}
    replaceWith(replacement) { this.replacement = replacement; this.isConnected = false; }
  }

  const document = {
    addEventListener(type, handler) { documentListeners.set(type, handler); },
    querySelector() { return null; },
    dispatchEvent() {},
    baseURI: "https://example.test/",
  };
  const window = {
    addEventListener(type, handler) { windowListeners.set(type, handler); },
    matchMedia() { return media; },
    location: new URL("https://example.test/orders"),
  };
  const global = {
    window, document, URL, Headers, AbortController, DOMException, HTMLElement: Element,
    CustomEvent: class {},
    DOMParser: class { parseFromString() { return {querySelectorAll: () => [nextRegion]}; } },
    setTimeout(task, delay) { timers.set(++tick, {task, delay}); return tick; },
    clearTimeout(id) { timers.delete(id); },
  };
  vm.runInNewContext(skeletonJs, global);
  vm.runInNewContext(pairUiJs, global);

  /** Create the same marked area that a server-rendered view would return. */
  function area(attributes = {}, parent = null) {
    const root = new Element({"data-pair-skeleton": "", "data-pair-region": "orders", ...attributes}, parent);
    const results = new Element({"data-pair-skeleton-results": ""}, root);
    const content = new Element({"data-pair-skeleton-content": ""}, results);
    const placeholder = new Element({"data-pair-skeleton-placeholder": "", hidden: ""}, results);
    const status = new Element({"data-pair-skeleton-status": "Updating"}, root);
    status.textContent = "";
    return {root, results, content, status, placeholder};
  }

  return {
    area, timers, media, window, windowListeners, documentListeners,
    setNextRegion(region) { nextRegion = region; },
  };
}

/** Run only the expected timer, independent of host timing. */
function runTimer(timers, delay) {
  const entry = [...timers].find(([, timer]) => timer.delay === delay);
  assert.ok(entry, `missing timer for ${delay} ms`);
  timers.delete(entry[0]);
  entry[1].task();
}

test("delays the placeholder but announces work immediately and skips fast updates", () => {
  const {area, timers, window} = fixture();
  const panel = area();
  const end = window.PairSkeleton.begin(panel.root);
  assert.equal(panel.results.getAttribute("aria-busy"), "true");
  assert.equal(panel.status.textContent, "Updating");
  assert.ok(panel.placeholder.hasAttribute("hidden"));
  end();
  assert.equal(timers.size, 0);
  assert.equal(panel.status.textContent, "");

  const finish = window.PairSkeleton.begin(panel.root);
  runTimer(timers, 150);
  assert.ok(panel.content.hasAttribute("hidden"));
  assert.ok(!panel.placeholder.hasAttribute("hidden"));
  finish();
  assert.ok(!panel.content.hasAttribute("hidden"));
  assert.ok(panel.placeholder.hasAttribute("hidden"));
  assert.equal(panel.results.getAttribute("aria-busy"), null);
});

test("supports immediate skeletons and leaves nested areas independent", () => {
  const {area, window} = fixture();
  const parent = area({"data-pair-skeleton-delay": "0"});
  const child = area({}, parent.root);
  parent.content.setAttribute("hidden", "until-found");
  const old = window.PairSkeleton.begin(parent.root);
  const latest = window.PairSkeleton.begin(parent.root);
  old();
  assert.ok(!parent.placeholder.hasAttribute("hidden"));
  assert.ok(!child.content.hasAttribute("hidden"));
  assert.ok(child.placeholder.hasAttribute("hidden"));
  latest();
  assert.equal(parent.content.getAttribute("hidden"), "until-found");
});

test("reveals and restores all responsive placeholders in the same area", () => {
  const {area, window} = fixture();
  const panel = area({"data-pair-skeleton-delay": "0"});
  const second = new panel.placeholder.constructor({"data-pair-skeleton-placeholder": "", hidden: ""}, panel.results);
  const finish = window.PairSkeleton.begin(panel.root);
  assert.ok(!panel.placeholder.hasAttribute("hidden"));
  assert.ok(!second.hasAttribute("hidden"));
  assert.ok(panel.content.hasAttribute("hidden"));
  finish();
  assert.ok(panel.placeholder.hasAttribute("hidden"));
  assert.ok(second.hasAttribute("hidden"));
  assert.ok(!panel.content.hasAttribute("hidden"));
});

test("resets on a media change and restores a cached navigation", () => {
  const {area, media, timers, window, windowListeners} = fixture();
  const panel = area({"data-pair-skeleton-delay": "0", "data-pair-skeleton-media": "(max-width: 700px)"});
  media.matches = false;
  window.PairSkeleton.begin(panel.root);
  assert.equal(panel.status.textContent, "");

  media.matches = true;
  window.PairSkeleton.begin(panel.root, {navigation: true});
  assert.equal(panel.status.textContent, "Updating");
  windowListeners.get("pageshow")({persisted: false});
  assert.equal(panel.status.textContent, "Updating");
  windowListeners.get("pageshow")({persisted: true});
  assert.equal(panel.status.textContent, "");
  assert.equal(timers.size, 0);

  window.PairSkeleton.begin(panel.root, {navigation: true});
  media.handler({matches: false});
  assert.equal(panel.status.textContent, "");
  assert.equal(timers.size, 0);
});

test("gives a native submit immediate feedback while preserving the default action", () => {
  const {area, timers, documentListeners} = fixture();
  const panel = area({"data-pair-skeleton-delay": "0"});
  const form = {
    action: "https://example.test/orders",
    method: "get",
    closest() { return {closest() { return panel.root; }}; },
  };
  const submit = documentListeners.get("submit");
  submit({target: form, defaultPrevented: true});
  assert.ok(panel.placeholder.hasAttribute("hidden"));
  submit({target: form});
  assert.ok(!panel.placeholder.hasAttribute("hidden"));
  runTimer(timers, 30000);
  assert.ok(panel.placeholder.hasAttribute("hidden"));
});

test("keeps the active skeleton through a superseded fragment and restores an errored region", async () => {
  const {area, window, setNextRegion} = fixture();
  const panel = area({"data-pair-skeleton-delay": "0"});
  const requests = [];
  window.PairUI.http.get = () => new Promise((resolve, reject) => requests.push({resolve, reject}));

  const old = window.PairUI.region.refresh(panel.root);
  const latest = window.PairUI.region.refresh(panel.root);
  requests[0].resolve("Older HTML");
  await assert.rejects(old, {name: "AbortError"});
  assert.ok(panel.root.classes.has("is-loading"));
  assert.equal(panel.root.getAttribute("aria-busy"), null);
  assert.equal(panel.results.getAttribute("aria-busy"), "true");
  assert.equal(panel.status.textContent, "Updating");
  assert.ok(!panel.placeholder.hasAttribute("hidden"));
  assert.equal(panel.root.replacement, undefined);

  requests[1].reject(new Error("network error"));
  await assert.rejects(latest, /network error/);
  assert.equal(panel.results.getAttribute("aria-busy"), null);
  assert.equal(panel.status.textContent, "");
  assert.ok(!panel.root.classes.has("is-loading"));
  assert.ok(panel.placeholder.hasAttribute("hidden"));

  const replacement = area();
  setNextRegion(replacement.root);
  const success = window.PairUI.region.refresh(panel.root);
  requests[2].resolve("New HTML");
  assert.equal(await success, replacement.root);
  assert.equal(panel.root.replacement, replacement.root);
  assert.ok(replacement.placeholder.hasAttribute("hidden"));
});

test("hands ARIA ownership from a plain region to its skeleton and restores authored state", async () => {
  const {area, media, window} = fixture();
  const panel = area({
    "aria-busy": "false",
    "data-pair-skeleton-media": "(max-width: 700px)",
  });
  panel.results.setAttribute("aria-busy", "false");
  const requests = [];
  window.PairUI.http.get = () => new Promise((resolve, reject) => requests.push({reject}));

  media.matches = false;
  const ordinary = window.PairUI.region.refresh(panel.root);
  assert.equal(panel.root.getAttribute("aria-busy"), "true");
  assert.equal(panel.results.getAttribute("aria-busy"), "false");

  media.matches = true;
  const enhanced = window.PairUI.region.refresh(panel.root);
  assert.equal(panel.root.getAttribute("aria-busy"), "false");
  assert.equal(panel.results.getAttribute("aria-busy"), "true");
  assert.equal(panel.status.textContent, "Updating");

  requests[0].reject(new DOMException("Aborted", "AbortError"));
  await assert.rejects(ordinary, {name: "AbortError"});
  assert.equal(panel.results.getAttribute("aria-busy"), "true");

  requests[1].reject(new Error("network error"));
  await assert.rejects(enhanced, /network error/);
  assert.equal(panel.root.getAttribute("aria-busy"), "false");
  assert.equal(panel.results.getAttribute("aria-busy"), "false");
});

test("uses the standard busy state when PairSkeleton is absent", async () => {
  const {area, window} = fixture();
  const panel = area();
  delete window.PairSkeleton;
  window.PairUI.http.get = async () => { throw new Error("network error"); };

  const pending = window.PairUI.region.refresh(panel.root);
  assert.equal(panel.root.getAttribute("aria-busy"), "true");
  assert.ok(panel.placeholder.hasAttribute("hidden"));
  await assert.rejects(pending, /network error/);
  assert.equal(panel.root.getAttribute("aria-busy"), null);
});
