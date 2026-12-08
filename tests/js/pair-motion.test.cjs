const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = readFileSync(join(__dirname, '../../assets/PairMotion.js'), 'utf8');

/** Create a small DOM double with deterministic geometry and animation progress. */
function fixture() {
	const runs = [];
	const preference = new EventTarget();
	preference.matches = false;

	/** Make an element with an isolated animation and DOM state. */
	function element() {
		const attributes = new Map();
		const events = new EventTarget();
		const names = new Set();
		return {
			children: [], style: { setProperty() {} }, x: 0, y: 0, offsetWidth: 100, offsetHeight: 40,
			classList: {
				add: name => names.add(name),
				contains: name => names.has(name),
				remove: name => names.delete(name),
				toggle: (name, enabled) => enabled ? names.add(name) : names.delete(name),
			},
			setAttribute: (name, value) => attributes.set(name, value),
			getAttribute: name => attributes.get(name) ?? null,
			removeAttribute: name => attributes.delete(name),
			getBoundingClientRect() { return { left: this.x, top: this.y, width: this.offsetWidth, height: this.offsetHeight }; },
			get firstElementChild() { return this.children[0]; },
			matches: () => false,
			querySelector: () => null,
			querySelectorAll: () => [],
			contains(other) { return other === this; },
			getClientRects: () => [1],
			addEventListener: events.addEventListener.bind(events),
			removeEventListener: events.removeEventListener.bind(events),
			dispatchEvent: events.dispatchEvent.bind(events),
			/** Assign each child to the same parent without duplicating existing nodes. */
			append(...children) {
				for (const child of children) {
					if (typeof child === 'string') continue;
					child.remove();
					child.parentElement = this;
					this.children.push(child);
				}
			},
			prepend(child) {
				this.append(child);
				this.children.unshift(this.children.pop());
			},
			remove() {
				if (!this.parentElement) return;
				this.parentElement.children = this.parentElement.children.filter(child => child !== this);
				this.parentElement = null;
			},
			/** Support a controlled intermediate frame, finish, and cancellation. */
			animate(frames, options) {
				let resolve;
				let reject;
				const finished = new Promise((complete, fail) => {
					resolve = complete;
					reject = fail;
				});
				const run = {
					target: this, frames, options, progress: 0, cancelled: false,
					finished,
					effect: { getComputedTiming: () => ({ progress: run.progress }) },
					finish: resolve,
					pause() { run.paused = true; },
					play() { run.paused = false; },
					cancel() {
						run.cancelled = true;
						reject(new Error('cancelled'));
					}
				};
				runs.push(run);
				return run;
			},
		};
	}

	const document = { createElement: element, hidden: false };
	const window = {
		matchMedia: () => preference, CSS: { supports: () => true },
		getComputedStyle: node => ({ opacity: '1', display: node.display ?? 'block', getPropertyValue: () => {
			for (let item = node; item; item = item.parentElement) if (item.tempo) return item.tempo;
			return '';
		}, translate: node.translate ?? 'none', transform: node.transform ?? 'none', scale: node.scale ?? 'none', color: '#17293a', backgroundColor: 'transparent', direction: node.direction ?? 'ltr' }),
		addEventListener() {}, removeEventListener() {}
	};
	vm.runInNewContext(source, { document, window });
	return { api: window.PairMotion, pair: window.Pair, element, preference, runs, document, window };
}

test('counter exposes the final text while only changed digits roll', async () => {
	const { api, pair, element, runs } = fixture();
	const root = element();
	const value = { textContent: '10' };
	root.querySelector = () => value;

	api.counter.set(root, '50');
	assert.equal(pair.Motion, api);
	assert.equal(value.textContent, '50');
	assert.equal(root.children[0].getAttribute('aria-hidden'), 'true');
	assert.equal(runs.length, 1);
	assert.equal(runs[0].options.duration, 340);
	assert.equal(root.children[0].children[0].children[0].children.map(frame => frame.textContent).join(''), '12345');

	runs[0].finish();
	await Promise.resolve();
	assert.equal(root.children.length, 0);
});

test('retargeting a counter starts at the fractional frame and stale cleanup preserves the new roll', async () => {
	const { api, element, runs } = fixture();
	const root = element();
	const value = { textContent: '10' };
	root.querySelector = () => value;

	api.counter.set(root, '50');
	runs[0].progress = 0.375; // The reel sits halfway between 2 and 3.
	api.counter.set(root, '40');
	await Promise.resolve();

	assert.equal(runs[0].cancelled, true);
	assert.equal(runs[1].frames[0].transform, 'translateY(-16.666666666666668%)');
	assert.equal(value.textContent, '40');
	assert.equal(root.children.length, 1);
});

test('reduced motion cancels owned effects and commits later counter values immediately', async () => {
	const { api, element, preference, runs } = fixture();
	const root = element();
	const value = { textContent: '10' };
	root.querySelector = () => value;

	api.counter.set(root, '50');
	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	await Promise.resolve();
	api.counter.set(root, '102');

	assert.equal(runs[0].cancelled, true);
	assert.equal(runs.length, 1);
	assert.equal(root.children.length, 0);
	assert.equal(value.textContent, '102');
});

test('selection slides and resizes with the same ease-in-out curve', () => {
	const styles = readFileSync(join(__dirname, '../../assets/pair-motion.css'), 'utf8');
	const indicatorRules = Array.from(styles.matchAll(/^\.pair-motion-selection-indicator \{([^}]+)\}/gm));
	const transition = indicatorRules.map(rule => rule[1].match(/\btransition:\s*([^;]+);/)).find(Boolean);

	assert.ok(transition);
	assert.match(transition[1], /^transform .* ease-in-out,\s*width .* ease-in-out,\s*height .* ease-in-out$/);
});

test('selection follows ARIA state without moving or modifying the items', () => {
	const { api, element } = fixture();
	const root = element();
	const first = element();
	const second = element();
	first.offsetLeft = 4;
	first.offsetTop = 4;
	second.offsetLeft = 4;
	second.offsetTop = 48;
	let selected = first;
	first.matches = () => selected === first;
	second.matches = () => selected === second;
	root.append(first, second);
	root.querySelectorAll = () => [first, second];

	api.selection.mount(root);
	const indicator = root.children[0];
	assert.equal(indicator.style.transform, 'translate(4px, 4px)');
	selected = second;
	api.selection.sync(root);
	assert.equal(indicator.style.transform, 'translate(4px, 48px)');
	assert.equal(root.children[2], second);
	assert.equal(second.offsetTop, 48);
	api.selection.unmount(root);
	assert.deepEqual(root.children, [first, second]);
});

test('progress applies exact native values, validates the maximum and supports indeterminate state', () => {
	const { api, element } = fixture();
	const root = element();
	const progress = {
		value: 35, max: 100,
		get position() { return this.value / this.max; },
		removeAttribute() { this.value = null; },
	};
	root.querySelector = selector => selector.endsWith('progress') ? progress : root.firstElementChild;

	api.progress.set(root, 80);
	assert.equal(progress.value, 80);
	assert.equal(root.firstElementChild.firstElementChild.style.transform, 'scaleX(0.8)');
	api.progress.set(root, 70, 0);
	assert.equal(progress.value, 80);
	api.progress.set(root, null);
	assert.equal(progress.value, null);
	assert.equal(root.children.length, 0);
});

test('keyed layout measures movements, skips duplicate keys and applies the callback once', () => {
	const { api, element, runs } = fixture();
	const root = element();
	const retained = element();
	const duplicate = element();
	const otherDuplicate = element();
	retained.setAttribute('data-pair-motion-key', 'retained');
	duplicate.setAttribute('data-pair-motion-key', 'duplicate');
	otherDuplicate.setAttribute('data-pair-motion-key', 'duplicate');
	root.append(retained, duplicate, otherDuplicate);
	const order = [];

	const result = api.layout.update(root, () => {
		order.push('apply');
		retained.y = 120;
		duplicate.y = 80;
		return 7;
	});

	assert.equal(result, 7);
	assert.deepEqual(order, ['apply']);
	assert.equal(runs.length, 1);
	assert.equal(runs[0].frames[0].translate, '0px -120px');
	assert.equal(runs[0].frames[1].translate, '0px 0px');
});

