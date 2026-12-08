/** Coordinate the wagon, three gauges and route marker from the same manifest. */
(() => {
	'use strict';
	const manifests = [
		['FY / 014', 'Hot-rolled steel', '26.4 t', '#557e74', [84, 68, 92], 0],
		['FY / 028', 'Chilled orchard fruit', '18.7 t', '#b16836', [62, 94, 78], 54],
		['FY / 046', 'Priority mail', '12.8 t', '#6a688c', [43, 82, 88], 118]
	];
	const get = id => document.getElementById(id);
	const motion = window.PairMotion;
	const board = document.querySelector('.board');
	const reduced = matchMedia('(prefers-reduced-motion: reduce)');
	const marker = board.querySelector('.marker');
	const track = board.querySelector('.track');
	const yards = board.querySelector('.yard');
	const exposures = [];
	const stations = [[0, 'Port railhead'], [34, 'East junction'], [76, 'Valley siding'], [118, 'Inland terminal']];
	const distances = manifests.map(manifest => manifest[5]);
	const length = track.getTotalLength();
	const trail = board.querySelector('.travelled');
	trail.setAttribute('d', track.getAttribute('d'));
	const signals = board.querySelector('.signals');
	const scrub = get('distance');
	const advance = get('advance');
	let frame = 0;
	trail.style.strokeDasharray = length;
	for (const [km] of stations) {
		const point = track.getPointAtLength(length * km / 118);
		const signal = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
		signal.setAttribute('cx', point.x);
		signal.setAttribute('cy', point.y);
		signal.setAttribute('r', 4);
		signals.append(signal);
	}

	/** Drive the signal diagram, milepost and scenery from one reversible distance. */
	function locate(km) {
		const fraction = km / 118;
		const whole = Math.floor(km);
		distances[get('shipment').selectedIndex] = km;
		scrub.value = whole;
		get('km').textContent = String(whole).padStart(3, '0');
		const next = stations.find(([stop]) => stop > km);
		const station = stations.find(([stop]) => stop === km);
		const label = station ? station[1] : 'Approaching ' + next[1];
		const caption = label + ' · ' + whole + ' km';
		if (get('position').textContent !== caption) get('position').textContent = caption;
		scrub.setAttribute('aria-valuetext', caption);
		stations.forEach(([stop], i) => signals.children[i].classList.toggle('passed', stop <= km));
		advance.textContent = frame ? 'Stop here' : next ? 'Next signal' : 'Return to port';
		trail.style.strokeDashoffset = length * (1 - fraction);
		yards.style.setProperty('--journey', fraction);
		if (motion) motion.route.set(track.ownerSVGElement, fraction, { duration: 0 });
		else {
			const point = track.getPointAtLength(length * fraction);
			marker.setAttribute('transform', 'translate(' + point.x + ' ' + point.y + ')');
		}
	}

	/** Freeze at the painted distance when the operator takes control. */
	function stop() {
		cancelAnimationFrame(frame);
		frame = 0;
	}

	/** Ease into the next signal, or return to the port at the end of the line. */
	function dispatch() {
		const start = distances[get('shipment').selectedIndex];
		if (frame) { stop(); locate(start); return; }
		const target = stations.find(([km]) => km > start)?.[0] ?? 0;
		if (reduced.matches) { locate(target); return; }
		const began = performance.now();
		const duration = Number(get('duration').value) * 3;
		/** Advance all instruments from the same clock until the selected signal. */
		function tick(now) {
			const t = Math.max(0, Math.min(1, (now - began) / duration));
			frame = t < 1 ? requestAnimationFrame(tick) : 0;
			locate(t === 1 ? target : start + (target - start) * t * t * (3 - 2 * t));
		}
		frame = requestAnimationFrame(tick);
		advance.textContent = 'Stop here';
	}

	advance.addEventListener('click', dispatch);
	scrub.addEventListener('input', () => { stop(); locate(scrub.valueAsNumber); });
	/** A hidden tab or changed motion preference must never advance an unattended train. */
	function suspend() {
		if (frame) { stop(); locate(distances[get('shipment').selectedIndex]); }
	}
	document.addEventListener('visibilitychange', () => { if (document.hidden) suspend(); });
	reduced.addEventListener('change', suspend);

	/** Replace the data immediately; CSS and PairMotion retarget from the current frame. */
	function loadShipment() {
		const [serial, name, weight, paint, levels] = manifests[get('shipment').selectedIndex];
		stop();
		board.querySelector('.cargo b').textContent = serial;
		yards.style.setProperty('--paint', paint);
		get('cargo-name').textContent = name;
		get('weight').textContent = weight;
		board.querySelectorAll('.bars > div').forEach((bar, i) => {
			bar.querySelector('i').style.setProperty('--fill', levels[i] / 100);
			bar.querySelector('output').value = levels[i] + '%';
		});
		locate(distances[get('shipment').selectedIndex]);
	}

	/** Uncover the instrument panels in overlapping passes, keeping the toolbar live. */
	function arrive() {
		for (const animation of exposures.splice(0)) animation.cancel();
		if (reduced.matches) return;
		const duration = Number(get('duration').value);
		motion?.page.enter(board, { effect: 'lift', sequence: 'diagonal', duration: duration * .65, stagger: 55, distance: 9 });
		for (const [i, panel] of [...board.children].entries()) {
			const veil = document.createElement('div');
			veil.className = 'loading-proof';
			veil.setAttribute('aria-hidden', 'true');
			panel.append(veil);
			const animation = veil.animate([{ opacity: 1 }, { opacity: 0 }], { duration: duration * .55, delay: i * 55, fill: 'both', easing: 'ease-in-out' });
			exposures.push(animation);
			animation.finished.then(() => veil.remove(), () => veil.remove());
		}
	}

	get('duration').addEventListener('change', event => board.style.setProperty('--time', event.target.value + 'ms'));
	get('shipment').addEventListener('change', loadShipment);
	get('inspect').addEventListener('click', event => {
		event.currentTarget.setAttribute('aria-pressed', String(yards.classList.toggle('inspected')));
	});
	reduced.addEventListener('change', () => { if (reduced.matches) for (const animation of exposures.splice(0)) animation.cancel(); });
	get('replay').addEventListener('click', arrive);
	loadShipment();
	arrive();
})();
