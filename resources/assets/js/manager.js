/* The translation grid: in-place editing, conflicts, sorting and the key filter. */
jQuery(function ($) {
	'use strict';

	var TM = window.TranslationManager || { texts: {} };
	var statuses = 'status-saved status-published status-conflict';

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
