/** Bind a native disclosure to the exact markup and initializer used by this scene. */
function attachSequenceSource(scene, mount, enter) {
	const markup = scene.outerHTML;
	const panel = document.getElementById('sequence-source').content.firstElementChild.cloneNode(true);
	const format = panel.querySelector('select');
	const copy = panel.querySelector('button');
	const status = panel.querySelector('[role="status"]');
	const note = panel.querySelector('.source-note');
	const code = panel.querySelector('code');
	const styles = [...document.querySelectorAll('[data-example-style]')].filter(node =>
		!node.dataset.exampleStyle || node.dataset.exampleStyle.split(' ').includes(scene.id));
	const sheet = styles.find(node => node.dataset.exampleStyle) ?? styles.find(node => node.dataset.sourceFor === scene.id);
	let version = 0;
	let css;

	/** Compose the actual entry point, including its native controls and entrance. */
	function javascript() {
		const functions = [mount, enter].map(fn => fn.toString().replace(/^\t/gm, ''));
		return "'use strict';\n\n" + functions.join('\n\n') + '\n\nconst scene = document.getElementById(' + JSON.stringify(scene.id) + ');\n'
			+ 'const controls = ' + mount.name + '(scene, window.PairMotion);\n'
			+ enter.name + '(scene, controls, window.PairMotion);';
	}

	/** Resolve asset URLs so the copied document also opens outside the gallery directory. */
	function html() {
		const head = document.implementation.createHTMLDocument(scene.querySelector('h2').textContent).head;
		head.insertAdjacentHTML('afterbegin', '<meta charset="utf-8">\n<meta name="viewport" content="width=device-width, initial-scale=1">\n');
		for (const node of styles) {
			const clone = node.cloneNode(true);
			clone.removeAttribute('data-example-style');
			clone.removeAttribute('data-source-for');
			if (node.href) clone.href = node.href;
			head.append('\n', clone);
		}
		const runtime = document.createElement('script');
		runtime.src = document.querySelector('[data-example-runtime]').src;
		head.append('\n', runtime, '\n');
		return '<!doctype html>\n<html lang="en">\n' + head.outerHTML + '\n<body>\n<main>\n'
			+ markup + '\n</main>\n<script>\n' + javascript() + '\n</script>\n</body>\n</html>';
	}

	/** Only load the author stylesheet when requested; ignore an obsolete async result. */
	async function render() {
		const current = ++version;
		status.textContent = '';
		code.parentElement.scrollTop = code.parentElement.scrollLeft = 0;
		copy.disabled = false;
		if (format.value === 'html') {
			note.textContent = 'Save this code as an .html file. It loads PairMotion and its stylesheets from the demo server.';
			code.textContent = html();
		} else if (format.value === 'js') {
			note.textContent = 'Run this script after the scene markup and PairMotion have loaded.';
			code.textContent = javascript();
		} else {
			const link = document.createElement('a');
			link.href = sheet.href;
			link.textContent = sheet.getAttribute('href');
			link.target = '_blank';
			link.rel = 'noopener';
			note.replaceChildren('Demo stylesheet · ', link);
			copy.disabled = true;
			code.textContent = '';
			status.textContent = 'Loading…';
			try {
				if (css === undefined) {
					const response = await fetch(sheet.href);
					if (!response.ok) throw new Error('Stylesheet unavailable');
					css = await response.text();
				}
				if (version !== current) return;
				code.textContent = css;
				status.textContent = '';
				copy.disabled = false;
			} catch {
				if (version === current) status.textContent = 'Open the stylesheet using the link below.';
			}
		}
	}

	bindSourceCopy(panel, () => version);
	format.addEventListener('change', render);
	panel.addEventListener('toggle', () => {
		panel.querySelector('summary').textContent = panel.open ? 'Hide full demo source' : 'Show full demo source';
		if (panel.open) render();
		else version++;
	});
	scene.append(panel);
}


/** Copy the visible revision or select it when the system clipboard is unavailable. */
function bindSourceCopy(panel, revision) {
	const copy = panel.querySelector('button');
	const status = panel.querySelector('[role="status"]');
	const code = panel.querySelector('code');
	copy.addEventListener('click', async () => {
		const current = revision();
		try {
			await navigator.clipboard.writeText(code.textContent);
			if (revision() === current) status.textContent = 'Code copied.';
		} catch {
			if (revision() !== current) return;
			code.parentElement.focus();
			const range = document.createRange();
			range.selectNodeContents(code);
			const selection = window.getSelection();
			selection.removeAllRanges();
			selection.addRange(range);
			status.textContent = 'Code selected. Use your browser’s Copy command.';
		}
	});
}

/** Read original page assets only while the source disclosure is being consulted. */
function attachFileSource(panel) {
	const format = panel.querySelector('select');
	const copy = panel.querySelector('button');
	const status = panel.querySelector('[role="status"]');
	const code = panel.querySelector('code');
	const link = panel.querySelector('a');
	let version = 0;

	/** Ignore a previous request if the reader has already switched files or closed the panel. */
	async function showFile() {
		const current = ++version;
		link.href = format.value;
		link.textContent = format.value;
		code.textContent = '';
		copy.disabled = true;
		status.textContent = 'Loading…';
		try {
			const response = await fetch(link.href);
			if (!response.ok) throw new Error('Source unavailable');
			const value = await response.text();
			if (current !== version) return;
			code.textContent = value;
			code.parentElement.scrollTop = code.parentElement.scrollLeft = 0;
			status.textContent = '';
			copy.disabled = false;
		} catch {
			if (current === version) status.textContent = 'Open the file using the link below.';
		}
	}
	bindSourceCopy(panel, () => version);
	format.addEventListener('change', showFile);
	panel.addEventListener('toggle', () => {
		panel.querySelector('summary').textContent = panel.open ? 'Hide full demo source' : 'Show full demo source';
		if (panel.open) showFile();
		else version++;
	});
}
document.querySelectorAll('[data-file-source]').forEach(attachFileSource);
