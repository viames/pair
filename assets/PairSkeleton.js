(function (global) {
  "use strict";

  const areaSelector = "[data-pair-skeleton]";
  const triggerSelector = "[data-pair-skeleton-trigger]";
  const activeAreas = new WeakMap();
  const pendingNavigations = new Set();

  /** Find parts that belong to this area, including nested layouts with their own areas. */
  function parts(area, name) {
    return Array.from(area.querySelectorAll(`[data-pair-skeleton-${name}]`))
      .filter(element => element.closest(areaSelector) === area);
  }

  /** Restore authored attributes and clear only the timers owned by this area. */
  function resetArea(area, state) {
    clearTimeout(state.revealTimer);
    clearTimeout(state.navigationTimer);
    state.media?.removeEventListener("change", state.onMediaChange);
    if (state.status) state.status.textContent = state.statusText;
    for (const [element, hidden] of state.visibility) {
      if (hidden === null) element.removeAttribute("hidden");
      else element.setAttribute("hidden", hidden);
    }
    if (state.busy === null) state.results.removeAttribute("aria-busy");
    else state.results.setAttribute("aria-busy", state.busy);
    pendingNavigations.delete(area);
    activeAreas.delete(area);
  }

  /** Limit listeners to normal document navigations on the current origin and tab. */
  function nativeDestination(value, target) {
    const destination = target || document.querySelector("base[target]")?.target;
    if (destination && destination.toLowerCase() !== "_self") return false;
    try {
      const url = new URL(value, document.baseURI);
      return url.origin === global.location.origin && /^https?:$/.test(url.protocol);
    } catch {
      return false;
    }
  }

  class PairSkeleton {
    /** Report whether PairSkeleton currently owns the busy state of this area. */
    static isActive(area) {
      return activeAreas.has(area);
    }

    /**
     * Mark an opt-in area as busy and return a callback that settles only this update.
     * Navigation mode also settles when the page is restored or a browser load is stopped.
     */
    static begin(area, {navigation = false} = {}) {
      if (!area?.matches(areaSelector)) return () => {};
      let state = activeAreas.get(area);
      if (!state) {
        const query = area.getAttribute("data-pair-skeleton-media");
        const media = query ? global.matchMedia(query) : null;
        if (media && !media.matches) return () => {};

        const placeholders = parts(area, "placeholder");
        if (!placeholders.length) return () => {};
        const [status] = parts(area, "status");
        const [results = area] = parts(area, "results");
        const content = parts(area, "content");
        state = {
          visibility: [...placeholders, ...content].map(element => [element, element.getAttribute("hidden")]),
          busy: results.getAttribute("aria-busy"),
          results, status, statusText: status?.textContent, media,
          /** Settle when the area's display policy changes mid-request. */
          onMediaChange(event) {
            if (!event.matches && activeAreas.get(area) === state) resetArea(area, state);
          },
        };
        activeAreas.set(area, state);
        media?.addEventListener("change", state.onMediaChange);
        results.setAttribute("aria-busy", "true");
        if (status) status.textContent = status.getAttribute("data-pair-skeleton-status") || state.statusText;

        /** Swap only the declared parts, keeping filters and other controls interactive. */
        function reveal() {
          for (const element of content) element.setAttribute("hidden", "");
          for (const placeholder of placeholders) placeholder.removeAttribute("hidden");
        }

        const delay = Number(area.getAttribute("data-pair-skeleton-delay") ?? 150);
        if (delay === 0) reveal();
        else state.revealTimer = setTimeout(reveal, Number.isFinite(delay) && delay > 0 ? delay : 150);
      }

      const owner = Symbol();
      state.owner = owner;
      clearTimeout(state.navigationTimer);
      if (navigation) {
        pendingNavigations.add(area);
        state.navigationTimer = setTimeout(finish, 30000);
      } else {
        pendingNavigations.delete(area);
      }

      /** An older completion cannot remove the latest update's feedback. */
      function finish() {
        if (activeAreas.get(area)?.owner === owner) resetArea(area, state);
      }

      return finish;
    }

    static autoBind({
      startEvents = ["pair:router:loading", "pair:pwa:background-refresh-start"],
      stopEvents = ["pair:router:navigated", "pair:pwa:background-refresh-success", "pair:pwa:background-refresh-error"],
      withStyles = true,
      root = document,
    } = {}) {
      if (withStyles) {
        this.ensureStyles();
      }

      for (const ev of startEvents) {
        window.addEventListener(ev, () => this.show(root));
      }

      for (const ev of stopEvents) {
        window.addEventListener(ev, () => this.hide(root));
      }
    }

    static defaultCss() {
      return [
        "[data-skeleton]{position:relative;overflow:hidden;background:#f1f3f5;color:transparent;}",
        "[data-skeleton].pair-skeleton-active::after{",
        "content:\"\";position:absolute;inset:0;transform:translateX(-100%);",
        "background:linear-gradient(90deg,transparent,rgba(255,255,255,.55),transparent);",
        "animation:pair-skeleton-shimmer 1.2s infinite;}",
        "@keyframes pair-skeleton-shimmer{100%{transform:translateX(100%);}}",
        "@media (prefers-reduced-motion: reduce){[data-skeleton].pair-skeleton-active::after{animation:none;}}",
      ].join("\n");
    }

    static ensureStyles(cssText = null) {
      if (document.getElementById("pair-skeleton-style")) return;

      const style = document.createElement("style");
      style.id = "pair-skeleton-style";
      style.textContent = cssText || this.defaultCss();
      document.head.appendChild(style);
    }

    static hide(root = document) {
      this._each(root, (el) => {
        el.removeAttribute("aria-busy");
        el.removeAttribute("data-skeleton-active");
        el.classList.remove("pair-skeleton-active");
      });
    }

    static show(root = document) {
      this._each(root, (el) => {
        el.setAttribute("aria-busy", "true");
        el.setAttribute("data-skeleton-active", "true");
        el.classList.add("pair-skeleton-active");
      });
    }

    static wrapPromise(promise, root = document) {
      this.show(root);
      return Promise.resolve(promise).finally(() => this.hide(root));
    }

    static _each(root, callback) {
      const nodes = Array.from(root.querySelectorAll("[data-skeleton]"));
      for (const el of nodes) {
        callback(el);
      }
    }
  }

  /** Preserve all default form and browser submission behavior. */
  document.addEventListener("submit", function onSubmit(event) {
    const form = event.target;
    const trigger = form.closest?.(triggerSelector);
    if (event.defaultPrevented || !trigger) return;
    const submitter = event.submitter;
    const method = submitter?.getAttribute("formmethod") || form.method;
    const action = submitter?.getAttribute("formaction") ?? form.action;
    const target = submitter?.getAttribute("formtarget") ?? form.target;
    if (method?.toLowerCase() === "dialog" || !nativeDestination(action, target)) return;
    PairSkeleton.begin(trigger.closest(areaSelector), {navigation: true});
  });

  /** Preserve downloads, modifier clicks and same-document anchor navigation. */
  document.addEventListener("click", function onLink(event) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest?.(`a[href]${triggerSelector}`);
    if (!link || link.hasAttribute("download") || !nativeDestination(link.href, link.target)) return;
    const url = new URL(link.href);
    if (url.pathname === global.location.pathname && url.search === global.location.search && url.href.includes("#")) return;
    PairSkeleton.begin(link.closest(areaSelector), {navigation: true});
  });

  /** Restore a document returning from the browser's back/forward cache. */
  global.addEventListener("pageshow", function onPageShow(event) {
    if (!event.persisted) return;
    for (const area of pendingNavigations) resetArea(area, activeAreas.get(area));
  });

  PairSkeleton.version = "0.4.0";

  global.Pair = global.Pair || {};
  global.Pair.Skeleton = PairSkeleton;
  global.PairSkeleton = PairSkeleton;
})(window);