test('a fragment can continue the old reel while keeping its authoritative value', () => {
	const { api, element, runs } = fixture();
	const old = element();
	const oldText = { textContent: '10' };
	old.querySelector = () => oldText;
	api.counter.set(old, '50');
	runs[0].progress = 0.375;
	const from = api.counter.capture(old);

	const incoming = element();
	const newText = { textContent: '40' };
	incoming.querySelector = () => newText;
	api.counter.set(incoming, newText.textContent, from);

	assert.equal(newText.textContent, '40');
	assert.equal(runs[1].frames[0].transform, 'translateY(-16.666666666666668%)');
});

test('a shorter count keeps its units column after settling and after fragment replacement', async () => {
	const { api, element, runs, window, preference } = fixture();
	const root = element();
	const value = { textContent: '12' };
	const style = new Map();
	root.style = { setProperty: style.set.bind(style), getPropertyValue: style.get.bind(style) };
	root.querySelector = () => value;
	const baseStyle = window.getComputedStyle;
	window.getComputedStyle = node => ({
		...baseStyle(node), fontSize: '20px', inlineSize: (node.textContent?.length * 12 || 0) + 'px',
	});

	api.counter.set(root, '5');
	assert.equal(value.textContent, '5');
	assert.deepEqual(Array.from(api.counter.capture(root).positions), [2]);
	assert.equal(style.get('--pair-motion-counter-reserved-width'), '1.2em');
	runs[0].finish();
	await Promise.resolve();
	assert.equal(root.children.length, 0);
	assert.equal(api.counter.capture(root).reserve, 1.2);

	const incoming = element();
	const next = { textContent: '2' };
	const incomingStyle = new Map();
	incoming.style = { setProperty: incomingStyle.set.bind(incomingStyle), getPropertyValue: incomingStyle.get.bind(incomingStyle) };
	incoming.querySelector = () => next;
	preference.matches = true;
	api.counter.set(incoming, '2', api.counter.capture(root));
	assert.equal(incomingStyle.get('--pair-motion-counter-reserved-width'), '1.2em');
	assert.equal(runs.length, 1);
});

test('layout snapshots use positions relative to a replacement region', () => {
	const { api, element, runs } = fixture();
	const old = element();
	old.y = 100;
	const original = element();
	original.setAttribute('data-pair-motion-key', 'agent');
	original.y = 120;
	old.append(original);
	const snapshot = api.layout.capture(old);

	const next = element();
	next.y = 200;
	const replacement = element();
	replacement.setAttribute('data-pair-motion-key', 'agent');
	replacement.y = 238;
	next.append(replacement);
	api.layout.play(next, snapshot);

	assert.equal(runs[0].frames[0].translate, '0px -18px');
});

test('feedback effects are interruptible and leave reduced-motion elements alone', () => {
	const { api, element, runs, preference } = fixture();
	const row = element();
	api.effect.highlight(row);
	api.effect.fade(row);
	assert.equal(runs[0].cancelled, true);
	assert.equal(runs[0].options.duration, 480);
	assert.equal(runs[1].frames[1].opacity, '1');

	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	api.effect.highlight(row);
	assert.equal(runs[1].cancelled, true);
	assert.equal(runs.length, 2);
});

test('button presses compose with existing transforms and settle on repeat or reduced motion', async () => {
	const { api, element, runs, preference } = fixture();
	const button = element();
	button.tempo = 2;
	api.button.press(button, { strength: 2, duration: 350, easing: 'linear' });
	assert.equal(runs[0].frames[1].scale, .85);
	assert.equal(runs[0].options.duration, 700);
	assert.equal(runs[0].options.composite, 'add');
	assert.equal(runs[0].options.easing, 'linear');
	api.button.press(button, { effect: 'lift', strength: 9 });
	assert.equal(runs[0].cancelled, true);
	assert.equal(runs[1].frames[1].translate, '0 -12px');
	await Promise.resolve();
	api.button.press(button, { effect: 'tilt' });
	assert.equal(runs[1].cancelled, true);
	assert.equal(runs[2].frames[1].rotate, '-4deg');
	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	assert.equal(runs[2].cancelled, true);
	api.button.press(button);
	preference.matches = false;
	api.button.press(button, { duration: 0 });
	api.button.press(button, { strength: 0 });
	button.disabled = true;
	api.button.press(button);
	assert.equal(runs.length, 3);
});

test('elastic and flick combine multiple properties and mirror the arc in RTL', () => {
	const { api, element, runs } = fixture();
	const button = element();
	api.button.press(button, { effect: 'elastic', strength: 1 });
	assert.equal(runs[0].frames[1].scale, '1.1 0.86');
	assert.equal(runs[0].frames[2].translate, '0 -5px');
	assert.equal(runs[0].frames[3].scale, '1 1');
	for (const [direction, expected] of [['ltr', '9px -4px'], ['rtl', '-9px -4px']]) {
		button.direction = direction;
		api.button.press(button, { effect: 'flick' });
		const frames = runs.at(-1).frames;
		assert.equal(frames[2].translate, expected);
		assert.equal(frames[3].rotate, '0deg');
	}
});

test('route markers settle immediately, retarget from the painted fraction and respect reduced motion', async () => {
	const { api, element, runs, preference } = fixture();
	const marker = element();
	const path = { getTotalLength: () => 100, getPointAtLength: x => ({ x, y: x * x / 100 }) };
	api.path.track(marker, path, -.5);
	assert.equal(marker.getAttribute('transform'), 'translate(0 0)');
	api.path.track(marker, path, 2);
	assert.equal(marker.getAttribute('transform'), 'translate(100 100)');
	assert.equal(runs[0].frames[10].transform, 'translate(50px, 25px)');
	runs[0].progress = .6;
	api.path.track(marker, path, .2);
	assert.ok(runs[0].cancelled);
	assert.equal(runs[1].frames[0].transform, 'translate(60px, 36px)');
	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	await Promise.resolve();
	assert.ok(runs[1].cancelled);
	assert.equal(marker.getAttribute('transform'), 'translate(20 4)');
	api.path.track(marker, path, .9);
	assert.equal(marker.getAttribute('transform'), 'translate(90 81)');
	assert.equal(runs.length, 2);
});

test('particle bursts replace previous decorations, respect bounds and settle on reduced motion', async () => {
	const { api, element, runs, preference } = fixture();
	const origin = element();
	api.effect.burst(origin);
	assert.equal(runs.length, 0);
	origin.matches = selector => selector === '[data-pair-motion-burst][aria-hidden="true"]';
	origin.tempo = 2;
	api.effect.burst(origin, { count: 32, distance: 140, duration: 1600 });
	assert.equal(origin.children.length, 24);
	assert.equal(runs[0].options.duration, 2400);
	assert.equal(parseFloat(runs[0].frames.at(-1).translate.split(' ')[1]), -120);

	api.effect.burst(origin, { count: 1, shape: 'fountain', distance: 40 });
	await Promise.resolve();
	assert.equal(origin.children.length, 1);
	assert.ok(runs.slice(0, 24).every(run => run.cancelled));
	const last = runs.at(-1);
	assert.equal(parseFloat(last.frames.at(-1).translate.split(' ')[1]), -14);
	last.finish();
	await Promise.resolve();
	assert.equal(origin.children.length, 0);
	api.effect.burst(origin);
	api.effect.burst(origin, { count: 0 });
	assert.equal(origin.children.length, 0);
	api.effect.burst(origin);
	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	await Promise.resolve();
	api.effect.burst(origin);
	assert.equal(origin.children.length, 0);
});

test('card tint honors the chosen color, tempo and immediate completion', () => {
	const { api, element, runs } = fixture();
	const card = element();
	card.tempo = 2;
	api.effect.highlight(card, { color: '#dcefeb', duration: 350, easing: 'linear' });
	assert.equal(runs[0].frames[0].backgroundColor, '#dcefeb');
	assert.equal(runs[0].frames[1].backgroundColor, 'transparent');
	assert.equal(runs[0].options.duration, 700);
	assert.equal(runs[0].options.easing, 'linear');
	api.effect.highlight(card, { duration: 0 });
	assert.equal(runs[0].cancelled, true);
	assert.equal(runs.length, 1);
});

test('pulse and duotone return to the theme and share cancellation', () => {
	const { api, element, runs } = fixture();
	const card = element();
	api.effect.highlight(card, { mode: 'pulse', color: 'teal', peak: 2 });
	assert.deepEqual(Array.from(runs[0].frames, frame => frame.backgroundColor), ['transparent', 'teal', 'transparent']);
	assert.equal(runs[0].frames[1].offset, .8);
	api.effect.highlight(card, { mode: 'duotone', color: 'red', accent: 'blue', peak: .2 });
	assert.equal(runs[0].cancelled, true);
	assert.deepEqual(Array.from(runs[1].frames, frame => frame.backgroundColor), ['transparent', 'red', 'blue', 'transparent']);
	assert.equal(runs[1].frames[2].offset, .6);
});

