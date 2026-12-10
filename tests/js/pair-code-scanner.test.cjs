const assert = require("node:assert/strict");
const { readFileSync } = require("node:fs");
const { join } = require("node:path");
const test = require("node:test");
const { runInNewContext } = require("node:vm");
const source = readFileSync(join(__dirname, "../../assets/PairCodeScanner.js"), "utf8");

/** Exercise the browser asset with event targets and synthetic media. */
function fixture() {
  const window = new EventTarget();
  const document = new EventTarget();
  const video = { srcObject: null };
  runInNewContext(source, { window, document, AbortController });
  return { scanner: window.PairCodeScanner, window, document, video };
}

test("releases the decoder and the preview before delivering one raw code", async () => {
  const { scanner, video } = fixture();
  const events = [];
  let port;
  const session = scanner.start(video, {
    connect(target, callbacks) {
      port = callbacks;
      target.srcObject = { getTracks: () => [{ stop: () => events.push("track stopped") }] };
      return () => events.push("decoder stopped");
    },
    onClose: () => events.push("closed"),
    onCode: code => events.push(code),
  });

  assert.equal(await session.ready, true);
  port.read("000012");
  port.read("000013");
  session.stop();
  assert.equal(video.srcObject, null);
  assert.deepEqual(events, ["decoder stopped", "track stopped", "closed", "000012"]);
});

test("releases late connections without clearing a newer session's preview", async () => {
  const { scanner, video } = fixture();
  const events = [];
  let releaseFirst;
  let firstPort;
  const first = scanner.start(video, {
    connect(target, callbacks) {
      firstPort = callbacks;
      return new Promise(resolve => { releaseFirst = resolve; });
    },
    onCode: code => events.push(code),
    onClose: () => events.push("first closed"),
  });
  const newStream = { getTracks: () => [] };
  const second = scanner.start(video, {
    connect(target) {
      target.srcObject = newStream;
      return () => events.push("second disposed");
    },
  });
  firstPort.read("stale");
  firstPort.fail(new Error("stale error"));
  releaseFirst(() => events.push("first disposed"));

  assert.equal(firstPort.signal.aborted, true);
  assert.equal(await first.ready, false);
  assert.equal(await second.ready, true);
  assert.equal(video.srcObject, newStream);
  assert.deepEqual(events, ["first closed", "first disposed"]);
  second.stop();
});

test("stops a live session on page hide or visibility loss", async () => {
  for (const reason of ["pagehide", "visibilitychange"]) {
    const { scanner, window, document, video } = fixture();
    let closed = 0;
    let disposed = 0;
    const session = scanner.start(video, {
      connect() { return () => { disposed++; }; },
      onClose() { closed++; },
    });
    await session.ready;
    document.hidden = true;
    (reason === "pagehide" ? window : document).dispatchEvent(new Event(reason));
    session.stop();
    assert.equal(closed, 1);
    assert.equal(disposed, 1);
  }
});

test("distinguishes a rejected connection from a terminal decoder error", async () => {
  const { scanner, video } = fixture();
  const phases = [];
  const rejected = scanner.start(video, {
    async connect() { throw new Error("Permission denied"); },
    onError(error, phase) { phases.push(error.message, phase); },
  });
  assert.equal(await rejected.ready, false);

  let port;
  const reading = scanner.start(video, {
    connect(target, callbacks) { port = callbacks; return () => {}; },
    onError(error, phase) { phases.push(error.message, phase); },
  });
  await reading.ready;
  port.fail(new Error("Reader failed"));
  assert.deepEqual(phases, ["Permission denied", "connection", "Reader failed", "reading"]);
});
