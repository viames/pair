/** Compose ticket entrances and prices with immediate, repeatable activation feedback. */
(() => {
	'use strict';
	const motion = window.PairMotion;
	const ticket = document.getElementById('ticket');
	const price = document.getElementById('price');
	const fare = document.getElementById('fare');
	const favorite = document.getElementById('favorite');
	const reserve = document.getElementById('reserve');
	const status = document.getElementById('status');
	const coupon = document.getElementById('coupon');
	const burstLayer = reserve.querySelector('[data-pair-motion-burst]');
	const controls = document.querySelector('aside');

	/** Play the selected burst at the control without changing its focus or label. */
	function burstAt(button) {
		motion.effect.burst(button.querySelector('[data-pair-motion-burst]'), {
			shape: controls.querySelector('#shape').value,
			count: controls.querySelector('#count').value,
			distance: controls.querySelector('#distance').value,
			duration: controls.querySelector('#duration').value
		});
	}

	/** Recompose the ticket while keeping its controls immediately usable. */
	function enter() {
		motion.page.enter(ticket, { effect: 'lift', distance: 12, duration: 350, stagger: 65 });
		motion.counter.enter(price, { duration: 540, stagger: 40 });
	}

	for (const output of controls.querySelectorAll('output')) {
		const input = document.getElementById(output.htmlFor[0]);
		input.addEventListener('input', () => { output.value = input.value; });
	}
	/** Drive paper travel and ink timing independently of decorative particle settings. */
	function calibrateTicket() {
		coupon.style.setProperty('--paper-travel', document.getElementById('travel').value + '%');
		coupon.style.setProperty('--stamp-delay', document.getElementById('stamp-delay').value + 'ms');
	}
	for (const id of ['travel', 'stamp-delay']) document.getElementById(id).addEventListener('input', calibrateTicket);
	calibrateTicket();
	favorite.addEventListener('click', () => {
		const saved = favorite.getAttribute('aria-pressed') !== 'true';
		favorite.setAttribute('aria-pressed', String(saved));
		document.getElementById('heart').textContent = saved ? '♥' : '♡';
		motion.button.press(favorite, { effect: 'elastic' });
		if (saved) burstAt(favorite);
		else motion.effect.burst(favorite.querySelector('[data-pair-motion-burst]'), { count: 0 });
	});
	fare.addEventListener('change', () => {
		motion.counter.set(price, fare.value, undefined, { duration: 440, stagger: 30 });
		coupon.inert = true;
		reserve.setAttribute('aria-expanded', 'false');
		reserve.replaceChildren('Issue ticket', burstLayer);
		status.textContent = '';
	});
	reserve.addEventListener('click', () => {
		const issued = coupon.inert;
		coupon.inert = !issued;
		reserve.setAttribute('aria-expanded', String(issued));
		reserve.replaceChildren(issued ? 'Stow ticket' : 'Issue ticket', burstLayer);
		if (!issued) {
			status.textContent = 'Ticket stowed.';
			return;
		}
		document.getElementById('coupon-fare').textContent = fare.selectedOptions[0].textContent + ' · €' + fare.value;
		status.textContent = 'Demo ticket confirmed · €' + fare.value;
		motion.button.press(reserve);
		burstAt(reserve);
	});
	document.getElementById('replay').addEventListener('click', enter);
	enter();
})();