test('writing shares a paint mask while preserving whole graphemes and independent runs', () => {
	const { api, element, window, document, preference } = fixture();
	const events = new EventTarget();
	document.addEventListener = events.addEventListener.bind(events);
	document.removeEventListener = events.removeEventListener.bind(events);
	document.createRange = () => ({
		startOffset: 0,
		selectNodeContents(node) { this.node = node; },
		setStart(node, offset) { assert.equal(node, this.node); this.startOffset = offset; },
	});
	window.CSS.highlights = new Map();
	window.Highlight = Set;
	window.Intl = Intl;
	window.performance = { now: () => 0 };
	let id = 0;
	const frames = new Map();
	window.requestAnimationFrame = callback => { frames.set(++id, callback); return id; };
	window.cancelAnimationFrame = frame => frames.delete(frame);
	/** Advance each scheduled paragraph exactly once. */
	function advance(time) {
		for (const [frame, draw] of [...frames]) {
			frames.delete(frame);
			draw(time);
		}
	}
	/** Attach a plain text node to a simulated rendered paragraph. */
	function paragraph(data) {
		const p = element();
		p.isConnected = true;
		p.firstChild = { nodeType: 3, data, length: data.length, parentNode: p };
		return p;
	}
	const first = paragraph('e\u0301👩‍🚀!');
	const second = paragraph('One, two.');
	api.text.write(first, { duration: 300 });
	api.text.write(second, { duration: 300, unit: 'word' });
	const mask = window.CSS.highlights.get('pair-motion-pending');
	const [letters, words] = mask;
	advance(150);
	assert.equal(letters.startOffset, 2);
	assert.equal(words.startOffset, 5);
	advance(210);
	assert.equal(letters.startOffset, 7);
	api.text.write(first, { duration: 300 });
	assert.equal(mask.has(letters), false);
	api.text.finish(second);
	assert.equal(mask.size, 1);
	first.dispatchEvent(new Event('focusin'));
	assert.equal(mask.size, 0);
	assert.equal(window.CSS.highlights.size, 0);
	assert.equal(frames.size, 0);
	const prose = paragraph('Ready. Next stop. Home.');
	api.text.write(prose, { duration: 300, unit: 'sentence', pauseWeight: 3 });
	const [sentences] = window.CSS.highlights.get('pair-motion-pending');
	advance(50);
	assert.equal(sentences.startOffset, 7);
	advance(150);
	assert.equal(sentences.startOffset, 7);
	advance(175);
	assert.equal(sentences.startOffset, 18);
	advance(300);
	assert.equal(window.CSS.highlights.size, 0);
	api.text.write(first);
	first.firstChild.data = 'Replacement';
	advance(100);
	assert.equal(frames.size, 0);
	api.text.write(second);
	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	api.text.write(second);
	assert.equal(frames.size, 0);
	assert.equal(window.CSS.highlights.size, 0);
	assert.equal(second.firstChild.data, 'One, two.');
});

test('disclosure reverses from the visible height and releases the final geometry', async () => {
	const { api, element, runs, document } = fixture();
	const root = element();
	const body = element();
	const summary = element();
	const link = element();
	root.open = true;
	body.inert = false;
	body.contains = node => node === link;
	body.getBoundingClientRect = () => ({ height: runs.length === 1 && !runs[0].cancelled ? 38 : 112 });
	root.querySelector = selector => selector.endsWith('summary') ? summary : body;
	summary.focus = () => { document.activeElement = summary; };
	document.activeElement = link;

	api.disclosure.mount(root);
	api.disclosure.set(root, false);
	assert.equal(document.activeElement, summary);
	assert.equal(body.inert, true);
	assert.equal(root.open, true);
	assert.equal(runs[0].frames[0].height, '112px');

	api.disclosure.set(root, true);
	await Promise.resolve();
	assert.equal(runs[0].cancelled, true);
	assert.equal(body.inert, false);
	assert.equal(runs[1].frames[0].height, '38px');
	assert.equal(runs[1].frames[1].height, '112px');
	runs[1].finish();
	await Promise.resolve();
	assert.equal(root.open, true);
	assert.equal(body.classList.contains('pair-motion-clipping'), false);
});

test('unmounting and reduced motion settle native disclosure state', async () => {
	const { api, element, preference, runs } = fixture();
	const root = element();
	const body = element();
	const summary = element();
	body.contains = () => false;
	root.querySelector = selector => selector.endsWith('summary') ? summary : body;

	root.open = true;
	api.disclosure.mount(root);
	api.disclosure.set(root, false);
	api.disclosure.unmount(root);
	await Promise.resolve();
	assert.equal(root.open, false);
	assert.equal(runs[0].cancelled, true);

	api.disclosure.mount(root);
	preference.matches = true;
	api.disclosure.set(root, true);
	assert.equal(root.open, true);
	assert.equal(runs.length, 1);
});

test('region replacement keeps the visible height on retry and restores natural dimensions', async () => {
	const { api, element, runs } = fixture();
	const root = element();
	root.querySelector = () => element();
	const first = api.region.replace(root, () => {
		root.offsetHeight = 120;
		return 'rendered';
	});

	assert.equal(first, 'rendered');
	assert.equal(runs[0].frames[0].height, '40px');
	assert.equal(runs[0].frames[1].height, '120px');
	assert.equal(runs[1].frames[0].opacity, .35);
	root.offsetHeight = 72;
	api.region.replace(root, () => { root.offsetHeight = 60; });
	await Promise.resolve();
	assert.equal(runs[0].cancelled, true);
	assert.equal(runs[1].cancelled, true);
	assert.equal(runs[2].frames[0].height, '72px');
	assert.equal(root.classList.contains('pair-motion-clipping'), true);

	runs[2].finish();
	runs[3].finish();
	await Promise.resolve();
	assert.equal(root.classList.contains('pair-motion-clipping'), false);
});

test('direction follows reading order and reduced motion still renders exactly once', () => {
	const { api, element, preference, runs } = fixture();
	const root = element();
	root.querySelector = () => element();
	const steps = [];
	api.region.replace(root, () => steps.push('next'), { direction: 'forward' });
	api.region.replace(root, () => steps.push('previous'), { direction: 'backward' });
	root.direction = 'rtl';
	api.region.replace(root, () => steps.push('next in RTL'), { direction: 'forward' });
	preference.matches = true;
	api.region.replace(root, () => steps.push('instant'));

	assert.equal(runs[0].frames[0].translate, '12px');
	assert.equal(runs[1].frames[0].translate, '-12px');
	assert.equal(runs[2].frames[0].translate, '-12px');
	assert.equal(runs[2].cancelled, true);
	assert.deepEqual(steps, ['next', 'previous', 'next in RTL', 'instant']);
	assert.equal(root.classList.contains('pair-motion-clipping'), false);
});


/** Set up an entrance with independently marked blocks and optional shared steps. */
function composition(element, steps) {
	const root = element();
	root.matches = selector => selector === '[data-pair-motion-page]';
	const blocks = steps.map(step => {
		const block = element();
		block.closest = () => root;
		if (step !== null) block.setAttribute('data-pair-motion-enter', step);
		return block;
	});
	root.querySelectorAll = () => blocks;
	return { root, blocks };
}

test('page entrance groups blocks, clamps the delay and respects the reading direction', () => {
	const { api, element, runs } = fixture();
	const { root, blocks } = composition(element, [null, '1', '1', '5', '7']);
	const nested = element();
	blocks[4].closest = () => nested;
	blocks[2].translate = '4px';
	root.direction = 'rtl';

	api.page.enter(root, { duration: '300', stagger: 45, maxDelay: 100, origin: 'start', opacity: .8, distance: 12, easing: 'linear' });
	assert.deepEqual(runs.map(run => run.options.delay), [0, 45, 45, 100]);
	assert.equal(runs[0].options.easing, 'linear');
	assert.equal(runs[0].options.duration, 300);
	assert.equal(runs[0].options.fill, 'backwards');
	assert.equal(runs[0].frames[0].opacity, .8);
	assert.equal(runs[0].frames[0].translate, '12px 0');
	assert.equal(runs[2].frames[0].translate, undefined);
});

