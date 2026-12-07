/** Demonstrate an in-memory cart and a delivery route without sending an order. */
(() => {
	'use strict';
	const motion = window.PairMotion;
	const byId = id => document.getElementById(id);
	const money = new Intl.NumberFormat('en-GB', { style: 'currency', currency: 'EUR' });
	const products = [
		{ name: 'Rosemary focaccia', photo: 'forno/focaccia.webp', description: 'A soft slice with crisp edges, fresh rosemary, coarse sea salt and extra virgin olive oil.', cents: 450, quantity: 0 },
		{ name: 'Olive loaf', photo: 'forno/pane.webp', description: 'A golden crust and a soft crumb studded with black olives.', cents: 580, quantity: 0 },
		{ name: 'Honey cornetto', photo: 'forno/cornetto.webp', description: 'Flaky butter pastry with wildflower honey and a lightly caramelised crust.', cents: 230, quantity: 0 }
	];
	const stages = [
		{ fraction: 0, message: 'At the bakery · Preparing your order' },
		{ fraction: .38, message: 'On the road · The courier has left the bakery' },
		{ fraction: .81, message: 'Almost there · On the final stretch' },
		{ fraction: 1, message: 'Delivered · Route complete' }
	];
	let stage = 0;
	const detail = byId('product-detail');
	const handle = detail.querySelector('.sheet-head');
	let drag = null;
	const reduced = matchMedia('(prefers-reduced-motion: reduce)');
	const parcel = byId('parcel');
	let flight;
	let lastAddition = -Infinity;

	/** Stop an obsolete transfer before the next tap or a viewport change. */
	function stopFlight() {
		flight?.cancel();
		flight = null;
		parcel.hidden = true;
	}
	window.addEventListener('scroll', stopFlight, { passive: true });
	window.addEventListener('resize', stopFlight);
	reduced.addEventListener('change', stopFlight);

	/** Toss a copy of the product photo into the bag along a shallow quadratic arc. */
	function deliverPhoto(photo) {
		const now = performance.now();
		const repeated = now - lastAddition < 360;
		lastAddition = now;
		if (flight || repeated) return;
		if (reduced.matches || !parcel.animate) return;
		const start = photo.getBoundingClientRect();
		const bag = byId('bag');
		const end = bag.getBoundingClientRect();
		if (start.bottom < 0 || end.top >= window.innerHeight) return;
		parcel.src = photo.src;
		parcel.hidden = false;
		const half = parcel.offsetWidth / 2;
		const x = start.left + start.width / 2 - half;
		const y = start.top + start.height / 2 - half;
		const dx = end.left + end.width / 2 - half - x;
		const dy = end.top + end.height / 2 - half - y;
		const frames = [];
		for (let i = 0; i <= 16; i++) {
			const t = i / 16;
			const arc = 4 * t * (1 - t);
			frames.push({ transform: 'translate(' + (x + dx * t + arc * 46) + 'px,' +
				(y + dy * t - arc * 48) + 'px) rotate(' + (arc * 14) + 'deg) scale(' + (1 - .82 * t) + ')',
				opacity: t < .85 ? 1 : (1 - t) / .15 });
		}
		flight = parcel.animate(frames, { duration: 530, easing: 'cubic-bezier(.32,.05,.4,1)' });
		flight.onfinish = event => {
			if (flight !== event.target) return;
			stopFlight();
			motion.button.press(bag, { effect: 'elastic', strength: 1.4, duration: 300 });
		};
	}

	const hero = byId('detail-photo');
	const movingPhoto = byId('moving-photo');
	const sheet = detail.querySelector('.product-sheet');
	let thumb, source, destination;
	let reveal = 1;
	let pull = 0;
	let goal = 1;
	let frame = 0;

	/** Measure both crops in viewport coordinates, discounting the sheet's current translation. */
	function measurePhotos() {
		source = thumb.getBoundingClientRect();
		const rect = hero.getBoundingClientRect();
		destination = { left: rect.left, top: rect.top - pull, width: rect.width, height: rect.height };
	}

	/** Let the same progress drive the native sheet, backdrop and undistorted photo crop. */
	function paintPhoto(progress) {
		reveal = progress;
		pull = reduced.matches ? 0 : (1 - progress) * Math.min(sheet.offsetHeight * .7, 300);
		detail.style.setProperty('--reveal', reduced.matches ? 1 : progress);
		detail.style.setProperty('--pull', pull + 'px');
		const moving = !reduced.matches && progress < 1;
		hero.style.visibility = moving ? 'hidden' : '';
		movingPhoto.hidden = !moving;
		if (!moving) return;
		const mix = key => source[key] + (destination[key] - source[key]) * progress;
		movingPhoto.style.transform = 'translate(' + mix('left') + 'px,' + mix('top') + 'px)';
		movingPhoto.style.width = mix('width') + 'px';
		movingPhoto.style.height = mix('height') + 'px';
	}

	/** Settle from the current gesture position; a new gesture can take over mid-flight. */
	function settlePhoto(target) {
		cancelAnimationFrame(frame);
		goal = target;
		const start = reveal;
		const began = performance.now();
		const duration = reduced.matches ? 0 : (target ? 380 : 290) * Math.abs(target - start);
		function tick(now) {
			const t = duration ? Math.min(1, (now - began) / duration) : 1;
			paintPhoto(start + (target - start) * (1 - (1 - t) ** 3));
			if (t < 1) frame = requestAnimationFrame(tick);
			else if (!target && detail.open) {
				thumb.style.visibility = '';
				detail.close();
			}
		}
		tick(began);
	}

	/** Reset capture before releasing it so lostpointercapture cannot reverse a dismissal. */
	function releaseDrag() {
		const pointer = drag?.pointer;
		drag = null;
		if (pointer != null && handle.hasPointerCapture(pointer)) handle.releasePointerCapture(pointer);
	}

	handle.addEventListener('pointerdown', event => {
		if (!event.isPrimary || event.button !== 0 || drag || !goal) return;
		cancelAnimationFrame(frame);
		measurePhotos();
		drag = { pointer: event.pointerId, y: event.clientY, start: reveal, travel: Math.min(320, sheet.offsetHeight * .72) };
		handle.setPointerCapture(event.pointerId);
	});
	handle.addEventListener('pointermove', event => {
		if (event.pointerId !== drag?.pointer) return;
		paintPhoto(Math.max(0, Math.min(1, drag.start - (event.clientY - drag.y) / drag.travel)));
	});
	handle.addEventListener('pointerup', event => {
		if (event.pointerId !== drag?.pointer) return;
		const dismiss = event.clientY - drag.y >= Math.min(80, drag.travel * .35);
		releaseDrag();
		settlePhoto(dismiss ? 0 : 1);
	});
	for (const type of ['pointercancel', 'lostpointercapture']) {
		handle.addEventListener(type, event => {
			if (event.pointerId !== drag?.pointer) return;
			releaseDrag();
			settlePhoto(1);
		});
	}
	function closeProduct() {
		releaseDrag();
		measurePhotos();
		settlePhoto(0);
	}
	detail.addEventListener('cancel', event => {
		event.preventDefault();
		closeProduct();
	});
	detail.addEventListener('close', () => {
		if (detail.open) return;
		cancelAnimationFrame(frame);
		releaseDrag();
		thumb.style.visibility = '';
		movingPhoto.hidden = true;
	});
	function refreshGeometry() {
		if (!detail.open) return;
		measurePhotos();
		paintPhoto(reveal);
	}
	window.addEventListener('resize', refreshGeometry);
	sheet.addEventListener('scroll', refreshGeometry, { passive: true });
	reduced.addEventListener('change', () => {
		if (detail.open) { releaseDrag(); settlePhoto(goal); }
	});
	byId('product-close').addEventListener('click', closeProduct);

	/** Sum integer cents before formatting the display price. */
	function total() {
		return money.format(products.reduce((sum, item) => sum + item.quantity * item.cents, 0) / 100);
	}

	/** Render a native stepper whose buttons retain their identity across quantity changes. */
	function addRow(product) {
		const row = document.createElement('li');
		row.setAttribute('data-pair-motion-enter', '');
		row.innerHTML = '<button type="button" class="product-link" aria-haspopup="dialog" aria-controls="product-detail"><img alt=""><span><strong></strong><small></small></span></button>' +
			'<span data-pair-motion-stepper><button type="button" disabled>−</button><output><span data-pair-motion-counter><span data-pair-motion-value>0</span></span></output><button type="button">+</button></span>';
		const photo = row.querySelector('img');
		photo.src = product.photo;
		row.querySelector('strong').textContent = product.name;
		row.querySelector('small').textContent = money.format(product.cents / 100);
		const [open, less, more] = row.querySelectorAll('button');
		const output = row.querySelector('output');
		less.setAttribute('aria-label', 'Remove one: ' + product.name);
		more.setAttribute('aria-label', 'Add one: ' + product.name);
		output.setAttribute('aria-label', 'Quantity: ' + product.name);
		/** Update the selected item and cart summary synchronously. */
		function change(delta, button) {
			product.quantity += delta;
			motion.counter.set(output.firstElementChild, product.quantity, undefined, { duration: 310 });
			less.disabled = product.quantity === 0;
			if (less.disabled && document.activeElement === less) more.focus();
			motion.button.press(button, { effect: 'press', strength: .65, duration: 130 });
			const pieces = products.reduce((sum, item) => sum + item.quantity, 0);
			byId('pieces').textContent = pieces + (pieces === 1 ? ' item' : ' items');
			byId('bar').hidden = !pieces;
			motion.counter.set(byId('total'), total(), undefined, { duration: 420, stagger: 19, rollNewDigits: true, easing: 'ease-in-out' });
			if (delta > 0 && !detail.open) deliverPhoto(photo);
			else stopFlight();
		}
		less.addEventListener('click', () => change(-1, less));
		more.addEventListener('click', () => change(1, more));
		open.addEventListener('click', () => {
			stopFlight();
			thumb = photo;
			hero.src = movingPhoto.src = product.photo;
			byId('product-title').textContent = product.name;
			byId('product-description').textContent = product.description;
			byId('product-price').textContent = money.format(product.cents / 100);
			const count = byId('detail-count');
			const add = byId('product-add');
			motion.counter.set(count, product.quantity, undefined, { duration: 0 });
			add.onclick = () => {
				change(1, add);
				motion.counter.set(count, product.quantity, undefined, { duration: 320 });
			};
			open.focus({ preventScroll: true });
			detail.style.setProperty('--pull', '0px');
			pull = 0;
			detail.showModal();
			measurePhotos();
			thumb.style.visibility = 'hidden';
			paintPhoto(0);
			settlePhoto(1);
		});
		byId('menu-list').append(row);
	}
	products.forEach(addRow);
	motion.page.enter(byId('menu'), { origin: 'start', distance: 16, stagger: 65, duration: 360 });

	byId('open-cart').addEventListener('click', () => {
		stopFlight();
		byId('receipt').replaceChildren();
		for (const product of products.filter(item => item.quantity)) {
			const line = document.createElement('li');
			const amount = document.createElement('strong');
			amount.textContent = money.format(product.quantity * product.cents / 100);
			line.append(product.quantity + ' × ' + product.name, amount);
			byId('receipt').append(line);
		}
		byId('receipt-total').textContent = 'Total ' + total();
		byId('cart').showModal();
	});
	byId('close-cart').addEventListener('click', () => byId('cart').close());

	/** Update the accessible status immediately while the marker catches up. */
	function setStage(index) {
		const arrived = index === stages.length - 1 && stage !== index;
		stage = index;
		const current = stages[index];
		byId('tracking').querySelectorAll('ol li').forEach((step, i) => {
			if (i === index) step.setAttribute('aria-current', 'step');
			else step.removeAttribute('aria-current');
		});
		byId('delivery-status').textContent = current.message;
		motion.effect.fade(byId('delivery-status'));
		motion.effect.burst(byId('delivery-finish').querySelector('[data-pair-motion-burst]'),
			{ shape: 'fountain', distance: 33, count: arrived ? 10 : 0 });
		byId('next').disabled = index === stages.length - 1;
		if (byId('next').disabled && document.activeElement === byId('next')) byId('restart').focus();
		motion.path.track(byId('marker'), byId('route'), current.fraction, {
			duration: byId('duration').value, easing: byId('easing').value
		});
	}
	byId('simulate').addEventListener('click', () => {
		byId('cart').close();
		byId('menu').hidden = true;
		byId('tracking').hidden = false;
		motion.path.track(byId('marker'), byId('route'), 0, { duration: 0 });
		setStage(0);
		motion.path.draw(byId('route'), { duration: Number(byId('duration').value) });
		byId('tracking-title').focus();
	});
	byId('next').addEventListener('click', () => setStage(Math.min(stage + 1, stages.length - 1)));
	byId('restart').addEventListener('click', () => setStage(0));
	byId('back').addEventListener('click', () => {
		byId('tracking').hidden = true;
		byId('menu').hidden = false;
		byId('open-cart').focus();
	});
})();
