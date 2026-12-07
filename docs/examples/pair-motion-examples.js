/** Mount each interactive example using the same PairMotion APIs available to applications. */
(() => {
	'use strict';
	const motion = window.PairMotion;
	if (!motion) return;
	/** Get a control from the static demo markup. */
	const byId = id => document.getElementById(id);
	const preference = window.matchMedia('(prefers-reduced-motion: reduce)');
	const tempo = byId('motion-speed');

	/** Disable the tempo control when the operating system requests reduced motion. */
	function updatePreference() {
		tempo.disabled = preference.matches;
	}

	preference.addEventListener?.('change', updatePreference);
	updatePreference();

	const page = byId('motion-cards');
	const manual = new Set();
	const entrance = byId('entrance');
	const scroll = byId('scroll-entrance');
	const boxes = new Map(Array.from(entrance.children, box => [box, box.getAttribute('data-pair-motion-enter')]));
	/** Read the same spatial options for manual replay and scroll-triggered batches. */
	function previewOptions() {
		const focus = Number(byId('grid-focus').value);
		return { effect: 'lift', duration: 270, stagger: Number(byId('grid-stagger').value), maxDelay: 400,
			sequence: byId('grid-sequence').value, focalX: focus, focalY: focus, distance: 8, opacity: .64 };
	}
	let pendingScroll;

	/** Translate the same boxes between grid and column, then animate only unseen boxes on scroll. */
	function showScrollLayout(active) {
		pendingScroll = null;
		motion.layout.update(entrance, () => {
			motion.page.cancel(entrance);
			for (const [box, step] of boxes) box.setAttribute('data-pair-motion-enter', step);
			entrance.classList.toggle('viewport', active);
			if (active) entrance.tabIndex = 0;
			else entrance.removeAttribute('tabindex');
			entrance.scrollTop = 0;
			scroll.setAttribute('aria-pressed', String(active));
		}, { duration: 440, easing: 'ease-in-out' });
		if (!active) return;

		const moves = [...boxes.keys()].flatMap(box => box.getAnimations?.() ?? []);
		const settled = Promise.allSettled(moves.map(move => move.finished));
		pendingScroll = settled;
		settled.then(() => {
			if (pendingScroll !== settled) return;
			pendingScroll = null;
			const viewport = entrance.getBoundingClientRect();
			for (const box of boxes.keys()) {
				if (box.getBoundingClientRect().top < viewport.bottom) box.removeAttribute('data-pair-motion-enter');
			}
			motion.page.enter(entrance, { ...previewOptions(), trigger: 'viewport', viewport: entrance });
		});
	}

	/** Replay the grid entrance or return from the scroll column. */
	function replayEntrance() {
		byId('grid-focus-label').hidden = !['center', 'edges'].includes(byId('grid-sequence').value);
		if (entrance.classList.contains('viewport')) showScrollLayout(false);
		motion.page.enter(entrance, previewOptions());
	}

	byId('replay-entrance').addEventListener('click', replayEntrance);
	byId('grid-sequence').addEventListener('change', replayEntrance);
	byId('grid-stagger').addEventListener('change', replayEntrance);
	byId('grid-focus').addEventListener('change', replayEntrance);
	scroll.addEventListener('click', () => showScrollLayout(!entrance.classList.contains('viewport')));
	motion.selection.mount(byId('selection'));

	const deliveryCards = byId('delivery-cards');
	const split = byId('tint-split');
	/** Register both optical layers to one image so a detail stays still under the divider. */
	function comparePrints() {
		deliveryCards.style.setProperty('--original', split.value + '%');
		deliveryCards.dataset.bath = byId('card-tint').value;
		const reading = split.value + '% original';
		byId('split-reading').value = reading;
		for (const divider of deliveryCards.querySelectorAll('.split-print input')) {
			divider.value = split.value;
			divider.setAttribute('aria-valuetext', reading);
		}
	}
	deliveryCards.addEventListener('input', event => {
		if (!event.target.matches('.split-print input')) return;
		split.value = event.target.value;
		comparePrints();
	});
	byId('card-tint').addEventListener('change', comparePrints);
	comparePrints();
	const message = byId('dispatch-update');
	const lines = [...message.children];
	const intertitles = [
		lines.map(line => line.textContent),
		['A letter, a red ribbon.', 'The last collection is at five.'],
		['A light comes on.', 'The first note rises from the mixing desk.']
	];
	let cue;
	let fades = [];
	/** Settle both lines before a replay, a scene change or an accessibility override. */
	function finishMessage() {
		clearTimeout(cue);
		for (const fade of fades) fade.cancel();
		fades = [];
		for (const line of lines) {
			line.classList.remove('waiting');
			motion.text.finish(line);
		}
	}
	/** Project the second line only after the first line has had time to register. */
	function writeMessage() {
		finishMessage();
		if (preference.matches || document.hidden) return;
		const unit = byId('writing-unit').value;
		const duration = Number(byId('writing-duration').value);
		const factor = parseFloat(getComputedStyle(message).getPropertyValue('--pair-motion-duration-factor')) || 1;
		const hold = Number(byId('writing-pause').value);
		/** A whole sentence fades as one exposure; finer units use PairMotion's text painter. */
		function expose(line, share) {
			if (unit === 'sentence') {
				fades.push(line.animate([{ opacity: 0 }, { opacity: 1 }], { duration: duration * share * factor, easing: 'ease-in-out' }));
			} else motion.text.write(line, { unit, duration: duration * share });
		}
		lines[1].classList.add('waiting');
		expose(lines[0], .35);
		cue = setTimeout(() => {
			lines[1].classList.remove('waiting');
			expose(lines[1], .65);
		}, (duration * .35 + hold) * factor);
	}
	byId('title-scene').addEventListener('change', event => {
		manual.add(message);
		finishMessage();
		lines.forEach((line, i) => { line.textContent = intertitles[event.target.selectedIndex][i]; });
		writeMessage();
	});
	byId('write-update').addEventListener('click', () => { manual.add(message); writeMessage(); });
	byId('finish-update').addEventListener('click', () => { manual.add(message); finishMessage(); });
	preference.addEventListener('change', finishMessage);
	document.addEventListener('visibilitychange', () => { if (document.hidden) finishMessage(); });
	const toggleDelivery = byId('toggle-delivery');
	/** Insert a marked card so the stylesheet can animate its first rendered frame. */
	toggleDelivery.addEventListener('click', () => {
		const delivery = deliveryCards.querySelector('[data-pair-motion-appear]');
		if (delivery) {
			motion.layout.update(deliveryCards, () => delivery.remove(), { exit: true, distance: 8 });
			toggleDelivery.textContent = 'Place the second proof';
		} else {
			const card = byId('delivery-card').content.firstElementChild.cloneNode(true);
			card.dataset.pairMotionAppear = byId('appearance').value;
			deliveryCards.append(card);
			comparePrints();
			toggleDelivery.textContent = 'Remove the proof';
		}
	});

	const counter = byId('counter');
	const reel = { duration: 380, stagger: 22, rollNewDigits: true };
	const slider = byId('film-frame');
	const screen = byId('movie-screen');
	const shots = [...screen.querySelectorAll('img')];
	const rank = byId('ranking');
	const originalCut = [...rank.children].filter(row => !row.hidden);
	const detail = rank.lastElementChild;
	const alternativeCut = [originalCut[2], originalCut[0], detail];
	let cut = originalCut;
	detail.remove();
	detail.hidden = false;
	const selection = byId('selection');
	const shotButtons = [...selection.querySelectorAll('input')];
	const play = byId('film-play');
	const track = slider.closest('.film-track');
	const frameValue = counter.querySelector('[data-pair-motion-value]');
	let shotIndex = -1;
	let request = 0;

	/** Keep film, playhead and radio selection registered to one frame, including after a seek. */
	function project(frame, roll = false) {
		const index = Math.floor((frame - 1) / 24);
		const phase = ((frame - 1) % 24) / 23;
		slider.value = frame;
		track.style.setProperty('--playhead', (frame - 1) / 71 * 100 + '%');
		const digits = String(frame).padStart(3, '0');
		// A moving playhead writes plain digits. Only deliberate jumps spin the reel.
		if (roll || counter.classList.contains('pair-motion-counter-running')) {
			motion.counter.set(counter, digits, undefined, roll ? reel : { duration: 0 });
		} else frameValue.textContent = digits;
		screen.style.setProperty('--pan', (phase * 5 - 2.5) + '%');
		slider.setAttribute('aria-valuetext', cut[index].textContent.trim() + ', frame ' + frame + ' of 72');
		if (index === shotIndex) return;
		shotIndex = index;
		shots.forEach((image, i) => image.classList.toggle('on-air', i === index));
		shotButtons[index].checked = true;
		motion.selection.sync(selection);
		byId('shot-title').textContent = cut[index].textContent.trim();
	}

	/** Pause at the current frame and keep the transport available for the next gesture. */
	function pauseFilm() {
		cancelAnimationFrame(request);
		request = 0;
		play.textContent = 'Project';
	}

	/** Run once through the roll at the selected projection rate, without queued timers. */
	function playFilm() {
		if (request) return pauseFilm();
		const start = slider.valueAsNumber === 72 ? 1 : slider.valueAsNumber;
		const origin = performance.now();
		const fps = Number(byId('film-rate').value);
		project(start);
		play.textContent = 'Pause';
		/** Sample elapsed time so slow paints never accumulate delayed frames. */
		function advance(now) {
			const frame = Math.min(72, start + Math.floor((now - origin) * fps / 1000));
			if (frame !== slider.valueAsNumber) project(frame);
			if (frame === 72) pauseFilm();
			else request = requestAnimationFrame(advance);
		}
		request = requestAnimationFrame(advance);
	}

	play.addEventListener('click', playFilm);
	byId('film-rate').addEventListener('change', () => {
		if (request) { pauseFilm(); playFilm(); }
	});
	slider.addEventListener('input', () => { pauseFilm(); project(slider.valueAsNumber); });
	selection.addEventListener('change', event => { pauseFilm(); project(Number(event.target.value), true); });
	byId('reel-replay').addEventListener('click', () => { pauseFilm(); project(1, true); });
	document.addEventListener('visibilitychange', () => { if (document.hidden) pauseFilm(); });
	window.addEventListener('pagehide', pauseFilm);
	project(slider.valueAsNumber);

	const progress = byId('progress');
	const progressCounter = byId('progress-value');
	const progressTiming = { duration: 380, easing: 'ease-in-out' };
	progress.style.setProperty('--demo-progress-duration', progressTiming.duration + 'ms');
	progress.style.setProperty('--demo-progress-easing', progressTiming.easing);
	motion.progress.set(progress, progress.querySelector('progress').value);
	/** Commit the real value immediately and animate both its digits and its fill with the same timing. */
	byId('progress-controls').addEventListener('click', event => {
		const button = event.target.closest('button');
		if (!button?.value) return;
		manual.add(progress);
		motion.progress.set(progress, Number(button.value));
		byId('develop-tray').style.setProperty('--unexposed', (100 - Number(button.value)) + '%');
		for (const stage of byId('progress-controls').querySelectorAll('button')) stage.setAttribute('aria-pressed', String(stage === button));
		motion.counter.set(progressCounter, button.value + '%', undefined, progressTiming);
	});

	const toggleRank = byId('reverse');
	const movieCut = byId('movie-cut');
	/** Apply one edit decision to the racks, the projector, the film index and the register. */
	function spliceFilm() {
		const alternate = cut === originalCut;
		cut = alternate ? alternativeCut : originalCut;
		motion.layout.update(rank, () => rank.replaceChildren(...cut), { exit: true, duration: 220, distance: 6 });
		for (const button of [toggleRank, movieCut]) button.setAttribute('aria-pressed', String(alternate));
		cut.forEach((row, i) => {
			const src = row.querySelector('img').src;
			shots[i].src = src;
			shots[i].classList.toggle('insert-shot', row === detail);
			shotButtons[i].nextElementSibling.textContent = row.dataset.shot;
			const cell = track.querySelector('.film-cells').children[i];
			cell.style.backgroundImage = 'url("' + src + '")';
			cell.classList.toggle('insert-shot', row === detail);
		});
		shotIndex = -1;
		project(slider.valueAsNumber);
		showReport(openReport.getAttribute('aria-pressed') === 'true', true);
	}
	toggleRank.addEventListener('click', spliceFilm);
	movieCut.addEventListener('click', spliceFilm);

	const sleeve = byId('sleeve');
	const pull = byId('sleeve-pull');
	const sleeveToggle = byId('sleeve-toggle');
	/** A native range keeps pointer, touch and keyboard extraction on the same travel. */
	function pullFilm() {
		const amount = pull.valueAsNumber;
		const count = Math.floor(amount * 3 / 100);
		sleeve.style.setProperty('--extraction', amount + '%');
		pull.setAttribute('aria-valuetext', amount + '% pulled out');
		byId('sleeve-count').value = count + ' of 3 visible';
		sleeveToggle.textContent = amount ? 'Put negatives away' : 'Pull out negatives';
	}
	pull.addEventListener('input', () => { sleeve.classList.remove('settling'); pullFilm(); });
	sleeveToggle.addEventListener('click', () => {
		sleeve.classList.add('settling');
		pull.value = pull.valueAsNumber ? 0 : 100;
		pullFilm();
	});
	pullFilm();

	const report = byId('report');
	const reportReady = byId('report-ready').content;
	const overview = report.firstElementChild.cloneNode(true);
	const openReport = byId('show-report');
	const openOverview = byId('reset-report');
	/** Keep the report actions in place as the content changes height. */
	function showReport(expanded, cutChanged = false) {
		if (!cutChanged && (openReport.getAttribute('aria-pressed') === 'true') === expanded) return;
		motion.region.replace(report, () => {
			const content = (expanded ? reportReady : overview).cloneNode(true);
			const strip = content.querySelector('.cut-strip');
			const sheet = content.querySelector('.cut-sheet');
			cut.forEach((row, i) => {
				if (expanded) {
					const item = document.createElement('li');
					const frames = document.createElement('span');
					frames.textContent = String(i * 24 + 1).padStart(3, '0') + '–' + String((i + 1) * 24).padStart(3, '0');
					item.append(frames, ' ' + row.textContent.trim());
					sheet.append(item);
				} else {
					strip.children[i].style.backgroundImage = 'url("' + row.querySelector('img').src + '")';
					strip.children[i].classList.toggle('insert-shot', row === detail);
				}
			});
			report.replaceChildren(content);
		});
		openReport.setAttribute('aria-pressed', String(expanded));
		openOverview.setAttribute('aria-pressed', String(!expanded));
	}
	openReport.addEventListener('click', () => showReport(true));
	openOverview.addEventListener('click', () => showReport(false));

	const wizard = byId('wizard');
	const heading = byId('wizard-heading');
	const description = byId('wizard-description');
	const previous = byId('previous-step');
	const next = byId('next-step');
	const stages = [
		['1. Negative', 'The lake appears dark on the negative.'],
		['2. Contrast proof', 'The black-and-white print reveals the shadows on the train.'],
		['3. Colour print', 'The green of the water and the copper of the carriage return to the print.']
	];
	let step = 0;
	/** Apply the new treatment in place, then move focus to its matching description. */
	function showStep(destination) {
		const direction = destination > step ? 'forward' : 'backward';
		step = destination;
		byId('process-proof').dataset.step = step;
		motion.region.replace(wizard, () => {
			heading.textContent = stages[step][0];
			description.textContent = stages[step][1];
			previous.disabled = step === 0;
			next.disabled = step === stages.length - 1;
		}, { direction });
		heading.focus({ preventScroll: true });
	}
	previous.addEventListener('click', () => showStep(step - 1));
	next.addEventListener('click', () => showStep(step + 1));
	for (const controls of document.querySelectorAll('[data-demo-controls]')) controls.inert = false;
	byId('playback').inert = false;

	/** Play a card's preview only after the current group has reached its resting layout. */
	function afterCard(node, play) {
		motion.page.ready(page, node).then(completed => {
			if (completed && !manual.has(node) && !preference.matches && node.isConnected) play();
		});
	}

	/** Stage the entrance values before the cards appear and play the counters as their contents reveal. */
	function replayPage(rollCounters) {
		manual.clear();
		motion.page.enter(page, { effect: 'lift', trigger: 'viewport', contents: true, stagger: 48, maxDelay: 260 });
		if (rollCounters) {
			motion.counter.enter(progressCounter, { ...progressTiming, after: motion.page.ready(page, progressCounter, { phase: 'reveal' }) });
		}
		afterCard(progress, () => {
			const value = progress.querySelector('progress').value;
			motion.progress.set(progress, null);
			motion.progress.set(progress, value, undefined, 0);
		});
		afterCard(message, writeMessage);
	}

	mountPairMotionDemoTempo(document.documentElement, () => replayPage(false));
	byId('replay-page').addEventListener('click', () => replayPage(true));
	replayPage(true);
})();