test('lift entrances combine a restrained scale, rise and fade without overriding authored scale', async () => {
	const { api, element, runs } = fixture();
	const { root, blocks } = composition(element, ['0', '1']);
	blocks[1].scale = '1.1';
	const entrance = api.page.enter(root, { effect: 'lift' });
	assert.equal(runs[0].options.duration, 310);
	assert.equal(runs[0].frames[0].opacity, .52);
	assert.equal(runs[0].frames[0].translate, '0 14px');
	assert.equal(runs[0].frames[0].scale, '.985');
	assert.equal(runs[0].frames[1].scale, '1');
	assert.equal(runs[1].frames[0].scale, undefined);
	const ready = api.page.ready(root, { closest: () => blocks[0] });
	api.page.cancel(root);
	assert.equal(await entrance, false);
	assert.equal(await ready, false);
});

test('center composition groups equally distant cards without using markup steps', () => {
	const { api, element, runs } = fixture();
	const { root, blocks } = composition(element, ['0', '0', '0', '0', '0', '0']);
	for (const [index, block] of blocks.entries()) {
		block.x = Math.floor(index / 2) * 110;
		block.y = index % 2 * 50;
	}
	api.page.enter(root, { sequence: 'center', stagger: 80 });
	assert.deepEqual(runs.map(run => run.options.delay), [80, 80, 0, 0, 80, 80]);
});

test('spatial sequences reverse rings, shift the focus and mirror diagonal order in RTL', () => {
	const { api, element, runs } = fixture();
	const { root, blocks } = composition(element, ['', '', '']);
	for (const [i, card] of blocks.entries()) card.x = i * 100;
	root.direction = 'rtl';
	for (const [options, expected] of [
		[{ sequence: 'edges' }, [0, 40, 0]],
		[{ sequence: 'center', focalX: -10 }, [0, 40, 80]],
		[{ sequence: 'diagonal' }, [80, 40, 0]],
	]) {
		api.page.enter(root, options);
		assert.deepEqual(runs.slice(-3).map(run => run.options.delay), expected);
	}
});

/** Model the visible objects inside one card without changing the card layout. */
function contentBlocks(card, element, count) {
	const blocks = Array.from({ length: count }, () => element());
	for (const block of blocks) {
		block.closest = selector => selector === '[data-pair-motion-enter]' ? card : null;
		card.append(block);
	}
	card.querySelectorAll = () => blocks;
	return blocks;
}

test('composition overlaps each card with its contents and waits for both before nested effects', async () => {
	const { api, element, runs } = fixture();
	const { root, blocks } = composition(element, ['0', '1']);
	const contents = contentBlocks(blocks[0], element, 2);
	let inner = false;
	const compositionDone = api.page.enter(root, { contents: true });
	const contentDone = api.page.ready(root, contents[0]);
	contentDone.then(completed => { inner = completed; });
	assert.equal(runs.length, 4);
	assert.equal(runs[0].options.easing, 'cubic-bezier(.25, .28, .62, .9)');
	assert.deepEqual(runs.slice(1, 3).map(run => run.options.delay), [0, 38]);
	assert.equal(runs[1].options.easing, runs[0].options.easing);
	assert.equal(runs[1].options.duration, 220);
	assert.equal(runs[1].options.fill, 'backwards');
	assert.equal(runs[1].frames[0].opacity, 0);
	runs[0].finish();
	runs[3].finish();
	runs[1].finish();
	await Promise.resolve();
	assert.equal(inner, false);
	runs[2].finish();
	assert.equal(await compositionDone, true);
	assert.equal(await contentDone, true);
	assert.equal(inner, true);
});

test('early reveals follow card order while full completion still waits', async () => {
	const { api, element, window } = fixture();
	const { root, blocks } = composition(element, ['0', '1']);
	const [top] = contentBlocks(blocks[0], element, 1);
	const [bottom] = contentBlocks(blocks[1], element, 1);
	root.tempo = blocks[0].tempo = blocks[1].tempo = 2;
	const timers = new Map();
	window.performance = { now: () => 0 };
	window.setTimeout = (play, delay) => { timers.set(delay, play); return delay; };
	window.clearTimeout = delay => timers.delete(delay);
	const settled = api.page.enter(root, { contents: true, stagger: 58 });
	const first = api.page.ready(root, top, { phase: 'reveal' });
	const second = api.page.ready(root, bottom, { phase: 'reveal' });
	let complete = false;
	settled.then(value => { complete = value; });
	assert.deepEqual([...timers.keys()], [260, 376]);

	timers.get(260)();
	assert.equal(await first, true);
	assert.equal(complete, false);
	api.page.cancel(root);
	assert.equal(await second, false);
	assert.equal(await settled, false);
	assert.equal(timers.size, 0);
});

test('composition follows the chosen overlap, card stagger and inherited tempo', () => {
	for (const [overlap, expected] of [[0, 680], [.3, 500], [.5, 380], [1, 80]]) {
		const { api, element, runs } = fixture();
		const { root, blocks } = composition(element, ['0', '1']);
		contentBlocks(blocks[1], element, 1);
		blocks[1].tempo = 2;

		api.page.enter(root, { contents: true, duration: 300, contentsOverlap: overlap });
		assert.equal(runs[1].options.delay, 80);
		assert.equal(runs[2].options.delay, expected);
		assert.equal(runs[2].options.duration, 440);
		api.page.cancel(root);
	}
});

test('keyboard focus and cancellation restore held card contents immediately', async () => {
	const { api, element, runs } = fixture();
	const { root, blocks } = composition(element, ['0', '1']);
	contentBlocks(blocks[0], element, 1);
	const [second] = contentBlocks(blocks[1], element, 1);
	const complete = api.page.enter(root, { contents: true });
	const ready = api.page.ready(root, second);
	blocks[0].dispatchEvent(new Event('focusin'));
	assert.equal(runs[1].cancelled, true);
	assert.equal(runs[3].cancelled, false);
	api.page.cancel(root);
	assert.equal(runs[3].cancelled, true);
	assert.equal(await ready, false);
	assert.equal(await complete, false);
});

/** Provide the actual card face while letting the library create the reverse. */
function flipCard(block, element) {
	const front = element();
	block.display = 'grid';
	block.setAttribute('data-pair-motion-flip', '');
	block.querySelector = selector => selector === ':scope > [data-pair-motion-flip-front]' ? front : null;
	block.append(front);
	return front;
}

test('card flip turns a decorative reverse into the real front and waits for the full composition', async () => {
	const { api, element, runs } = fixture();
	const { root, blocks } = composition(element, ['0', '1']);
	const front = flipCard(blocks[1], element);
	blocks[1].tempo = 2;

	const completed = api.page.enter(root, { effect: 'flip' });
	const back = blocks[1].children[1];
	assert.equal(back.getAttribute('aria-hidden'), 'true');
	assert.equal(back.className, 'pair-motion-flip-back');
	assert.equal(runs[0].frames[0].opacity, .7);
	assert.equal(runs[1].frames[0].transform, 'perspective(1000px) rotateY(180deg)');
	assert.equal(runs[1].frames[1].transform, 'perspective(1000px) rotateY(0deg)');
	assert.equal(runs[1].options.duration, 720);
	assert.equal(runs[1].options.delay, 80);
	assert.equal(runs[1].options.easing, 'ease-in-out');
	assert.deepEqual(Array.from(runs[2].frames, frame => frame.opacity), [0, 0, 1, 1]);
	assert.deepEqual(Array.from(runs[3].frames, frame => frame.opacity), [1, 1, 0, 0]);
	assert.equal(runs[3].options.duration, 720);
	runs[0].finish();
	await Promise.resolve();
	assert.equal(blocks[1].children[1], back);
	runs[1].finish();
	assert.equal(await completed, true);
	assert.deepEqual(blocks[1].children, [front]);
	assert.equal(runs[2].cancelled, true);
	assert.equal(runs[3].cancelled, true);
});

test('card replay, focus and reduced motion remove only their own temporary reverse', async () => {
	const { api, element, preference, runs } = fixture();
	const { root, blocks: [block] } = composition(element, ['0']);
	const front = flipCard(block, element);
	const old = api.page.enter(root, { effect: 'flip' });
	const replacement = api.page.enter(root, { effect: 'flip' });
	assert.equal(runs[1].cancelled, true);
	assert.equal(runs[2].cancelled, true);
	assert.equal(block.children.length, 2);
	assert.equal(await old, false);
	block.dispatchEvent(new Event('focusin'));
	assert.deepEqual(block.children, [front]);
	assert.equal(await replacement, true);
	assert.equal(runs[3].cancelled, true);

	api.page.enter(root, { effect: 'flip' });
	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	await Promise.resolve();
	assert.deepEqual(block.children, [front]);
	assert.equal(await api.page.enter(root, { effect: 'flip' }), true);
	assert.equal(runs.length, 9);
});

