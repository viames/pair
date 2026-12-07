/** Optional navigation and tab-local section restoration for server-rendered pages. */
(function (global) {
  "use strict";

  const mounts = new WeakMap();

  /** Enhance ordinary links while leaving route ownership and authorization to the app. */
  function mount(root, options) {
    mounts.get(root)?.();

    const base = new URL(".", options.base ?? document.baseURI);
    const prefix = options.storagePrefix ?? "pair.navigation." + base.pathname + (options.scope ?? "") + ".";
    const compact = global.matchMedia("(max-width: 767.98px)");
    const enabled = options.enabled ?? (() => compact.matches);
    const links = [...root.querySelectorAll("a[data-pair-destination]")];
    const defaults = new Map(links.map(link => [link, link.getAttribute("href")]));
    let active = true;

    /** Reject links outside the app, including entries edited in session storage. */
    function localUrl(value) {
      if (!value) return null;
      try {
        const url = new URL(value, base);
        return url.protocol === base.protocol && url.origin === base.origin && !url.username && !url.password && url.pathname.startsWith(base.pathname)
          ? url : null;
      } catch (error) {
        return null;
      }
    }

    /** Fall back to the rendered links when storage is disabled or unreadable. */
    function read(key) {
      try { return JSON.parse(global.sessionStorage.getItem(prefix + key)); }
      catch (error) { return null; }
    }

    /** Write or consume state in the current browser tab. */
    function write(key, value) {
      try {
        if (value === null) global.sessionStorage.removeItem(prefix + key);
        else global.sessionStorage.setItem(prefix + key, JSON.stringify(value));
      } catch (error) { /* Navigation still uses its real links. */ }
    }

    /** Use only a stored URL that still belongs to the destination it represents. */
    function sectionState(section) {
      if (!section) return null;
      const state = read(section);
      const url = typeof state?.url === "string" && localUrl(state.url);
      return url && options.section(url) === section && Number.isFinite(state.scroll) ? state : null;
    }

    /** Refresh links on entry and when the page is brought back from the browser cache. */
    function syncLinks() {
      for (const link of links) {
        const state = enabled() && sectionState(link.dataset.pairDestination);
        link.setAttribute("href", state ? state.url : defaults.get(link));
      }
    }

    /** Retain the canonical listing URL and its scroll position, independently for each section. */
    function remember() {
      if (!enabled()) return;
      const url = localUrl(options.pageUrl ? options.pageUrl() : global.location.href);
      const section = url && options.section(url);
      if (!section) return;
      url.hash = "";
      write(section, {...options.capture?.(section), url: url.href, scroll: global.scrollY});
    }

    /** Mark normal same-tab navigation and leave modifiers, downloads and new tabs alone. */
    function markSwitch(event) {
      const link = event.currentTarget;
      if (!enabled() || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
        || (link.target && link.target !== "_self") || link.hasAttribute("download")) return;
      const target = localUrl(link.href);
      const section = link.dataset.pairDestination;
      if (!target || options.section(target) !== section) return;
      const current = localUrl(global.location.href);
      if (current && options.section(current) === section) {
        event.preventDefault();
        return;
      }
      write("@switch", {url: target.href});
    }

    /** Resume only a marked switch to this exact URL, without overriding Back or an initial deep link. */
    async function resume() {
      if (!enabled()) return;
      const pending = read("@switch");
      write("@switch", null);
      const url = localUrl(global.location.href);
      if (!url || pending?.url !== url.href) return;
      const section = options.section(url);
      const state = sectionState(section);
      if (state?.url !== url.href) return;
      try { await options.beforeRestore?.(state, section); }
      catch (error) { return; }
      if (!active) return;
      global.requestAnimationFrame(function alignSection() {
        if (active && enabled() && global.location.href === url.href) {
          global.scrollTo({top: state.scroll, behavior: "instant"});
        }
      });
    }

    /** Release the handlers when an app replaces this navigation region. */
    function unmount() {
      if (!active) return;
      active = false;
      for (const link of links) {
        link.removeEventListener("click", markSwitch);
        link.setAttribute("href", defaults.get(link));
      }
      global.removeEventListener("pagehide", remember);
      global.removeEventListener("pageshow", syncLinks);
      compact.removeEventListener("change", syncLinks);
      mounts.delete(root);
    }

    mounts.set(root, unmount);
    for (const link of links) link.addEventListener("click", markSwitch);
    global.addEventListener("pagehide", remember);
    global.addEventListener("pageshow", syncLinks);
    compact.addEventListener("change", syncLinks);
    syncLinks();
    resume();
    return unmount;
  }

  global.Pair = global.Pair || {};
  global.Pair.Navigation = global.PairNavigation = {mount};
})(window);
