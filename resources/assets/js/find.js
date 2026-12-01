/*
 * Find mode on an application page: the bar, Alt+click on a text, the side
 * panel that shows the tool, and showing a saved text on the page.
 *
 * Every text from the lang files ends in a hidden code that names its key: a
 * mark (U+E01EF) and five digits (U+E0100..U+E01EE).
 */
(function () {
	'use strict';

	var script = document.currentScript;
	var base = script.getAttribute('data-tm-base');
	var pageLocale = script.getAttribute('data-tm-locale');
	var CODE = /\u{E01EF}([\u{E0100}-\u{E01EE}]{5})/gu;
	var ATTRIBUTES = ['placeholder', 'title', 'alt', 'aria-label', 'value'];
	var STORE = 'translation-tool-find';
	// The most texts one list asks for; the tool has the same limit, and a longer address may be refused.
	var LIMIT = 300;

	// Not inside a frame, and once per page.
	if (window.top !== window || document.getElementById('tm-find-panel')) {
		return;
	}

	fetch(base + '/find/ui', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
		.then(function (response) { return response.ok ? response.json() : null; })
		.then(function (ui) { if (ui && ui.mode) { start(ui); } })
		.catch(function () { /* the page works without the bar */ });

	function numbers(text) {
		var found = [];
		var match;
		if (!text) {
			return found;
		}
		CODE.lastIndex = 0;
		while ((match = CODE.exec(text))) {
			var number = 0;
			Array.from(match[1]).forEach(function (digit) { number = number * 239 + (digit.codePointAt(0) - 0xE0100); });
			found.push({ number: number, end: match.index + match[0].length });
		}
		return found;
	}

	function skipped(element) {
		return !element || element.id === 'tm-find-bar' || element.id === 'tm-find-panel'
			|| element.tagName === 'SCRIPT' || element.tagName === 'STYLE' || element.tagName === 'NOSCRIPT';
	}

	function walker(root) {
		return document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, {
			acceptNode: function (node) {
				return node.nodeType === 1 && skipped(node) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT;
			}
		});
	}

	function drawn(element) {
		return !!element && (element.tagName === 'OPTION' || element.getClientRects().length > 0);
	}

	function attribute(element, name) {
		if (name === 'value' && 'value' in element && element.tagName !== 'OPTION') {
			return typeof element.value === 'string' ? element.value : '';
		}
		return element.getAttribute(name) || '';
	}

	function attributeCodes(element) {
		var found = [];
		ATTRIBUTES.forEach(function (name) {
			numbers(attribute(element, name)).forEach(function (code) { found.push(code.number); });
		});
		return found;
	}

	// Every code under a root, in page order, once each. Only what is drawn right now.
	function collect(root) {
		var found = [];
		var seen = {};
		var add = function (number) {
			if (!seen[number]) {
				seen[number] = true;
				found.push(number);
			}
		};
		if (root.nodeType === 1 && drawn(root)) {
			attributeCodes(root).forEach(add);
		}
		var nodes = walker(root);
		var node;
		while ((node = nodes.nextNode())) {
			if (node.nodeType === 1) {
				if (drawn(node)) {
					attributeCodes(node).forEach(add);
				}
			} else if (drawn(node.parentElement)) {
				numbers(node.data).forEach(function (code) { add(code.number); });
			}
		}
		return found;
	}

	/*
	 * Which text a spot means. A text's code sits at its end, so it is the
	 * code after the spot in the same text node. Past the node's last code,
	 * other content follows the text ("Hello, Anna"): that last code. A text
	 * with markup of its own has its code after its last element, in a text
	 * node that follows the clicked node or one of its ancestors.
	 */
	function codeAfter(node, offset) {
		var inNode = numbers(node.data);
		var here = inNode.filter(function (code) { return code.end >= offset; })[0];
		if (here) {
			return here.number;
		}
		if (inNode.length) {
			return inNode[inNode.length - 1].number;
		}
		for (var up = node; up && up !== document.body; up = up.parentNode) {
			for (var next = up.nextSibling; next; next = next.nextSibling) {
				if (next.nodeType === 3) {
					var first = numbers(next.data)[0];
					if (first) {
						return first.number;
					}
				}
			}
		}
		return null;
	}

	function codesAt(event) {
		var target = event.target;
		var node = null;
		var offset = 0;
		if (document.caretPositionFromPoint) {
			var position = document.caretPositionFromPoint(event.clientX, event.clientY);
			node = position && position.offsetNode;
			offset = position ? position.offset : 0;
		} else if (document.caretRangeFromPoint) {
			var range = document.caretRangeFromPoint(event.clientX, event.clientY);
			node = range && range.startContainer;
			offset = range ? range.startOffset : 0;
		}
		if (node && node.nodeType === 3 && target.contains(node)) {
			var one = codeAfter(node, offset);
			if (one !== null) {
				return [one];
			}
		}
		// No text under the pointer: a field, a picture, or an empty part of a box.
		var own = attributeCodes(target);
		return own.length ? own : collect(target);
	}

	function start(ui) {
		var texts = ui.texts || {};
		var picking = false;

		/* The bar and the panel live in shadow roots, so the page's styles don't reach them. */
		var barHost = document.createElement('div');
		barHost.id = 'tm-find-bar';
		var bar = barHost.attachShadow({ mode: 'open' });
		bar.innerHTML = '<style>'
			+ ':host{all:initial}'
			+ '.bar{position:fixed;left:8px;bottom:8px;z-index:2147483646;display:flex;gap:6px;align-items:center;padding:6px 8px;border-radius:6px;background:#222;color:#fff;font:13px/1.4 Arial,Helvetica,sans-serif;box-shadow:0 2px 8px rgba(0,0,0,.4)}'
			+ ':host([data-docked]) .bar{position:static;display:inline-flex;box-shadow:none}'
			+ 'button{font:inherit;border:1px solid #777;background:#444;color:#fff;border-radius:4px;padding:2px 8px;cursor:pointer}'
			+ 'button:focus-visible{outline:2px solid #fff;outline-offset:1px}'
			+ 'button[aria-pressed=true]{background:#c85a00;border-color:#c85a00}'
			+ '</style><div class="bar" role="toolbar"><span data-name></span>'
			+ '<button type="button" data-mode="texts"></button><button type="button" data-mode="keys"></button>'
			+ '<button type="button" data-do="pick" aria-pressed="false"></button><button type="button" data-do="page"></button>'
			+ '<button type="button" data-mode="off"></button></div>';

		var panelHost = document.createElement('div');
		panelHost.id = 'tm-find-panel';
		var shadow = panelHost.attachShadow({ mode: 'open' });
		shadow.innerHTML = '<style>'
			+ ':host{all:initial}'
			+ '.panel{position:fixed;top:0;bottom:0;right:0;width:460px;max-width:95vw;z-index:2147483645;display:none;flex-direction:column;background:#fff;border-left:2px solid #222;box-shadow:-2px 0 8px rgba(0,0,0,.3)}'
			+ '.panel.left{right:auto;left:0;border-left:0;border-right:2px solid #222}'
			+ '.panel.open{display:flex}'
			+ '.panel.small{bottom:auto;height:32px;overflow:hidden}'
			+ '.grip{position:absolute;top:0;bottom:0;left:-5px;width:8px;cursor:ew-resize}'
			+ '.panel.left .grip{left:auto;right:-5px}'
			+ '.head{display:flex;gap:6px;align-items:center;padding:4px 6px;background:#222;color:#fff;font:13px/1.4 Arial,Helvetica,sans-serif}'
			+ '.head span{flex:1;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}'
			+ 'button{font:inherit;border:1px solid #777;background:#444;color:#fff;border-radius:4px;padding:1px 8px;cursor:pointer}'
			+ 'button:focus-visible{outline:2px solid #fff;outline-offset:1px}'
			+ 'iframe{flex:1;border:0;width:100%;background:#fff}'
			+ '.dragging iframe{pointer-events:none}'
			+ '</style><div class="panel"><div class="grip"></div><div class="head"><span data-title></span>'
			+ '<button type="button" data-do="side">&#8644;</button><button type="button" data-do="fold">&#8211;</button><button type="button" data-do="close">&times;</button></div>'
			+ '<iframe></iframe></div>';

		var panel = shadow.querySelector('.panel');
		var frame = shadow.querySelector('iframe');
		var title = shadow.querySelector('[data-title]');
		var pickButton = bar.querySelector('[data-do="pick"]');

		function label(root, selector, text, hint) {
			var element = root.querySelector(selector);
			if (text) {
				element.textContent = text;
			}
			element.title = hint || '';
			element.setAttribute('aria-label', hint || text || '');
		}

		bar.querySelector('[data-name]').textContent = texts.name || '';
		label(bar, '[data-mode="texts"]', texts.texts, texts.textsTitle);
		label(bar, '[data-mode="keys"]', texts.keys, texts.keysTitle);
		label(bar, '[data-do="pick"]', texts.pick, texts.pickTitle);
		label(bar, '[data-do="page"]', texts.thisPage, texts.thisPageTitle);
		label(bar, '[data-mode="off"]', texts.off, texts.offTitle);
		label(shadow, '[data-do="side"]', null, texts.side);
		label(shadow, '[data-do="fold"]', null, texts.fold);
		label(shadow, '[data-do="close"]', null, texts.close);
		shadow.querySelector('.grip').title = texts.resize || '';
		frame.title = texts.frame || '';
		bar.querySelector('[data-mode="' + ui.mode + '"]').setAttribute('aria-pressed', 'true');

		document.body.appendChild(panelHost);

		// The application may give the bar a place of its own; a page that redraws can drop it again.
		function place() {
			var slot = document.getElementById('tm-find-slot');
			var home = slot || document.body;
			if (barHost.parentNode !== home) {
				home.appendChild(barHost);
			}
			if (slot) {
				barHost.setAttribute('data-docked', '');
			} else {
				barHost.removeAttribute('data-docked');
			}
		}
		place();
		setInterval(place, 1000);

		// The page makes room, so the panel covers nothing. Fixed parts of a page don't follow
		// the margin; they can use the two custom properties.
		function room() {
			var open = panel.classList.contains('open') && !panel.classList.contains('small');
			var left = panel.classList.contains('left');
			var right = open && !left ? panel.offsetWidth + 'px' : '';
			var leftSide = open && left ? panel.offsetWidth + 'px' : '';
			var style = document.documentElement.style;
			style.marginRight = right;
			style.marginLeft = leftSide;
			style.setProperty('--tm-find-right', right || '0px');
			style.setProperty('--tm-find-left', leftSide || '0px');
		}

		function remember() {
			room();
			try {
				sessionStorage.setItem(STORE, JSON.stringify({
					open: panel.classList.contains('open'),
					left: panel.classList.contains('left'),
					small: panel.classList.contains('small'),
					width: panel.style.width || '',
					src: frame.getAttribute('src'),
					title: title.textContent,
					page: panel.hasAttribute('data-page')
				}));
			} catch (e) { /* storage is off */ }
		}

		function show(codes, heading, wholePage) {
			title.textContent = heading;
			frame.setAttribute('src', base + '/find/texts?codes=' + codes.join(','));
			panel.classList.add('open');
			panel.classList.remove('small');
			panel.toggleAttribute('data-page', !!wholePage);
			remember();
		}

		function showPage() {
			var codes = collect(document.body);
			var heading = texts.thisPage || '';
			if (codes.length > LIMIT) {
				heading = (texts.more || heading).replace(':shown', LIMIT).replace(':count', codes.length);
				codes = codes.slice(0, LIMIT);
			}
			show(codes, heading, true);
		}

		// Run once the page has stopped drawing: a new page first loads its data and texts.
		function settled(callback) {
			var done = false;
			var quiet;
			var observer = new MutationObserver(function () {
				clearTimeout(quiet);
				quiet = setTimeout(finish, 400);
			});
			function finish() {
				if (done) {
					return;
				}
				done = true;
				observer.disconnect();
				clearTimeout(quiet);
				clearTimeout(limit);
				callback();
			}
			var limit = setTimeout(finish, 6000);
			quiet = setTimeout(finish, 400);
			observer.observe(document.body, { childList: true, subtree: true, characterData: true });
		}

		function setPicking(on) {
			picking = on;
			pickButton.setAttribute('aria-pressed', on ? 'true' : 'false');
			document.documentElement.style.cursor = on ? 'crosshair' : '';
		}

		bar.addEventListener('click', function (event) {
			var button = event.target.closest('button');
			if (!button) {
				return;
			}
			var mode = button.getAttribute('data-mode');
			if (mode) {
				if (mode === 'off') {
					try { sessionStorage.removeItem(STORE); } catch (e) { /* storage is off */ }
				}
				fetch(base + '/find/mode', {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'X-CSRF-TOKEN': ui.csrf, 'Content-Type': 'application/json', Accept: 'application/json' },
					body: JSON.stringify({ mode: mode })
				}).then(function () { window.location.reload(); });
			} else if (button.getAttribute('data-do') === 'pick') {
				setPicking(!picking);
			} else {
				showPage();
			}
		});

		shadow.addEventListener('click', function (event) {
			var button = event.target.closest('button');
			var action = button && button.getAttribute('data-do');
			if (action === 'side') {
				panel.classList.toggle('left');
			} else if (action === 'fold') {
				panel.classList.toggle('small');
			} else if (action === 'close') {
				panel.classList.remove('open');
			} else {
				return;
			}
			remember();
		});

		// Drag the panel's inner edge to resize it.
		shadow.querySelector('.grip').addEventListener('pointerdown', function (down) {
			down.preventDefault();
			panel.classList.add('dragging');
			var move = function (event) {
				var width = panel.classList.contains('left') ? event.clientX : window.innerWidth - event.clientX;
				panel.style.width = Math.max(300, Math.min(width, window.innerWidth * 0.9)) + 'px';
				room();
			};
			var up = function () {
				panel.classList.remove('dragging');
				window.removeEventListener('pointermove', move);
				window.removeEventListener('pointerup', up);
				window.removeEventListener('pointercancel', up);
				remember();
			};
			window.addEventListener('pointermove', move);
			window.addEventListener('pointerup', up);
			window.addEventListener('pointercancel', up);
		});

		function ours(event) {
			return (event.altKey || picking) && event.target !== barHost && event.target !== panelHost;
		}

		// The press itself must not reach the page either: menus open and popups close on it.
		['pointerdown', 'mousedown'].forEach(function (type) {
			document.addEventListener(type, function (event) {
				if (ours(event)) {
					event.preventDefault();
					event.stopImmediatePropagation();
				}
			}, true);
		});

		// Alt+click, or any click while picking, opens the text instead of doing what the page would.
		document.addEventListener('click', function (event) {
			if (!ours(event)) {
				return;
			}
			event.preventDefault();
			event.stopImmediatePropagation();
			var codes = codesAt(event);
			var heading = codes.length > 1 ? (texts.several || '').replace(':count', codes.length) : (codes.length ? texts.one : texts.none);
			show(codes, heading || '', false);
			setPicking(false);
		}, true);

		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && picking) {
				setPicking(false);
			}
		});

		/* A save in the panel: show the new text on the page. */

		function plain(text) {
			return !/[<|]|:[a-z_]/i.test(text);
		}

		// Without a hook from the application, a plain text is swapped where its old form stands.
		function swap(saved) {
			// A text that was missing stands on the page as its key.
			var old = saved.old || saved.key;
			if (!old || !plain(old) || !plain(saved.value)) {
				return;
			}
			var from = old + saved.code;
			var to = saved.value + saved.code;
			var nodes = walker(document.body);
			var node;
			while ((node = nodes.nextNode())) {
				if (node.nodeType === 3) {
					if (node.data.indexOf(from) !== -1) {
						node.data = node.data.split(from).join(to);
					}
					continue;
				}
				ATTRIBUTES.forEach(function (name) {
					var value = node.getAttribute(name);
					if (value && value.indexOf(from) !== -1) {
						node.setAttribute(name, value.split(from).join(to));
						if (name === 'value' && 'value' in node && node.value.indexOf(from) !== -1) {
							node.value = node.value.split(from).join(to);
						}
					}
				});
			}
		}

		function present(saved) {
			var wanted = saved.value + saved.code;
			var nodes = walker(document.body);
			var node;
			while ((node = nodes.nextNode())) {
				if (node.nodeType === 3 ? node.data.indexOf(wanted) !== -1 : ATTRIBUTES.some(function (name) { return attribute(node, name).indexOf(wanted) !== -1; })) {
					return true;
				}
			}
			return false;
		}

		function answer(how) {
			if (frame.contentWindow) {
				frame.contentWindow.postMessage({ source: 'translation-tool-page', type: 'shown', how: how }, window.location.origin);
			}
		}

		window.addEventListener('message', function (event) {
			var saved = event.data || {};
			if (event.origin !== window.location.origin || event.source !== frame.contentWindow
				|| saved.source !== 'translation-tool' || saved.type !== 'saved'
				|| typeof saved.value !== 'string' || typeof saved.code !== 'string') {
				return;
			}
			if (ui.mode === 'keys') {
				answer('keys');
				return;
			}

			// A single-page application sets the text itself; it answers false when it shows another language.
			var hook = window.translationToolFind;
			var done = new Promise(function (resolve) {
				resolve(typeof hook === 'function' ? hook(saved) : (saved.locale === pageLocale ? swap(saved) : false));
			});
			done.then(function (result) {
				if (result === false) {
					answer('other');
					return;
				}
				setTimeout(function () {
					answer(present(saved) ? 'live' : (plain(saved.value) ? 'reload' : 'saved'));
				}, 150);
			}).catch(function () { answer('saved'); });
		});

		// A single-page application changes pages without loading this script again.
		document.addEventListener('inertia:navigate', function () {
			place();
			if (panel.classList.contains('open') && panel.hasAttribute('data-page')) {
				settled(showPage);
			}
		});

		try {
			var state = JSON.parse(sessionStorage.getItem(STORE) || 'null');
			if (state && state.open && typeof state.src === 'string' && state.src.indexOf(base + '/find/texts?codes=') === 0) {
				panel.classList.toggle('left', !!state.left);
				panel.classList.toggle('small', !!state.small);
				panel.style.width = state.width || '';
				panel.toggleAttribute('data-page', !!state.page);
				title.textContent = state.title || '';
				panel.classList.add('open');
				if (state.page) {
					// The page is a new one: list its own texts once it has drawn.
					settled(showPage);
				} else {
					frame.setAttribute('src', state.src);
				}
				room();
			}
		} catch (e) { /* nothing kept */ }
	}
})();