test('a card wrapper with its own transform falls back to the normal entrance', () => {
	const { api, element, runs } = fixture();
	const { root, blocks: [block] } = composition(element, ['0']);
	const front = flipCard(block, element);
	block.transform = 'matrix(1, 0, 0, 1, 5, 0)';

	api.page.enter(root, { effect: 'flip' });
	assert.equal(runs[0].frames[0].transform, undefined);
	assert.equal(runs[0].frames[0].opacity, .7);
	assert.deepEqual(block.children, [front]);
});

test('page entrance keeps focus immediate and cancels superseded and reduced-motion runs', async () => {
	const { api, document, element, preference, runs } = fixture();
	const { root, blocks } = composition(element, [null, null, null]);
	document.activeElement = blocks[0];
	blocks[2].getClientRects = () => [];
	api.page.enter(root);
	assert.equal(runs.length, 1);
	blocks[1].dispatchEvent(new Event('focusin'));
	assert.equal(runs[0].cancelled, true);
	await Promise.resolve();

	api.page.enter(root);
	api.page.enter(root);
	assert.equal(runs[1].cancelled, true);
	assert.equal(runs[2].cancelled, false);
	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	assert.equal(runs[2].cancelled, true);
	api.page.enter(root);
	assert.equal(runs.length, 3);

	preference.matches = false;
	api.page.enter(root);
	api.page.cancel(root);
	assert.equal(runs[3].cancelled, true);
	await Promise.resolve();
});


test('viewport entrance plays newly visible blocks once and releases the observer when cancelled', async () => {
	const { api, element, runs, window } = fixture();
	const { root, blocks } = composition(element, ['2', '3', '4']);
	const viewport = element();
	const observed = new Set();
	let notify;
	let disconnected = false;
	window.IntersectionObserver = class {
		/** Record the scroll container and simulate entries independently from animation. */
		constructor(callback, options) {
			assert.equal(options.root, viewport);
			notify = callback;
		}
		observe(item) { observed.add(item); }
		unobserve(item) { observed.delete(item); }
		disconnect() { disconnected = true; observed.clear(); }
	};

	api.page.enter(root, { trigger: 'viewport', viewport });
	assert.equal(runs.length, 0);
	assert.equal(observed.size, 3);
	notify([{ target: blocks[0], isIntersecting: true }, { target: blocks[1], isIntersecting: true }, { target: blocks[2], isIntersecting: false }]);
	assert.deepEqual(runs.map(run => run.options.delay), [0, 40]);
	notify([{ target: blocks[2], isIntersecting: true }, { target: blocks[2], isIntersecting: true }, { target: blocks[0], isIntersecting: true }]);
	assert.deepEqual(runs.map(run => run.options.delay), [0, 40, 0]);
	assert.equal(observed.size, 0);

	api.page.cancel(root);
	assert.equal(disconnected, true);
	assert.equal(runs.every(run => run.cancelled), true);
	notify([{ target: blocks[2], isIntersecting: true }]);
	assert.equal(runs.length, 3);
	await Promise.resolve();
});

test('a viewport cascade waits for the chart card and the running cards, then leaves lower cards observable', async () => {
	const { api, element, runs, window } = fixture();
	const { root, blocks } = composition(element, ['0', '1', '2', '3']);
	const observed = new Set();
	let notify;
	window.IntersectionObserver = class {
		constructor(callback) { notify = callback; }
		observe(item) { observed.add(item); }
		unobserve(item) { observed.delete(item); }
		disconnect() { observed.clear(); }
	};
	let completed = false;
	let cardReady = false;
	let lowerReady = false;
	const entrance = api.page.enter(root, { trigger: 'viewport', waitFor: blocks[1] });
	const ready = api.page.ready(root, { closest: () => blocks[1] });
	const lower = api.page.ready(root, { closest: () => blocks[3] });
	ready.then(result => { cardReady = result; });
	lower.then(result => { lowerReady = result; });
	entrance.then(result => { completed = result; });
	notify([{ target: blocks[0], isIntersecting: true }]);
	runs[0].finish();
	await Promise.resolve();
	assert.equal(completed, false);

	notify([{ target: blocks[1], isIntersecting: true }, { target: blocks[2], isIntersecting: true }]);
	runs[1].finish();
	await Promise.resolve();
	assert.equal(completed, false);
	runs[2].finish();
	assert.equal(await entrance, true);
	assert.equal(await ready, true);
	assert.equal(cardReady, true);
	assert.equal(lowerReady, false);
	assert.equal(observed.has(blocks[3]), true);
	notify([{ target: blocks[3], isIntersecting: true }]);
	assert.equal(runs.length, 4);
	runs[3].finish();
	assert.equal(await lower, true);
	assert.equal(observed.size, 0);
});

test('page completion distinguishes cancellation from motion that is skipped', async () => {
	const { api, element, preference, window } = fixture();
	const { root, blocks } = composition(element, ['0']);
	window.IntersectionObserver = class {
		observe() {}
		disconnect() {}
	};
	const superseded = api.page.enter(root, { trigger: 'viewport', waitFor: blocks[0] });
	const skipped = api.page.enter(root, { trigger: 'viewport', waitFor: blocks[0] });
	assert.equal(await superseded, false);
	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	assert.equal(await skipped, true);
	assert.equal(await api.page.enter(root), true);
});

test('the first visible batch is armed before the paint guard is released', async () => {
	const { api, element, runs, window } = fixture();
	const { root, blocks } = composition(element, ['0', '1']);
	root.setAttribute('data-pair-motion-prepaint', '');
	const originalStyle = window.getComputedStyle;
	window.getComputedStyle = node => node === root
		? { ...originalStyle(node), getPropertyValue: name => name === '--pair-motion-prepaint' ? 'active' : '' }
		: originalStyle(node);
	window.innerHeight = window.innerWidth = 100;
	blocks[0].getBoundingClientRect = () => ({ top: 10, left: 0, bottom: 60, right: 100 });
	blocks[1].getBoundingClientRect = () => ({ top: 110, left: 0, bottom: 160, right: 100 });

	const observed = new Set();
	window.IntersectionObserver = class {
		observe(node) { observed.add(node); }
		unobserve(node) { observed.delete(node); }
		disconnect() { observed.clear(); }
	};
	const entrance = api.page.enter(root, { trigger: 'viewport' });
	assert.equal(root.getAttribute('data-pair-motion-prepaint'), null);
	assert.deepEqual(runs.map(run => run.target), [blocks[0]]);
	assert.deepEqual([...observed], [blocks[1]]);
	api.page.cancel(root);
	assert.equal(await entrance, false);
});

test('expired paint guards keep the static page and allow a deliberate replay', async () => {
	const { api, element, runs } = fixture();
	const { root } = composition(element, ['0']);
	root.setAttribute('data-pair-motion-prepaint', '');
	assert.equal(await api.page.enter(root), false);
	assert.equal(await api.page.ready(root, root, { phase: 'reveal' }), false);
	assert.equal(runs.length, 0);

	const replay = api.page.enter(root);
	assert.equal(runs.length, 1);
	runs[0].finish();
	assert.equal(await replay, true);
});

test('viewport entrance falls back to the existing HTML when the observer is unavailable', async () => {
	const { api, element, runs } = fixture();
	const { root } = composition(element, ['0']);
	assert.equal(await api.page.enter(root, { trigger: 'viewport' }), true);
	assert.equal(runs.length, 0);
});

