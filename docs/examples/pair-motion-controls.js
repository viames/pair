/** Bind the playground to the public JS helper and the standalone CSS controls. */
(() => {
	'use strict';
	const byId = id => document.getElementById(id);
	const variant = byId('variant');
	const duration = byId('duration');
	const amount = byId('amount');
	const curve = byId('curve');
	const dialog = byId('dialog');
	const notice = byId('notice');
	const switchLabel = byId('switch-label');
	const button = byId('press');
	const samples = [...document.querySelectorAll('.sample')];
	const families = {
		button: { variants: { press: 'Press', lift: 'Lift', tilt: 'Tilt', elastic: 'Elastic rebound', flick: 'Sideways flick' }, duration: 240 },
		switch: { variants: { slide: 'Slide', spring: 'Spring', roll: 'Rotation', liquid: 'Fluid stretch', relay: 'Relay' }, duration: 220 },
		dialog: { variants: { lift: 'Lift', zoom: 'Zoom', fold: '3D fold', iris: 'Iris', sheet: 'Bottom sheet' }, duration: 300 },
		notification: { variants: { slide: 'Slide in', drop: 'Drop', pop: 'Pop', unroll: 'Unroll', fan: 'Fan out' }, duration: 280 },
	};
	const settings = new Map();
	let family = 'button';
	let saves = 0;
	const prints = [
		{ file: 'lago', caption: 'The Lake Line' },
		{ file: 'posta', caption: 'Last Collection' },
		{ file: 'studio', caption: 'Recording Studio' }
	];
	let printIndex = 0;

	/** Give the directional presets an object that can actually rise or move sideways. */
	function showPrint(animate) {
		const print = prints[printIndex];
		const image = document.createElement('img');
		image.src = 'atelier/' + print.file + '.webp';
		image.alt = print.caption;
		if (animate) image.dataset.pairMotionAppear = variant.value === 'lift' ? 'rise' : 'glide';
		const caption = document.createElement('figcaption');
		caption.textContent = print.caption;
		byId('prints').replaceChildren(image, caption);
	}

	/** Share the exact public options between activation and its code example. */
	function buttonOptions() {
		return { effect: variant.value, duration: duration.valueAsNumber, strength: amount.valueAsNumber, easing: curve.value };
	}

	/** Choose the one amplitude parameter that actually affects the selected variant. */
	function amplitude() {
		if (family === 'button') return { label: 'Strength', min: 0, max: 2, step: .1, value: 1, unit: '×' };
		if (family === 'switch') return { label: 'Travel', min: 8, max: 40, step: 1, value: 20, unit: 'px', token: 'switch-travel' };
		if (variant.value === 'iris') return { label: 'Horizontal origin', min: 0, max: 100, step: 1, value: 50, unit: '%', token: 'control-focus' };
		if (['fold', 'unroll', 'fan'].includes(variant.value)) return { label: 'Starting angle', min: -75, max: 75, step: 1, value: variant.value === 'fan' ? -12 : -35, unit: 'deg', token: 'control-angle' };
		if (['zoom', 'pop'].includes(variant.value)) return { label: 'Starting scale', min: .6, max: 1.2, step: .01, value: .86, unit: '', token: 'control-scale' };
		return { label: 'Distance', min: 0, max: 64, step: 1, value: 24, unit: 'px', token: 'control-distance' };
	}

	/** Use identical settings for the sample, its labels and the reusable snippet. */
	function update() {
		const spec = amplitude();
		const effect = variant.value;
		const value = amount.value + spec.unit;
		const timing = duration.value + 'ms';
		settings.set(family + '/' + effect, { duration: duration.value, amount: amount.value, curve: curve.value });
		byId('duration-value').value = timing;
		byId('amount-value').value = value;
		byId('amount-label').textContent = spec.label;
		amount.setAttribute('aria-valuetext', value || amount.value);
		duration.setAttribute('aria-valuetext', timing);
		byId('curve-label').hidden = family === 'switch';
		const code = byId('code');
		if (family === 'button') {
			code.textContent = '<button type="button" id="action">' + button.textContent + '</button>\n<script>\n' +
				"const button = document.getElementById('action');\nbutton.addEventListener('click', () => {\n  PairMotion.button.press(button, " +
				JSON.stringify(buttonOptions()) + ");\n});\n</script>";
			return;
		}
		const target = family === 'switch' ? switchLabel : family === 'dialog' ? dialog : notice;
		const attribute = 'data-pair-motion-' + family;
		target.setAttribute(attribute, effect);
		const css = { '--pair-motion-control-duration': timing, ['--pair-motion-' + spec.token]: value };
		if (family !== 'switch') css['--pair-motion-control-easing'] = curve.value;
		for (const [property, val] of Object.entries(css)) target.style.setProperty(property, val);

		const styles = Object.entries(css).map(([key, val]) => '  ' + key + ': ' + val + ';').join('\n');
		const marker = attribute + '="' + effect + '"';
		let usage;
		if (family === 'switch') usage = '<label ' + marker + '>\n  <input type="checkbox" role="switch">\n  <span data-pair-motion-track aria-hidden="true"></span>\n  Switch on the lightbox\n</label>';
		else if (family === 'dialog') usage = '<button type="button" id="open-summary">' + byId('open-dialog').textContent + '</button>\n' +
			'<dialog id="summary" ' + marker + ' aria-label="' + byId('dialog-title').textContent + '">\n  <form method="dialog"><button autofocus>Close</button></form>\n</dialog>\n' +
			"<script>\ndocument.getElementById('open-summary').addEventListener('click', () => {\n  document.getElementById('summary').showModal();\n});\n</script>";
		else usage = '<button type="button" id="toggle-notice">Show / hide</button>\n<div id="report-notice" ' + marker + ' hidden inert>Report ready</div>\n' +
			"<script>\nconst notice = document.getElementById('report-notice');\ndocument.getElementById('toggle-notice').addEventListener('click', () => {\n  const visible = notice.hidden;\n  notice.inert = !visible;\n  notice.hidden = !visible;\n});\n</script>";
		code.textContent = '<style>\n[' + marker + '] {\n' + styles + '\n}\n</style>\n\n' + usage;
	}

	/** Restore values per preset, including switched units and range bounds. */
	function loadVariant() {
		const spec = amplitude();
		const saved = settings.get(family + '/' + variant.value);
		if (family === 'button') {
			button.textContent = variant.value === 'lift' ? 'Lift a print' : variant.value === 'flick' ? 'Browse prints →' : 'Stamp the proof';
			byId('saved').textContent = '';
			showPrint(false);
		} else if (family === 'dialog') {
			const story = variant.value === 'iris';
			byId('open-dialog').textContent = story ? 'Reveal photograph' : 'Open proof';
			byId('dialog-photo').hidden = false;
			byId('dialog-title').textContent = 'The Lake Line';
			byId('dialog-copy').textContent = 'Colour proof · Landscape series · Square format';
		}
		amount.min = spec.min;
		amount.max = spec.max;
		amount.step = spec.step;
		amount.value = saved?.amount ?? spec.value;
		duration.value = saved?.duration ?? families[family].duration;
		curve.value = saved?.curve ?? 'ease-out';
		update();
	}

	/** Switch panels while keeping the native control states and the selected variants. */
	function showFamily(next) {
		families[family].selected = variant.value || undefined;
		family = next;
		for (const sample of samples) sample.hidden = sample.dataset.family !== family;
		const config = families[family];
		variant.replaceChildren(...Object.entries(config.variants).map(([id, text]) => new Option(text, id)));
		if (config.selected) variant.value = config.selected;
		loadVariant();
	}

	/** Dismiss immediately for interaction and keep live announcements separate from controls. */
	function setNotice(visible) {
		if (!visible && notice.contains(document.activeElement)) byId('show-notice').focus();
		notice.inert = !visible;
		notice.hidden = !visible;
		byId('announcement').textContent = visible ? 'Your print is ready to download.' : '';
		byId('show-notice').textContent = visible ? 'Dismiss notification' : 'Prepare print';
	}

	byId('families').addEventListener('change', event => showFamily(event.target.value));
	variant.addEventListener('change', loadVariant);
	for (const control of [duration, amount, curve]) control.addEventListener('input', update);
	button.addEventListener('click', () => {
		PairMotion.button.press(button, buttonOptions());
		if (!['lift', 'flick'].includes(variant.value)) {
			const stamp = document.createElement('span');
			stamp.className = 'proof-stamp';
			stamp.textContent = 'Approved · ' + String(saves + 1).padStart(2, '0');
			byId('prints').querySelector('.proof-stamp')?.remove();
			byId('prints').append(stamp);
			byId('saved').textContent = 'Proof stamped · ' + ++saves;
		} else {
			printIndex = (printIndex + 1) % prints.length;
			showPrint(true);
			byId('saved').textContent = prints[printIndex].caption;
		}
	});
	byId('open-dialog').addEventListener('click', () => dialog.showModal());
	byId('show-notice').addEventListener('click', () => setNotice(notice.hidden));
	byId('dismiss').addEventListener('click', () => setNotice(false));
	showFamily(document.querySelector('input[name="family"]:checked').value);
})();
