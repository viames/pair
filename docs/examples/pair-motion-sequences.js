/** Compose independent PairMotion primitives around three native, repeatable actions. */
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

	/** Reveal only the selected scene and settle any offscreen reading or entrance. */
	function selectScene() {
		const next = scenes.find(scene => '#' + scene.id === location.hash) ?? scenes[0];
		if (next === active) return;
		if (active) motion.page.cancel(active);
		motion.text.finish(byId('reading'));
		motion.text.finish(byId('queue-status'));
		if (dialog.open) dialog.close();
		active = next;
		for (const scene of scenes) scene.hidden = scene !== next;
		for (const link of links) {
			if (link.hash === '#' + next.id) link.setAttribute('aria-current', 'page');
			else link.removeAttribute('aria-current');
		}
		motion.page.enter(next, { effect: 'lift', sequence: 'edges', duration: 320, distance: 10, stagger: 65 });
	}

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
	selectScene();
})();