test('chart reveal clips only the plotted area and settles with reduced motion or destruction', () => {
	const { api, element, preference, window } = fixture();
	const frames = new Map();
	const rectangles = [];
	let nextFrame = 0;
	let saves = 0;
	window.requestAnimationFrame = draw => {
		frames.set(++nextFrame, draw);
		return nextFrame;
	};
	window.cancelAnimationFrame = frame => frames.delete(frame);

	/** Advance the callbacks scheduled for the next frame. */
	function advance(timestamp) {
		const batch = [...frames.values()];
		frames.clear();
		for (const draw of batch) draw(timestamp);
	}

	const plugin = api.chart.reveal({ duration: 400, origin: 'bottom' });
	const chart = {
		canvas: element(),
		chartArea: { left: 10, top: 10, right: 90, bottom: 50, width: 80, height: 40 },
		ctx: {
			save() { saves++; },
			restore() { saves--; },
			rect(...rectangle) { rectangles.push(rectangle); },
			beginPath() {},
			clip() {},
		},
		/** Simulate drawing and a skipped dataset completion hook. */
		draw() {
			plugin.beforeDatasetsDraw(this);
			plugin.afterDraw(this);
		},
	};
	plugin.afterInit(chart);
	advance(0);
	advance(200);
	assert.deepEqual(rectangles, [[10, 50, 80, 0], [10, 15, 80, 35]]);
	assert.equal(saves, 0);

	preference.matches = true;
	advance(210);
	assert.equal(rectangles.length, 2);
	assert.equal(frames.size, 0);
	assert.equal(api.chart.reveal(), null);
	preference.matches = false;
	const next = api.chart.reveal();
	next.afterInit(chart);
	assert.equal(frames.size, 1);
	next.beforeDestroy(chart);
	assert.equal(frames.size, 0);
});


test('chart center opens symmetrically on a plot with offset axes', () => {
	const { api, element, window } = fixture();
	let drawFrame;
	window.requestAnimationFrame = callback => { drawFrame = callback; return 1; };
	const rectangles = [];
	const plugin = api.chart.reveal({ origin: 'center', duration: 400 });
	const chart = {
		canvas: element(),
		chartArea: { left: 12, right: 92, top: 4, bottom: 24, width: 80, height: 20 },
		ctx: { save() {}, restore() {}, beginPath() {}, rect(...rect) { rectangles.push(rect); }, clip() {} },
		draw() { plugin.beforeDatasetsDraw(this); plugin.afterDatasetsDraw(this); },
	};
	chart.canvas.direction = 'rtl';
	plugin.afterInit(chart);
	drawFrame(0);
	drawFrame(200);
	drawFrame(400);
	assert.deepEqual(rectangles, [[52, 4, 0, 20], [17, 4, 70, 20]]);
});

test('iris and diagonal clip within the plot using the chosen focal point and curve', () => {
	const { api, element, window } = fixture();
	let frame;
	window.requestAnimationFrame = cb => { frame = cb; return 1; };
	const paths = [];
	const ctx = { save() {}, restore() {}, beginPath() {}, closePath() {}, clip() {},
		rect(...args) { paths.push(args); }, arc(...args) { paths.push(args.slice(0, 3)); },
		moveTo(...args) { paths.push(args); }, lineTo(...args) { paths.push(args); } };
	const canvas = element();
	canvas.direction = 'rtl';
	for (const origin of ['iris', 'diagonal']) {
		const plugin = api.chart.reveal({ origin, easing: 'linear', duration: 400, focalX: 1, focalY: 0 });
		const chart = { canvas, ctx, chartArea: { left: 8, top: 5, width: 60, height: 80, right: 68, bottom: 85 },
			draw() { plugin.beforeDatasetsDraw(this); plugin.afterDraw(this); } };
		plugin.afterInit(chart);
		frame(0);
		paths.length = 0;
		frame(100);
		const mask = origin === 'iris' ? [[68, 5, 25]] : [[68, 5], [38, 5], [68, 45]];
		assert.deepEqual(paths, [[8, 5, 60, 80], ...mask]);
	}
});

test('chart cascades clip the series while waiting and ignore late completions after disposal', async () => {
	const { api, element, window } = fixture();
	const frames = [];
	window.requestAnimationFrame = draw => frames.push(draw);
	const rectangles = [];
	let draws = 0;
	const chart = {
		canvas: element(),
		chartArea: { left: 0, top: 0, right: 100, bottom: 60, width: 100, height: 60 },
		ctx: { save() {}, restore() {}, beginPath() {}, rect(...rect) { rectangles.push(rect); }, clip() {} },
		draw() { draws++; },
	};

	let finish;
	const after = new Promise(resolve => { finish = resolve; });
	const plugin = api.chart.reveal({ after });
	plugin.afterInit(chart);
	plugin.beforeDatasetsDraw(chart);
	plugin.afterDatasetsDraw(chart);
	assert.deepEqual(rectangles, [[0, 0, 0, 60]]);
	assert.equal(frames.length, 0);
	finish(true);
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(frames.length, 1);

	let late;
	const oldEntrance = new Promise(resolve => { late = resolve; });
	const removed = api.chart.reveal({ after: oldEntrance });
	removed.afterInit(chart);
	removed.beforeDestroy(chart);
	late(true);
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(frames.length, 1);
	assert.equal(draws, 0);
});

test('cancelled and reduced-motion cascades show the full chart without scheduling a reveal', async () => {
	const { api, element, preference, window } = fixture();
	let frames = 0;
	let draws = 0;
	window.requestAnimationFrame = () => { frames++; };
	const chart = { canvas: element(), draw() { draws++; } };

	const aborted = Promise.resolve(false);
	api.chart.reveal({ after: aborted }).afterInit(chart);
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(draws, 1);
	assert.equal(frames, 0);

	const rejected = Promise.reject(new Error('unavailable'));
	api.chart.reveal({ after: rejected }).afterInit(chart);
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(draws, 2);
	assert.equal(frames, 0);

	const never = new Promise(() => {});
	api.chart.reveal({ after: never }).afterInit(chart);
	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	assert.equal(draws, 3);
	assert.equal(frames, 0);
});


test('keyed removal creates an inert layer and keeps new and retained rows in the normal list', async () => {
	const { api, document, element, runs, window } = fixture();
	document.body = element();
	window.innerHeight = 600;
	window.innerWidth = 1000;
	const list = element();
	const old = element();
	const retained = element();
	const incoming = element();
	old.setAttribute('data-pair-motion-key', 'old');
	retained.setAttribute('data-pair-motion-key', 'kept');
	incoming.setAttribute('data-pair-motion-key', 'new');
	old.getBoundingClientRect = () => ({ top: 10, left: 10, right: 110, bottom: 50, width: 100, height: 40 });
	/** Make a decorative copy independent of the source row. */
	old.cloneNode = retained.cloneNode = () => Object.assign(element(), { attributes: [] });
	list.append(old, retained);

	api.layout.update(list, () => { old.remove(); list.prepend(incoming); }, { exit: true });
	assert.deepEqual(list.children, [incoming, retained]);
	const layer = document.body.firstElementChild;
	assert.equal(layer.inert, true);
	assert.equal(layer.getAttribute('aria-hidden'), 'true');
	assert.equal(runs[0].options.duration, 160);
	assert.equal(runs[1].frames[0].translate, '0 5px');
	runs[0].finish();
	await Promise.resolve();
	assert.equal(document.body.children.length, 0);
});

test('a related element bounds its travel and clears its motion on keyboard focus', async () => {
	const { api, element, runs } = fixture();
	const source = element();
	const destination = element();
	source.x = 150;
	api.element.enter(destination, api.element.capture(source), { distance: 30, duration: 210 });
	assert.equal(runs[0].frames[0].translate, '30px 0px');
	assert.equal(runs[0].options.duration, 210);
	destination.dispatchEvent(new Event('focusin'));
	assert.equal(runs[0].cancelled, true);
	await Promise.resolve();
});

test('confirmation keeps the result text and replaces an earlier icon timer', async () => {
	const { api, element, runs, window } = fixture();
	const button = element();
	const idle = element();
	const check = element();
	const status = element();
	const timers = new Map();
	let next = 0;
	window.setTimeout = callback => { timers.set(++next, callback); return next; };
	window.clearTimeout = id => timers.delete(id);
	button.querySelector = selector => selector === '[data-pair-motion-idle]' ? idle : check;

	api.effect.confirm(button, { status, message: 'Saved' });
	assert.equal(status.textContent, 'Saved');
	assert.equal(idle.hidden, true);
	assert.equal(check.hidden, false);
	api.effect.confirm(button, { status, message: 'Saved again' });
	assert.equal(runs[0].cancelled, true);
	assert.equal(timers.size, 1);
	timers.values().next().value();
	assert.equal(check.hidden, true);
	assert.equal(idle.hidden, false);
	assert.equal(status.textContent, 'Saved again');
	await Promise.resolve();
});

