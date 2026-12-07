const assert = require("node:assert/strict");
const {readFileSync} = require("node:fs");
const {join} = require("node:path");
const {test} = require("node:test");
const {setImmediate} = require("node:timers/promises");
const {runInNewContext} = require("node:vm");

const source = readFileSync(join(__dirname, "../../assets/PairNavigation.js"), "utf8");
const base = "https://example.test/work/";
const prefix = "pair.navigation./work/.";

/** Use ordinary links and a fresh page lifecycle without a browser or external storage. */
function page(relative, storage = new Map(), overrides = {}) {
  const window = new EventTarget();
  const media = new EventTarget();
  media.matches = true;
  window.matchMedia = () => media;
  window.location = new URL(relative, base);
  window.scrollY = 250;
  window.sessionStorage = {
    getItem: key => storage.get(key) ?? null,
    setItem: (key, value) => storage.set(key, value),
    removeItem: key => storage.delete(key)
  };
  const scrolls = [];
  window.requestAnimationFrame = callback => callback();
  window.scrollTo = options => scrolls.push(options.top);
  runInNewContext(source, {window, URL, document: {baseURI: base}});

  const links = ["orders", "calendar"].map(function makeLink(section) {
    const link = new EventTarget();
    link.dataset = {pairDestination: section};
    let href = section;
    Object.defineProperty(link, "href", {get: () => new URL(href, base).href});
    link.getAttribute = () => href;
    link.setAttribute = (name, value) => { href = value; };
    link.hasAttribute = () => false;
    return link;
  });
  const root = {querySelectorAll: () => links};
  const options = {...overrides, section(url) {
    const path = url.pathname.slice(new URL(base).pathname.length);
    return ["orders", "calendar"].includes(path) ? path : "";
  }};

  /** Simulate a normal click with optional modifiers or a different mouse button. */
  function click(index, modifiers = {}) {
    const event = Object.assign(new Event("click", {cancelable: true}), {button: 0, ...modifiers});
    return links[index].dispatchEvent(event);
  }

  return {window, media, links, scrolls, click, mount: () => window.PairNavigation.mount(root, options)};
}

test("switches to the canonical list and restores section state after readiness", async () => {
  const storage = new Map();
  const canonical = "orders?page=3&filter=overdue";
  const orders = page("orders", storage, {pageUrl: () => canonical, capture: () => ({filtersOpen: true})});
  orders.mount();
  orders.window.dispatchEvent(new Event("pagehide"));

  const calendar = page("calendar?view=month", storage);
  calendar.mount();
  assert.equal(calendar.links[0].href, base + canonical);
  assert.equal(calendar.click(0), true);

  let release;
  let restored;
  const returned = page(canonical, storage, {beforeRestore(state) {
    restored = {filtersOpen: state.filtersOpen, scroll: state.scroll};
    return new Promise(resolve => { release = resolve; });
  }});
  returned.mount();
  assert.deepEqual(restored, {filtersOpen: true, scroll: 250});
  assert.deepEqual(returned.scrolls, []);
  release();
  await setImmediate();
  assert.deepEqual(returned.scrolls, [250]);
  assert.equal(storage.has(prefix + "@switch"), false);
});

test("does not replace links with invalid, foreign, or different-base stored URLs", () => {
  for (const url of ["bad url", "https://outside.test/work/orders", "https://example.test/other/orders", base + "orders/edit/2", base + "calendar"]) {
    const storage = new Map([[prefix + "orders", JSON.stringify({url, scroll: 40})]]);
    const view = page("calendar", storage);
    view.mount();
    assert.equal(view.links[0].href, base + "orders");
  }
});

test("keeps modified clicks, _blank targets, wide viewports and native Back independent", () => {
  const storage = new Map([[prefix + "orders", JSON.stringify({url: base + "orders?filter=open", scroll: 250})]]);
  const view = page("calendar", storage);
  view.mount();
  assert.equal(view.click(0, {ctrlKey: true}), true);
  view.links[0].target = "_blank";
  assert.equal(view.click(0), true);
  assert.equal(storage.has(prefix + "@switch"), false);

  const back = page("orders?filter=open", storage);
  back.mount();
  assert.deepEqual(back.scrolls, []);
  assert.equal(back.click(0), false);
  back.media.matches = false;
  back.media.dispatchEvent(new Event("change"));
  assert.equal(back.links[0].href, base + "orders");
  assert.equal(back.click(0), true);
});

test("does not replace a saved listing from a detail or scroll after unmounting", async () => {
  const storage = new Map([[prefix + "orders", JSON.stringify({url: base + "orders?filter=open", scroll: 250})]]);
  const detail = page("orders/edit/2", storage);
  detail.mount();
  detail.window.dispatchEvent(new Event("pagehide"));
  detail.click(0);

  let release;
  const returned = page("orders?filter=open", storage, {beforeRestore: () => new Promise(resolve => { release = resolve; })});
  const unmount = returned.mount();
  unmount();
  release();
  await setImmediate();
  assert.deepEqual(returned.scrolls, []);
  assert.equal(returned.links[0].href, base + "orders");
});

test("keeps navigation usable without readable or writable storage", () => {
  const view = page("calendar");
  Object.defineProperty(view.window, "sessionStorage", {get() { throw new Error("Unavailable"); }});
  view.mount();
  view.window.dispatchEvent(new Event("pagehide"));
  assert.equal(view.click(0), true);
  assert.equal(view.links[0].href, base + "orders");
});
