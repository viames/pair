(function (global) {
  "use strict";

  let activeStop;

  class PairCodeScanner {
    /**
     * Start a one-shot camera session using the application's decoder.
     * connect(video, {signal, read, fail}) returns a disposer for that connection.
     */
    static start(video, { connect, onCode, onError, onClose }) {
      if (!video || typeof connect !== "function") {
        throw new TypeError("PairCodeScanner requires a video and a decoder connection.");
      }

      activeStop?.();
      const controller = new AbortController();
      const signal = controller.signal;
      let disconnect;

      /** Close the preview as well as a connection which has already become ready. */
      function stop() {
        if (signal.aborted) return;
        if (activeStop === stop) activeStop = undefined;
        global.removeEventListener("pagehide", stop);
        document.removeEventListener("visibilitychange", onVisibilityChange);
        const stream = video.srcObject;
        controller.abort();
        try {
          disconnect?.();
        } finally {
          for (const track of stream?.getTracks?.() || []) track.stop();
          if (video.srcObject === stream) video.srcObject = null;
          onClose?.();
        }
      }

      /** Never keep scanning while the page is hidden. */
      function onVisibilityChange() {
        if (document.hidden) stop();
      }

      /** Deliver at most one raw code, after releasing the session. */
      function read(code) {
        if (signal.aborted) return;
        stop();
        onCode?.(code);
      }

      /** Report errors only while this session still owns the scanner. */
      function fail(error, phase = "reading") {
        if (signal.aborted) return;
        stop();
        onError?.(error, phase);
      }

      /** Release a decoder that finished opening after cancellation or replacement. */
      async function run() {
        try {
          disconnect = await connect(video, { signal, read, fail });
          if (typeof disconnect !== "function") throw new TypeError("The decoder connection must return a disposer.");
          if (!signal.aborted) return true;
          disconnect();
        } catch (error) {
          fail(error, "connection");
        }
        return false;
      }

      activeStop = stop;
      global.addEventListener("pagehide", stop);
      document.addEventListener("visibilitychange", onVisibilityChange);
      return { ready: run(), stop };
    }
  }

  global.Pair = global.Pair || {};
  global.Pair.CodeScanner = PairCodeScanner;
  global.PairCodeScanner = PairCodeScanner;
})(window);