test('chart transition uses sampled Y only for matching labels and scales', () => {
	const { api, document, element, preference } = fixture();
	const canvas = Object.assign(element(), { width: 100, height: 100 });
	document.createElement = () => Object.assign(element(), { getContext: () => ({ drawImage() {} }) });
	const data = { labels: ['A', 'B'], datasets: [{ label: 'Mobile', data: [4, 6] }] };
	const y = { type: 'linear', min: 0, max: 10, getValueForPixel: pixel => 10 - pixel / 10, getPixelForValue: value => (10 - value) * 10 };
	const chart = {
		canvas, width: 100, height: 100, data, scales: { y, x: { type: 'category' } },
		getDatasetMeta: () => ({ data: [{ y: 60 }, { y: 40 }] }),
	};
	const previous = api.chart.capture(chart);
	const config = { type: 'line', data: { ...data, datasets: [{ label: 'Mobile', data: [7, 8] }] }, options: { animation: false } };
	const next = api.chart.transition(config, previous);
	const point = { chart, datasetIndex: 0, dataIndex: 0, mode: 'default' };
	assert.equal(next.options.animations.y.duration(point), 250);
	assert.equal(next.options.animations.y.from(point), 60);
	y.max = 15;
	assert.equal(next.options.animations.y.duration(point), 0);
	assert.equal(api.chart.transition(config, previous, { morph: false }).options.animation, false);
	preference.matches = true;
	assert.equal(api.chart.transition(config, previous), config);
});

test('initial reels preserve the rendered total and follow the inherited tempo', async () => {
	const { api, element, runs } = fixture();
	const root = element();
	root.tempo = '1.3';
	const value = { textContent: '51' };
	root.querySelector = () => value;
	api.counter.enter(root);
	assert.equal(value.textContent, '51');
	assert.deepEqual(runs.map(run => run.options.duration), [442, 442]);
	assert.equal(root.children[0].getAttribute('aria-hidden'), 'true');
	assert.equal(root.children[0].children[0].children[0].children.map(frame => frame.textContent).join(''), '012345');
	for (const run of runs) run.finish();
	await Promise.resolve();
	assert.equal(root.children.length, 0);
});

test('the first visual frame already shows zero while the card is entering', async () => {
	const { api, element, runs } = fixture();
	const root = element();
	const value = { textContent: '51' };
	root.querySelector = () => value;
	let settleCard;
	const after = new Promise(resolve => { settleCard = resolve; });

	api.counter.enter(root, { after });
	assert.equal(value.textContent, '51');
	assert.deepEqual(Array.from(api.counter.capture(root).positions), [0, 0]);
	assert.ok(runs.every(run => run.paused && run.currentTime === 0));
	settleCard(true);
	await new Promise(resolve => setImmediate(resolve));
	assert.ok(runs.every(run => !run.paused));
	for (const run of runs) run.finish();
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(root.children.length, 0);
	api.counter.set(root, '51');
	assert.equal(runs.length, 2);
});

test('a cancelled entrance restores the authoritative value', async () => {
	const { api, element, runs } = fixture();
	const root = element();
	const value = { textContent: '51' };
	root.querySelector = () => value;

	api.counter.enter(root, { after: Promise.resolve(false) });
	await new Promise(resolve => setImmediate(resolve));
	assert.deepEqual(Array.from(api.counter.capture(root).positions), [1, 5]);
	assert.equal(root.classList.contains('pair-motion-counter-running'), false);
	assert.ok(runs.every(run => run.cancelled));
});

test('custom counter cadence rolls an added digit from zero', async () => {
	const { api, element, runs } = fixture();
	const root = element();
	const value = { textContent: '51' };
	root.querySelector = () => value;
	api.counter.set(root, '102', undefined, { duration: 380, stagger: 22, rollNewDigits: true });
	assert.equal(value.textContent, '102');
	assert.deepEqual(runs.map(run => run.options.delay), [0, 22, 44]);
	assert.deepEqual(runs.map(run => run.options.duration), [380, 380, 380]);
	assert.equal(root.children[0].children[0].children[0].children.map(frame => frame.textContent).join(''), '01');
	for (const run of runs) run.finish();
	await Promise.resolve();
	assert.equal(root.children.length, 0);
});

test('selection realigns instantly after a resize', () => {
	const { api, element, window } = fixture();
	let notify;
	window.ResizeObserver = class {
		/** Record the browser callback without introducing a layout clock. */
		constructor(callback) { notify = callback; }
		observe() {}
		unobserve() {}
		disconnect() {}
	};
	const root = element();
	const item = element();
	item.matches = () => true;
	item.offsetLeft = 4;
	item.offsetTop = 4;
	root.querySelectorAll = () => [item];
	root.append(item);
	api.selection.mount(root);
	const indicator = root.firstElementChild;
	item.offsetWidth = 72;
	/** Verify the instant style is in effect when the new geometry is committed. */
	indicator.getBoundingClientRect = () => {
		assert.equal(indicator.classList.contains('pair-motion-selection-instant'), true);
		return { width: 72 };
	};
	notify();
	assert.equal(indicator.style.width, '72px');
	assert.equal(indicator.classList.contains('pair-motion-selection-instant'), false);
});

test('selection flows from its painted shape through a directional stretch and a softer landing', () => {
	const { api, element, runs, window, preference } = fixture();
	const root = element();
	const items = [element(), element()];
	let active = items[0];
	for (const [index, item] of items.entries()) {
		item.offsetLeft = 4;
		item.offsetTop = 4 + index * 92;
		item.offsetWidth = 400;
		item.matches = () => item === active;
	}
	root.append(...items);
	root.querySelectorAll = () => items;
	api.selection.mount(root);
	const indicator = root.firstElementChild;
	const baseStyle = window.getComputedStyle;
	let painted;
	window.getComputedStyle = node => node === indicator ? {
		...baseStyle(node), ...node.style, borderTopLeftRadius: '6px', clipPath: 'none', ...painted,
	} : baseStyle(node);
	window.DOMMatrixReadOnly = class {
		/** Map the test's authored translate to the browser's translation components. */
		constructor(transform) {
			[this.m41, this.m42] = transform.match(/-?\d+(?:\.\d+)?/g).map(Number);
		}
	};

	active = items[1];
	api.selection.sync(root);
	assert.equal(runs.length, 1);
	const first = runs[0];
	assert.equal(first.target, indicator);
	assert.equal(first.options.duration, 360);
	const [initial, launching, traveling,,, rebound, resting] = first.frames;
	assert.equal(initial.transform, 'translate(4px, 4px)');
	assert.equal(resting.transform, 'translate(4px, 96px)');
	assert.equal(resting.clipPath, initial.clipPath);
	assert.ok(Number.parseFloat(launching.height) > 52);
	assert.ok(Number.parseFloat(traveling.height) > 60);
	assert.ok(Number.parseFloat(rebound.height) < 40);
	assert.notEqual(initial.clipPath, launching.clipPath);
	assert.notEqual(traveling.clipPath, resting.clipPath);
	assert.equal(indicator.style.height, '40px');

	painted = { ...traveling, borderTopLeftRadius: '0px' };
	active = items[0];
	api.selection.sync(root);
	assert.equal(first.cancelled, true);
	assert.equal(runs.length, 2);
	assert.equal(runs[1].frames[0].clipPath, traveling.clipPath);
	assert.equal(runs[1].frames[0].transform, traveling.transform);
	assert.equal(runs[1].frames.at(-1).clipPath, initial.clipPath);
	api.selection.unmount(root);
	assert.equal(runs[1].cancelled, true);

	preference.matches = true;
	api.selection.mount(root);
	active = items[1];
	api.selection.sync(root);
	assert.equal(runs.length, 2);
	assert.equal(root.firstElementChild.style.transform, 'translate(4px, 96px)');
});

test('angular entrances start at the focus then sweep from twelve o’clock in either direction', () => {
	const { api, element, runs } = fixture();
	const { root, blocks } = composition(element, ['', '', '', '', '']);
	const points = [[100,100], [100,0], [200,100], [100,200], [0,100]];
	blocks.forEach((block, i) => { [block.x, block.y] = points[i]; });
	for (const [sequence, expected] of [
		['clockwise', [0, 20, 40, 60, 80]],
		['counterclockwise', [0, 20, 80, 60, 40]],
	]) {
		api.page.enter(root, { sequence, stagger: 20 });
		assert.deepEqual(runs.slice(-5).map(run => run.options.delay), expected);
	}
});

