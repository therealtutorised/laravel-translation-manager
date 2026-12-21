/* The translation grid: in-place editing, conflicts, sorting and the key filter; live search; the filter of the waiting list. */
jQuery(function ($) {
	'use strict';

	var TM = window.TranslationManager || { texts: {} };
	var statuses = 'status-saved status-published status-conflict';
	// The tool also runs in a side panel beside an application page (find mode).
	var inPanel = window.parent !== window;

	$.ajaxSetup({ headers: { 'X-CSRF-TOKEN': TM.csrf } });

	// Marks are ranges painted by the browser (CSS highlights), so the texts themselves stay untouched.
	var canMark = !!(window.CSS && window.CSS.highlights && window.Highlight);
	var MARKED = '.tm-grid .tm-key a, .tm-grid .tm-text:not(.editable-empty)';

	// Lower case without accents, as the search reads texts; `at` maps each character back to its place.
	function fold(text) {
		var out = '';
		var at = [];
		for (var i = 0; i < text.length; i++) {
			var plain = text.charAt(i).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
			for (var j = 0; j < plain.length; j++) {
				out += plain.charAt(j);
				at.push(i);
			}
		}
		at.push(text.length);

		return { text: out, at: at };
	}

	// Every place the words appear in an element. A match may run over several text nodes ("file." + "key").
	function ranges(element, needle) {
		var walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
		var nodes = [];
		var whole = '';
		var node;
		while ((node = walker.nextNode())) {
			nodes.push({ node: node, start: whole.length });
			whole += node.nodeValue;
		}

		var folded = fold(whole);
		var found = [];
		var from = 0;
		var hit;
		while ((hit = folded.text.indexOf(needle, from)) !== -1) {
			var start = folded.at[hit];
			var end = folded.at[hit + needle.length];
			var range = document.createRange();
			for (var i = 0; i < nodes.length; i++) {
				var length = nodes[i].node.nodeValue.length;
				if (start >= nodes[i].start && start < nodes[i].start + length) {
					range.setStart(nodes[i].node, start - nodes[i].start);
				}
				if (end > nodes[i].start && end <= nodes[i].start + length) {
					range.setEnd(nodes[i].node, end - nodes[i].start);
				}
			}
			found.push(range);
			from = hit + needle.length;
		}

		return found;
	}

	// Paint the words wherever the chosen elements show them, like the browser's own find.
	function mark(name, selector, words) {
		if (!canMark) {
			return;
		}

		var needle = fold(words || '').text;
		var highlight = new window.Highlight();
		if (needle) {
			$(selector).each(function () {
				ranges(this, needle).forEach(function (range) { highlight.add(range); });
			});
		}

		if (highlight.size) {
			window.CSS.highlights.set(name, highlight);
		} else {
			window.CSS.highlights.delete(name);
		}
	}

	function markSearch() {
		mark('tm-hit', MARKED, TM.mark);
	}

	// The tool's own texts: the server's are in English or name a validation key.
	function failure(xhr, text) {
		// The session ended while the page was open: sign-in is gone, or its token no longer fits.
		if (xhr && (xhr.status === 401 || xhr.status === 419)) {
			return TM.texts.signedOut;
		}

		if (xhr && xhr.status === 403) {
			return TM.texts.forbidden;
		}

		return text || TM.texts.failed;
	}

	// A conflict is settled through its own URL; typing a new text there keeps that text.
	function url($element) {
		var $row = $element.closest('tr');

		return $element.attr('data-keep') ? $row.attr('data-resolve') : $row.attr('data-edit');
	}

	// A drag that starts in the edit box and ends outside it (selecting text, resizing) must not close the box.
	var pressedInBox = false;
	function inBox(target) {
		return !!(target && target.closest && target.closest('.editable-container'));
	}
	document.addEventListener('mousedown', function (event) {
		pressedInBox = inBox(event.target);
	}, true);
	// The click of such a drag lands outside the box, where x-editable would take it for a click away.
	document.addEventListener('click', function (event) {
		// A click from the keyboard (detail 0) follows no press, so the flag is not about it.
		if (pressedInBox && event.detail > 0 && !inBox(event.target)) {
			event.stopPropagation();
		}
		pressedInBox = false;
	}, true);

	// One text of a grid gets its edit box.
	function editable() {
		var $text = $(this);

		$text.editable({
			type: 'textarea',
			rows: 8,
			// Below the text when there is no room above it.
			placement: 'auto top',
			pk: 1,
			// Read as attributes: jQuery's data() would turn texts like "12" or "true" into other types.
			name: $text.attr('data-name'),
			url: url($text),
			value: $text.attr('data-text'),
			title: TM.texts.edit,
			emptytext: TM.texts.empty,
			params: function (params) {
				var keep = $text.attr('data-keep');
				if (keep) {
					params.keep = keep;
				}

				return params;
			},
			success: function (response) {
				if (!response || !response.success) {
					// x-editable escapes the message itself.
					return response && response.msg ? response.msg : TM.texts.failed;
				}

				// A conflict shows both texts, which only a reload draws.
				if (response.status === 'conflict' || $text.attr('data-keep')) {
					window.location.reload();
					return;
				}

				// The page behind the panel shows the new text and answers how.
				if (inPanel && response.find) {
					var saved = response.find;
					saved.source = 'translation-tool';
					saved.type = 'saved';
					saved.old = $text.attr('data-text') || '';
					$text.attr('data-text', saved.value);
					window.parent.postMessage(saved, window.location.origin);
				}

				var $cell = $text.closest('td');
				$cell.removeClass(statuses).addClass('status-' + response.status);
				$text.removeClass(statuses).addClass('status-' + response.status);
				$cell.find('.tm-meta').text(response.changed || '');
				$text.closest('table').trigger('update');
			},
			error: function (xhr) {
				return failure(xhr);
			}
		}).on('shown', function (event, editable) {
			var dir = $(this).closest('td').attr('dir');
			if (dir && editable) {
				editable.input.$input.attr('dir', dir);
			}
		}).on('hidden', function (event, reason) {
			// A search that waited for the edit box runs now.
			window.setTimeout(resume, 0);

			// After a save, open the same language on the next row.
			if (reason !== 'save' && reason !== 'nochange') {
				return;
			}

			// A save draws the cell again, which drops its marks.
			if (reason === 'save') {
				markSearch();
			}

			// One text in the panel: its rows are languages, and the person is looking at the page.
			if (inPanel && $(this).closest('table').hasClass('tm-single')) {
				return;
			}

			var column = $(this).closest('td').index();
			var $next = $(this).closest('tr').nextAll(':visible').first().children().eq(column).find('.tm-editable');
			if ($next.length) {
				setTimeout(function () {
					// A search may have taken the row away meanwhile.
					if ($.contains(document.documentElement, $next[0])) {
						$next.editable('show');
					}
				}, 300);
			}
		});
	}

	$(document).on('click', '.tm-resolve', function (event) {
		event.preventDefault();

		var $button = $(this);
		$button.closest('.tm-conflict-actions').find('button').prop('disabled', true);

		$.post(url($button), { name: $button.attr('data-name'), keep: $button.attr('data-keep') })
			.done(function (response) {
				if (response && response.success) {
					window.location.reload();
					return;
				}

				window.alert(response && response.msg ? response.msg : TM.texts.failed);
				$button.closest('.tm-conflict-actions').find('button').prop('disabled', false);
			})
			.fail(function (xhr) {
				window.alert(failure(xhr, TM.texts.error));
				$button.closest('.tm-conflict-actions').find('button').prop('disabled', false);
			});
	});

	// Deleting a key takes its row away; the deleted keys page can bring it back.
	$(document).on('click', '.tm-delete', function () {
		var $button = $(this);
		var $row = $button.closest('tr');

		if (!window.confirm(TM.texts.deleteConfirm.replace(':key', $row.attr('data-key')))) {
			return;
		}

		$button.prop('disabled', true);

		$.post($button.attr('data-url'), { key: $row.attr('data-k') })
			.done(function (response) {
				if (response && response.success) {
					var $table = $row.closest('table');
					var $number = $row.children('.tm-number');
					var gone = parseInt($number.text(), 10);
					$row.remove();
					// The numbers have no gaps: the later keys of the same file move up by one.
					if (gone) {
						$table.find('td.tm-number').each(function () {
							var number = parseInt($(this).text(), 10);
							if (number > gone && $(this).attr('data-file') === $number.attr('data-file')) {
								$(this).text(number - 1);
							}
						});
					}
					$table.trigger('update');
					return;
				}

				window.alert(response && response.msg ? response.msg : TM.texts.failed);
				$button.prop('disabled', false);
			})
			.fail(function (xhr) {
				window.alert(failure(xhr, TM.texts.error));
				$button.prop('disabled', false);
			});
	});

	// The AI buttons: a column, a row or one cell.
	function aiStatus($content) {
		$('.tm-ai-status').prop('hidden', false).empty().append($content);
	}

	function aiDisable(disabled) {
		$('.tm-ai-fill, .tm-ai-confirm').prop('disabled', disabled);
	}

	// One batch per request; texts that failed go back as "skip" so they aren't sent again.
	$(document).on('click', '.tm-ai-fill', function () {
		var $button = $(this);
		var column = $button.attr('data-scope') === 'column';
		var $rows = column ? $button.closest('table').find('tbody tr:visible') : $button.closest('tr');
		var url = $rows.first().attr('data-ai');
		var locales = $button.attr('data-locales').split(',');
		var keys = $rows.map(function () { return $(this).attr('data-k'); }).get();
		var skip = [];
		var problems = [];
		var filled = 0;
		var left = Infinity;
		var rounds = 0;

		if (!url || !keys.length) {
			return;
		}

		function finish(message) {
			aiDisable(false);
			var $box = $('<div>');
			if (message) {
				$box.append($('<p>').text(message));
			}
			$box.append($('<p>').text(TM.texts.aiDone.replace(':count', filled)));
			if (problems.length) {
				var $list = $('<ul>');
				problems.forEach(function (problem) { $list.append($('<li>').text(problem)); });
				$box.append($('<p>').text(TM.texts.aiProblems), $list);
			}
			if (filled) {
				$box.append($('<button type="button" class="btn btn-default btn-sm">').text(TM.texts.aiReload).on('click', function () {
					window.location.reload();
				}));
			}
			aiStatus($box);
		}

		function step() {
			$.post(url, { locales: locales, keys: keys, skip: skip })
				.done(function (response) {
					if (!response || !response.success) {
						finish(response && response.msg ? response.msg : TM.texts.failed);
						return;
					}

					filled += response.filled;
					response.failed.forEach(function (name) { skip.push(name); problems.push(name); });
					response.refused.forEach(function (item) { skip.push(item.name); problems.push(item.name + ': ' + item.msg); });

					// Each round takes texts that are then written or skipped, so "left" shrinks; the cap is a safety net.
					rounds++;
					if (response.left > 0 && response.left < left && rounds < 500) {
						left = response.left;
						aiStatus($('<span>').text(TM.texts.aiWorking.replace(':count', filled)));
						step();
						return;
					}

					finish(null);
				})
				.fail(function (xhr) {
					finish(failure(xhr, TM.texts.error));
				});
		}

		aiDisable(true);
		aiStatus($('<span>').text(TM.texts.aiWorking.replace(':count', 0)));
		step();
	});

	$(document).on('click', '.tm-ai-confirm', function () {
		var $button = $(this);
		var scope = $button.attr('data-scope');
		var $cells;
		var $row;

		if (scope === 'column') {
			// A column holds one file, so any row's URL will do.
			var index = $button.closest('th').index();
			var $rows = $button.closest('table').find('tbody tr:visible');
			$row = $rows.first();
			$cells = $rows.map(function () { return $(this).children().eq(index)[0]; });
		} else {
			$row = $button.closest('tr');
			$cells = scope === 'row' ? $row.children() : $button.closest('td');
		}

		var names = $cells.filter('[data-ai-name]').map(function () { return $(this).attr('data-ai-name'); }).get();
		if (!names.length) {
			return;
		}

		aiDisable(true);
		$.post($row.attr('data-confirm'), { names: names })
			.done(function (response) {
				if (response && response.success) {
					window.location.reload();
					return;
				}

				aiDisable(false);
				window.alert(TM.texts.failed);
			})
			.fail(function (xhr) {
				aiDisable(false);
				window.alert(failure(xhr, TM.texts.error));
			});
	});

	if (inPanel) {
		if (document.referrer.indexOf('/find/texts') !== -1) {
			$('.tm-panel-back').prop('hidden', false).on('click', function (event) {
				event.preventDefault();
				window.history.back();
			});
		}

		window.addEventListener('message', function (event) {
			var data = event.data || {};
			if (event.origin !== window.location.origin || event.source !== window.parent || data.source !== 'translation-tool-page' || data.type !== 'shown') {
				return;
			}

			var text = (TM.texts.shown || {})[data.how];
			$('.tm-page-note').remove();
			if (text) {
				$('<p class="alert alert-info tm-page-note" role="status">').text(text).prependTo('main');
			}
		});
	}

	// An admin drags the rows of a whole file into an order, which is saved at once for everyone.
	function order($ordered) {
		// The key filter box tells one grid at a time: a grid that live search took away gets no word.
		$(document).off('input.tmOrder');
		if (!$ordered.length || !window.Sortable) {
			return;
		}

		var body = $ordered.children('tbody')[0];

		var sortable = window.Sortable.create(body, {
			handle: '.tm-move',
			animation: 150,
			// A row held near the top or bottom edge scrolls the page, so it can go far in a long file.
			scroll: true,
			forceAutoScrollFallback: true,
			scrollSensitivity: 80,
			scrollSpeed: 20,
			onEnd: function (event) {
				if (event.oldIndex === event.newIndex) {
					return;
				}

				var row = event.item;
				var back = function (message) {
					// Where it was: before the row that now holds its old place.
					body.removeChild(row);
					body.insertBefore(row, body.children[event.oldIndex] || null);
					window.alert(message);
				};

				// One move at a time: a second one would start from an order that may not be saved.
				sortable.option('disabled', true);

				$.post($ordered.attr('data-order'), { key: $(row).attr('data-k'), after: $(row).prev().attr('data-k') || '' })
					.always(pause)
					.done(function (response) {
						if (response && response.success) {
							// Every key shows here, so a row's number is its place on the page.
							$ordered.find('tbody td.tm-number').each(function (index) {
								$(this).text(index + 1);
							});
							// The sorter keeps its own copy of the row order.
							$ordered.trigger('update');
							$('.tm-order-reset').prop('hidden', false);
							return;
						}

						back(response && response.msg ? response.msg : TM.texts.error);
					})
					.fail(function (xhr) {
						back(failure(xhr, TM.texts.error));
					});
			}
		});

		// Sortable's own "update" event must not reach the sorter, which would take it for its own and sort the row back.
		body.addEventListener('update', function (event) {
			event.stopPropagation();
		});

		// A place between two rows means something only while every key shows, in the saved order.
		var numberColumn = $ordered.find('thead th.tm-number').index();
		var pause = function () {
			var sortList = ($ordered[0].config && $ordered[0].config.sortList) || [];
			// Sorted by the number column, smallest first, is the saved order itself.
			var byNumber = sortList.length === 1 && sortList[0][0] === numberColumn && sortList[0][1] === 0;
			var sorted = sortList.length > 0 && !byNumber;
			var off = sorted || $('.tm-key-filter').val() !== '';

			sortable.option('disabled', off);
			$ordered.toggleClass('tm-order-paused', off);
			$('.tm-order-off').prop('hidden', !off);
		};

		$ordered.on('sortEnd', pause);
		$(document).on('input.tmOrder', '.tm-key-filter', pause);
		// The browser may have put an earlier text back into the key filter box.
		pause();
	}

	// What a grid needs once it is on the page; live search runs this again on the blocks it swaps in.
	function setup($root) {
		$root.find('.tm-editable').each(editable);

		$root.find('.tm-grid').not('.tm-single').tablesorter({
			// A third click on a header shows the rows in the order of the page again.
			sortReset: true,
			textExtraction: function (node) {
				var $text = $(node).find('.tm-text, .tm-key a').first();

				return ($text.length ? $text : $(node)).text();
			}
		});

		order($root.find('.tm-grid[data-order]'));

		// The full grid needs the whole window: the tool's own tab, or a new one when none is open.
		if (inPanel) {
			$root.find('.tm-file-link').attr('target', 'translation-tool');
		}

		// The filters apply themselves, so their button is hidden.
		if (canLive) {
			$root.find('.tm-live-filters').addClass('tm-live-on');
		}
	}

	$(document).on('input', '.tm-key-filter', function () {
		var query = fold(this.value).text;

		$('.tm-grid tbody tr').each(function () {
			var key = fold($(this).attr('data-key') || '').text;
			$(this).toggle(!query || key.indexOf(query) !== -1);
		});

		mark('tm-filter', '.tm-grid .tm-key a', this.value);
	});

	// Waiting for a commit: a row stays when its key matches, a whole file when its name does.
	$('.tm-wait-filter').on('input', function () {
		var query = fold(this.value).text;

		$('.tm-wait-file').each(function () {
			var whole = !query || fold($(this).attr('data-file') || '').text.indexOf(query) !== -1;
			var $rows = $(this).find('tbody tr');
			var shown = 0;

			$rows.each(function () {
				var match = whole || fold($(this).attr('data-key') || '').text.indexOf(query) !== -1;
				$(this).prop('hidden', !match);
				shown += match ? 1 : 0;
			});
			// "1/3" while the filter hides some of the file's texts.
			$(this).find('.panel-heading .badge').text(shown === $rows.length ? shown : shown + '/' + $rows.length);
			$(this).prop('hidden', !shown);
		});

		$('.tm-wait-locale').each(function () {
			var shown = $(this).find('tbody tr:not([hidden])').length;
			var $shown = $(this).find('.tm-wait-shown');

			$(this).prop('hidden', !shown);
			// The heading keeps its totals; this tells how many of them show.
			$shown.text(($shown.attr('data-text') || '').replace(':count', shown)).prop('hidden', shown === $(this).find('tbody tr').length);
		});
		$('.tm-wait-none').prop('hidden', $('.tm-wait-file:not([hidden])').length > 0);

		mark('tm-filter', '.tm-wait-file .tm-key strong, .tm-wait-file .panel-heading code', this.value);
	});
	// The browser may have put an earlier text back into the filter box.
	$('.tm-wait-filter').filter(function () { return this.value !== ''; }).trigger('input');

	// The file names, one per line, for a copy command or a commit.
	if (navigator.clipboard && navigator.clipboard.writeText) {
		$('.tm-wait-copy').prop('hidden', false).on('click', function () {
			var $button = $(this);
			var label = $button.text();
			var names = $('.tm-wait-file').map(function () { return $(this).attr('data-file'); }).get();

			navigator.clipboard.writeText(names.join('\n')).then(function () {
				$button.text($button.attr('data-done'));
				window.setTimeout(function () { $button.text(label); }, 2000);
			}, function () {});
		});
	}

	// Live search: the results follow the typing and the filters, without a reload of the page.
	var canLive = !!(window.fetch && window.AbortController && window.DOMParser && window.URL && window.history && window.history.pushState);
	var live = { timer: null, request: null, url: null, waiting: null };
	// Thrown for an answer that is no result page: the browser then loads the address itself.
	var NO_PAGE = {};
	// The page this document shows now: Back and Forward may ask for another one.
	var shown = window.location.pathname + window.location.search;

	// New rows would take an open edit box and its text with them.
	function editing() {
		return $('.editable-open').length > 0;
	}

	// The search waits for the edit box to close: the filters have no button to ask again with.
	function wait(url, whole) {
		idle();
		live.waiting = { url: url, whole: whole };
	}

	function resume() {
		var waiting = live.waiting;
		if (waiting && !editing()) {
			show(waiting.url, waiting.whole, true);
		}
	}

	// Something typed or chosen in a form that saves, which a new page body would throw away.
	function unsaved() {
		return $('#tm-page form').filter(function () { return (this.getAttribute('method') || '').toLowerCase() === 'post'; })
			.find('input, textarea, select').filter(function () {
				if (this.type === 'hidden') {
					return false;
				}
				if (this.type === 'checkbox' || this.type === 'radio') {
					return this.checked !== this.defaultChecked;
				}
				if (this.tagName === 'SELECT') {
					return $(this).find('option').filter(function () { return this.selected !== this.defaultSelected; }).length > 0;
				}

				// A file input has no default: any chosen file counts.
				return this.value !== (this.type === 'file' ? '' : this.defaultValue);
			}).length > 0;
	}

	function idle() {
		$('.tm-loading').removeClass('tm-loading');
		live.url = null;
	}

	/**
	 * Fetches the page of an address and puts its parts in place of this
	 * page's: the whole page body for the search box of the top bar, the
	 * "tm-live" blocks for the filters. The address is the one a page load
	 * would use, so a reload or a copied link shows the same results.
	 */
	function show(url, whole, again) {
		// The same search is on its way or on the page; Enter and the filters may ask again.
		if (!again && url === live.url) {
			return;
		}

		window.clearTimeout(live.timer);
		if (live.request) {
			live.request.abort();
		}
		live.waiting = null;
		if (editing()) {
			wait(url, whole);
			return;
		}

		var request = live.request = new window.AbortController();
		var target = new window.URL(url, window.location.href);
		var $old = whole ? $('#tm-page') : $('.tm-live');
		live.url = url;
		$old.addClass('tm-loading');

		window.fetch(url, { credentials: 'same-origin', signal: request.signal, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
			.then(function (response) {
				// A sign-in page or an error message is for the browser to show.
				if (!response.ok || response.redirected) {
					throw NO_PAGE;
				}

				return response.text();
			})
			.then(function (html) {
				if (live.request !== request) {
					return;
				}
				if (editing()) {
					wait(url, whole);
					return;
				}

				try {
					var page = new window.DOMParser().parseFromString(html, 'text/html');
					var fresh = page.querySelectorAll(whole ? '#tm-page' : '.tm-live');
					if (!fresh.length || fresh.length !== $old.length) {
						throw NO_PAGE;
					}

					var keys = $('.tm-key-filter').val();
					var typing = $('.tm-key-filter').is(':focus') ? [$('.tm-key-filter')[0].selectionStart, $('.tm-key-filter')[0].selectionEnd] : null;
					var $new = $(fresh).map(function () { return document.adoptNode(this); });
					$old.each(function (index) { $(this).replaceWith($new[index]); });
					setup($new);
					// For scripts that keep something of their own on the new rows (audio.js).
					$(document).trigger('tm:live');

					TM.mark = (target.searchParams.get('q') || '').trim();
					markSearch();
					document.title = page.title;
					$('.tm-search').not(':focus').val(TM.mark);

					// The key filter of a file page keeps its text over new rows.
					var $keys = $('.tm-key-filter');
					if ($keys.length) {
						$keys.val(keys || '').trigger('input');
						// The box was swapped too: someone typing in it goes on where they were.
						if (typing) {
							$keys.trigger('focus')[0].setSelectionRange(typing[0], typing[1]);
						}
					} else {
						mark('tm-filter', null, '');
					}

					// The first search from another page is a step that Back undoes; the next ones take its place.
					var address = target.pathname + target.search;
					if (window.location.pathname !== target.pathname) {
						window.history.pushState(null, '', address);
					} else {
						window.history.replaceState(null, '', address);
					}
					shown = address;
				} catch (error) {
					// A page that is half swapped is of no use either.
					throw NO_PAGE;
				}
			})
			.catch(function (error) {
				if (error === NO_PAGE) {
					window.location.assign(url);
					return;
				}

				// A newer search took over, the page is being left, or the network failed: what shows stays.
				if (live.request === request) {
					idle();
				}
			});
	}

	// What a submit of the filters would ask for, without the empty fields.
	function filtersUrl($form) {
		var fields = $form.serializeArray()
			.map(function (field) { return { name: field.name, value: field.value.trim() }; })
			.filter(function (field) { return field.value !== ''; });

		return $form.attr('action') + (fields.length ? '?' + $.param(fields) : '');
	}

	function searchUrl($form, words) {
		return $form.attr('action') + (words ? '?' + $.param({ q: words }) : '');
	}

	if (canLive) {
		// The search box of the search page.
		$(document).on('input', '.tm-live-filters input[type=search]', function () {
			var $form = $(this).closest('form');

			window.clearTimeout(live.timer);
			// One letter is in nearly every text: the search waits for the second.
			if (this.value.trim().length !== 1) {
				live.timer = window.setTimeout(function () { show(filtersUrl($form), false); }, 300);
			}
		});

		$(document).on('change', '.tm-live-filters select, .tm-live-filters input[type=checkbox]', function () {
			show(filtersUrl($(this).closest('form')), false, true);
		});

		$(document).on('submit', '.tm-live-filters', function (event) {
			event.preventDefault();
			show(filtersUrl($(this)), false, true);
		});

		// The search box of the top bar, on every page. Its pause is longer: fewer searches run on the way to a word.
		$(document).on('input', '.tm-search', function () {
			var $form = $(this).closest('form');
			var words = this.value.trim();
			var searching = new window.URL($form.attr('action'), window.location.href).pathname === window.location.pathname;

			window.clearTimeout(live.timer);
			// An emptied box clears a search that shows; any other page stays as it is.
			// A page with something unsaved in a form stays too: Enter searches, as it always did.
			if (words.length !== 1 && (words !== '' || searching) && !unsaved()) {
				live.timer = window.setTimeout(function () { show(searchUrl($form, words), true); }, 600);
			}
		});

		$(document).on('submit', 'form[role="search"]', function (event) {
			event.preventDefault();
			show(searchUrl($(this), $(this).find('.tm-search').val().trim()), true, true);
		});

		// Back or Forward to an address whose page a search replaced; a jump inside the page needs nothing.
		window.addEventListener('popstate', function () {
			if (window.location.pathname + window.location.search !== shown) {
				window.location.reload();
			}
		});
	}

	setup($(document));
	markSearch();

	$(document).on('submit', 'form[data-confirm]', function (event) {
		if (!window.confirm($(this).attr('data-confirm'))) {
			event.preventDefault();
		}
	});
});
