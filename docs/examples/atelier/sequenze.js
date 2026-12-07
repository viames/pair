/** These same initializers run in the gallery and in its copyable examples. */
'use strict';
const pairSequenceExamples = {
	/** Attach the carbon sheets and their shared delivery form. */
	salvataggio: function carbonCopy(scene, motion) {
		const byId = id => scene.querySelector('#' + id);
		const dialog = byId('save-dialog');
		let revision = 1;
		const original = byId('carbon-original');
		const pad = byId('carbon-pad');
		const extract = byId('extract-copy');
		const copy = byId('carbon-copy');
		let extracted = false;
		let drag = null;

		/** Commit the accessible endpoint and let the paper settle from the last pointer sample. */
		function settleCopy(open) {
			if (drag && original.hasPointerCapture(drag.id)) original.releasePointerCapture(drag.id);
			drag = null;
			pad.removeAttribute('data-dragging');
			extracted = open;
			pad.style.setProperty('--pull', open ? '1' : '0');
			copy.inert = !open;
			extract.setAttribute('aria-expanded', String(open));
			extract.textContent = open ? 'Cover the copy' : 'Reveal copy';
		}

		extract.addEventListener('click', () => settleCopy(!extracted));
		original.addEventListener('pointerdown', event => {
			if (event.button !== 0 || !event.isPrimary || drag) return;
			const width = original.offsetWidth;
			// Read the painted position so grabbing a settling sheet never jumps to its endpoint.
			const transform = getComputedStyle(original).transform;
			const offset = transform === 'none' ? 0 : new DOMMatrixReadOnly(transform).m41;
			const travel = width * .89;
			const position = Math.max(0, Math.min(1, offset / travel));
			drag = { id: event.pointerId, start: event.clientX, position, travel, current: position };
			pad.setAttribute('data-dragging', '');
			pad.style.setProperty('--pull', position);
			original.setPointerCapture(event.pointerId);
		});
		original.addEventListener('pointermove', event => {
			if (!drag || drag.id !== event.pointerId) return;
			drag.current = Math.max(0, Math.min(1, drag.position + (event.clientX - drag.start) / drag.travel));
			pad.style.setProperty('--pull', drag.current);
			pad.style.setProperty('--curl', Math.sin(Math.PI * drag.current));
		});
		original.addEventListener('pointerup', event => {
			if (drag?.id === event.pointerId) settleCopy(drag.current >= .5);
		});
		/** A cancelled gesture returns to the previously committed sheet. */
		function cancelPull(event) {
			if (drag?.id === event.pointerId) settleCopy(extracted);
		}
		original.addEventListener('pointercancel', cancelPull);
		original.addEventListener('lostpointercapture', cancelPull);

		byId('review').addEventListener('click', () => {
			byId('edit-load').value = byId('load').textContent;
			byId('edit-time').value = byId('pickup-time').textContent;
			dialog.showModal();
		});
		/** Transfer the confirmed entries to both sheets before revealing the duplicate. */
		dialog.querySelector('form').addEventListener('submit', event => {
			if (event.submitter?.value !== 'save') return;
			const value = String(++revision).padStart(2, '0');
			byId('load').textContent = byId('copy-load').textContent = byId('edit-load').value;
			byId('pickup-time').textContent = byId('copy-time').textContent = byId('edit-time').value;
			byId('copy-revision').textContent = value;
			motion.counter.set(byId('revision'), value, undefined, { duration: 390 });
			settleCopy(true);
			motion.effect.highlight(copy, { mode: 'pulse', color: '#b4b3cf', duration: 460 });
			byId('save-notice').textContent = 'Copy made: R–' + value + '.';
		});
		return {
			leave() {
				settleCopy(extracted);
				if (dialog.open) dialog.close();
			}
		};
	},

	/** Bind the loading racks and their reversible waybill transfers. */
	priorita: function dispatchDesk(scene, motion) {
		const byId = id => scene.querySelector('#' + id);
		const queue = byId('jobs');
		const arrival = [...queue.children];
		const priority = [...arrival].sort((a, b) => Number(a.dataset.priority) - Number(b.dataset.priority));
		const loaded = byId('loaded-jobs');
		const dispatchButton = byId('dispatch-job');
		const undoButton = byId('undo-job');
		const orderSwitch = byId('sort');

		/** Keep the action, ranks and empty slots aligned with the two physical racks. */
		function labelRacks() {
			for (const list of [queue, loaded]) {
				Array.from(list.children).forEach((row, i) => {
					row.querySelector('.rank').textContent = String(i + 1).padStart(2, '0');
				});
			}
			const city = queue.firstElementChild?.querySelector('strong').textContent;
			dispatchButton.textContent = city ? 'Send ' + city + ' to loading' : 'Queue empty';
			dispatchButton.disabled = !city;
			undoButton.disabled = !loaded.childElementCount;
			byId('empty-jobs').hidden = Boolean(city);
			byId('empty-loaded').hidden = Boolean(loaded.childElementCount);
		}

		/** Sort only waiting consignments, retaining their original nodes and arrival order. */
		function arrangeQueue() {
			const ordered = orderSwitch.checked ? priority : arrival;
			queue.replaceChildren(...ordered.filter(row => row.parentElement === queue));
		}
		orderSwitch.addEventListener('change', () => {
			motion.page.cancel(scene);
			motion.layout.update(queue, arrangeQueue, { duration: 420, easing: 'ease-in-out' });
			labelRacks();
			byId('queue-status').textContent = orderSwitch.checked ? 'Urgent parcels first.' : 'In arrival order.';
		});

		/** Move the waybill itself and close the gap left on its former shelf. */
		function transfer(returning) {
			const row = returning ? loaded.lastElementChild : queue.firstElementChild;
			if (!row) return;
			motion.page.cancel(scene);
			const positions = arrival.map(item => motion.element.capture(item));
			if (returning) {
				queue.append(row);
				arrangeQueue();
			} else loaded.append(row);
			labelRacks();
			for (const [i, item] of arrival.entries()) {
				const from = positions[i];
				const to = motion.element.capture(item);
				if (from && to && (Math.abs(from.left - to.left) > 1 || Math.abs(from.top - to.top) > 1)) {
					motion.element.enter(item, from, { distance: 320, duration: 360, easing: 'ease-in-out' });
				}
			}
			byId('queue-status').textContent = row.querySelector('strong').textContent + (returning ? ' returned to the queue.' : ' sent to the loading bay.');
			if (dispatchButton.disabled) undoButton.focus({ preventScroll: true });
			else if (returning && undoButton.disabled) dispatchButton.focus({ preventScroll: true });
		}
		dispatchButton.addEventListener('click', () => transfer(false));
		undoButton.addEventListener('click', () => transfer(true));
	},

	/** Mount the monthly tracks and their draggable markers. */
	report: function raceChart(scene, motion) {
		const byId = id => scene.querySelector('#' + id);
		const results = [...scene.querySelectorAll('.results dd')];
		const reports = [
			{ counts: [68, 42, 32], note: 'North leads in deliveries.' },
			{ counts: [54, 79, 48], note: 'Central takes the lead with 79 deliveries.' },
			{ counts: [74, 57, 86], note: 'South finishes the quarter in first place.' },
		];
		const months = [...scene.querySelectorAll('.race-months button')];
		const routes = [...byId('race-map').querySelector('.routes').children];
		const pins = [...byId('race-map').querySelector('.travellers').children];
		const stops = [];
		const trackSamples = [];
		const map = byId('race-map');
		let raceDrag = null;

		/** Build the three ranking tracks from the same counts displayed in the register. */
		function layTracks() {
			for (const [region, route] of routes.entries()) {
				const levels = reports.map(({ counts }) => 34 + 55 * counts.filter(n => n > counts[region]).length);
				const left = 'M48 ' + levels[0] + ' C162 ' + levels[0] + ' 162 ' + levels[1] + ' 276 ' + levels[1];
				route.setAttribute('d', left);
				const half = route.getTotalLength();
				route.setAttribute('d', left + ' C390 ' + levels[1] + ' 390 ' + levels[2] + ' 504 ' + levels[2]);
				const length = route.getTotalLength();
				stops.push([0, half / length, 1]);
				trackSamples.push(Array.from({ length: 65 }, (_, n) => route.getPointAtLength(length * n / 64).x));
			}
		}

		/** Present only observed monthly data, even while the user explores a crossing. */
		function readMonth(period, animate) {
			const report = reports[period];
			byId('period').selectedIndex = period;
			for (const [i, result] of results.entries()) result.textContent = report.counts[i];
			months.forEach((button, i) => button.setAttribute('aria-pressed', String(i === period)));
			const total = report.counts.reduce((sum, count) => sum + count, 0);
			motion.counter.set(byId('volume'), total, undefined, { duration: animate ? 380 : 0, rollNewDigits: true });
			byId('reading').textContent = report.note;
		}

		/** Retarget each runner from its painted location to an observed month on the track. */
		function drawReport(animate) {
			if (!stops.length) layTracks();
			const period = byId('period').selectedIndex;
			for (const [i, pin] of pins.entries()) {
				motion.path.track(pin, routes[i], stops[i][period], { duration: animate ? 620 : 0, easing: 'ease-in-out' });
			}
			readMonth(period, animate);
		}

		/** Invert the tracks' monotone horizontal coordinate so all three markers follow the finger. */
		function followFinger(event) {
			const x = Math.max(48, Math.min(504, (event.clientX - raceDrag.left) * 552 / raceDrag.width));
			const position = (x - 48) / 228;
			for (const [i, pin] of pins.entries()) {
				const samples = trackSamples[i];
				// Sample geometry once on entry; pointer moves interpolate only adjacent cached values.
				let upper = 1;
				while (upper < samples.length - 1 && samples[upper] < x) upper++;
				const lower = upper - 1;
				const fraction = (lower + (x - samples[lower]) / (samples[upper] - samples[lower])) / (samples.length - 1);
				motion.path.track(pin, routes[i], fraction, { duration: 0 });
			}
			const nearest = Math.round(position);
			if (nearest !== byId('period').selectedIndex) readMonth(nearest, false);
		}

		/** Snap to the closest month, or restore the starting month after a cancelled touch. */
		function endRaceDrag(commit) {
			const drag = raceDrag;
			raceDrag = null;
			if (map.hasPointerCapture(drag.id)) map.releasePointerCapture(drag.id);
			if (!commit) byId('period').selectedIndex = drag.month;
			drawReport(true);
		}
		map.addEventListener('pointerdown', event => {
			if (!event.isPrimary || event.button !== 0 || raceDrag) return;
			const bounds = map.getBoundingClientRect();
			raceDrag = { id: event.pointerId, month: byId('period').selectedIndex, left: bounds.left, width: bounds.width };
			map.setPointerCapture(event.pointerId);
			followFinger(event);
		});
		map.addEventListener('pointermove', event => { if (raceDrag?.id === event.pointerId) followFinger(event); });
		map.addEventListener('pointerup', event => { if (raceDrag?.id === event.pointerId) endRaceDrag(true); });
		for (const type of ['pointercancel', 'lostpointercapture']) {
			map.addEventListener(type, event => { if (raceDrag?.id === event.pointerId) endRaceDrag(false); });
		}
		months.forEach((button, i) => button.addEventListener('click', () => {
			byId('period').selectedIndex = i;
			drawReport(true);
		}));
		byId('period').addEventListener('change', () => drawReport(true));
		return {
			prepare() { drawReport(false); },
			leave() { if (raceDrag) endRaceDrag(false); }
		};
	},

	/** Mount the three-channel mixer and its coordinated entrance. */
	studio: function mixingDesk(scene, motion) {
		const byId = id => scene.querySelector('#' + id);
		let wave;
		let meterRuns = [];
		let mixRun = 0;
		const mixes = [
			{ levels: [74, 52, 38], tempo: 96 },
			{ levels: [87, 65, 92], tempo: 128 },
			{ levels: [53, 81, 60], tempo: 112 }
		];
		const sessionLevels = mixes.map(mix => [...mix.levels]);
		const rings = [...scene.querySelectorAll('circle[pathLength]')];
		const faders = [...scene.querySelectorAll('.mix-faders input')];
		const gains = [...scene.querySelectorAll('.mix-faders output')];
		const channels = ['Vocals', 'Bass', 'Drums'];

		/** Stage the waveform at its first frame until its card is ready. */
		function traceMix(after) {
			wave = motion.path.draw(byId('envelope'), { duration: 620, easing: 'ease-in-out', after });
		}

		/** Release secondary effects when their own card is ready, even on rapid replay. */
		function enterMix() {
			const run = ++mixRun;
			const studio = scene;
			wave?.cancel();
			for (const animation of meterRuns) animation?.cancel();
			motion.page.enter(studio, { effect: 'lift', sequence: 'diagonal', contents: true,
				contentsOverlap: Number(byId('overlap').value) / 100, duration: 360, stagger: 85 });
			const envelopeReady = motion.page.ready(studio, byId('envelope'), { phase: 'reveal' });
			traceMix(envelopeReady);
			envelopeReady.then(ready => {
				if (ready && run === mixRun) motion.text.write(byId('mix-note'), { unit: 'word', duration: 380 });
			});
			const meterReady = motion.page.ready(studio, rings[0], { phase: 'reveal' });
			const levels = sessionLevels[byId('session').selectedIndex];
			meterRuns = rings.map((ring, i) => motion.path.draw(ring, {
				fraction: levels[i] / 100, duration: 560, delay: i * 55, after: meterReady
			}));
			motion.counter.enter(byId('tempo-value'), { after: motion.page.ready(studio, byId('tempo-value'), { phase: 'reveal' }) });
		}

		/** Plot a static visual model of the three components with the applied channel gains. */
		function drawMix(levels) {
			const points = [];
			for (let sample = 0; sample <= 144; sample++) {
				const phase = sample / 144 * Math.PI * 4;
				const voice = Math.sin(phase * 2) * (.7 + .3 * Math.sin(phase));
				const bass = Math.sin(phase);
				const drum = Math.cos(phase * 6) * Math.exp(-3 * (sample % 36) / 36);
				const y = 43 - .13 * (voice * levels[0] + bass * levels[1] + drum * levels[2]);
				points.push((sample ? 'L' : 'M') + (2 + sample * 2) + ' ' + y.toFixed(2));
			}
			byId('envelope').setAttribute('d', points.join(' '));
			const peak = Math.max(...levels);
			const leaders = channels.filter((_, i) => levels[i] === peak);
			const note = !peak ? 'All channels are at zero.' : 'At the front of the mix: ' + leaders.join(' and ') + '.';
			if (byId('mix-note').textContent !== note) byId('mix-note').textContent = note;
		}

		/** Cancel entrance-only effects before giving the operator control of the meters. */
		function releaseMix() {
			mixRun++;
			motion.page.cancel(scene);
			wave?.cancel();
			for (const animation of meterRuns) animation?.cancel();
			motion.text.finish(byId('mix-note'));
		}

		/** A session carries its own faders so revisiting it restores the last adjustment. */
		function selectMix() {
			releaseMix();
			const index = byId('session').selectedIndex;
			const levels = sessionLevels[index];
			levels.forEach((level, i) => {
				faders[i].value = level;
				gains[i].value = level + '%';
				rings[i].setAttribute('stroke-dashoffset', 100 - level);
			});
			drawMix(levels);
			motion.counter.set(byId('tempo-value'), mixes[index].tempo, undefined, { duration: 480 });
			traceMix();
		}

		faders.forEach((fader, i) => fader.addEventListener('input', () => {
			releaseMix();
			const levels = sessionLevels[byId('session').selectedIndex];
			levels[i] = fader.valueAsNumber;
			gains[i].value = fader.value + '%';
			rings[i].setAttribute('stroke-dashoffset', 100 - levels[i]);
			drawMix(levels);
		}));
		byId('mix-reset').addEventListener('click', () => {
			const index = byId('session').selectedIndex;
			sessionLevels[index] = [...mixes[index].levels];
			selectMix();
		});
		byId('session').addEventListener('change', selectMix);
		drawMix(sessionLevels[0]);
		byId('mix-replay').addEventListener('click', enterMix);
		byId('overlap').addEventListener('input', event => {
			byId('overlap-value').value = event.target.value + '%';
			enterMix();
		});
		return { enter: enterMix, leave: releaseMix };
	},

	/** Mount the phase dial and its comparison glass. */
	quadrante: function harmonicEngraver(scene) {
		const byId = id => scene.querySelector('#' + id);
		const tones = [
			{ name: 'Amber', note: 'Harmonic ratio 3:2.', color: '#e3a669', x: 3, y: 2, phase: 45 },
			{ name: 'Iris', note: 'Harmonic ratio 5:4.', color: '#c2a6ed', x: 5, y: 4, phase: 110 },
			{ name: 'Mint', note: 'Harmonic ratio 4:3.', color: '#97d3b2', x: 4, y: 3, phase: 210 }
		];
		const phaseInput = byId('tone-phase');
		const plate = scene.querySelector('.dial-plate');
		const knob = byId('phase-knob');
		const trace = byId('tone-trace');
		const imprint = byId('tone-print');
		let tone = tones[0];
		let dialDrag = null;

		/** Produce a closed Lissajous figure from the selected frequency ratio and phase. */
		function engrave() {
			const phase = phaseInput.valueAsNumber;
			const radians = phase * Math.PI / 180;
			const sweep = Number(byId('turn').value);
			plate.style.setProperty('--turn', (phase / 360 - .5) * sweep + 'deg');
			byId('phase-value').value = phase + '°';
			phaseInput.setAttribute('aria-valuetext', phase + (phase === 1 ? ' degree' : ' degrees'));
			const path = [];
			for (let i = 0; i < 240; i++) {
				const t = i * Math.PI / 120;
				const x = 120 + 97 * Math.sin(tone.x * t + radians);
				const y = 95 + 74 * Math.sin(tone.y * t);
				path.push((i ? 'L' : 'M') + x.toFixed(2) + ' ' + y.toFixed(2));
			}
			trace.setAttribute('d', path.join(' ') + 'Z');
		}

		/** Load a patch without altering the impression held on the comparison glass. */
		function tune() {
			tone = tones[Number(scene.querySelector('[name="tone"]:checked').value)];
			phaseInput.value = tone.phase;
			plate.style.setProperty('--pigment', tone.color);
			byId('tone-name').textContent = tone.name;
			byId('tone-note').textContent = tone.note;
			engrave();
		}

		scene.querySelector('.patches').addEventListener('change', tune);
		phaseInput.addEventListener('input', engrave);
		byId('turn').addEventListener('change', engrave);
		byId('hold-print').addEventListener('click', event => {
			const hold = !imprint.hasAttribute('d');
			if (hold) imprint.setAttribute('d', trace.getAttribute('d'));
			else imprint.removeAttribute('d');
			event.currentTarget.setAttribute('aria-pressed', String(hold));
			event.currentTarget.textContent = hold ? 'Release imprint' : 'Hold imprint';
		});
		/** Measure incremental turns around the physical center, including across the angle seam. */
		function dialAngle(event) {
			return Math.atan2(event.clientY - dialDrag.y, event.clientX - dialDrag.x) * 180 / Math.PI;
		}
		knob.addEventListener('pointerdown', event => {
			if (!event.isPrimary || event.button !== 0 || dialDrag) return;
			const rect = knob.getBoundingClientRect();
			dialDrag = { id: event.pointerId, x: rect.left + rect.width / 2, y: rect.top + rect.height / 2,
				start: phaseInput.valueAsNumber, value: phaseInput.valueAsNumber };
			dialDrag.angle = dialAngle(event);
			knob.setPointerCapture(event.pointerId);
			plate.setAttribute('data-turning', '');
		});
		knob.addEventListener('pointermove', event => {
			if (dialDrag?.id !== event.pointerId) return;
			const angle = dialAngle(event);
			const delta = (angle - dialDrag.angle + 540) % 360 - 180;
			dialDrag.angle = angle;
			dialDrag.value = Math.min(360, Math.max(0, dialDrag.value + delta * 360 / Number(byId('turn').value)));
			phaseInput.value = Math.round(dialDrag.value);
			engrave();
		});
		/** Restore the original phase on interruption, keeping the keyboard control in sync. */
		function releaseDial(cancelled) {
			const drag = dialDrag;
			dialDrag = null;
			if (knob.hasPointerCapture(drag.id)) knob.releasePointerCapture(drag.id);
			plate.removeAttribute('data-turning');
			if (cancelled) { phaseInput.value = drag.start; engrave(); }
		}
		knob.addEventListener('pointerup', event => { if (event.pointerId === dialDrag?.id) releaseDial(false); });
		for (const type of ['pointercancel', 'lostpointercapture']) {
			knob.addEventListener(type, event => { if (event.pointerId === dialDrag?.id) releaseDial(true); });
		}
		tune();
		return { leave() { if (dialDrag) releaseDial(true); } };
	},

	/** Bind the paper roll, punch gestures and playback controls. */
	partitura: function paperScore(scene, motion) {
		const byId = id => scene.querySelector('#' + id);
		const phrases = [
			['10001000', '00100010', '01010101'],
			['10010010', '00100100', '11001101'],
			['10001011', '00110011', '01011111']
		];
		const voiceNames = ['C', 'E', 'G'];
		const voiceColors = ['#efa875', '#ac9ae1', '#8dc1ad'];
		const pitches = [261.63, 329.63, 392];
		const score = byId('score');
		const pads = [];
		const rolls = phrases.map(phrase => Array.from(phrase.join(''), bit => bit === '1'));
		const soundButton = byId('sound');
		let sound = null;
		let punch = null;

		/** Let the user enable a quiet, short pluck; one oscillator is released per played note. */
		function pluck(voice) {
			if (sound?.state !== 'running') return;
			const now = sound.currentTime;
			const oscillator = sound.createOscillator();
			const gain = sound.createGain();
			oscillator.type = 'triangle';
			oscillator.frequency.value = pitches[voice];
			gain.gain.setValueAtTime(.0001, now);
			gain.gain.exponentialRampToValueAtTime(.07, now + .008);
			gain.gain.exponentialRampToValueAtTime(.0001, now + .23);
			oscillator.connect(gain).connect(sound.destination);
			oscillator.onended = () => { oscillator.disconnect(); gain.disconnect(); };
			oscillator.start(now);
			oscillator.stop(now + .24);
		}

		/** Release the audio device when listening ends or the user leaves the instrument. */
		function mute() {
			const context = sound;
			sound = null;
			soundButton.setAttribute('aria-pressed', 'false');
			if (context && context.state !== 'closed') context.close().catch(() => {});
		}
		soundButton.hidden = !window.AudioContext;
		soundButton.addEventListener('click', async () => {
			if (sound) { mute(); return; }
			let context;
			try {
				context = new AudioContext();
				sound = context;
				await context.resume();
				if (sound === context) {
					soundButton.setAttribute('aria-pressed', 'true');
					pluck(0);
				}
			} catch {
				if (sound === context) mute();
				byId('score-note').textContent = 'Audio is unavailable in this browser.';
			}
		});

		// Keep one native, keyboard-operable button for each physical hole in the roll.
		for (const [voice, color] of voiceColors.entries()) {
			for (let step = 0; step < 8; step++) {
				const beat = document.createElement('button');
				beat.type = 'button';
				beat.className = 'beat';
				beat.dataset.slot = pads.length;
				beat.setAttribute('aria-label', voiceNames[voice] + ', step ' + (step + 1));
				beat.style.setProperty('--voice', color);
				score.append(beat);
				pads.push(beat);
			}
		}

		/** Update a single hole immediately, retaining the transport position and focused button. */
		function stamp(index, on) {
			rolls[byId('phrase').selectedIndex][index] = on;
			const beat = pads[index];
			beat.toggleAttribute('data-note', on);
			beat.toggleAttribute('data-pair-motion-enter', on);
			beat.setAttribute('aria-pressed', String(on));
		}

		/** Count the actual holes in this version of the selected phrase. */
		function describeScore() {
			const phrase = byId('phrase');
			const count = rolls[phrase.selectedIndex].filter(Boolean).length;
			byId('score-note').textContent = phrase.selectedOptions[0].textContent + ' · ' + count + (count === 1 ? ' note' : ' notes') + ' across 8 steps';
		}

		/** Replay the composition without changing edits made to any phrase. */
		function playScore() {
			rolls[byId('phrase').selectedIndex].forEach((on, i) => stamp(i, on));
			describeScore();
			motion.page.enter(scene, { sequence: byId('sweep').value, effect: 'lift',
				stagger: Number(byId('spacing').value), maxDelay: 400, duration: 320, distance: 9, opacity: .15 });
		}

		score.addEventListener('pointerdown', event => {
			const beat = event.target.closest('.beat');
			if (!beat || !event.isPrimary || event.button !== 0 || punch) return;
			const index = Number(beat.dataset.slot);
			punch = { id: event.pointerId, last: index, on: !beat.hasAttribute('data-note'),
				phrase: byId('phrase').selectedIndex, before: [...rolls[byId('phrase').selectedIndex]] };
			score.setPointerCapture(event.pointerId);
			beat.focus({ preventScroll: true });
			stamp(index, punch.on);
			if (punch.on) pluck(Math.floor(index / 8));
			describeScore();
		});
		score.addEventListener('pointermove', event => {
			if (punch?.id !== event.pointerId) return;
			const beat = document.elementFromPoint(event.clientX, event.clientY)?.closest('#score .beat');
			if (!beat) return;
			const index = Number(beat.dataset.slot);
			if (index === punch.last) return;
			// Fill skipped columns in a fast horizontal sweep without toggling a revisited hole.
			if (Math.floor(index / 8) === Math.floor(punch.last / 8)) {
				for (let i = Math.min(index, punch.last); i <= Math.max(index, punch.last); i++) stamp(i, punch.on);
			} else stamp(index, punch.on);
			punch.last = index;
			describeScore();
		});
		/** Commit a completed sweep or restore the punched pattern on touch cancellation. */
		function endPunch(cancelled = true) {
			if (!punch) return;
			const drag = punch;
			punch = null;
			if (score.hasPointerCapture(drag.id)) score.releasePointerCapture(drag.id);
			if (cancelled) {
				rolls[drag.phrase] = drag.before;
				if (byId('phrase').selectedIndex === drag.phrase) {
					drag.before.forEach((on, i) => stamp(i, on));
					describeScore();
				}
			}
		}
		score.addEventListener('pointerup', event => { if (punch?.id === event.pointerId) endPunch(false); });
		for (const type of ['pointercancel', 'lostpointercapture']) {
			score.addEventListener(type, event => { if (punch?.id === event.pointerId) endPunch(); });
		}
		score.addEventListener('click', event => {
			const beat = event.target.closest('.beat');
			if (!beat || event.detail !== 0) return;
			const index = Number(beat.dataset.slot);
			const on = !beat.hasAttribute('data-note');
			stamp(index, on);
			if (on) pluck(Math.floor(index / 8));
			describeScore();
		});

		byId('restore-score').addEventListener('click', () => {
			endPunch();
			const index = byId('phrase').selectedIndex;
			rolls[index] = Array.from(phrases[index].join(''), bit => bit === '1');
			playScore();
		});
		byId('play-score').addEventListener('click', playScore);
		byId('phrase').addEventListener('change', () => { endPunch(); playScore(); });
		byId('sweep').addEventListener('change', playScore);
		byId('spacing').addEventListener('input', event => {
			byId('spacing-value').value = event.target.value + ' ms';
			playScore();
		});

		let frame = 0;
		const reeds = [...scene.querySelectorAll('.note-names span')];
		let currentStep = -1;
		let origin = 0;
		let eighth = 30000 / Number(byId('bpm').value);

		/** Light the current column, retaining the score's underlying voices and notes. */
		function locate(step) {
			if (step === currentStep) return;
			currentStep = step;
			for (const [i, beat] of pads.entries()) {
				const current = i % 8 === step;
				beat.toggleAttribute('data-current', current);
				if (current && beat.hasAttribute('data-note')) pluck(Math.floor(i / 8));
			}
			reeds.forEach((reed, voice) => reed.toggleAttribute('data-struck', step >= 0 && pads[voice * 8 + step].hasAttribute('data-note')));
		}

		/** Advance the visual transport from elapsed musical time even after a dropped frame. */
		function tick(now) {
			locate(Math.floor((now - origin) / eighth) % 8);
			frame = requestAnimationFrame(tick);
		}

		/** Stop the clock when a different scene or browser tab takes over. */
		function stopTransport() {
			cancelAnimationFrame(frame);
			frame = 0;
			locate(-1);
			byId('transport').setAttribute('aria-pressed', 'false');
			byId('transport').textContent = 'Start loop';
		}

		byId('transport').addEventListener('click', () => {
			if (frame) return stopTransport();
			origin = performance.now();
			byId('transport').setAttribute('aria-pressed', 'true');
			byId('transport').textContent = 'Stop loop';
			tick(origin);
		});
		byId('bpm').addEventListener('change', () => {
			const now = performance.now();
			const elapsedSteps = (now - origin) / eighth;
			eighth = 30000 / Number(byId('bpm').value);
			origin = now - elapsedSteps * eighth;
		});
		/** Stop both clocks on page dismissal, including a back-forward cache suspension. */
		function leaveScore() {
			stopTransport();
			endPunch();
			mute();
		}
		document.addEventListener('visibilitychange', () => { if (document.hidden) leaveScore(); });
		window.addEventListener('pagehide', leaveScore);
		return { enter: playScore, leave: leaveScore };
	},

	/** Bind the production card to the overview and monthly detail. */
	produzione: function productionChart(scene, motion) {
		const byId = id => scene.querySelector('#' + id);
		const productionToggle = byId('prod-toggle');

		/** Expand the existing plot and restore keyboard focus when returning to the card. */
		function showProduction(month, inScene) {
			const card = byId('prod-card');
			if (month === card.hasAttribute('data-month')) return;
			card.toggleAttribute('data-month', month);
			productionToggle.setAttribute('aria-expanded', String(month));
			productionToggle.textContent = month ? 'Back' : 'Open details';
			byId('prod-period').textContent = month ? '1–30 November' : '1–7 November';
			byId('prod-end').textContent = month ? '30 Nov' : '7 Nov';
			const breakdown = byId('prod-breakdown');
			breakdown.inert = !month;
			breakdown.setAttribute('aria-hidden', String(!month));
			motion.counter.set(byId('prod-total'), month ? 872 : 144, undefined, { duration: inScene ? 460 : 0, rollNewDigits: true });
			if (inScene) productionToggle.focus({ preventScroll: true });
		}

		productionToggle.addEventListener('click', () => {
			if (location.hash !== '#produzione/mese') {
				history.pushState({ productionDetail: true }, '', '#produzione/mese');
			} else if (history.state?.productionDetail) {
				history.back();
				return;
			} else {
				// A direct detail link has no guaranteed overview entry behind it.
				history.replaceState(null, '', '#produzione');
			}
			syncLocation();
		});
		/** Restore the detail on browser Back or a direct link. */
		function syncLocation() {
			if (!scene.hidden) showProduction(location.hash === '#produzione/mese', true);
		}
		window.addEventListener('popstate', syncLocation);
		window.addEventListener('hashchange', syncLocation);
		return { enter() { showProduction(location.hash === '#produzione/mese', false); } };
	},
};
