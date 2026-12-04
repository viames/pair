/** Compose independent PairMotion primitives around native, repeatable actions. */
(() => {
	'use strict';
	const motion = window.PairMotion;
	if (!motion) return;
	const byId = id => document.getElementById(id);
	const scenes = [...document.querySelectorAll('.scene')];
	const links = [...document.querySelectorAll('.views a')];
	const speed = byId('speed');
	const dialog = byId('save-dialog');
	const queue = byId('jobs');
	const arrival = [...queue.children];
	const priority = [...arrival].sort((a, b) => Number(a.dataset.priority) - Number(b.dataset.priority));
	const rows = [...document.querySelectorAll('.bar-row')];
	const reports = [
		{ counts: [68, 42, 32], note: 'Il Nord guida le consegne.' },
		{ counts: [54, 79, 48], note: 'Il Centro passa in testa con 79 consegne.' },
		{ counts: [74, 57, 86], note: 'Il Sud chiude il trimestre al primo posto.' },
	];
	let revision = 1;
	let active;
	let wave;
	let meterRuns = [];
	let mixRun = 0;

	/** Reveal only the selected scene and settle any offscreen reading or entrance. */
	function selectScene() {
		const month = location.hash === '#produzione/mese';
		const next = month ? byId('produzione') : scenes.find(scene => '#' + scene.id === location.hash) ?? scenes[0];
		if (next.id === 'produzione') showProduction(month, active === next);
		if (next === active) return;
		// Match the round instruments before hiding the old scene, including on browser Back.
		const source = active?.querySelector('[data-instrument-face]');
		const target = next.querySelector('[data-instrument-face]');
		const from = target && motion.element.capture(source);
		if (active) {
			motion.page.cancel(active);
			wave?.cancel();
			for (const animation of meterRuns) animation?.cancel();
			mixRun++;
			for (const note of active.querySelectorAll('[role="status"]')) motion.text.finish(note);
		}
		if (dialog.open) dialog.close();
		active = next;
		for (const scene of scenes) scene.hidden = scene !== next;
		for (const link of links) {
			if (link.hash === '#' + next.id) link.setAttribute('aria-current', 'page');
			else link.removeAttribute('aria-current');
		}
		if (next.id === 'studio') enterMix();
		else if (next.id === 'partitura') playScore();
		else motion.page.enter(next, { effect: 'lift', sequence: 'edges', duration: 320, distance: 10, stagger: 65 });
		if (from) motion.element.enter(target, from, { distance: 280, duration: 410, easing: 'ease-in-out' });
	}

	const productionToggle = byId('prod-toggle');

	/** Expand the existing plot and restore keyboard focus when returning to the card. */
	function showProduction(month, inScene) {
		const card = byId('prod-card');
		if (month === card.hasAttribute('data-month')) return;
		card.toggleAttribute('data-month', month);
		productionToggle.setAttribute('aria-expanded', String(month));
		productionToggle.textContent = month ? 'Indietro' : 'Apri dettaglio';
		byId('prod-period').textContent = month ? '1–30 novembre' : '1–7 novembre';
		byId('prod-end').textContent = month ? '30 nov' : '7 nov';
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
		selectScene();
	});

	for (const link of links) {
		link.addEventListener('click', event => {
			if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
			event.preventDefault();
			if (location.hash !== link.hash) history.pushState(null, '', link.hash);
			selectScene();
		});
	}
	window.addEventListener('hashchange', selectScene);
	window.addEventListener('popstate', selectScene);
	/** Scale all nested effects together, including the report's bar delays. */
	function setTempo() {
		document.documentElement.style.setProperty('--pair-motion-duration-factor', speed.value);
	}
	speed.addEventListener('change', setTempo);
	setTempo();

	byId('review').addEventListener('click', event => {
		motion.button.press(event.currentTarget, { effect: 'flick', duration: 360 });
		dialog.showModal();
	});
	/** Commit only the confirmed revision, even after cancelling or reopening the dialog. */
	dialog.querySelector('form').addEventListener('submit', event => {
		if (event.submitter?.value !== 'save') return;
		const value = String(++revision).padStart(2, '0');
		motion.counter.set(byId('revision'), value, undefined, { duration: 500, rollNewDigits: true });
		motion.effect.highlight(byId('revision').closest('article'), { mode: 'duotone', color: '#f6d59c', accent: '#d4e8dc', duration: 740 });
		const receipt = byId('save-notice');
		const next = receipt.cloneNode(false);
		next.hidden = false;
		next.textContent = 'Revisione ' + value + ' salvata';
		receipt.replaceWith(next);
	});

	/** Move the original rows and emphasize the job now at the head of the queue. */
	byId('sort').addEventListener('change', event => {
		const sorted = event.target.checked;
		const ordered = sorted ? priority : arrival;
		motion.page.cancel(byId('priorita'));
		motion.layout.update(queue, () => {
			queue.replaceChildren(...ordered);
			ordered.forEach((row, i) => { row.querySelector('.rank').textContent = String(i + 1).padStart(2, '0'); });
		}, { duration: 460, easing: 'ease-in-out' });
		motion.effect.highlight(ordered[0], { mode: 'pulse', color: '#abdcc3', duration: 650, peak: .55 });
		const status = byId('queue-status');
		status.textContent = sorted ? 'Torino passa al primo posto. Segue Bari.' : 'Ripristinato l’ordine di arrivo. Roma torna al primo posto.';
		motion.text.write(status, { unit: 'word', duration: 560, pauseWeight: 2 });
	});

	/** Commit a consistent snapshot and animate the total, each regional bar and its caption. */
	function drawReport() {
		const report = reports[byId('period').selectedIndex];
		for (const [i, row] of rows.entries()) {
			const root = row.querySelector('[data-pair-motion-progress]');
			const previous = motion.progress.capture(root);
			motion.progress.set(root, report.counts[i], 100, previous);
			row.lastElementChild.textContent = report.counts[i];
		}
		const total = report.counts.reduce((sum, count) => sum + count, 0);
		motion.counter.set(byId('volume'), total, undefined, { duration: 540, stagger: 36, rollNewDigits: true });
		const caption = byId('reading');
		caption.textContent = report.note;
		motion.text.write(caption, { unit: 'word', duration: 660 });
	}
	byId('period').addEventListener('change', drawReport);
	const mixes = [
		{ levels: [74, 52, 38], tempo: 96, contour: [32, 46, 40, 50, 42, 60], note: 'Voce in primo piano.' },
		{ levels: [87, 65, 92], tempo: 128, contour: [14, 52, 20, 49, 18, 35], note: 'Batteria in primo piano.' },
		{ levels: [53, 81, 60], tempo: 112, contour: [50, 28, 44, 22, 40, 25], note: 'Basso in primo piano.' }
	];
	const rings = [...byId('studio').querySelectorAll('circle[pathLength]')];
	const channelValues = [...byId('studio').querySelectorAll('dd')];

	/** Stage the waveform at its first frame until its card is ready. */
	function traceMix(after) {
		wave = motion.path.draw(byId('envelope'), { duration: 620, easing: 'ease-in-out', after });
	}

	/** Release secondary effects when their own card is ready, even on rapid replay. */
	function enterMix() {
		const run = ++mixRun;
		const studio = byId('studio');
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
		const levels = mixes[byId('session').selectedIndex].levels;
		meterRuns = rings.map((ring, i) => motion.path.draw(ring, {
			fraction: levels[i] / 100, duration: 560, delay: i * 55, after: meterReady
		}));
		motion.counter.enter(byId('tempo-value'), { after: motion.page.ready(studio, byId('tempo-value'), { phase: 'reveal' }) });
	}

	/** Commit labels and geometry at once so another session can interrupt the current motion. */
	function selectMix() {
		mixRun++;
		motion.page.cancel(byId('studio'));
		for (const animation of meterRuns) animation?.cancel();
		const mix = mixes[byId('session').selectedIndex];
		mix.levels.forEach((level, i) => {
			rings[i].setAttribute('stroke-dashoffset', 100 - level);
			channelValues[i].textContent = level + '%';
		});
		// Horizontal tangents keep the curve within the plotted sample range.
		const samples = [70, ...mix.contour];
		let curve = 'M4 70';
		for (let i = 1; i < samples.length; i++) {
			const x = 4 + i * 47;
			const middle = x - 23.5;
			curve += ' C' + middle + ' ' + samples[i - 1] + ' ' + middle + ' ' + samples[i] + ' ' + x + ' ' + samples[i];
		}
		byId('envelope').setAttribute('d', curve);
		motion.counter.set(byId('tempo-value'), mix.tempo, undefined, { duration: 480, rollNewDigits: true });
		byId('mix-note').textContent = mix.note;
		traceMix();
		motion.text.write(byId('mix-note'), { unit: 'word', duration: 380 });
	}

	byId('session').addEventListener('change', selectMix);
	byId('mix-replay').addEventListener('click', enterMix);
	byId('overlap').addEventListener('input', event => {
		byId('overlap-value').value = event.target.value + '%';
		enterMix();
	});

	const tones = [
		{ name: 'Ambra', note: 'Caldo e rotondo.', color: '#c68a4c', angle: -50 },
		{ name: 'Iris', note: 'Brillante e aperto.', color: '#ad9bdd', angle: 70 },
		{ name: 'Menta', note: 'Nitido e leggero.', color: '#81baa5', angle: 145 }
	];
	/** Keep the native radio selection, dial pointer and text in sync. */
	function tune() {
		const tone = tones[Number(document.querySelector('[name="tone"]:checked').value)];
		const plate = byId('quadrante').querySelector('.dial-plate');
		plate.style.setProperty('--turn', tone.angle * Number(byId('turn').value) + 'deg');
		plate.style.setProperty('--pigment', tone.color);
		byId('tone-name').textContent = tone.name;
		byId('tone-note').textContent = tone.note;
		motion.text.write(byId('tone-note'), { unit: 'word', duration: 320 });
	}
	byId('quadrante').addEventListener('change', tune);

	const phrases = [
		['10001000', '00100010', '01010101'],
		['10010010', '00100100', '11001101'],
		['10001011', '00110011', '01011111']
	];
	const voices = ['#efa875', '#ac9ae1', '#8dc1ad'];
	// Keep every slot in the same grid position as notes enter and leave a phrase.
	for (const color of voices) {
		for (let step = 0; step < 8; step++) {
			const beat = document.createElement('span');
			beat.className = 'beat';
			beat.style.setProperty('--voice', color);
			byId('score').append(beat);
		}
	}

	/** Choreograph only sounding notes, measuring their actual positions on the grid. */
	function playScore() {
		const phrase = byId('phrase');
		const notes = phrases[phrase.selectedIndex].join('');
		for (const [index, beat] of [...byId('score').children].entries()) {
			const sounding = notes[index] === '1';
			beat.toggleAttribute('data-note', sounding);
			beat.toggleAttribute('data-pair-motion-enter', sounding);
		}
		const count = notes.split('1').length - 1;
		byId('score-note').textContent = phrase.selectedOptions[0].textContent + ' · ' + count + ' note su 8 passi';
		motion.page.enter(byId('partitura'), { sequence: byId('sweep').value, effect: 'lift',
			stagger: Number(byId('spacing').value), maxDelay: 400, duration: 320, distance: 9, opacity: .15 });
	}
	byId('play-score').addEventListener('click', playScore);
	byId('phrase').addEventListener('change', playScore);
	byId('sweep').addEventListener('change', playScore);
	byId('spacing').addEventListener('input', event => {
		byId('spacing-value').value = event.target.value + ' ms';
		playScore();
	});
	selectScene();
})();