test('SVG traces honor calibrated lengths, inherited tempo, replay and reduced motion', async () => {
	const { api, element, runs, preference } = fixture();
	const path = element();
	path.hasAttribute = key => path.getAttribute(key) !== null;
	path.getTotalLength = () => 250;
	path.tempo = 2;
	const first = api.path.draw(path, { duration: 200, delay: 50 });
	assert.equal(first.frames[0].strokeDashoffset, '250');
	assert.equal(first.options.delay, 100);
	assert.equal(first.options.duration, 400);
	path.setAttribute('pathLength','1');
	path.pathLength = { baseVal: { value: 1 } };
	const reverse = api.path.draw(path, { direction: 'reverse' });
	assert.equal(first.cancelled, true);
	assert.equal(reverse.frames[0].strokeDasharray, '1 1');
	assert.equal(reverse.frames[0].strokeDashoffset, '-1');
	assert.equal(reverse.frames[1].strokeDashoffset, '0');
	await Promise.resolve();
	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	assert.equal(reverse.cancelled, true);
	assert.equal(api.path.draw(path), null);
	preference.matches = false;
	path.removeAttribute('pathLength');
	path.getTotalLength = () => { throw Error('Unavailable geometry'); };
	assert.equal(api.path.draw(path), null);
	assert.equal(runs.length, 2);
});

test('partial SVG traces wait for a cue without reviving cancelled or replaced runs', async () => {
	const { api, element } = fixture();
	const path = element();
	path.hasAttribute = () => false;
	path.getTotalLength = () => 80;
	let release;
	const after = new Promise(resolve => { release = resolve; });
	const first = api.path.draw(path, { after });
	const current = api.path.draw(path, { fraction: .75, after });
	assert.equal(current.paused, true);
	assert.equal(current.frames[1].strokeDashoffset, '20');
	release(true);
	await new Promise(setImmediate);
	assert.equal(first.paused, true);
	assert.equal(current.paused, false);
	const skipped = api.path.draw(path, { after: Promise.resolve(false) });
	await new Promise(setImmediate);
	assert.equal(skipped.cancelled, true);
	const failed = api.path.draw(path, { after: Promise.reject(Error('cancelled page')) });
	await new Promise(setImmediate);
	assert.equal(failed.cancelled, true);
	assert.equal(api.path.draw(path, { fraction: 0 }), null);
});

test('elastic choice follows the painted surface and traces only the latest check', async () => {
	const { api, document, element, preference, runs } = fixture();
	const root = element();
	root.offsetWidth = 240;
	root.offsetHeight = 125;
	root.setAttribute('data-pair-motion-selection-effect', 'elastic');
	document.createElementNS = element;
	const items = [element(), element(), element()];
	let active = items[0];
	for (const [index, item] of items.entries()) {
		item.offsetLeft = index === 1 ? 108 : 4;
		item.offsetTop = index === 2 ? 68 : 4;
		item.offsetWidth = index === 1 ? 128 : 92;
		item.matches = selector => selector !== 'button, label' && item === active;
		const label = element();
		item.querySelector = selector => selector === ':scope > label' ? label : null;
		item.append(label);
	}
	root.append(...items);
	root.querySelectorAll = () => items;
	api.selection.mount(root);
	const indicator = root.firstElementChild;
	assert.equal(runs.length, 0);
	assert.ok(items.every(item => item.firstElementChild.firstElementChild.getAttribute('aria-hidden') === 'true'));
	indicator.getBoundingClientRect = () => ({ left: 4, top: 4, width: 92, height: 40 });
	active = items[1];
	api.selection.sync(root);
	assert.equal(runs.length, 4);
	assert.equal(runs[0].frames.length, 25);
	assert.equal(runs[0].frames[0].transform, 'translate(-14px, 4px) scale(0.71875, 1)');
	assert.equal(runs[0].frames.at(-1).transform, 'translate(108px, 4px) scale(1, 1)');
	assert.equal(runs[0].options.duration, 250);
	/** Capture the horizontal travel without including the decorative stretch. */
	const positionX = index => Number.parseFloat(runs[0].frames[index].transform.slice('translate('.length));
	const start = positionX(0);
	const distance = positionX(24) - start;
	assert.ok(positionX(4) - start < distance * .1);
	assert.ok(Math.abs((positionX(12) - start) / distance - .5) < .001);
	assert.ok(positionX(24) - positionX(20) < distance * .1);
	assert.deepEqual(runs.slice(1).map(run => run.options.duration), [185, 135, 95]);
	assert.ok(runs.slice(1).every(run => run.options.delay === 160 && run.options.easing === 'ease-in-out'));
	assert.equal(runs[3].frames[0].strokeDashoffset, '1');
	assert.equal(runs[3].frames[1].strokeDashoffset, '0');

	indicator.getBoundingClientRect = () => ({ left: 75, top: 6, width: 114, height: 38 });
	active = items[2];
	api.selection.sync(root);
	assert.ok(runs.slice(0, 4).every(run => run.cancelled));
	assert.equal(runs[4].frames[0].transform, 'translate(86px, 5px) scale(1.2391304347826086, 0.95)');
	assert.equal(runs[4].frames.at(-1).transform, 'translate(4px, 68px) scale(1, 1)');

	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	await Promise.resolve();
	assert.ok(runs.every(run => run.cancelled));
	active = items[0];
	api.selection.sync(root);
	assert.equal(runs.length, 8);
	assert.equal(indicator.style.transform, 'translate(4px, 4px)');

	api.selection.unmount(root);
	assert.ok(items.every(item => item.firstElementChild.children.length === 0));
	assert.equal(root.children.length, 3);
});

test('partial snapshots touch only changed named fields in the supplied scope', () => {
	const { api, element, runs, preference } = fixture();
	const root = element();
	const status = element();
	status.setAttribute('data-pair-motion-label', 'status');
	status.textContent = 'Packed';
	root.querySelectorAll = selector => selector === '[data-pair-motion-label]' ? [status] : [];

	api.update(root, Object.create({ status: 'Inherited' }));
	api.update(root, { price: 42 });
	api.update(root, { status: 'Packed' });
	assert.equal(status.textContent, 'Packed');
	assert.equal(runs.length, 0);
	api.update(root, { status: 'In transit' });
	assert.equal(status.textContent, 'In transit');
	api.update(root, { status: 'In transit' });
	assert.equal(runs.length, 1);
	preference.matches = true;
	preference.dispatchEvent(new Event('change'));
	api.update(root, { status: 'Delivered' });
	assert.equal(status.textContent, 'Delivered');
	assert.equal(runs.length, 1);
});

test('series fit a shared viewBox and preserve untouched or invalid samples', () => {
	const { api, element } = fixture();
	const root = element();
	const line = element();
	line.localName = 'polyline';
	line.ownerSVGElement = { viewBox: { baseVal: { x: 10, y: 5, width: 40, height: 20 } } };
	line.setAttribute('data-pair-motion-series', 'samples');
	line.setAttribute('data-pair-motion-max', '10');
	root.querySelectorAll = selector => selector === '[data-pair-motion-series]' ? [line] : [];

	api.update(root, { samples: [-10, 0, 10] });
	assert.equal(line.getAttribute('points'), '10,25 30,15 50,5');
	api.update(root, { samples: [NaN] });
	assert.equal(line.getAttribute('points'), '10,25 30,15 50,5');
	api.update(root, { samples: [0, 0] });
	assert.equal(line.getAttribute('points'), '10,25 50,25');
	api.update(root, { samples: [] });
	assert.equal(line.getAttribute('points'), '');
});

test('the package catalog covers every exported method exactly once', () => {
	const { api } = fixture();
	const html = readFileSync(join(__dirname, '../../docs/examples/pair-motion-recipes.html'), 'utf8');
	const documented = [...html.matchAll(/data-api="([^"]+)"><code>([^<]+)<\/code>/g)];
	const exported = Object.entries(api).flatMap(([name, value]) => typeof value === 'function'
		? [name] : Object.keys(value).map(method => name + '.' + method));
	for (const [, name, example] of documented) assert.ok(example.includes('PairMotion.' + name + '('), name);
	assert.deepEqual(documented.map(match => match[1]).sort(), exported.sort());
});

test('selector targets preserve region returns, text safety and page readiness', async () => {
	const { api, document, element, preference } = fixture();
	const root = element();
	const content = element();
	root.querySelector = () => content;
	preference.matches = true;
	document.querySelector = selector => selector === '#region' ? root : null;

	api.region.replace('#region', '<b>Saved</b>');
	assert.equal(content.textContent, '<b>Saved</b>');
	content.append(element());
	api.region.replace('#region', 'Do not replace a structured region');
	assert.equal(content.textContent, '<b>Saved</b>');
	assert.equal(api.region.replace('#region', () => 42), 42);
	assert.equal(await api.page.ready('#region', '#missing'), true);
	assert.equal(await api.page.enter('#missing'), true);
});
