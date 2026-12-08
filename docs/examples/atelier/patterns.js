/** Portable examples. The runner executes the very function whose single call it displays. */
(() => {
	'use strict';
	const patterns = {
		burst: {
			title: 'Celebrate a completed action',
			html: '<span style="display:inline-block;position:relative">Confirmed<span id="confirmationBurst" data-pair-motion-burst aria-hidden="true"></span></span>',
			actions: [['Replay', () => PairMotion.effect.burst('#confirmationBurst', { shape: 'fountain' })]]
		},
		ticket: {
			title: 'Issue and retract a receipt',
			target: '#receiptButton',
			html: '<button id="receiptButton" type="button" aria-controls="receipt" data-pair-motion-toggle>Receipt</button>\n<div id="receipt" data-pair-motion-panel="ticket" inert><div><p>Order 104 · <strong data-pair-motion-stamp>Paid</strong></p></div></div>',
			actions: [
				['Issue', target => PairMotion.panel.set(target, true)],
				['Retract', target => PairMotion.panel.set(target, false)]
			]
		},
		press: {
			title: 'Give a button tactile feedback',
			html: '<button id="saveButton" type="button" data-pair-motion-press="elastic">Save changes</button>',
			actions: [['Press', () => PairMotion.button.press('#saveButton', { effect: 'elastic' })]]
		},
		counter: {
			title: 'Roll a price into place',
			html: '<p id="quote">Fare <strong data-pair-motion-counter="fare">€38</strong></p>',
			actions: [
				['Return fare', () => PairMotion.update('#quote', { fare: '€64' })],
				['Single fare', () => PairMotion.update('#quote', { fare: '€38' })]
			]
		},
		selection: {
			title: 'Slide between native radio choices',
			html: '<fieldset id="service"><legend>Shipping</legend><div class="pair-motion-choice-group" data-pair-motion-selection data-pair-motion-selection-effect="elastic">\n<div data-pair-motion-item><input id="standardSample" type="radio" name="sample-service" checked><label for="standardSample">Standard</label></div>\n<div data-pair-motion-item><input id="expressSample" type="radio" name="sample-service"><label for="expressSample">Express</label></div>\n</div></fieldset>',
			actions: [['Enable choices', () => PairMotion.mount('#service')]]
		},
		sheet: {
			title: 'Open a detail sheet and drag it down to dismiss',
			html: '<button id="detailsButton" type="button" data-pair-motion-toggle aria-controls="itemSheet">Item details</button>\n<dialog id="itemSheet" data-pair-motion-dialog="sheet" aria-labelledby="itemTitle">\n<h3 id="itemTitle" data-pair-motion-grip>Order details</h3>\n<p>Order 104 · Ready for collection</p>\n<form method="dialog"><button>Close</button></form></dialog>',
			actions: [['Open', () => PairMotion.panel.set('#detailsButton', true)]]
		},
		notice: {
			title: 'Show or dismiss a status notification',
			html: '<button id="noticeButton" type="button" data-pair-motion-toggle aria-controls="exportNotice">Export status</button>\n<p id="exportNotice" data-pair-motion-notification="drop" hidden inert>Your export is ready.</p>',
			actions: [
				['Show', () => PairMotion.panel.set('#noticeButton', true)],
				['Dismiss', () => PairMotion.panel.set('#noticeButton', false)]
			]
		},
		plot: {
			title: 'Expand a trend from overview to detail and back',
			html: '<button id="trendButton" type="button" data-pair-motion-toggle aria-controls="trendPanel">Change time window</button>\n<div id="trendPanel" data-pair-motion-panel="plot">\n<svg data-pair-motion-plot viewBox="0 0 120 40" preserveAspectRatio="none" role="img" aria-label="Order trend">\n<g data-pair-motion-curve><path d="M0 32 Q12 12 23 24 T48 16 T72 20 T100 8 T120 12" fill="none" stroke="currentColor" vector-effect="non-scaling-stroke"/></g></svg>\n<div data-pair-motion-detail inert><div>Monthly order trend</div></div></div>',
			actions: [
				['Expand', () => PairMotion.panel.set('#trendButton', true)],
				['Return', () => PairMotion.panel.set('#trendButton', false)]
			]
		},
		route: {
			title: 'Move a marker along a delivery route',
			html: '<svg id="routePreview" viewBox="0 0 160 42" width="220" role="img" aria-label="Delivery route">\n<path data-pair-motion-line d="M8 32 Q42 32 55 18 T100 18 T152 8" fill="none" stroke="currentColor"/>\n<g data-pair-motion-marker><circle r="4" fill="currentColor"/></g></svg>\n<label>Distance <input type="range" min="0" max="100" value="0" data-pair-motion-scrub aria-controls="routePreview"></label>',
			actions: [
				['Advance', () => PairMotion.route.set('#routePreview', .75)],
				['Return', () => PairMotion.route.set('#routePreview', 0)]
			]
		},
		progress: {
			title: 'Animate progress towards a target',
			html: '<div id="dispatchGoal" data-pair-motion-progress><progress value="30" max="100" aria-label="Dispatch target"></progress></div>',
			actions: [
				['Advance', () => PairMotion.progress.set('#dispatchGoal', 85)],
				['Restart', () => PairMotion.progress.set('#dispatchGoal', 30)]
			]
		},
		feedback: {
			title: 'Confirm a successful save',
			html: '<button id="savedAction" type="button">Save <span data-pair-motion-feedback-icon aria-hidden="true"><span data-pair-motion-idle>↓</span><span data-pair-motion-confirmed hidden>✓</span></span></button>\n<p id="savedMessage" role="status"></p>',
			actions: [['Confirm', () => PairMotion.effect.confirm('#savedAction', { status: '#savedMessage', message: 'Changes saved.' })]]
		},
		emphasis: {
			title: 'Draw attention to updated content',
			html: '<p id="stockUpdate">Stock available for collection</p>',
			actions: [
				['Highlight', () => PairMotion.effect.highlight('#stockUpdate', { mode: 'pulse', color: '#b8deca' })],
				['Fade', () => PairMotion.effect.fade('#stockUpdate')]
			]
		},
		disclosure: {
			title: 'Open or close inline details',
			html: '<details id="invoiceLines" data-pair-motion-disclosure><summary>Invoice details</summary>\n<div data-pair-motion-disclosure-body><p>Delivery included · 3 items</p></div></details>',
			actions: [
				['Expand', () => PairMotion.disclosure.set('#invoiceLines', true)],
				['Collapse', () => PairMotion.disclosure.set('#invoiceLines', false)]
			]
		},
		region: {
			title: 'Replace a step inside a form',
			html: '<div id="checkoutStep" data-pair-motion-region><p data-pair-motion-content>Choose delivery</p></div>',
			actions: [
				['Continue', () => PairMotion.region.replace('#checkoutStep', 'Review your delivery and payment', { direction: 'forward' })],
				['Back', () => PairMotion.region.replace('#checkoutStep', 'Choose delivery', { direction: 'backward' })]
			]
		},
		element: {
			title: 'Carry a label from a card into its detail',
			html: '<small id="previewLabel">Collection point</small><h3 id="detailLabel">Collection point</h3>',
			actions: [['Match position', () => PairMotion.element.enter('#detailLabel', PairMotion.element.capture('#previewLabel'))]]
		},
		switchControl: {
			title: 'Animate a native switch',
			html: '<label data-pair-motion-switch="liquid"><input type="checkbox" role="switch"><span data-pair-motion-track aria-hidden="true"></span> Email updates</label>',
			declaration: 'data-pair-motion-switch="liquid"'
		},
		appearance: {
			title: 'Reveal a newly inserted card',
			html: '<article data-pair-motion-appear="rise">Ready for collection</article>',
			declaration: 'data-pair-motion-appear="rise"'
		},
		stroke: {
			title: 'Trace a chart line on arrival',
			html: '<svg width="200" viewBox="0 0 160 42" role="img" aria-label="Weekly order trend"><path id="orderLine" d="M4 35 Q24 9 44 20 T84 17 T124 10 T156 6" fill="none" stroke="currentColor"/></svg>',
			actions: [['Replay', () => PairMotion.path.draw('#orderLine')]]
		},
		list: {
			title: 'Reorder a live queue',
			html: '<ol id="queuePreview"><li data-pair-motion-key="1">Ready to dispatch</li><li data-pair-motion-key="2">Awaiting collection</li></ol>',
			actions: [
				['Prioritise collection', () => PairMotion.layout.order('#queuePreview', [2, 1])],
				['Restore order', () => PairMotion.layout.order('#queuePreview', [1, 2])]
			]
		},
		text: {
			title: 'Reveal a message word by word',
			html: '<p id="dispatchMessage">Your parcel is ready for collection.</p>',
			actions: [['Replay', () => PairMotion.text.write('#dispatchMessage', { unit: 'word' })]]
		},
		compose: {
			title: 'Compose a group of cards on arrival',
			html: '<div id="summaryCards" data-pair-motion-page><p data-pair-motion-enter>12 orders awaiting dispatch</p><p data-pair-motion-enter>4 ready for collection</p></div>',
			actions: [['Replay', () => PairMotion.page.enter('#summaryCards', { effect: 'lift' })]]
		}
	};

	/** Build the preview only when requested and keep it separate from application data. */
	function addPattern(host, pattern) {
		const liveTarget = pattern === patterns.ticket ? host.dataset.ticketControl : null;
		const target = liveTarget || pattern.target;
		const group = document.createElement('div');
		group.className = 'portable-pattern';
		const title = document.createElement('h3');
		title.textContent = pattern.title;
		group.append(title);
		const details = document.createElement('details');
		const summary = document.createElement('summary');
		summary.textContent = liveTarget ? 'Minimal HTML' : 'Try with minimal HTML';
		details.append(summary);
		const preview = document.createElement('div');
		preview.className = 'portable-preview';
		const actions = document.createElement('div');
		const markup = document.createElement('pre');
		markup.textContent = liveTarget ? pattern.html.replaceAll('receiptButton', liveTarget.slice(1)).replaceAll('"receipt"', '"coupon"') : pattern.html;
		if (pattern.declaration) {
			const code = document.createElement('code');
			code.className = 'portable-call';
			code.textContent = pattern.declaration;
			group.append(code);
		}
		for (const [label, run] of pattern.actions ?? []) {
			const code = document.createElement('code');
			code.className = 'portable-call';
			const call = run.toString().slice(run.toString().indexOf('=>') + 2).trim();
			code.textContent = (target ? call.replace(/\btarget\b/g, JSON.stringify(target)) : call) + ';';
			group.append(code);
			const button = document.createElement('button');
			button.type = 'button';
			button.textContent = label;
			button.addEventListener('click', () => run(target || preview.firstElementChild));
			actions.append(button);
		}
		if (liveTarget) {
			group.append(actions);
			details.append(markup);
		} else details.addEventListener('toggle', () => {
			if (!details.open || preview.firstChild) return;
			// All markup is authored above; it contains no user or URL data.
			preview.innerHTML = pattern.html;
			details.append(preview, actions, markup);
			PairMotion.mount(preview);
		});
		group.append(details);
		host.append(group);
	}

	// Add each recipe after the scene has captured its standalone source.
	for (const scene of document.querySelectorAll('[data-scene-patterns]')) {
		const host = document.createElement('section');
		host.className = 'portable-patterns';
		host.dataset.portablePatterns = scene.dataset.scenePatterns;
		scene.querySelector('.sequence-source')?.before(host);
	}
	for (const host of document.querySelectorAll('[data-portable-patterns]')) {
		const heading = document.createElement('h2');
		heading.textContent = host.dataset.patternHeading || 'Use in your site';
		host.append(heading);
		for (const key of host.dataset.portablePatterns.split(' ')) addPattern(host, patterns[key]);
		if (host.dataset.patternHeading) continue; // The catalog has a single installation example.
		const install = document.createElement('details');
		const summary = document.createElement('summary');
		summary.textContent = 'Load PairMotion once';
		const code = document.createElement('pre');
		code.textContent = '<link rel="stylesheet" href="/assets/pair-motion.css">\n<script defer data-pair-motion-auto src="/assets/PairMotion.js"></script>';
		if (host.dataset.portablePatterns.includes('selection')) code.textContent += '\n<link rel="stylesheet" href="/assets/pair-motion-choice.css">';
		install.append(summary, code);
		host.append(install);
	}
})();
