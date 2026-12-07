/** Coordinate navigation and shared-element transitions across the examples. */
(() => {
	'use strict';
	const motion = window.PairMotion;
	if (!motion) return;
	const scenes = [...document.querySelectorAll('.scene')];
	const links = [...document.querySelectorAll('.views a')];
	const speed = document.getElementById('speed');
	const mounted = new Map();
	let active;

	for (const scene of scenes) {
		const mount = pairSequenceExamples[scene.id];
		// Capture the authored markup before the instrument adds pads, paths or listeners.
		attachSequenceSource(scene, mount, enterSequence);
		mounted.set(scene, mount(scene, motion));
	}

	/** Enter one scene using its own choreography or the gallery entrance. */
	function enterSequence(scene, controls, motion) {
		controls?.prepare?.();
		if (controls?.enter) controls.enter();
		else {
			motion.page.enter(scene, { effect: 'lift', sequence: 'edges', duration: 320, distance: 10, stagger: 65 });
		}
	}

	/** Match the round instruments before hiding the previous scene. */
	function selectScene() {
		const id = location.hash.slice(1).split('/')[0];
		const next = scenes.find(scene => scene.id === id) ?? scenes[0];
		if (next === active) return;
		const target = next.querySelector('[data-instrument-face]');
		const from = target && motion.element.capture(active?.querySelector('[data-instrument-face]'));
		if (active) {
			mounted.get(active)?.leave?.();
			motion.page.cancel(active);
			for (const note of active.querySelectorAll('[role="status"]')) motion.text.finish(note);
		}
		active = next;
		for (const scene of scenes) scene.hidden = scene !== next;
		for (const link of links) {
			if (link.hash === '#' + next.id) link.setAttribute('aria-current', 'page');
			else link.removeAttribute('aria-current');
		}
		enterSequence(next, mounted.get(next), motion);
		if (from) motion.element.enter(target, from, { distance: 280, duration: 410, easing: 'ease-in-out' });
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
	/** Apply the shared playback tempo to scene transitions. */
	function setTempo() {
		document.documentElement.style.setProperty('--pair-motion-duration-factor', speed.value);
	}
	speed.addEventListener('change', setTempo);
	setTempo();

	selectScene();
})();
