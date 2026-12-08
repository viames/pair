/** PairMotion: optional motion for server-rendered, semantic controls. */
(function (global) {
	'use strict';

	if (global.PairMotion) return;

	const motion = global.matchMedia('(prefers-reduced-motion: reduce)');
	const animations = new Set();
	const counters = new WeakMap();
	const selections = new WeakMap();
	const moves = new WeakMap();
	const exits = new WeakMap();
	const confirmations = new WeakMap();
	const sharedElements = new WeakMap();
	const effects = new WeakMap();
	const presses = new WeakMap();
	const bursts = new WeakMap();
	const strokes = new WeakMap();
	const markers = new WeakMap();
	const writing = new WeakMap();
	const disclosures = new WeakMap();
	const regions = new WeakMap();
	const pages = new WeakMap();
	const skippedEntrances = new WeakSet();
	const easing = 'cubic-bezier(.22, 1, .36, 1)';
	const compositionEasing = 'cubic-bezier(.25, .28, .62, .9)';
	const digit = /^[0-9]$/;
	const counterReserve = '--pair-motion-counter-reserved-width';
	const choiceItems = ':scope > [data-pair-motion-item]';
	const selectedChoice = '[aria-selected="true"], [aria-pressed="true"], [aria-current]:not([aria-current="false"], [aria-current=""])';

	/** Read a motion tempo that can be scoped to a page or component through CSS. */
	function durationFactor(element) {
		const value = global.getComputedStyle(element).getPropertyValue?.('--pair-motion-duration-factor');
		return boundedOption(value, 1, .25, 3);
	}

	/** Start an owned animation and remove its bookkeeping on completion or cancellation. */
	function animate(element, frames, options, done, tempoElement = element) {
		const factor = durationFactor(tempoElement);
		const timing = factor === 1 ? options : { ...options, duration: options.duration * factor };
		if (factor !== 1 && options.delay !== undefined) timing.delay = options.delay * factor;
		const animation = element.animate(frames, timing);
		animations.add(animation);
		/** Settle both successful and cancelled animations without leaving a rejected promise. */
		function settle() {
			animations.delete(animation);
			done?.();
		}
		animation.finished.then(settle, settle);
		return animation;
	}

	/** Clear active effects when the operating system switches to reduced motion. */
	function reduce() {
		if (motion.matches) {
			for (const animation of animations) animation.cancel();
		}
	}

	/** Play effects only when they can be rendered and the user allows motion. */
	function canAnimate(element) {
		return !motion.matches && !document.hidden && typeof element.animate === 'function';
	}

	/** Normalize a fractional position on the ten-digit reel. */
	function cycle(value) {
		return ((value % 10) + 10) % 10;
	}

	/** Sample the eased position currently visible on an interrupted reel. */
	function position(reel) {
		const progress = reel.animation?.effect?.getComputedTiming().progress ?? 0;
		return cycle(reel.start + reel.distance * progress);
	}

	/** Build the digit run from a whole or fractional frame. */
	function reelFor(start, target, forward) {
		const distance = forward ? cycle(target - start) : cycle(target - start + 5) - 5;
		const first = Math.floor(Math.min(start, start + distance));
		const last = Math.ceil(Math.max(start, start + distance));
		const track = document.createElement('span');
		track.className = 'pair-motion-reel';
		for (let frameNumber = first; frameNumber <= last; frameNumber++) {
			const frame = document.createElement('span');
			frame.textContent = String(cycle(frameNumber));
			track.append(frame);
		}

		const viewport = document.createElement('span');
		viewport.className = 'pair-motion-reel-window';
		viewport.append(track);
		const unit = 100 / track.children.length;
		return { viewport, track, start, distance, from: (first - start) * unit, to: (first - start - distance) * unit };
	}

	/** Restore the actual text and clear temporary frames for this update only. */
	function finishCounter(root, state) {
		if (counters.get(root) !== state) return;
		counters.delete(root);
		root.classList.remove('pair-motion-counter-running');
		state.visual.remove();
		for (const reel of state.reels) reel.animation?.cancel();
	}

	/** Reserve the widest value in font-relative units, including across fragment replacements. */
	function counterSpace(root, text, previous = {}) {
		const fontSize = Number.parseFloat(global.getComputedStyle(root).fontSize);
		const held = Number.parseFloat(root.style.getPropertyValue?.(counterReserve)) || 0;
		const size = Number.parseFloat(global.getComputedStyle(text).inlineSize) || 0;
		const measured = fontSize > 0 ? size / fontSize : 0;
		const legacy = fontSize > 0 && Number.isFinite(previous.width) ? previous.width / fontSize : 0;
		return Math.max(held, measured, previous.reserve ?? legacy);
	}

	/** Capture the visible reels and reserved space before replacing a component. */
	function captureCounter(root) {
		const text = root.querySelector(':scope > [data-pair-motion-value]');
		const value = text?.textContent ?? '';
		const state = counters.get(root);
		const positions = state
			? state.reels.map(position)
			: Array.from(value).filter(character => digit.test(character)).reverse().map(Number);
		return { value, positions, width: root.getBoundingClientRect().width, reserve: text ? counterSpace(root, text) : 0 };
	}

	/** Replace the semantic value immediately and animate only the decorative ASCII digits. */
	function setCounter(root, value, from, options = {}) {
		const text = root.querySelector(':scope > [data-pair-motion-value]');
		if (!text) return;
		const next = String(value);
		if (!from && text.textContent === next) return;

		const { positions, width, reserve } = from ?? captureCounter(root);
		const space = from ? counterSpace(root, text, from) : reserve;
		if (space > 0) root.style.setProperty(counterReserve, space + 'em');
		const duration = boundedOption(options.duration, 340, 0, 1000);
		const stagger = boundedOption(options.stagger, 0, 0, 60);
		const curve = options.easing ? motionCurve(options.easing) : easing;
		const previous = counters.get(root);
		if (previous) finishCounter(root, previous);

		if (text.textContent !== next) text.textContent = next;
		if (!duration || !width || !canAnimate(root) || !global.CSS?.supports('block-size', '1lh')) return;

		const visual = document.createElement('span');
		visual.className = 'pair-motion-counter-visual';
		visual.setAttribute('aria-hidden', 'true');
		const reels = [];
		const characters = [];

		// Align digits by place from the right, independent of grouping separators.
		for (const character of Array.from(next).reverse()) {
			if (!digit.test(character)) {
				characters.push(character);
				continue;
			}
			const target = Number(character);
			const start = positions[reels.length] ?? (options.rollNewDigits && positions.length ? 0 : target);
			const reel = reelFor(start, target, options.forward);
			reels.push(reel);
			characters.push(reel.viewport);
		}

		const changed = reels.filter(reel => reel.distance !== 0);
		if (!changed.length) return;
		visual.append(...characters.reverse());
		const state = { visual, reels, waiting: options.after != null };
		counters.set(root, state);
		root.append(visual);
		root.classList.add('pair-motion-counter-running');

		let pending = changed.length;
		/** Remove the shared visual layer when all changed digits settle. */
		function settled() {
			pending -= 1;
			if (pending === 0) finishCounter(root, state);
		}

		for (const [index, reel] of changed.entries()) {
			reel.animation = animate(reel.track, [
				{ transform: 'translateY(' + reel.from + '%)' },
				{ transform: 'translateY(' + reel.to + '%)' }
			], { duration, delay: Math.min(120, stagger * index), easing: curve, fill: 'both' }, settled);
			if (state.waiting) {
				reel.animation.pause();
				reel.animation.currentTime = 0;
			}
		}

		if (state.waiting) {
			/** Start from the first visual frame only after the enclosing effect completes. */
			function start(completed) {
				if (counters.get(root) !== state) return;
				if (completed === false || !canAnimate(root) || root.isConnected === false) {
					finishCounter(root, state);
					return;
				}
				state.waiting = false;
				for (const reel of changed) reel.animation.play();
			}
			Promise.resolve(options.after).then(start, () => start(false));
		}
	}

	/** Stage the reel at zero without replacing the initially rendered semantic text. */
	function enterCounter(root, options = {}) {
		const current = counters.get(root);
		if (current && !current.waiting) return;
		const final = captureCounter(root);
		if (!final.positions.length) return;
		setCounter(root, final.value, { ...final, positions: final.positions.map(() => 0) }, { ...options, forward: true });
	}

	/** Read the indicator as painted, including a selection interrupted in flight. */
	function selectionSurface(state) {
		const { indicator } = state;
		if (!canAnimate(indicator) || !global.DOMMatrixReadOnly || global.matchMedia('(forced-colors: active)').matches ||
			!global.CSS?.supports('clip-path', 'path("M0 0 L1 0 L0 1 Z")')) return null;
		const style = global.getComputedStyle(indicator);
		const width = Number.parseFloat(style.width);
		const height = Number.parseFloat(style.height);
		if (!(width > 0 && height > 0)) return null;
		const { m41: left, m42: top } = new global.DOMMatrixReadOnly(style.transform);
		const radius = state.flow ? state.radius : style.borderTopLeftRadius.split(' ');
		return { left, top, width, height, radius, clipPath: style.clipPath };
	}

	/** Construct a stable clockwise path so each curve keeps its place on a change of direction. */
	function selectionOutline(width, height, radius, depths, wave, horizontal) {
		const [top, right, bottom, left] = depths;
		const spanX = width - right - left;
		const spanY = height - bottom - top;
		/** Resolve a CSS corner radius in the current box. */
		function corner(value, size, span) {
			const amount = Number.parseFloat(value) || 0;
			return Math.min(value.endsWith('%') ? size * amount / 100 : amount, span / 2);
		}
		const rx = corner(radius[0], width, spanX);
		const ry = corner(radius[1] ?? radius[0], height, spanY);
		const corners = [[left, top], [width - right, top], [width - right, height - bottom], [left, height - bottom]];
		const directions = [[1, 0], [0, 1], [-1, 0], [0, -1]];
		/** Keep the path compact while preserving subpixel positions. */
		const point = (x, y) => x.toFixed(2) + ' ' + y.toFixed(2);
		let path = 'M' + point(left + rx, top);
		for (const [index, [x, y]] of corners.entries()) {
			const next = (index + 1) % 4;
			const [ex, ey] = corners[next];
			const [dx, dy] = directions[index];
			const [nextX, nextY] = directions[next];
			const bow = depths[index] * 4 / 3;
			const ripple = Boolean(dx) === horizontal ? wave : 0;
			const first = bow - ripple * .85;
			const second = bow - ripple * .15;
			path += ' C' + point(x + (ex - x) / 3 + dy * first, y + (ey - y) / 3 - dx * first) +
				' ' + point(ex - (ex - x) / 3 + dy * second, ey - (ey - y) / 3 - dx * second) +
				' ' + point(ex - dx * rx, ey - dy * ry);
			path += ' Q' + point(ex, ey) + ' ' + point(ex + nextX * rx, ey + nextY * ry);
		}
		return 'path("' + path + ' Z")';
	}

	/** Pull the leading edge, draw the tail after it and return to the authored silhouette. */
	function flowSelection(state, from, to) {
		const dx = to.left + to.width / 2 - from.left - from.width / 2;
		const dy = to.top + to.height / 2 - from.top - from.height / 2;
		const horizontal = Math.abs(dx) >= Math.abs(dy);
		const reverse = (horizontal ? dx : dy) < 0;
		const axis = horizontal ? 'left' : 'top';
		const cross = horizontal ? 'top' : 'left';
		const length = horizontal ? 'width' : 'height';
		const breadth = horizontal ? 'height' : 'width';
		const headSide = horizontal ? (reverse ? 3 : 1) : (reverse ? 0 : 2);
		const pull = Math.min(1, 140 / Math.max(Math.abs(dx), Math.abs(dy), 1));
		/** Interpolate a coordinate and limit the visible overshoot at the container edge. */
		const mix = (a, b, progress) => progress > 1
			? b + Math.sign(b - a) * Math.min(3, Math.abs(b - a) * (progress - 1))
			: a + (b - a) * progress;
		const poses = [
			// Time, front, tail, cross-axis swell, head curve, tail curve, ripple.
			[0,   0,     0,      0,    0,    0,    0],
			[.17, .22,   .018,   -.5,  .83,  .2,   .63],
			[.45, .63,   .35,    -.68, 1,    .72,  1],
			[.72, .94,   .77,    -.25, .66,  1,    .72],
			[.86, 1.035, .98,     1,   .46,  .38,  .45],
			[.94, .992,  1.014,  -.38, .2,   .16,  .18],
			[1,   1,     1,       0,    0,    0,    0],
		];

		/** Set the bounds and curvature for one stage of the same continuous surface. */
		function keyframe([offset, front, tail, swell, nose, trail, ripple]) {
			const progress = (front + tail) / 2;
			const near = mix(progress, reverse ? front : tail, pull);
			const far = mix(progress, reverse ? tail : front, pull);
			const low = mix(from[axis], to[axis], near);
			const high = mix(from[axis] + from[length], to[axis] + to[length], far);
			const crossSize = mix(from[breadth], to[breadth], progress);
			const crossSwell = Math.min(6, crossSize * .09) * swell;
			const box = {
				[axis]: low, [cross]: mix(from[cross], to[cross], progress) - crossSwell / 2,
				[length]: Math.max(1, high - low), [breadth]: crossSize + crossSwell,
			};
			const depths = [0, 0, 0, 0];
			depths[headSide] = Math.min(21, box[length] * .28) * nose;
			depths[(headSide + 2) % 4] = Math.min(16, box[length] * .23) * trail;
			const clipPath = offset === 0 && from.clipPath !== 'none' ? from.clipPath : selectionOutline(
				box.width, box.height, from.radius, depths, Math.min(15, box[breadth] * .15) * ripple, horizontal);
			return {
				offset, clipPath, borderRadius: '0px', width: box.width + 'px', height: box.height + 'px',
				transform: 'translate(' + box.left + 'px, ' + box.top + 'px)',
				easing: offset === 0 ? 'ease-in' : offset >= .94 ? 'ease-out' : 'linear',
			};
		}

		/** Discard only the completed effect; inline geometry already identifies the target. */
		function settled() {
			if (state.flow === animation) state.flow = null;
		}
		state.radius = from.radius;
		const animation = animate(state.indicator, poses.map(keyframe), { duration: 360 }, settled);
		state.flow = animation;
	}

	/** Sample the rounded Profumeria-style surface with a gentle start and stop. */
	function elasticSelectionFrames(root, from, to) {
		const bounds = root.getBoundingClientRect();
		const dx = to.left + (to.width - from.width) / 2 - from.left;
		const dy = to.top + (to.height - from.height) / 2 - from.top;
		const vertical = Math.abs(dy) > Math.abs(dx);
		const stretchLimit = .075 * Math.min(1, vertical ? Math.abs(dy) / to.height : Math.abs(dx) / to.width);

		/** Keep the moving surface inside the group's bounds, even between wrapped rows. */
		function frame(_, index) {
			const offset = index / 24;
			// A smoothstep with zero velocity and acceleration at both ends.
			const progress = offset ** 3 * (10 + offset * (-15 + 6 * offset));
			const stretch = stretchLimit * Math.sin(Math.PI * progress) ** 2;
			const width = from.width + (to.width - from.width) * progress + to.width * stretch * (vertical ? -.4 : 1);
			const height = from.height + (to.height - from.height) * progress + to.height * stretch * (vertical ? 1 : -.4);
			const x = Math.max(width / 2, Math.min(bounds.width - width / 2, from.left + from.width / 2 + dx * progress)) - to.width / 2;
			const y = Math.max(height / 2, Math.min(bounds.height - height / 2, from.top + from.height / 2 + dy * progress)) - to.height / 2;
			return { offset, transform: 'translate(' + x + 'px, ' + y + 'px) scale(' + width / to.width + ', ' + height / to.height + ')' };
		}
		return Array.from({ length: 25 }, frame);
	}

	/** Add a non-interactive check to a native label or to an existing pressed button. */
	function selectionCheck(item) {
		const surface = item.matches('button, label') ? item : item.querySelector(':scope > label');
		if (!surface || !document.createElementNS) return null;
		const ns = 'http://www.w3.org/2000/svg';
		const mark = document.createElement('span');
		const ring = document.createElement('span');
		const icon = document.createElementNS(ns, 'svg');
		const path = document.createElementNS(ns, 'path');
		mark.className = 'pair-motion-selection-check';
		mark.setAttribute('aria-hidden', 'true');
		ring.className = 'pair-motion-selection-ring';
		icon.setAttribute('viewBox', '0 0 16 16');
		icon.setAttribute('focusable', 'false');
		path.setAttribute('d', 'M3 8l3.25 3.25L13 4.5');
		path.setAttribute('pathLength', '1');
		icon.append(path);
		mark.append(ring, icon);
		surface.append(mark);
		return { mark, ring, icon, path };
	}

	/** Cancel only this group's feedback and retain its native selected state. */
	function settleSelection(state) {
		state.flow?.cancel();
		state.flow = null;
		for (const animation of state.feedback) animation?.cancel();
		state.feedback = [];
	}

	/** Stretch the selection, then trace its check with a spring and a fading ring. */
	function playElasticSelection(root, state, active, from, to) {
		const indicator = state.indicator;
		if (!canAnimate(indicator) || global.matchMedia('(forced-colors: active)').matches) return;
		const resting = indicator.style.transform;
		const frames = from ? elasticSelectionFrames(root, from, to) : [
			{ transform: resting + ' scale(.94)', opacity: .6, easing: 'ease-in-out' },
			{ transform: resting, opacity: 1 }
		];
		state.flow = animate(indicator, frames, { duration: from ? 250 : 160 }, null, root);
		const check = state.checks.get(active);
		if (!check) return;
		// Start the confirmation as the moving surface approaches its destination.
		const delay = from ? 160 : 45;
		state.feedback = [
			animate(check.ring, [
				{ opacity: 0, transform: 'scale(.32)' },
				{ opacity: .46, offset: .28 },
				{ opacity: 0, transform: 'scale(1.13)' }
			], { delay, duration: 185, easing: 'ease-in-out', fill: 'backwards' }),
			animate(check.icon, [
				{ opacity: 0, transform: 'scale(.62)' },
				{ opacity: 1, transform: 'scale(.91)', offset: .37 },
				{ opacity: 1, transform: 'scale(1.13)', offset: .64 },
				{ opacity: 1, transform: 'scale(.98)', offset: .84 },
				{ opacity: 1, transform: 'scale(1)' }
			], { delay, duration: 135, easing: 'ease-in-out', fill: 'backwards' }),
			// The check has a calibrated length, so the trace needs no SVG geometry read.
			animate(check.path, [
				{ strokeDasharray: '1 1', strokeDashoffset: '1' },
				{ strokeDasharray: '1 1', strokeDashoffset: '0' }
			], { delay, duration: 95, easing: 'ease-in-out', fill: 'backwards' })
		];
	}

	/** Read the selected item without modifying the app's radio or ARIA state. */
	function syncSelection(root, immediate = false) {
		const state = selections.get(root);
		if (!state) return;
		const items = new Set(root.querySelectorAll(choiceItems));
		const elastic = root.getAttribute('data-pair-motion-selection-effect') === 'elastic';
		for (const [item, check] of state.checks) {
			if (!elastic || !items.has(item)) {
				check.mark.remove();
				state.checks.delete(item);
			}
		}
		for (const item of state.items) {
			if (!items.has(item)) state.observer?.unobserve(item);
		}
		for (const item of items) {
			if (!state.items.has(item)) state.observer?.observe(item);
		}
		if (elastic) {
			for (const item of items) {
				if (state.checks.has(item)) continue;
				const check = selectionCheck(item);
				if (check) state.checks.set(item, check);
			}
		}
		state.items = items;
		const active = Array.from(items).find(item =>
			item.matches(selectedChoice) || item.querySelector(':scope > input[type="radio"]:checked'));
		const visible = Boolean(active?.offsetWidth && active.offsetHeight);
		const indicator = state.indicator;
		const changed = state.active !== (visible ? active : null);
		const arriving = !immediate && changed && visible && state.active && !indicator.hidden;
		let from = null;
		if (arriving && elastic) {
			const bounds = root.getBoundingClientRect();
			const painted = indicator.getBoundingClientRect();
			from = { left: painted.left - bounds.left, top: painted.top - bounds.top, width: painted.width, height: painted.height };
		} else if (arriving) {
			from = selectionSurface(state);
		}
		state.active = visible ? active : null;
		const to = visible ? {
			left: active.offsetLeft, top: active.offsetTop, width: active.offsetWidth, height: active.offsetHeight,
		} : null;
		const instant = immediate || elastic || from;
		if (instant) indicator.classList.add('pair-motion-selection-instant');
		if (changed || immediate) settleSelection(state);
		if (to) {
			indicator.style.width = to.width + 'px';
			indicator.style.height = to.height + 'px';
			indicator.style.transform = 'translate(' + to.left + 'px, ' + to.top + 'px)';
		}
		if (indicator.parentElement !== root) root.prepend(indicator);
		indicator.hidden = !visible;
		root.classList.toggle('pair-motion-selection-mounted', visible);
		if (instant) {
			indicator.getBoundingClientRect();
			indicator.classList.remove('pair-motion-selection-instant');
		}
		if (elastic && state.ready && !immediate && changed && to) playElasticSelection(root, state, active, from, to);
		else if (!elastic && from) flowSelection(state, from, to);
		state.ready = true;
	}

	/** Add one decorative layer and observe size changes for this group only. */
	function mountSelection(root) {
		if (!selections.has(root)) {
			const indicator = document.createElement('span');
			indicator.className = 'pair-motion-selection-indicator';
			indicator.setAttribute('aria-hidden', 'true');
			indicator.hidden = true;
			/** Animate native selection changes, but align immediately when layout changes. */
			const update = () => syncSelection(root);
			const resize = () => syncSelection(root, true);
			const observer = global.ResizeObserver ? new global.ResizeObserver(resize) : null;
			selections.set(root, { indicator, observer, update, resize, items: new Set(), checks: new Map(), feedback: [] });
			observer?.observe(root);
			root.addEventListener('change', update);
			if (!observer) global.addEventListener('resize', resize);
		}
		syncSelection(root);
	}

	/** Stop listening and restore the static selection indicator. */
	function unmountSelection(root) {
		const state = selections.get(root);
		if (!state) return;
		settleSelection(state);
		for (const check of state.checks.values()) check.mark.remove();
		state.observer?.disconnect();
		root.removeEventListener('change', state.update);
		if (!state.observer) global.removeEventListener('resize', state.resize);
		state.indicator.remove();
		root.classList.remove('pair-motion-selection-mounted');
		selections.delete(root);
	}

	/** Read a progress fill during a transition or fall back to the native ratio. */
	function captureProgress(root) {
		const fill = root.querySelector(':scope > .pair-motion-progress-track > .pair-motion-progress-fill');
		const native = root.querySelector(':scope > progress')?.position ?? -1;
		if (!fill || !global.DOMMatrixReadOnly) return native;
		const transform = global.getComputedStyle(fill).transform;
		return transform === 'none' ? native : new global.DOMMatrixReadOnly(transform).a;
	}

	/** Update the native progress immediately and transition a purely visual fill. */
	function setProgress(root, value, max, from) {
		const progress = root.querySelector(':scope > progress');
		if (!progress || (value !== null && !Number.isFinite(value))) return;
		if (max !== undefined && (!Number.isFinite(max) || max <= 0)) return;

		const previous = Number.isFinite(from) && from >= 0 ? Math.min(1, from) : progress.position;
		if (max !== undefined) progress.max = max;
		const currentTrack = root.querySelector(':scope > .pair-motion-progress-track');
		if (value === null) {
			progress.removeAttribute('value');
			root.classList.remove('pair-motion-progress-mounted');
			currentTrack?.remove();
			return;
		}

		progress.value = value;
		const next = progress.position;
		let fill = currentTrack?.firstElementChild;
		if (!fill) {
			const track = document.createElement('span');
			track.className = 'pair-motion-progress-track';
			track.setAttribute('aria-hidden', 'true');
			fill = document.createElement('span');
			fill.className = 'pair-motion-progress-fill';
			fill.style.transform = 'scaleX(' + (previous < 0 ? next : previous) + ')';
			track.append(fill);
			root.append(track);
			root.classList.add('pair-motion-progress-mounted');
			// Capture the installed track's initial style before changing its target.
			fill.getBoundingClientRect();
		}
		fill.style.transform = 'scaleX(' + next + ')';
	}

	/** Fit a numeric series to its SVG viewBox, keeping zero and any configured peak in range. */
	function updateSeries(line, values) {
		const box = line.ownerSVGElement?.viewBox?.baseVal;
		if (line.localName !== 'polyline' || !box?.width || !box.height || !Array.isArray(values)) return;
		let low = 0;
		const peak = Number(line.getAttribute('data-pair-motion-max'));
		let high = Number.isFinite(peak) ? Math.max(0, peak) : 0;
		for (const value of values) {
			if (!Number.isFinite(value)) return;
			low = Math.min(low, value);
			high = Math.max(high, value);
		}
		const points = values.map((value, i) => {
			const x = box.x + box.width * (values.length > 1 ? i / (values.length - 1) : .5);
			const y = box.y + box.height * (high === low ? 1 : (high - value) / (high - low));
			return Number(x.toFixed(3)) + ',' + Number(y.toFixed(3));
		}).join(' ');
		if (line.getAttribute('points') === points) return;
		line.setAttribute('points', points);
		drawPath(line);
	}

	/** Apply a partial data snapshot to named components within one page or card. */
	function updateFields(root, values) {
		if (!root?.querySelectorAll || !values || typeof values !== 'object') return;
		for (const kind of ['counter', 'progress', 'label', 'series']) {
			const attribute = 'data-pair-motion-' + kind;
			for (const field of root.querySelectorAll('[' + attribute + ']')) {
				const key = field.getAttribute(attribute);
				if (!key || !Object.hasOwn(values, key)) continue;
				const value = values[key];
				if (kind === 'progress') {
					const native = field.querySelector(':scope > progress');
					if (!native || (value !== null && !Number.isFinite(value))) continue;
					const next = value === null ? -1 : Math.min(native.max, Math.max(0, value)) / native.max;
					if (native.position !== next) setProgress(field, value);
				} else if (kind === 'series') {
					updateSeries(field, value);
				} else if (typeof value === 'string' || Number.isFinite(value)) {
					const text = String(value);
					if (kind === 'counter') {
						// Plain server-rendered numbers acquire their visual wrapper only on first change.
						if (!field.firstElementChild) {
							if (field.textContent === text) continue;
							const span = document.createElement('span');
							span.setAttribute('data-pair-motion-value', '');
							span.textContent = field.textContent;
							field.replaceChildren(span);
						}
						setCounter(field, text);
					} else if (!field.firstElementChild && field.textContent !== text) {
						field.textContent = text;
						fade(field);
					}
				}
			}
		}
	}

	/** Find unambiguous keyed direct children in their current render order. */
	function keyed(root) {
		const items = new Map();
		for (const child of root.children) {
			const key = child.getAttribute('data-pair-motion-key');
			if (key) items.set(key, items.has(key) ? null : child);
		}
		return items;
	}

	/** Capture removed items in a non-interactive visual layer when requested by the caller. */
	function captureLeaving(element, rect) {
		if (!document.body || rect.bottom < 0 || rect.top > global.innerHeight || rect.right < 0 || rect.left > global.innerWidth) return null;
		const copy = element.cloneNode(true);
		for (const node of copy.querySelectorAll('script, style, link, iframe, object, embed, video, audio')) node.remove();
		for (const node of [copy, ...copy.querySelectorAll('*')]) {
			for (const { name } of [...node.attributes]) {
				if (/^(on|data-)/i.test(name) || /^(id|name|autofocus|form)$/i.test(name)) node.removeAttribute(name);
			}
		}
		const shell = document.createElement('div');
		shell.className = 'pair-motion-leaving';
		shell.inert = true;
		shell.setAttribute('aria-hidden', 'true');
		shell.style.setProperty('--pair-motion-duration-factor', durationFactor(element));
		Object.assign(shell.style, { left: rect.left + 'px', top: rect.top + 'px', width: rect.width + 'px', height: rect.height + 'px' });
		if (element.tagName === 'TR') {
			const table = document.createElement('table');
			const body = document.createElement('tbody');
			table.className = element.closest('table')?.className ?? '';
			table.style.cssText = 'width:100%; table-layout:fixed; margin:0';
			for (const [index, cell] of [...copy.cells].entries()) {
				cell.style.width = element.cells[index].getBoundingClientRect().width + 'px';
			}
			body.append(copy);
			table.append(body);
			shell.append(table);
		} else shell.append(copy);
		return shell;
	}

	/** Remove outgoing layers owned by this list before an overlapping update. */
	function clearLeaving(root) {
		const active = exits.get(root);
		if (active) for (const animation of active) animation.cancel();
	}

	/** Fade a removed item in place without keeping it in the layout or accessibility tree. */
	function playLeaving(root, shell, duration, distance, curve) {
		if (!document.body) return;
		document.body.append(shell);
		const active = exits.get(root) ?? new Set();
		exits.set(root, active);
		/** Stop the viewport-anchored exit when the user scrolls. */
		function stop() { animation.cancel(); }
		/** Remove both the visual layer and the temporary scroll listener. */
		function settled() {
			shell.remove();
			global.removeEventListener('scroll', stop, true);
			active.delete(animation);
			if (!active.size && exits.get(root) === active) exits.delete(root);
		}
		const animation = animate(shell, [{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateY(' + -distance + 'px)' }], {
			duration, easing: curve
		}, settled);
		active.add(animation);
		global.addEventListener('scroll', stop, { capture: true, once: true });
	}

	/** Capture unique positions before a region or its list is replaced. */
	function captureLayout(root, { exit = false } = {}) {
		if (!root || !canAnimate(root) || !global.CSS?.supports('translate', '0px')) return null;
		clearLeaving(root);
		const starts = new Map();
		const origin = root.getBoundingClientRect();
		const previous = keyed(root);
		let capturedLeaving = 0;
		for (const [key, element] of previous) {
			if (!element) continue;
			const rect = element.getBoundingClientRect();
			if (rect.width && rect.height) {
				const shell = exit && capturedLeaving < 30 ? captureLeaving(element, rect) : null;
				if (shell) capturedLeaving += 1;
				starts.set(key, { left: rect.left - origin.left, top: rect.top - origin.top, shell });
			}
		}
		for (const element of previous.values()) {
			if (element) moves.get(element)?.cancel();
		}
		return starts;
	}

	/** Play a captured layout against the direct children now in the document. */
	function playLayout(root, starts, options = {}) {
		if (!root || !starts || !canAnimate(root)) return;
		clearLeaving(root);
		const duration = boundedOption(options.duration, 180, 0, 800);
		if (!duration) return;
		const distance = boundedOption(options.distance, options.exit ? 5 : 0, 0, 32);
		const curve = motionCurve(options.easing);
		const items = keyed(root);
		if (options.exit) {
			for (const [key, state] of starts) {
				if (!items.has(key) && state.shell) playLeaving(root, state.shell, Math.min(duration, 160), distance, curve);
			}
		}

		const origin = root.getBoundingClientRect();
		const changes = [];
		for (const [key, element] of items) {
			if (!element) continue;
			const end = element.getBoundingClientRect();
			if (!end.width || !end.height || (options.exit && element.contains(document.activeElement))) continue;
			const start = starts.get(key);
			const initial = start ? { translate: (start.left + origin.left - end.left) + 'px ' + (start.top + origin.top - end.top) + 'px' } : { opacity: 0 };
			if (!start && distance) initial.translate = '0 ' + distance + 'px';
			if (initial.translate !== '0px 0px') changes.push({ element, start, initial });
		}

		for (const { element, start, initial } of changes) {
			/** Keep the newest animation when an earlier animation settles. */
			function settled() {
				if (moves.get(element) === animation) moves.delete(element);
			}
			const final = start ? { translate: '0px 0px' } : { opacity: 1 };
			if (!start && distance) final.translate = 'none';
			moves.get(element)?.cancel();
			const animation = animate(element, [initial, final], { duration, easing: curve }, settled);
			moves.set(element, animation);
		}
	}

	/** Apply a synchronous DOM change with keyed motion and return the callback result. */
	function updateLayout(root, apply, options) {
		const starts = captureLayout(root, options);
		const result = apply();
		playLayout(root, starts, options);
		return result;
	}

	/** Replace an active emphasis, cancelling it entirely for a zero duration. */
	function emphasize(element, property, keyframes, duration, curve = easing) {
		if (!element || !canAnimate(element)) return;
		const previous = effects.get(element);
		const painted = previous && global.getComputedStyle(element)[property];
		previous?.cancel();
		if (!duration) return;
		const final = global.getComputedStyle(element)[property];
		/** Remove only the effect that finished. */
		function settled() {
			if (effects.get(element) === animation) effects.delete(element);
		}
		const animation = animate(element, keyframes(final, painted ?? final), { duration, easing: curve }, settled);
		effects.set(element, animation);
	}

	/** Reveal an updated region without moving or interpolating its contents. */
	function fade(element) {
		emphasize(element, 'opacity', final => [{ opacity: .35 }, { opacity: final }], 180);
	}

	/** Play one activation accent without delaying the button's native click or form action. */
	function pressButton(button, options = {}) {
		if (!button) return;
		presses.get(button)?.cancel();
		const duration = boundedOption(options.duration, 240, 0, 1000);
		const strength = boundedOption(options.strength, 1, 0, 2);
		if (!duration || !strength || button.disabled || !canAnimate(button)) return;
		let frames;
		if (options.effect === 'elastic') {
			// Compress against the surface, stretch upwards and settle from the opposite pose.
			frames = [{ scale: '1 1', translate: '0 0' },
				{ scale: (1 + .1 * strength) + ' ' + (1 - .14 * strength), translate: '0 0', offset: .24 },
				{ scale: (1 - .06 * strength) + ' ' + (1 + .09 * strength), translate: '0 ' + -5 * strength + 'px', offset: .58 },
				{ scale: '1 1', translate: '0 0' }];
		} else if (options.effect === 'flick') {
			const sign = global.getComputedStyle(button).direction === 'rtl' ? -1 : 1;
			frames = [{ translate: '0 0', rotate: '0deg' },
				{ translate: -3 * strength * sign + 'px 0', rotate: -2 * strength * sign + 'deg', offset: .22 },
				{ translate: 9 * strength * sign + 'px ' + -4 * strength + 'px', rotate: 3 * strength * sign + 'deg', offset: .54 },
				{ translate: '0 0', rotate: '0deg' }];
		} else if (options.effect === 'lift') {
			frames = [{ translate: '0 0' }, { translate: '0 ' + -6 * strength + 'px', offset: .35 }, { translate: '0 0' }];
		} else if (options.effect === 'tilt') {
			frames = [{ rotate: '0deg' }, { rotate: -4 * strength + 'deg', offset: .28 },
				{ rotate: 2 * strength + 'deg', offset: .65 }, { rotate: '0deg' }];
		} else {
			frames = [{ scale: 1 }, { scale: 1 - .075 * strength, offset: .28 },
				{ scale: 1 + .025 * strength, offset: .68 }, { scale: 1 }];
		}
		/** Keep a superseding press registered when the prior animation settles. */
		function settle() {
			if (presses.get(button) === animation) presses.delete(button);
		}
		const animation = animate(button, frames, { duration, easing: motionCurve(options.easing), composite: 'add' }, settle);
		presses.set(button, animation);
	}

	/** Emit a short decorative ring or fountain from an explicitly positioned particle origin. */
	function burst(origin, options = {}) {
		if (!origin || !origin.matches('[data-pair-motion-burst][aria-hidden="true"]')) return;
		const previous = bursts.get(origin);
		if (previous) {
			for (const [particle, animation] of previous) {
				animation.cancel();
				particle.remove();
			}
			bursts.delete(origin);
		}
		const count = Math.round(boundedOption(options.count, 10, 0, 24));
		const distance = boundedOption(options.distance, 32, 0, 120);
		const duration = boundedOption(options.duration, 480, 0, 1200);
		if (!count || !distance || !duration || !canAnimate(origin)) return;

		const fountain = options.shape === 'fountain';
		const particles = new Map();
		bursts.set(origin, particles);
		for (let index = 0; index < count; index++) {
			// A ring closes evenly. A fountain spans an upward arc and falls past its apex.
			const angle = fountain ? -Math.PI / 2 + Math.PI * .76 * (count === 1 ? 0 : index / (count - 1) - .5)
				: Math.PI * (2 * index / count - .5);
			const reach = distance * (index % 2 ? .76 : 1);
			const x = Math.cos(angle) * reach;
			const y = Math.sin(angle) * reach;
			const particle = document.createElement('span');
			origin.append(particle);
			const frames = [
				{ translate: '0 0', scale: .4, opacity: 0 },
				{ opacity: 1, offset: .12 },
				{ translate: x * .7 + 'px ' + y * .86 + 'px', scale: 1, opacity: 1, offset: .56 },
				{ translate: x + 'px ' + (y + (fountain ? distance * .65 : 0)) + 'px', scale: .25, opacity: 0 }
			];
			/** Remove only this run's decorations, even after a second activation. */
			function settled() {
				particle.remove();
				particles.delete(particle);
				if (!particles.size && bursts.get(origin) === particles) bursts.delete(origin);
			}
			particles.set(particle, animate(particle, frames, { duration, easing: motionCurve(options.easing) }, settled, origin));
		}
	}

	/** Paint a fading tint, a single pulse or a two-color transition on the card surface. */
	function highlight(element, options = {}) {
		const color = typeof options.color === 'string' && global.CSS?.supports('color', options.color)
			? options.color : 'var(--pair-motion-highlight, color-mix(in srgb, currentColor 14%, transparent))';
		/** Start pulses from the painted color so an interrupted pulse flows into its replacement. */
		function frames(final, painted) {
			const end = { backgroundColor: final };
			if (options.mode !== 'pulse' && options.mode !== 'duotone') return [{ backgroundColor: color }, end];
			const peak = boundedOption(options.peak, .35, .1, .8);
			const stops = [{ backgroundColor: painted }, { backgroundColor: color, offset: peak }];
			if (options.mode === 'duotone') {
				const accent = typeof options.accent === 'string' && global.CSS?.supports('color', options.accent)
					? options.accent : 'var(--pair-motion-accent, color-mix(in srgb, currentColor 22%, transparent))';
				stops.push({ backgroundColor: accent, offset: (1 + peak) / 2 });
			}
			return [...stops, end];
		}
		emphasize(element, 'backgroundColor', frames, boundedOption(options.duration, 480, 0, 2000), motionCurve(options.easing));
	}

	/** Reveal graphemes, words or sentences on a punctuation-aware timeline. */
	function writeText(element, options = {}) {
		writing.get(element)?.();
		const node = element?.firstChild;
		const registry = global.CSS?.highlights;
		if (node?.nodeType !== 3 || node.nextSibling || !node.length || node.length > 4096 ||
			!registry || !global.Highlight || !global.Intl?.Segmenter || !global.requestAnimationFrame ||
			!canAnimate(element) || element.contains(document.activeElement)) return;
		const duration = boundedOption(options.duration, 800, 0, 4000) * durationFactor(element);
		if (!duration) return;

		const text = node.data;
		const granularity = ['word', 'sentence'].includes(options.unit) ? options.unit : 'grapheme';
		const segmenter = new global.Intl.Segmenter(undefined, { granularity });
		const offsets = [0];
		for (const segment of segmenter.segment(text)) {
			if (segment.index && (granularity !== 'word' || segment.isWordLike)) offsets.push(segment.index);
		}
		// Weight the interval after punctuation while keeping the total duration fixed.
		const pause = boundedOption(options.pauseWeight, 0, 0, 12);
		const ticks = [0, 1];
		for (let i = 1; i < offsets.length; i++) {
			const punctuation = pause && /[.!?…,;:。！？、，；：][”’"'»)\]]*\s*$/u.test(text.slice(offsets[i - 1], offsets[i]));
			ticks.push(ticks[i] + 1 + (punctuation ? pause : 0));
		}
		const range = document.createRange();
		range.selectNodeContents(node);
		const key = 'pair-motion-pending';
		const mask = registry.get(key) ?? new global.Highlight();
		mask.add(range);
		registry.set(key, mask);
		const start = global.performance.now();
		let frame;
		let index = 0;

		/** Reveal this run's remaining text without disturbing other running paragraphs. */
		function finish() {
			global.cancelAnimationFrame(frame);
			mask.delete(range);
			if (!mask.size && registry.get(key) === mask) registry.delete(key);
			writing.delete(element);
			motion.removeEventListener?.('change', finish);
			document.removeEventListener('visibilitychange', finish);
			element.removeEventListener('focusin', finish);
		}

		/** Move only the paint boundary; the complete accessible text and line breaks stay intact. */
		function draw(now) {
			if (now - start >= duration || !element.isConnected || node.parentNode !== element || node.data !== text) {
				finish();
				return;
			}
			const tick = (now - start) / duration * ticks[ticks.length - 1];
			while (index + 1 < offsets.length && ticks[index + 1] <= tick) index++;
			if (range.startOffset !== offsets[index]) range.setStart(node, offsets[index]);
			frame = global.requestAnimationFrame(draw);
		}
		writing.set(element, finish);
		element.addEventListener('focusin', finish);
		document.addEventListener('visibilitychange', finish);
		motion.addEventListener?.('change', finish);
		frame = global.requestAnimationFrame(draw);
	}

	/** Settle a writing effect before replacing its text or removing its container. */
	function finishText(element) {
		writing.get(element)?.();
	}

	/** Remove temporary geometry and restore the body's original interaction state. */
	function stopDisclosure(state) {
		const run = state.run;
		if (!run) return;
		state.run = null;
		run.animation.cancel();
		state.body.inert = run.inert;
		state.body.classList.remove('pair-motion-clipping');
		state.root.classList.remove('pair-motion-disclosure-closing');
	}

	/** Change a native disclosure, reversing from its currently visible height. */
	function setDisclosure(root, open) {
		open = Boolean(open);
		const state = disclosures.get(root);
		if (!state) {
			root.open = open;
			return;
		}
		if ((state.run?.open ?? root.open) === open) return;

		const { body, summary } = state;
		const animated = canAnimate(body);
		const from = animated && root.open ? body.getBoundingClientRect().height : 0;
		stopDisclosure(state);
		if (!open && body.contains(document.activeElement)) summary.focus({ preventScroll: true });

		if (!animated) {
			root.open = open;
			return;
		}
		if (open) root.open = true;
		const to = open ? body.getBoundingClientRect().height : 0;
		if (Math.abs(to - from) < .5) {
			root.open = open;
			return;
		}

		const run = { open, inert: body.inert, animation: null };
		state.run = run;
		// The body must stay visible while it closes, but it no longer accepts focus.
		if (!open) body.inert = true;
		body.classList.add('pair-motion-clipping');
		root.classList.toggle('pair-motion-disclosure-closing', !open);
		/** Settle only this run, even if a newer activation has reversed it. */
		function settled() {
			if (state.run !== run) return;
			if (!open) root.open = false;
			stopDisclosure(state);
		}
		run.animation = animate(body, [{ height: from + 'px' }, { height: to + 'px' }], { duration: 180, easing, fill: 'both' }, settled);
	}

	/** Enhance the native summary activation without adding a separate keyboard handler. */
	function mountDisclosure(root) {
		if (disclosures.has(root)) return;
		const summary = root.querySelector(':scope > summary');
		const body = root.querySelector(':scope > [data-pair-motion-disclosure-body]');
		if (!summary || !body) return;

		const state = { root, summary, body, run: null };
		/** Leave interactive controls inside the summary with their own activation. */
		state.activate = event => {
			const control = event.target.closest('a, button, input, select, textarea, [contenteditable]');
			if (event.defaultPrevented || (control && summary.contains(control))) return;
			event.preventDefault();
			setDisclosure(root, !(state.run?.open ?? root.open));
		};
		/** A native exclusive details group may close this member independently. */
		state.toggled = () => {
			if (!root.open) stopDisclosure(state);
		};
		summary.addEventListener('click', state.activate);
		root.addEventListener('toggle', state.toggled);
		disclosures.set(root, state);
	}

	/** Finish any pending activation and restore native-only behavior. */
	function unmountDisclosure(root) {
		const state = disclosures.get(root);
		if (!state) return;
		const open = root.open && (state.run?.open ?? true);
		stopDisclosure(state);
		root.open = open;
		state.summary.removeEventListener('click', state.activate);
		root.removeEventListener('toggle', state.toggled);
		disclosures.delete(root);
	}

	/** Cancel only the effects owned by the current region update. */
	function stopRegion(root, run) {
		if (!run || regions.get(root) !== run) return;
		regions.delete(root);
		root.classList.remove('pair-motion-clipping');
		for (const animation of run.animations) animation.cancel();
	}

	/** Apply a synchronous render and let the incoming panel take the previous space. */
	function replaceRegion(root, apply, { direction } = {}) {
		// Plain text is a common snapshot; keep the callback form for application-owned rendering.
		if (typeof apply === 'string') {
			const content = root.querySelector(':scope > [data-pair-motion-content]');
			const text = apply;
			if (!content || content.firstElementChild || content.textContent === text) return;
			apply = () => { content.textContent = text; };
		}
		const animated = canAnimate(root);
		const from = animated ? root.getBoundingClientRect().height : 0;
		stopRegion(root, regions.get(root));
		const result = apply();
		if (!animated || !from) return result;

		const content = root.querySelector(':scope > [data-pair-motion-content]');
		const to = root.getBoundingClientRect().height;
		if (!content || !canAnimate(content) || !to) return result;
		const opacity = global.getComputedStyle(content).opacity;
		const start = { opacity: Number(opacity) * .35 };
		const end = { opacity };
		// Use a short logical inline displacement, while leaving the container in place.
		if ((direction === 'forward' || direction === 'backward') && global.CSS?.supports('translate', '0px')) {
			const viewDirection = global.getComputedStyle(root).direction === 'rtl' ? -1 : 1;
			const stepDirection = direction === 'forward' ? 1 : -1;
			start.translate = (12 * viewDirection * stepDirection) + 'px';
			end.translate = '0px';
		}

		const run = { animations: [] };
		const resize = Math.abs(to - from) >= .5;
		let pending = resize ? 2 : 1;
		/** Restore the natural size after all effects belonging to this update settle. */
		function settled() {
			pending -= 1;
			if (pending === 0) stopRegion(root, run);
		}
		regions.set(root, run);
		root.classList.add('pair-motion-clipping');
		if (resize) {
			run.animations.push(animate(root, [{ height: from + 'px' }, { height: to + 'px' }], { duration: 180, easing, fill: 'both' }, settled));
		}
		run.animations.push(animate(content, [start, end], { duration: 180, easing }, settled));
		return result;
	}

	/** Keep numeric options within the range of a short page entrance. */
	function boundedOption(value, fallback, min, max) {
		const number = typeof value === 'string' && value.trim() ? Number(value) : value;
		return Number.isFinite(number) ? Math.min(max, Math.max(min, number)) : fallback;
	}

	/** Settle a reveal signal and discard its timer. */
	function finishReveal(cue, completed) {
		if (!cue) return;
		if (cue.timer !== undefined) global.clearTimeout(cue.timer);
		cue.resolve?.(completed);
		cue.resolve = null;
	}

	/** Schedule the reveal only when a consumer is waiting and the card has been admitted. */
	function scheduleReveal(cue) {
		if (!cue.resolve || cue.at === undefined) return;
		const delay = cue.at - (global.performance?.now() ?? Date.now());
		if (delay <= 0) finishReveal(cue, true);
		else cue.timer = global.setTimeout(() => finishReveal(cue, true), delay);
	}

	/** Release observation and settle the completion signal. */
	function releasePage(root, run, completed) {
		run.observer?.disconnect();
		motion.removeEventListener?.('change', run.reduce);
		pages.delete(root);
		run.resolve(completed);
		for (const { resolve } of run.waiters.values()) resolve(completed);
		run.waiters.clear();
		for (const cue of run.reveals.values()) finishReveal(cue, completed);
		run.reveals.clear();
	}

	/** End the owned entrance and drop its remaining effects. */
	function endPage(root, completed) {
		const run = pages.get(root);
		if (!run) return;
		releasePage(root, run, completed);
		for (const cancel of run.animations.values()) cancel();
		for (const layer of run.contents.values()) layer.cancel();
		run.contents.clear();
	}

	/** Cancel an entrance before replacing its content or replaying it. */
	function cancelPage(root) {
		endPage(root, false);
	}

	/** Wait for either the card reveal or the complete entrance around an element. */
	function readyPage(root, element, { phase } = {}) {
		root = elementFor(root);
		element = elementFor(element);
		const run = pages.get(root);
		if (!run) return Promise.resolve(!skippedEntrances.has(root));
		let item = element?.closest('[data-pair-motion-enter]');
		while (item && !run.items.has(item)) item = item.parentElement?.closest('[data-pair-motion-enter]');
		if (!item) return Promise.resolve(true);
		if (phase === 'reveal') {
			const cue = run.reveals.get(item) ?? {};
			if (!cue.finished) {
				if (!run.pending.has(item) && cue.at === undefined) return Promise.resolve(true);
				cue.finished = new Promise(resolve => { cue.resolve = resolve; });
				run.reveals.set(item, cue);
				scheduleReveal(cue);
			}
			return cue.finished;
		}
		if (!run.pending.has(item) && !run.animations.size && !run.contents.size) return Promise.resolve(true);
		if (!run.waiters.has(item)) {
			const waiter = {};
			waiter.finished = new Promise(resolve => { waiter.resolve = resolve; });
			run.waiters.set(item, waiter);
		}
		return run.waiters.get(item).finished;
	}

	/** Reveal card contents on the same timeline as their shell without changing layout. */
	function animatePageContents(card, start) {
		const selector = '[data-pair-motion-content-enter]';
		/** A marked ancestor owns its subtree inside this card. */
		function isTarget(element) {
			const ancestor = element.parentElement?.closest(selector);
			return element.closest('[data-pair-motion-enter]') === card &&
				(!ancestor || !card.contains(ancestor)) && canAnimate(element) && element.getClientRects().length;
		}
		const targets = [...card.querySelectorAll(selector)].filter(isTarget);
		if (!targets.length) return null;
		const translate = global.CSS?.supports('translate', '0px');
		const effects = [];

		/** Restore the card contents immediately on focus or cancellation. */
		function cancel() {
			for (const effect of effects) effect.cancel();
		}

		for (const [index, element] of targets.entries()) {
			const style = global.getComputedStyle(element);
			const from = { opacity: 0 };
			const to = { opacity: Number(style.opacity) };
			if (translate && style.translate === 'none') {
				from.translate = '0 6px';
				to.translate = 'none';
			}
			// Use the card's tempo for both phases so the delayed reveal stays in sync.
			const delay = start + Math.min(index * 38, 114);
			effects.push(animate(element, [from, to], { duration: 220, delay, easing: compositionEasing, fill: 'backwards' }, undefined, card));
		}

		card.addEventListener('focusin', cancel, { once: true });
		/** Drop the focus listener after the contents finish or are cancelled. */
		function release() { card.removeEventListener('focusin', cancel); }
		const finished = Promise.allSettled(effects.map(effect => effect.finished)).then(release);
		return { cancel, finished };
	}

	/** Build a temporary reverse face for a card on its own transform layer. */
	function prepareCardFlip(item, style, direction) {
		if (item.getAttribute('data-pair-motion-flip') === null || style.transform !== 'none' || style.display !== 'grid') return null;
		const front = item.querySelector(':scope > [data-pair-motion-flip-front]');
		if (!front) return null;
		const frontOpacity = Number(global.getComputedStyle(front).opacity);
		const back = document.createElement('span');
		back.className = 'pair-motion-flip-back';
		back.setAttribute('aria-hidden', 'true');
		item.append(back);
		const perspective = 'perspective(' + Math.max(1000, item.offsetWidth * 2) + 'px) ';
		return {
			front, frontOpacity, back,
			frames: [
				{ transform: perspective + 'rotateY(' + 180 * direction + 'deg)', transformOrigin: 'center' },
				{ transform: perspective + 'rotateY(0deg)', transformOrigin: 'center' },
			],
		};
	}

	/** Switch faces at the edge of the turn, where the projected card has no width. */
	function flipFace(from, to) {
		return [{ opacity: from }, { opacity: from, offset: .5 }, { opacity: to, offset: .5 }, { opacity: to }];
	}

	/** Reveal marked blocks and resolve once the requested entrance has settled. */
	function enterPage(root, options = {}) {
		root = elementFor(root);
		cancelPage(root);
		if (!root?.matches('[data-pair-motion-page]')) return Promise.resolve(true);
		skippedEntrances.delete(root);
		const prepaint = root.getAttribute('data-pair-motion-prepaint') !== null;
		if (prepaint) {
			const guard = global.getComputedStyle(root).getPropertyValue('--pair-motion-prepaint').trim();
			root.removeAttribute('data-pair-motion-prepaint');
			// Once static content has painted, a late entrance would rewind it visibly.
			if (guard !== 'active') {
				skippedEntrances.add(root);
				return Promise.resolve(false);
			}
		}
		if (!canAnimate(root)) return Promise.resolve(true);
		const flip = options.effect === 'flip' && global.CSS?.supports('transform', 'perspective(1000px) rotateY(0deg)');
		const lift = options.effect === 'lift';
		const baseDuration = lift ? 310 : 220;
		const duration = boundedOption(options.duration, flip ? 360 : baseDuration, 0, 800);
		const inViewport = options.trigger === 'viewport';
		if (!duration || (inViewport && typeof global.IntersectionObserver !== 'function')) return Promise.resolve(true);

		const stagger = boundedOption(options.stagger, 40, 0, 200);
		const maxDelay = boundedOption(options.maxDelay, 160, 0, 400);
		const contentsOverlap = boundedOption(options.contentsOverlap, 1, 0, 1);
		const distance = boundedOption(options.distance, lift ? 14 : 8, 0, 32);
		const opacity = boundedOption(options.opacity, lift ? .52 : .7, 0, 1);
		const scale = lift && global.CSS?.supports('scale', '1');
		// Keep the movement visible close to each handoff in a staged entrance.
		const curve = options.contents && options.easing === undefined ? compositionEasing : motionCurve(options.easing);
		const direction = global.getComputedStyle(root).direction === 'rtl' ? -1 : 1;
		const offsets = {
			bottom: '0 ' + distance + 'px', top: '0 ' + -distance + 'px',
			start: -direction * distance + 'px 0', end: direction * distance + 'px 0',
		};
		const origin = options.origin ?? 'bottom';
		const offset = distance && Object.hasOwn(offsets, origin) && global.CSS?.supports('translate', '0px') ? offsets[origin] : null;
		const items = [...root.querySelectorAll('[data-pair-motion-enter]')].filter(item => item.closest('[data-pair-motion-page]') === root);
		const pending = new Map();
		for (const [index, item] of items.entries()) {
			const step = item.getAttribute('data-pair-motion-enter');
			const order = /^\d+$/.test(step) ? Number(step) : index;
			pending.set(item, Number.isSafeInteger(order) ? order : index);
		}
		if (!pending.size) return Promise.resolve(true);

		const waitFor = inViewport && pending.has(options.waitFor) ? options.waitFor : null;
		const run = {
			items: new Set(pending.keys()), pending, waiters: new Map(), reveals: new Map(), visible: new Set(),
			animations: new Map(), contents: new Map(), observer: null, reduce: skipForReducedMotion,
		};
		const finished = new Promise(resolve => { run.resolve = resolve; });
		pages.set(root, run);
		motion.addEventListener?.('change', skipForReducedMotion);

		/** Show the resting state, including offscreen blocks, when motion is reduced. */
		function skipForReducedMotion() {
			if (motion.matches && pages.get(root) === run) endPage(root, true);
		}

		/** Resolve after the requested group settles and retain any remaining scroll entrances. */
		function releaseWhenDone() {
			if (run.animations.size || run.contents.size || pages.get(root) !== run) return;
			if (!pending.size) {
				releasePage(root, run, true);
				return;
			}
			if (waitFor && !pending.has(waitFor)) run.resolve(true);
			for (const [item, waiter] of run.waiters) {
				if (pending.has(item)) continue;
				run.waiters.delete(item);
				waiter.resolve(true);
			}
			playVisible();
		}

		/** Play a block relative to the first step of its current batch. */
		function play(item, order) {
			pending.delete(item);
			run.observer?.unobserve(item);
			if (!canAnimate(item) || !item.getClientRects().length || item.contains(document.activeElement)) {
				finishReveal(run.reveals.get(item), false);
				return;
			}
			const style = global.getComputedStyle(item);
			const card = flip ? prepareCardFlip(item, style, direction) : null;
			const from = { opacity: Number(style.opacity) * opacity };
			const to = { opacity: Number(style.opacity) };
			// Leave an existing individual translation under the control of the page's styles.
			if (offset && style.translate === 'none') {
				from.translate = offset;
				to.translate = 'none';
			}
			if (scale && (style.scale === 'none' || style.scale === '1')) {
				from.scale = '.985';
				to.scale = '1';
			}
			const delay = Math.min(maxDelay, order * stagger);
			const faces = [];

			/** Restore the actual card and remove this run's decorative face. */
			function clearFaces() {
				for (const face of faces.splice(0)) face.cancel();
				card?.back.remove();
			}
			/** Show focused content in its resting position immediately. */
			function showFocused() {
				finishReveal(run.reveals.get(item), false);
				clearFaces();
				animation.cancel();
			}
			/** Remove only the visuals and bookkeeping owned by this run. */
			function settled() {
				clearFaces();
				item.removeEventListener('focusin', showFocused);
				run.animations.delete(item);
				releaseWhenDone();
			}
			const frames = card?.frames ?? [from, to];
			const easing = card && !options.contents && options.easing === undefined ? 'ease-in-out' : curve;
			const timing = { duration, delay, easing, fill: 'backwards' };
			const animation = animate(item, frames, timing, settled);
			if (card) {
				// Paint both faces on one plane to keep content from appearing mirrored.
				const faceTiming = { ...timing, fill: 'both' };
				faces.push(
					animate(card.front, flipFace(0, card.frontOpacity), faceTiming, undefined, item),
					animate(card.back, flipFace(1, 0), faceTiming, undefined, item),
				);
			}
			run.animations.set(item, showFocused);
			item.addEventListener('focusin', showFocused, { once: true });

			const contentsStart = delay + duration * (1 - contentsOverlap);
			const layer = options.contents && animatePageContents(item, contentsStart);
			const cue = run.reveals.get(item) ?? {};
			// Give the staggered content time to become visible and keep reels on the front of a flip card.
			const revealAt = Math.max(layer ? contentsStart + 130 : delay + duration * .4, card ? delay + duration * .55 : 0);
			cue.at = (global.performance?.now() ?? Date.now()) + revealAt * durationFactor(item);
			run.reveals.set(item, cue);
			scheduleReveal(cue);

			if (layer) {
				run.contents.set(item, layer);

				/** Release the waiters once the shells and contents have settled. */
				function contentsReady() {
					run.contents.delete(item);
					releaseWhenDone();
				}
				layer.finished.then(contentsReady);
			}
		}

		const sweep = options.sequence === 'clockwise' || options.sequence === 'counterclockwise';
		const spatial = sweep || ['center', 'edges', 'diagonal'].includes(options.sequence);
		/** Measure once per visible batch and order cards by wavefront, preserving the DOM. */
		function playSpatial(items) {
			const centers = new Map();
			let left = Infinity, right = -Infinity, top = Infinity, bottom = -Infinity;
			for (const item of items) {
				const rect = item.getBoundingClientRect();
				if (!rect.width || !rect.height) continue;
				left = Math.min(left, rect.left);
				right = Math.max(right, rect.left + rect.width);
				top = Math.min(top, rect.top);
				bottom = Math.max(bottom, rect.top + rect.height);
				centers.set(item, [rect.left + rect.width / 2, rect.top + rect.height / 2]);
			}
			const distances = new Map();
			const width = right - left, height = bottom - top;
			const focusX = left + width * boundedOption(options.focalX, .5, 0, 1);
			const focusY = top + height * boundedOption(options.focalY, .5, 0, 1);
			for (const [item, [x, y]] of centers) {
				const inline = direction < 0 ? right - x : x - left;
				let rank = Math.hypot(x - focusX, y - focusY);
				if (sweep) {
					// Start at twelve o'clock. Cards on the same ray share a beat.
					const sign = options.sequence === 'clockwise' ? 1 : -1;
					const angle = Math.atan2(sign * (x - focusX), focusY - y);
					rank = rank === 0 ? -1 : (Math.round(angle * 1800 / Math.PI) + 3600) % 3600;
				} else if (options.sequence === 'diagonal') {
					rank = (inline / width + (y - top) / height) * 1000;
				}
				distances.set(item, Math.round(rank));
			}
			const rings = [...new Set(distances.values())].sort((a, b) => a - b);
			if (options.sequence === 'edges') rings.reverse();
			const order = new Map(rings.map((distance, index) => [distance, index]));
			for (const item of items) play(item, order.get(distances.get(item)) ?? 0);
		}

		if (!inViewport) {
			if (spatial) playSpatial(items);
			else for (const [item, order] of pending) play(item, order);
			releaseWhenDone();
			return finished;
		}

		/** Admit a viewport batch unless only the current batch's contents are still moving. */
		function playVisible() {
			if (!run.visible.size || (run.contents.size && !run.animations.size)) return;
			const visible = [...run.visible];
			run.visible.clear();
			if (spatial) playSpatial(visible);
			else {
				const first = visible.reduce((order, item) => Math.min(order, pending.get(item)), Infinity);
				for (const item of visible) play(item, pending.get(item) - first);
			}
			releaseWhenDone();
		}

		/** Reveal each block once when it first intersects the chosen viewport. */
		function intersect(entries) {
			if (pages.get(root) !== run) return;
			for (const { target, isIntersecting } of entries) {
				if (!pending.has(target)) continue;
				if (isIntersecting) run.visible.add(target);
				else run.visible.delete(target);
			}
			playVisible();
		}
		run.observer = new global.IntersectionObserver(intersect, { root: options.viewport ?? null });
		if (prepaint) {
			// Arm the first visible batch in the same frame that drops the CSS guard.
			const bounds = options.viewport?.getBoundingClientRect() ??
				{ top: 0, left: 0, right: global.innerWidth, bottom: global.innerHeight };
			for (const item of pending.keys()) {
				const rect = item.getBoundingClientRect();
				if (rect.bottom > bounds.top && rect.top < bounds.bottom &&
					rect.right > bounds.left && rect.left < bounds.right) run.visible.add(item);
			}
			playVisible();
		}
		for (const item of pending.keys()) run.observer.observe(item);
		return finished;
	}

	/** Trace a solid SVG stroke in either direction, restoring its authored style on settlement. */
	function drawPath(path, options = {}) {
		strokes.get(path)?.cancel();
		const duration = boundedOption(options.duration, 600, 0, 4000);
		if (!duration || !path || typeof path.getTotalLength !== 'function' || !canAnimate(path)) return null;
		let length;
		try {
			// SVG scales dashes to an explicit pathLength when one is present.
			length = path.hasAttribute('pathLength') ? path.pathLength.baseVal.value : path.getTotalLength();
		} catch {
			return null; // A detached or unrendered geometry can lack measurable dimensions.
		}
		if (!Number.isFinite(length) || length <= 0) return null;
		const dash = length + ' ' + length;
		const start = options.direction === 'reverse' ? -length : length;
		const fraction = boundedOption(options.fraction, 1, 0, 1);
		if (!fraction) return null;
		const frames = [
			{ strokeDasharray: dash, strokeDashoffset: String(start) },
			{ strokeDasharray: dash, strokeDashoffset: String(start * (1 - fraction)) }
		];
		/** A previous run may settle after a replay has started. */
		function settle() {
			if (strokes.get(path) === animation) strokes.delete(path);
		}
		const animation = animate(path, frames, {
			duration, delay: boundedOption(options.delay, 0, 0, 2000), easing: motionCurve(options.easing), fill: 'backwards'
		}, settle);
		strokes.set(path, animation);
		if (options.after != null) {
			animation.pause();
			animation.currentTime = 0;
			Promise.resolve(options.after).then(ready => {
				if (strokes.get(path) !== animation || animation.playState === 'idle') return;
				if (ready === false || !canAnimate(path) || path.isConnected === false) animation.cancel();
				else animation.play();
			}, () => animation.cancel());
		}
		return animation;
	}

	/** Move a dedicated SVG group along a path in the same user coordinate system. */
	function trackPath(marker, path, fraction, options = {}) {
		path = elementFor(path);
		if (!marker || !Number.isFinite(fraction) || typeof path?.getPointAtLength !== 'function') return;
		const target = Math.max(0, Math.min(1, fraction));
		const previous = markers.get(marker);
		const samePath = previous?.path === path;
		const duration = boundedOption(options.duration, 460, 0, 2400);
		if (samePath && previous.animation && previous.target === target && previous.duration === duration && canAnimate(marker)) return;
		const progress = previous?.animation?.effect.getComputedTiming().progress ?? 1;
		const start = samePath ? previous.start + (previous.target - previous.start) * progress : target;
		let end;
		const frames = [];
		try {
			const length = path.getTotalLength();
			if (!Number.isFinite(length) || length <= 0) return;
			end = path.getPointAtLength(length * target);
			if (start !== target && duration && canAnimate(marker)) {
				// Bound the geometry reads per update, sampling only the segment being travelled.
				const steps = Math.max(2, Math.min(64, Math.ceil(length * Math.abs(target - start) / 5)));
				for (let i = 0; i <= steps; i++) {
					const point = path.getPointAtLength(length * (start + (target - start) * i / steps));
					frames.push({ transform: 'translate(' + point.x + 'px, ' + point.y + 'px)' });
				}
			}
		} catch {
			return; // Detached SVG geometry can be unavailable.
		}
		previous?.animation?.cancel();
		marker.setAttribute('transform', 'translate(' + end.x + ' ' + end.y + ')');
		const state = { path, start, target, duration, animation: null };
		markers.set(marker, state);
		if (frames.length) {
			state.animation = animate(marker, frames, { duration, easing: motionCurve(options.easing) }, () => {
				state.animation = null;
			});
		}
	}

	/** Resolve a shared motion curve without passing untrusted CSS to the animation engine. */
	function motionCurve(curve) {
		const curves = { 'ease-out': easing, 'ease-in-out': 'ease-in-out', linear: 'linear' };
		return Object.hasOwn(curves, curve) ? curves[curve] : easing;
	}

	/** Capture a visible element's geometry to match its counterpart after rendering. */
	function captureElement(element) {
		if (!element || !canAnimate(element)) return null;
		const { left, top, width, height } = element.getBoundingClientRect();
		return width && height ? { left, top, width, height } : null;
	}

	/** Let an element arrive from the former position of the same content. */
	function enterElement(element, from, options = {}) {
		if (!element) return;
		sharedElements.get(element)?.cancel();
		if (!from || !canAnimate(element) || element.contains(document.activeElement)) return;
		const to = captureElement(element);
		if (!to) return;
		const duration = boundedOption(options.duration, 200, 0, 800);
		if (!duration) return;
		const distance = boundedOption(options.distance, 96, 0, 320);
		const x = from.left - to.left;
		const y = from.top - to.top;
		const factor = Math.min(1, distance / (Math.hypot(x, y) || 1));
		const style = global.getComputedStyle(element);
		const initial = { opacity: Number(style.opacity) * .55 };
		const final = { opacity: Number(style.opacity) };
		if (factor && style.translate === 'none' && global.CSS?.supports('translate', '0px')) {
			initial.translate = x * factor + 'px ' + y * factor + 'px';
			final.translate = 'none';
		}
		/** Settle immediately if the moving element receives keyboard focus. */
		function focus() { animation.cancel(); }
		/** Release the animation and listener when the destination settles. */
		function settled() {
			element.removeEventListener('focusin', focus);
			if (sharedElements.get(element) === animation) sharedElements.delete(element);
		}
		const animation = animate(element, [initial, final], { duration, easing: motionCurve(options.easing) }, settled);
		sharedElements.set(element, animation);
		element.addEventListener('focusin', focus, { once: true });
	}

	/** Restore the idle visual and clear the timer of the current confirmation. */
	function clearConfirmation(root) {
		const state = confirmations.get(root);
		if (!state) return;
		confirmations.delete(root);
		global.clearTimeout(state.timer);
		state.animation?.cancel();
		state.idle.hidden = false;
		state.confirmed.hidden = true;
	}

	/** Confirm a completed action while its native control remains usable. */
	function confirmEffect(root, options = {}) {
		const status = elementFor(options.status);
		if (status && typeof options.message === 'string') status.textContent = options.message;
		if (!root) return;
		clearConfirmation(root);
		const idle = root.querySelector('[data-pair-motion-idle]');
		const confirmed = root.querySelector('[data-pair-motion-confirmed]');
		if (!idle || !confirmed) return;
		const duration = boundedOption(options.duration, 180, 0, 800);
		const hold = boundedOption(options.hold, 950, 0, 4000);
		const distance = boundedOption(options.distance, 4, 0, 12);
		idle.hidden = true;
		confirmed.hidden = false;
		const state = { idle, confirmed };
		if (duration && canAnimate(confirmed)) {
			state.animation = animate(confirmed, [{ opacity: .25, transform: 'translateY(' + distance + 'px) scale(.8)' }, { opacity: 1, transform: 'none' }], {
				duration, easing: motionCurve(options.easing)
			});
		}
		/** Return to the idle icon without altering the confirmation text. */
		function reset() { clearConfirmation(root); }
		state.timer = global.setTimeout(reset, (state.animation ? duration * durationFactor(confirmed) : 0) + hold);
		confirmations.set(root, state);
	}

	/** Reveal Chart.js datasets with an edge wipe, an expanding iris or a diagonal curtain. */
	function revealChart({ duration = 400, origin = 'start', focalX = .5, focalY = .5, easing = 'ease-out', after } = {}) {
		const length = boundedOption(duration, 400, 0, 1000);
		if (!length || motion.matches || document.hidden || typeof global.requestAnimationFrame !== 'function') return null;

		const horizontal = origin !== 'top' && origin !== 'bottom';
		let fromEnd = origin === 'bottom';
		let progress = 1;
		let frame;
		let clipped = false;
		let disposed = false;
		let preference;

		/** Stop listening once the chart has left the waiting state. */
		function detachPreference() {
			if (!preference) return;
			motion.removeEventListener?.('change', preference);
			preference = undefined;
		}

		/** Restore the canvas before axes overlays or tooltips are drawn. */
		function restore({ ctx }) {
			if (!clipped) return;
			ctx.restore();
			clipped = false;
		}

		return {
			id: 'pair-motion-reveal',
			/** Begin the reveal after the chart has been attached to the canvas. */
			afterInit(chart) {
				if (motion.matches || document.hidden) return;
				if (horizontal) {
					const rtl = global.getComputedStyle(chart.canvas).direction === 'rtl';
					fromEnd = (origin === 'end') !== rtl;
				}
				let start;
				const time = length * durationFactor(chart.canvas);
				progress = 0;
				/** Redraw from the real coordinates until the clipping window is fully open. */
				function draw(now) {
					start ??= now;
					const elapsed = Math.min(1, (now - start) / time);
					if (motion.matches || document.hidden) progress = 1;
					else if (easing === 'linear') progress = elapsed;
					else if (easing === 'ease-in-out') progress = elapsed * elapsed * (3 - 2 * elapsed);
					else progress = 1 - (1 - elapsed) ** 3;
					chart.draw();
					frame = progress < 1 ? global.requestAnimationFrame(draw) : undefined;
				}
				/** Start the reveal when its prerequisite settles or show the final plot when skipped. */
				function begin(completed) {
					if (disposed || progress === 1) return;
					detachPreference();
					if (completed === false || motion.matches || document.hidden) {
						progress = 1;
						chart.draw();
						return;
					}
					frame = global.requestAnimationFrame(draw);
				}

				if (after == null) {
					begin();
					return;
				}

				/** Reveal the final dataset immediately if the motion preference changes while waiting. */
				preference = () => { if (motion.matches) begin(false); };
				motion.addEventListener?.('change', preference);
				/** A rejected prerequisite must still leave the data visible. */
				Promise.resolve(after).then(begin, () => begin(false));
			},
			/** Clip only dataset drawing, preserving the chart geometry and values. */
			beforeDatasetsDraw({ ctx, chartArea }) {
				if (progress === 1 || !chartArea) return;
				const { left, top, right, bottom, width, height } = chartArea;
				const visibleWidth = horizontal ? width * progress : width;
				const visibleHeight = horizontal ? height : height * progress;
				ctx.save();
				ctx.beginPath();
				if (origin === 'iris' || origin === 'diagonal') {
					// Confine the shaped mask to the plot even after it extends past the far corner.
					ctx.rect(left, top, width, height);
					ctx.clip();
					ctx.beginPath();
					if (origin === 'iris') {
						const x = width * boundedOption(focalX, .5, 0, 1);
						const y = height * boundedOption(focalY, .5, 0, 1);
						const radius = Math.hypot(Math.max(x, width - x), Math.max(y, height - y));
						ctx.arc(left + x, top + y, radius * progress, 0, Math.PI * 2);
					} else {
						const x = fromEnd ? right : left;
						ctx.moveTo(x, top);
						ctx.lineTo(x + (fromEnd ? -1 : 1) * 2 * width * progress, top);
						ctx.lineTo(x, top + 2 * height * progress);
						ctx.closePath();
					}
				} else {
					let x = horizontal && fromEnd ? right - visibleWidth : left;
					if (origin === 'center') x = left + (width - visibleWidth) / 2;
					ctx.rect(x, !horizontal && fromEnd ? bottom - visibleHeight : top, visibleWidth, visibleHeight);
				}
				ctx.clip();
				clipped = true;
			},
			afterDatasetsDraw: restore,
			afterDraw: restore,
			/** Release any pending redraw before Chart.js removes the canvas context. */
			beforeDestroy(chart) {
				disposed = true;
				detachPreference();
				if (frame !== undefined) global.cancelAnimationFrame(frame);
				restore(chart);
			},
		};
	}

	/** Capture dataset coordinates as currently painted, including interrupted updates. */
	function captureChart(chart) {
		if (!chart?.canvas || !canAnimate(chart.canvas) || !chart.width || !chart.height) return null;
		const bitmap = document.createElement('canvas');
		bitmap.width = chart.canvas.width;
		bitmap.height = chart.canvas.height;
		const context = bitmap.getContext('2d');
		context?.drawImage(chart.canvas, 0, 0);

		const scale = chart.scales.y;
		const labels = chart.data.labels ?? [];
		const series = new Map();
		for (const [index, dataset] of chart.data.datasets.entries()) {
			const key = dataset.pairMotionKey ?? dataset.label;
			if (!key || series.has(key)) {
				series.set(key, null);
				continue;
			}
			const points = chart.getDatasetMeta(index).data;
			if (scale?.type === 'linear' && chart.isDatasetVisible?.(index) !== false && points.length === labels.length) {
				series.set(key, points.map(point => point.skip ? NaN : scale.getValueForPixel(point.y)));
			}
		}
		return {
			bitmap: context ? bitmap : null, series, labels: [...labels],
			min: scale?.min, max: scale?.max, reverse: !!scale?.options?.reverse,
			xType: chart.scales.x?.type, xReverse: !!chart.scales.x?.options?.reverse
		};
	}

	/** Configure one replacement chart to morph compatible data or blend the old plot out. */
	function transitionChart(config, previous, options = {}) {
		if (!previous || motion.matches || document.hidden) return config;
		const duration = boundedOption(options.duration, 250, 0, 800);
		const fadeDuration = boundedOption(options.fadeDuration, 180, 0, 800);
		const labels = config.data?.labels ?? [];
		const datasets = config.data?.datasets ?? [];
		const axesMatch = options.morph !== false && config.type === 'line' && labels.length > 0 &&
			labels.length === previous.labels.length && labels.every((label, index) => label === previous.labels[index]);
		const keys = datasets.map(dataset => dataset.pairMotionKey ?? dataset.label);
		const before = keys.map(key => previous.series.get(key));
		const compatible = axesMatch && keys.length > 0 && keys.length === previous.series.size && new Set(keys).size === keys.length &&
			before.every(points => points?.every(Number.isFinite)) &&
			datasets.every(dataset => !dataset.hidden && dataset.animation !== false && Array.isArray(dataset.data) &&
				dataset.data.length === labels.length && dataset.data.every(Number.isFinite));
		const curves = { 'ease-out': 'easeOutCubic', 'ease-in-out': 'easeInOutCubic', linear: 'linear' };
		const curve = Object.hasOwn(curves, options.easing) ? curves[options.easing] : curves['ease-out'];
		let first = true;
		let fade = [];
		let overlay;
		let preference;
		let factor = 1;

		/** Require the real resolved scale to match before interpreting old point positions. */
		function sameScale(chart) {
			const y = chart.scales.y;
			const x = chart.scales.x;
			return compatible && y?.type === 'linear' && y.min === previous.min && y.max === previous.max &&
				!!y.options?.reverse === previous.reverse && x?.type === previous.xType && !!x?.options?.reverse === previous.xReverse;
		}

		/** Drop the source image immediately when the chart is superseded. */
		function removeOverlay() {
			overlay?.remove();
			overlay = null;
		}

		const plugin = {
			id: 'pair-motion-transition',
			/** Resolve the chart tempo once before Chart.js evaluates individual points. */
			beforeUpdate(chart) { factor = durationFactor(chart.canvas); },
			/** Crossfade when coordinates are not comparable and settle active morphs on preference changes. */
			afterUpdate(chart) {
				if (!first) return;
				first = false;
				if (duration && sameScale(chart)) {
					// Chart.js resets new controllers before its first draw. Paint the captured frame
					// immediately so a second refresh can also sample this new chart before the first tick.
					for (const [index, points] of before.entries()) {
						for (const [point, element] of chart.getDatasetMeta(index).data.entries()) {
							element.y = chart.scales.y.getPixelForValue(points[point]);
						}
					}
					/** Set the actual point positions immediately when reduced motion is enabled. */
					preference = () => {
						if (!motion.matches) return;
						chart.stop();
						chart.update('none');
					};
					motion.addEventListener?.('change', preference);
				} else if (fadeDuration && previous.bitmap && chart.canvas.parentElement && canAnimate(chart.canvas)) {
					overlay = previous.bitmap;
					overlay.className = 'pair-motion-chart-previous';
					overlay.setAttribute('aria-hidden', 'true');
					chart.canvas.parentElement.append(overlay);
					fade = [
						animate(chart.canvas, [{ opacity: .25 }, { opacity: 1 }], { duration: fadeDuration, easing: motionCurve(options.easing) }),
						animate(overlay, [{ opacity: 1 }, { opacity: 0 }], { duration: fadeDuration, easing: motionCurve(options.easing) }, removeOverlay)
					];
				}
			},
			/** Remove the old chart image and callback before Chart.js releases its canvas. */
			beforeDestroy() {
				for (const animation of fade) animation.cancel();
				removeOverlay();
				if (preference) motion.removeEventListener?.('change', preference);
			}
		};

		const chartOptions = { ...config.options };
		if (compatible && duration) {
			chartOptions.animation = { duration: 0, easing: curve };
			chartOptions.animations = {
				colors: false, numbers: false,
				y: {
					type: 'number', easing: curve,
					/** Animate only the first real update and only on a compatible scale. */
					duration(context) { return first && context.mode !== 'reset' && sameScale(context.chart) ? duration * factor : 0; },
					/** Use the visually sampled coordinates without changing parsed data or tooltips. */
					from(context) { return context.chart.scales.y.getPixelForValue(before[context.datasetIndex]?.[context.dataIndex]); },
				}
			};
		}
		return { ...config, options: chartOptions, plugins: [...(config.plugins ?? []), plugin] };
	}

	/** Follow a named route with a dedicated marker, in the SVG's own coordinate system. */
	function setRoute(svg, fraction, options) {
		const line = svg?.querySelector('[data-pair-motion-line]');
		const marker = svg?.querySelector('[data-pair-motion-marker]');
		if (line && marker) trackPath(marker, line, fraction, options);
	}

	/** Reorder the original keyed rows only when the snapshot lists every row exactly once. */
	function orderLayout(root, keys, options) {
		if (!root || !Array.isArray(keys) || keys.length !== root.children.length) return;
		const items = keyed(root);
		const rows = keys.map(key => items.get(String(key)));
		if (rows.some(row => !row) || new Set(rows).size !== rows.length) return;
		if (rows.every((row, i) => row === root.children[i])) return;
		const focus = root.ownerDocument.activeElement;
		updateLayout(root, () => {
			rows.forEach((row, i) => {
				const before = root.children[i];
				if (before === row) return;
				if (root.moveBefore && root.isConnected) root.moveBefore(row, before);
				else root.insertBefore(row, before);
			});
			if (focus && root.contains(focus) && root.ownerDocument.activeElement !== focus) focus.focus({ preventScroll: true });
		}, options);
	}

	/** Animate moving the same nodes between containers, including their displaced neighbours. */
	function moveLayout(items, apply, options) {
		const nodes = typeof items === 'string' ? document.querySelectorAll(items) : items;
		const positions = Array.from(nodes, item => [item, captureElement(item)]);
		const result = apply();
		for (const [item, from] of positions) {
			const to = from && captureElement(item);
			if (to && (Math.abs(to.left - from.left) > 1 || Math.abs(to.top - from.top) > 1)) enterElement(item, from, options);
		}
		return result;
	}

	/** Track a primary drag on a dedicated handle and release capture before notifying the caller. */
	function pullGesture(handle, { axis = 'y', start, move, end }) {
		const coord = axis === 'x' ? 'clientX' : 'clientY';
		let pointer = null;
		let origin = 0;
		const listeners = new AbortController();
		const options = { signal: listeners.signal };

		/** Drop capture without committing a synthetic endpoint. */
		function cancel() {
			const previous = pointer;
			pointer = null;
			if (previous !== null && handle.hasPointerCapture(previous)) handle.releasePointerCapture(previous);
		}
		handle.addEventListener('pointerdown', event => {
			if (pointer !== null || event.button !== 0 || !event.isPrimary || start?.(event) === false) return;
			pointer = event.pointerId;
			origin = event[coord];
			handle.setPointerCapture(pointer);
		}, options);
		handle.addEventListener('pointermove', event => {
			if (pointer === event.pointerId) move?.(event[coord] - origin);
		}, options);
		/** Settle once on release, cancellation or loss of pointer capture. */
		function finish(event) {
			if (pointer !== event.pointerId) return;
			cancel();
			end?.(event[coord] - origin, event.type !== 'pointerup');
		}
		for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) handle.addEventListener(type, finish, options);
		return { cancel, destroy() { cancel(); listeners.abort(); } };
	}

	const grips = new WeakMap();

	/** Add drag dismissal to a native bottom sheet, preserving the dialog's own close lifecycle. */
	function mountGrip(handle) {
		const sheet = handle.closest('dialog[data-pair-motion-dialog="sheet"]');
		if (!sheet || grips.has(handle)) return;
		let height;
		function reset() {
			sheet.removeAttribute('data-pair-motion-dragging');
			sheet.style.removeProperty('--pair-motion-sheet-offset');
		}
		const drag = pullGesture(handle, {
			start(event) {
				if (!sheet.open || event.target.closest('button, a, input, select, textarea')) return false;
				height = sheet.getBoundingClientRect().height;
				sheet.setAttribute('data-pair-motion-dragging', '');
			},
			move(delta) { sheet.style.setProperty('--pair-motion-sheet-offset', Math.max(0, Math.min(height, delta)) + 'px'); },
			end(delta, cancelled) {
				if (!cancelled && delta >= Math.min(80, height * .35) && sheet.open) sheet.close();
				reset();
			}
		});
		function closed() { drag.cancel(); reset(); }
		sheet.addEventListener('close', closed);
		grips.set(handle, () => { drag.destroy(); reset(); sheet.removeEventListener('close', closed); });
	}

	const triggers = 'button[data-pair-motion-toggle], button[data-pair-motion-press]';
	const bindings = new WeakMap();

	/** Resolve a single accessible ID reference without treating it as a CSS selector. */
	function panelFor(trigger) {
		const id = trigger?.getAttribute('aria-controls');
		return id && trigger.getRootNode().getElementById?.(id);
	}

	/** Read the semantic endpoint, even during a visual transition. */
	function panelOpen(panel) {
		if (panel?.localName === 'dialog') return panel.open;
		if (panel?.matches('[data-pair-motion-panel="plot"]')) return panel.hasAttribute('data-pair-motion-expanded');
		if (panel?.matches('[data-pair-motion-panel="ticket"]')) return !panel.inert;
		if (panel?.hasAttribute('data-pair-motion-notification')) return !panel.hidden;
		return null;
	}

	/** Set the semantic state first; CSS handles interruption and reversal. */
	function setPanel(trigger, open) {
		const panel = panelFor(trigger);
		const previous = panelOpen(panel);
		if (previous === null) return;
		if (panel.localName === 'dialog') {
			if (open && !previous) panel.showModal();
			else if (!open && previous) panel.close();
			return;
		}
		if (panel.matches('[data-pair-motion-panel="plot"]')) {
			panel.toggleAttribute('data-pair-motion-expanded', open);
			for (const detail of panel.querySelectorAll('[data-pair-motion-detail]')) {
				if (detail.closest('[data-pair-motion-panel]') !== panel) continue;
				if (!open && detail.contains(panel.ownerDocument.activeElement)) trigger.focus();
				detail.inert = !open;
			}
		} else {
			if (!open && panel.contains(panel.ownerDocument.activeElement)) trigger.focus();
			panel.inert = !open;
			if (panel.hasAttribute('data-pair-motion-notification')) panel.hidden = !open;
		}
		trigger.setAttribute('aria-expanded', String(open));
		for (const button of trigger.getRootNode().querySelectorAll('button[data-pair-motion-toggle][aria-controls]')) {
			if (button.getAttribute('aria-controls') === panel.id) button.setAttribute('aria-expanded', String(open));
		}
		if (previous !== open) panel.dispatchEvent(new CustomEvent('pairmotion:toggle', { bubbles: true, detail: { open } }));
	}

	/** Bind one native button once; read its current attributes at activation time. */
	function bindTrigger(button) {
		if (bindings.has(button)) return;
		const target = button.hasAttribute('data-pair-motion-toggle') && panelFor(button);
		const open = panelOpen(target || null);
		if (open !== null && target.localName !== 'dialog') button.setAttribute('aria-expanded', String(open));
		function activate(event) {
			if (event.defaultPrevented || button.disabled) return;
			if (button.hasAttribute('data-pair-motion-press')) pressButton(button, { effect: button.getAttribute('data-pair-motion-press') });
			if (!button.hasAttribute('data-pair-motion-toggle')) return;
			const panel = panelFor(button);
			if (panel) setPanel(button, panel.localName === 'dialog' || !panelOpen(panel));
		}
		button.addEventListener('click', activate);
		bindings.set(button, activate);
	}

	/** Let native keyboard and pointer input drive an SVG route in the range's own units. */
	function bindScrubber(input) {
		if (bindings.has(input)) return;
		function seek() {
			const min = Number(input.min) || 0;
			const max = input.max === '' ? 100 : Number(input.max);
			if (max > min) setRoute(panelFor(input), (input.valueAsNumber - min) / (max - min), { duration: 0 });
		}
		input.addEventListener('input', seek);
		bindings.set(input, seek);
		seek();
	}

	/** Include the supplied element when enhancing an individually inserted component. */
	function within(root, selector) {
		const children = root.querySelectorAll(selector);
		return root.matches?.(selector) ? [root, ...children] : children;
	}

	/** Enhance opted-in native controls after initial rendering or fragment insertion. */
	function mountControls(root = document) {
		for (const node of within(root, triggers)) bindTrigger(node);
		for (const node of within(root, 'input[type="range"][data-pair-motion-scrub]')) bindScrubber(node);
		for (const node of within(root, '[data-pair-motion-grip]')) mountGrip(node);
		for (const node of within(root, '[data-pair-motion-selection]')) mountSelection(node);
		for (const node of within(root, 'details[data-pair-motion-disclosure]')) mountDisclosure(node);
	}

	/** Release listeners and observers before discarding an enhanced fragment. */
	function unmountControls(root = document) {
		for (const node of within(root, '[data-pair-motion-grip]')) {
			grips.get(node)?.();
			grips.delete(node);
		}
		for (const node of within(root, 'button, input[type="range"]')) {
			const activate = bindings.get(node);
			if (activate) node.removeEventListener(node.localName === 'input' ? 'input' : 'click', activate);
			bindings.delete(node);
		}
		for (const node of within(root, '[data-pair-motion-selection]')) unmountSelection(node);
		for (const node of within(root, 'details[data-pair-motion-disclosure]')) unmountDisclosure(node);
	}

	/** Resolve a selector only at the public boundary; internal animation code works with nodes. */
	function elementFor(target) {
		return typeof target === 'string' ? document.querySelector(target) : target;
	}

	/** Accept a DOM node or a CSS selector for a one-line invocation from application code. */
	function withTarget(method) {
		return (target, ...args) => {
			if (typeof target === 'string') {
				target = elementFor(target);
				if (!target) return;
			}
			return method(target, ...args);
		};
	}

	motion.addEventListener?.('change', reduce);
	const api = {
		mount: withTarget(mountControls), unmount: withTarget(unmountControls),
		update: withTarget(updateFields),
		panel: { set: withTarget(setPanel) },
		gesture: { pull: withTarget(pullGesture) },
		route: { set: withTarget(setRoute) },
		button: { press: withTarget(pressButton) },
		path: { draw: withTarget(drawPath), track: withTarget(trackPath) },
		text: { write: withTarget(writeText), finish: withTarget(finishText) },
		counter: { capture: withTarget(captureCounter), set: withTarget(setCounter), enter: withTarget(enterCounter) },
		selection: { mount: withTarget(mountSelection), sync: withTarget(syncSelection), unmount: withTarget(unmountSelection) },
		progress: { capture: withTarget(captureProgress), set: withTarget(setProgress) },
		layout: { capture: withTarget(captureLayout), play: withTarget(playLayout), update: withTarget(updateLayout), move: moveLayout, order: withTarget(orderLayout) },
		effect: { fade: withTarget(fade), burst: withTarget(burst), highlight: withTarget(highlight), confirm: withTarget(confirmEffect), clearConfirmation: withTarget(clearConfirmation) },
		element: { capture: withTarget(captureElement), enter: withTarget(enterElement) },
		disclosure: { mount: withTarget(mountDisclosure), set: withTarget(setDisclosure), unmount: withTarget(unmountDisclosure) },
		region: { replace: withTarget(replaceRegion) },
		page: { enter: enterPage, ready: readyPage, cancel: withTarget(cancelPage) },
		chart: { reveal: revealChart, capture: captureChart, transition: transitionChart }
	};
	global.Pair = global.Pair || {};
	global.Pair.Motion = global.PairMotion = api;
	if (document.currentScript?.hasAttribute('data-pair-motion-auto')) {
		if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => mountControls(), { once: true });
		else mountControls();
	}
})(window);
