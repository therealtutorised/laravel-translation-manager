/* Audio clips: play, change, download and delete, wherever a clip's buttons are shown; the audio page's own controls. */
jQuery(function ($) {
	'use strict';

	var TM = window.TranslationManager || { texts: {} };
	var A = TM.audio;
	if (!A) {
		return;
	}

	// One player for the page, so two clips never play at once.
	var player = new window.Audio();
	var playing = null;

	function icon($clip, name) {
		$clip.find('.tm-audio-play .glyphicon').attr('class', 'glyphicon glyphicon-' + name);
	}

	function stop() {
		player.pause();
		if (playing) {
			icon(playing, 'play');
		}
		playing = null;
	}

	player.addEventListener('ended', stop);
	player.addEventListener('error', function () {
		if (playing) {
			stop();
			window.alert(A.texts.failed);
		}
	});

	// Every place on the page that shows this clip in this language.
	function shown(folder, clip, locale) {
		return $('.tm-audio').filter(function () {
			var $clip = $(this);

			return $clip.attr('data-folder') === folder && $clip.attr('data-clip') === clip && $clip.attr('data-locale') === locale;
		});
	}

	function show($clip, state) {
		var url = state.url || '';

		if (playing && playing[0] === $clip[0]) {
			stop();
		}
		$clip.attr('data-audio', url).toggleClass('tm-audio-none', !url).toggleClass('tm-audio-differs', !!state.differs);
		if (url) {
			$clip.find('.tm-audio-download').attr('href', url);
		} else {
			$clip.find('.tm-audio-download').removeAttr('href');
		}
		$clip.closest('.tm-audio-cell').toggleClass('tm-audio-cell-none', !url);
	}

	function failure(xhr) {
		var json = xhr.responseJSON || {};

		if (xhr.status === 401 || xhr.status === 419) {
			return TM.texts.signedOut;
		}
		if (xhr.status === 403) {
			return TM.texts.forbidden;
		}
		if (xhr.status === 413) {
			return A.texts.tooLarge;
		}
		if (xhr.status === 422 && json.errors) {
			for (var field in json.errors) {
				return json.errors[field][0];
			}
		}

		return A.texts.failed;
	}

	function send($clip, url, body) {
		var folder = $clip.attr('data-folder');
		var locale = $clip.attr('data-locale');

		body.append('folder', folder);
		body.append('clip', $clip.attr('data-clip'));
		body.append('locale', locale);
		$clip.addClass('tm-audio-busy');

		$.ajax({ url: url, method: 'POST', data: body, processData: false, contentType: false, dataType: 'json' })
			.done(function (response) {
				// The answer lists the clip and its versions: all of them may have changed.
				$.each(response.clips || {}, function (clip, state) {
					shown(folder, clip, locale).each(function () {
						show($(this), state);
					});
				});
				foldMarks();
			})
			.fail(function (xhr) {
				window.alert(failure(xhr));
			})
			.always(function () {
				$clip.removeClass('tm-audio-busy');
			});
	}

	$(document).on('click', '.tm-audio-play', function () {
		var $clip = $(this).closest('.tm-audio');

		if (playing && playing[0] === $clip[0]) {
			stop();

			return;
		}
		stop();
		player.src = $clip.attr('data-audio');
		playing = $clip;
		icon($clip, 'pause');
		var started = player.play();
		if (started && started.catch) {
			// A refused start reaches the player's own error handler or is the person's own stop.
			started.catch(function () {});
		}
	});

	// The versions of a clip on the audio page that hold, in the clip's language, a recording that is not the clip's.
	function ownRecordings($clip) {
		var clip = $clip.attr('data-clip');
		var locale = $clip.attr('data-locale');

		return $clip.closest('.tm-audio-table').find('tr.tm-audio-version').filter(function () {
			return $(this).attr('data-under') === clip;
		}).find('.tm-audio-differs:not(.tm-audio-none)').filter(function () {
			return $(this).attr('data-locale') === locale;
		});
	}

	// One file input for the page, never shown and never part of a form.
	var $file = $('<input type="file" accept=".mp3,audio/mpeg" class="hidden">').appendTo(document.body);
	var target = null;

	$(document).on('click', '.tm-audio-change', function () {
		target = $(this).closest('.tm-audio');
		$file.val('');
		$file.trigger('click');
	});

	$file.on('change', function () {
		if (!target || !this.files.length) {
			return;
		}

		var body = new window.FormData();
		var $versions = $('#tm-audio-versions');
		// Without the tick box the page shows no versions, and the upload reaches them as the default says.
		var withVersions = !$versions.length || $versions.prop('checked');

		// A version's own recording may be on a folded row: it is not replaced unseen.
		if (withVersions && ownRecordings(target).length && !window.confirm(A.texts.confirmVersions)) {
			$file.val('');

			return;
		}
		body.append('audio', this.files[0]);
		if (withVersions) {
			body.append('versions', '1');
		}
		send(target, A.store, body);
		$file.val('');
	});

	$(document).on('click', '.tm-audio-delete', function () {
		var $clip = $(this).closest('.tm-audio');

		if (!window.confirm(A.texts.confirmDelete)) {
			return;
		}

		var body = new window.FormData();

		body.append('_method', 'DELETE');
		send($clip, A.destroy, body);
	});

	// The grids: a cell has only a slot for its clip. The buttons are put in when the slot comes near the window,
	// since a large file has thousands of cells.
	var template = document.getElementById('tm-audio-buttons');

	function fill(slot) {
		var $slot = $(slot);
		var can = $slot.attr('data-can') || '';
		var url = $slot.attr('data-audio');

		if (!template || !$slot.hasClass('tm-audio-slot')) {
			return;
		}
		$slot.removeClass('tm-audio-slot').append(document.importNode(template.content, true));
		if (can.indexOf('c') === -1) {
			$slot.find('.tm-audio-change').remove();
		}
		if (can.indexOf('d') === -1) {
			$slot.find('.tm-audio-delete').remove();
		}

		var $download = $slot.find('.tm-audio-download');

		$download.attr('download', ($slot.attr('data-clip') || '').replace(/[^\p{L}\p{N}._-]+/gu, '_') + '-' + $slot.attr('data-locale') + '.mp3');
		if (url) {
			$download.attr('href', url);
		}
	}

	var near = window.IntersectionObserver ? new window.IntersectionObserver(function (entries) {
		entries.forEach(function (entry) {
			if (entry.isIntersecting) {
				near.unobserve(entry.target);
				fill(entry.target);
			}
		});
	}, { rootMargin: '600px 0px' }) : null;

	function slots() {
		$('.tm-audio-slot').each(function () {
			if (near) {
				near.observe(this);
			} else {
				fill(this);
			}
		});
	}

	slots();

	// The grids: a tick above the rows hides the clips' buttons in the cells. The browser keeps the choice.
	var SHOW = 'translation-tool.audio.inGrid';
	var inGrid = true;

	try {
		inGrid = window.localStorage.getItem(SHOW) !== '0';
	} catch (e) {
		// Storage is off: the buttons show.
	}

	function showInGrid() {
		$(document.documentElement).toggleClass('tm-audio-hidden', !inGrid);
		$('.tm-audio-show').prop('checked', inGrid);
		if (!inGrid && playing && playing.closest('.tm-grid:not(.tm-single)').length) {
			stop();
		}
	}

	showInGrid();
	// New rows bring new slots and a new tick box (manager.js).
	$(document).on('tm:live', function () {
		slots();
		showInGrid();
	});

	$(document).on('change', '.tm-audio-show', function () {
		inGrid = $(this).prop('checked');
		try {
			window.localStorage.setItem(SHOW, inGrid ? '1' : '0');
		} catch (e) {
			// Storage is off: the choice lasts for this page.
		}
		showInGrid();
	});

	// The audio page: a chosen folder opens at once.
	$(document).on('change', '#tm-audio-folder', function () {
		this.form.submit();
	});

	// The audio page: a clip's versions are folded under its row. A folded row can't show its own marks, so the clip's row says when a version differs or lacks a file.
	function foldMarks() {
		var differs = Object.create(null);
		var gaps = Object.create(null);
		var hidden = $('.tm-audio-table').hasClass('tm-audio-hide-unused');

		$('.tm-audio-table tr.tm-audio-version').each(function () {
			var $row = $(this);
			var under = $row.attr('data-under');

			// A version that the page hides with the clips out of use has nothing to say.
			if (hidden && $row.hasClass('tm-audio-unused')) {
				return;
			}
			if ($row.find('.tm-audio-differs:not(.tm-audio-none)').length) {
				differs[under] = true;
			}
			if ($row.find('td.tm-audio-cell-gap.tm-audio-cell-none').length) {
				gaps[under] = true;
			}
		});
		$('.tm-audio-fold').each(function () {
			var clip = $(this).attr('data-clip');

			$(this).closest('tr').toggleClass('tm-audio-has-differs', !!differs[clip]).toggleClass('tm-audio-has-gap', !!gaps[clip]);
		});
	}

	$(document).on('click', '.tm-audio-fold', function () {
		var $button = $(this);
		var clip = $button.attr('data-clip');
		var open = $button.attr('aria-expanded') !== 'true';

		$button.attr('aria-expanded', open ? 'true' : 'false').closest('tr').toggleClass('tm-audio-open', open);
		$button.find('.glyphicon').attr('class', 'glyphicon glyphicon-chevron-' + (open ? 'down' : 'right'));
		$('.tm-audio-table tr.tm-audio-version').filter(function () {
			return $(this).attr('data-under') === clip;
		}).toggleClass('tm-audio-version-open', open);
	});

	// The audio page: a tick box that puts a class on the table. The browser keeps the choice.
	function kept(box, key, name) {
		function apply(save) {
			var $box = $(box);

			if (!$box.length) {
				return;
			}
			$('.tm-audio-table').toggleClass(name, $box.prop('checked'));
			foldMarks();
			if (save) {
				try {
					window.localStorage.setItem(key, $box.prop('checked') ? '1' : '0');
				} catch (e) {
					// Storage is off: the choice lasts for this page.
				}
			}
		}

		try {
			$(box).prop('checked', window.localStorage.getItem(key) === '1');
		} catch (e) {
			// Storage is off: the box stays as the page made it.
		}
		apply(false);

		$(document).on('change', box, function () {
			apply(true);
		});
	}

	// Hide the clips nothing plays.
	kept('#tm-audio-hide-unused', 'translation-tool.audio.hideUnused', 'tm-audio-hide-unused');
	// Show every clip's versions, which are folded under their clips otherwise.
	kept('#tm-audio-all-versions', 'translation-tool.audio.allVersions', 'tm-audio-all-versions');
	foldMarks();

	// The audio page: the columns of the languages the folder has no audio in. Not kept: each folder has its own.
	$(document).on('change', '#tm-audio-all-languages', function () {
		$('.tm-audio-table').toggleClass('tm-audio-all-languages', $(this).prop('checked'));
	});

	// The audio page: show only the clips with a missing file. Not kept: it is a look, not a habit.
	$(document).on('change', '#tm-audio-only-missing', function () {
		$('.tm-audio-table').toggleClass('tm-audio-only-missing', $(this).prop('checked'));
	});
});
