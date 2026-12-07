/** Print the selected service on the slip while native radios retain keyboard focus. */
(() => {
	'use strict';
	const services = {
		pickup: ['Counter collection', 'Today · at the counter', 'COL', 'Free'],
		courier: ['Standard post', 'In 2–3 days · home delivery', 'STD', '€4.90'],
		express: ['Express courier', 'Tomorrow · home delivery', 'EXP', '€8.50']
	};
	const byId = id => document.getElementById(id);
	const stamp = byId('post-mark');
	let impression;
	/** Synchronize restored radio values too, without replaying the stamp on a tracking change. */
	function printSlip(event) {
		const service = document.querySelector('[name="delivery"]:checked').value;
		const [name, arrival, mark, cost] = services[service];
		byId('service-name').textContent = name;
		byId('arrival').textContent = arrival;
		byId('post-cost').textContent = cost;
		stamp.textContent = mark;
		byId('reference').textContent = byId('generate').checked ? 'New · PM 0084' : 'Linked · PM 0042';
		if (event?.target.name === 'delivery' && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
			impression?.cancel();
			impression = stamp.animate([{ opacity: 0, scale: '1.28', rotate: '-6deg' }, { opacity: 1, scale: '1', rotate: '0deg' }], { duration: 260, easing: 'ease-out' });
		}
	}
	document.querySelectorAll('[data-pair-motion-selection]').forEach(group => window.PairMotion?.selection.mount(group));
	document.querySelector('.postal-form').addEventListener('change', printSlip);
	window.addEventListener('pageshow', printSlip);
	printSlip();
})();
