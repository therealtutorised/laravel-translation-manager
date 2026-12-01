/* The translation grid: in-place editing, conflicts, sorting and the key filter. */
jQuery(function ($) {
	'use strict';

	var TM = window.TranslationManager || { texts: {} };
	var statuses = 'status-saved status-published status-conflict';
	// The tool also runs in a side panel beside an application page (find mode).
	var inPanel = window.parent !== window;

	$.ajaxSetup({ headers: { 'X-CSRF-TOKEN': TM.csrf } });

	function failure(xhr) {
		if (xhr && xhr.status === 403) {
			return TM.texts.forbidden;
		}

		return (xhr && xhr.responseJSON && xhr.responseJSON.message) || TM.texts.failed;
	}

	// A conflict is settled through its own URL; typing a new text there keeps that text.
	function url($element) {
		var $row = $element.closest('tr');

		return $element.attr('data-keep') ? $row.attr('data-resolve') : $row.attr('data-edit');
	}

	$('.tm-editable').each(function () {
		var $text = $(this);

		$text.editable({
			type: 'textarea',
			rows: 4,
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
			// After a save, open the same language on the next row.
			if (reason !== 'save' && reason !== 'nochange') {
				return;
			}

			// One text in the panel: its rows are languages, and the person is looking at the page.
			if (inPanel && $(this).closest('table').hasClass('tm-single')) {
				return;
			}

			var column = $(this).closest('td').index();
			var $next = $(this).closest('tr').nextAll(':visible').first().children().eq(column).find('.tm-editable');
			if ($next.length) {
				setTimeout(function () { $next.editable('show'); }, 300);
			}
		});
	});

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
				window.alert(failure(xhr));
				$button.closest('.tm-conflict-actions').find('button').prop('disabled', false);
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
					finish(failure(xhr));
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
				window.alert(failure(xhr));
			});
	});

	if (inPanel) {
		// The full grid needs the whole window.
		$('.tm-file-link').attr('target', '_blank');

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

	$('.tm-grid').not('.tm-single').tablesorter({
		textExtraction: function (node) {
			var $text = $(node).find('.tm-text, .tm-key a').first();

			return ($text.length ? $text : $(node)).text();
		}
	});

	$('.tm-key-filter').on('input', function () {
		var query = this.value.toLowerCase();

		$('.tm-grid tbody tr').each(function () {
			var key = ($(this).attr('data-key') || '').toLowerCase();
			$(this).toggle(!query || key.indexOf(query) !== -1);
		});
	});

	$(document).on('submit', 'form[data-confirm]', function (event) {
		if (!window.confirm($(this).attr('data-confirm'))) {
			event.preventDefault();
		}
	});
});
