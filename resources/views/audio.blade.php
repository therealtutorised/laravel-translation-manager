@extends('translation-tool::super_layout')

@section('title', trans('translation-tool::panel.audio.title') . ' · ' . trans('translation-tool::panel.title'))

@section('content')
<h3>{{ trans('translation-tool::panel.audio.title') }}</h3>
<p>{{ trans('translation-tool::panel.audio.intro') }}</p>
@if($stale)
	{{-- The application's own check: the code its labels follow has changed. --}}
	<div class="alert alert-warning tm-audio-stale" role="alert">{{ trans('translation-tool::panel.audio.stale') }}</div>
@endif
@if($waiting !== null)
	{{-- For admins: what changed here since the files were last moved to the other server. --}}
	<p class="tm-audio-waiting"><a href="{{ route('translation-manager.audio.waiting') }}">{{ trans('translation-tool::panel.nav.audioWaiting') }}</a> @if($waiting)<span class="badge tm-waiting">{{ $waiting }}</span>@endif</p>
@endif

<form method="GET" action="{{ route('translation-manager.audio') }}" class="form-inline tm-audio-folders">
	<label for="tm-audio-folder">{{ trans('translation-tool::panel.audio.folder') }}</label>
	<select class="form-control" id="tm-audio-folder" name="folder">
		<option value="">{{ trans('translation-tool::panel.audio.choose') }}</option>
		@foreach($folders as $id => $label)
			<option value="{{ $id }}" @selected((string) $id === $folder)>{{ $label }}@if(in_array((string) $id, $unreachable, true)) ({{ trans('translation-tool::panel.audio.unreachable') }})@endif</option>
		@endforeach
	</select>
	<button type="submit" class="btn btn-default">{{ trans('translation-tool::panel.audio.show') }}</button>
	@if($canZip && $folder !== '' && $clips)
		{{-- For admins: the folder as it is now, for copying it to another server. --}}
		<a class="btn btn-default tm-audio-zip" href="{{ route('translation-manager.audio.zip', ['folder' => $folder]) }}"><span class="glyphicon glyphicon-save" aria-hidden="true"></span> {{ trans('translation-tool::panel.audio.zip') }}</a>
	@endif
</form>

@if($folder !== '')
	{{-- A clip that nothing plays and one that nobody can get to are both out of use: one tick box hides them. --}}
	@php
		$unused = collect($clips)->filter(fn ($clip) => !$clip->used || !$clip->reachable)->count();
		// Where the application says a file is missing, among the languages shown: clip id => language => true.
		$missing = [];
		foreach ($clips as $clip) {
			foreach (array_intersect($locales, $clip->missing) as $locale) {
				if (!isset($clip->urls[$locale])) {
					$missing[$clip->id][$locale] = true;
				}
			}
		}
		// The languages in which the folder has no file and none is missing: their columns are hidden until asked for. Not when that is every column.
		$silent = array_values(array_filter($locales, fn ($locale) => !collect($clips)->contains(fn ($clip) => isset($clip->urls[$locale]) || isset($missing[$clip->id][$locale]))));
		$silent = count($silent) < count($locales) ? $silent : [];
		// Clip id => how many clips are folded under it, and how many of those are in use: the others go when the clips out of use are hidden.
		$folds = array_count_values($under);
		$inUse = [];
		foreach ($clips as $clip) {
			if ($clip->used && $clip->reachable) {
				$inUse[$clip->id] = true;
			}
		}
		$foldsInUse = array_count_values(array_intersect_key($under, $inUse));
	@endphp
	@if(!$clips)
		<p class="text-muted">{{ trans('translation-tool::panel.audio.empty') }}</p>
	@else
		<div class="tm-audio-options">
			@if($under)
				{{-- On unless the person takes it off: a version is the same recording until someone gives it its own. --}}
				<label class="checkbox-inline"><input type="checkbox" id="tm-audio-versions" checked> {{ trans('translation-tool::panel.audio.withVersions') }}</label>
			@endif
			@if($under)
				{{-- Off unless the person asks: the versions are folded under their clips. --}}
				<label class="checkbox-inline"><input type="checkbox" id="tm-audio-all-versions"> {{ trans('translation-tool::panel.audio.allVersions', ['count' => count($under)]) }}</label>
			@endif
			@if($unused)
				<label class="checkbox-inline"><input type="checkbox" id="tm-audio-hide-unused"> {{ trans_choice('translation-tool::panel.audio.hideUnused', $unused, ['count' => $unused]) }}</label>
			@endif
			@if($missing)
				<label class="checkbox-inline"><input type="checkbox" id="tm-audio-only-missing"> {{ trans_choice('translation-tool::panel.audio.onlyMissing', count($missing), ['count' => count($missing)]) }}</label>
			@endif
			@if($silent)
				<label class="checkbox-inline"><input type="checkbox" id="tm-audio-all-languages"> {{ trans('translation-tool::panel.audio.allLanguages', ['list' => implode(', ', $silent)]) }}</label>
			@endif
		</div>
		<table class="table table-bordered table-condensed tm-audio-table">
			<thead>
				<tr>
					<th class="tm-key">{{ trans('translation-tool::panel.audio.clip') }}</th>
					@foreach($locales as $locale)
						<th @class(['tm-audio-silent' => in_array($locale, $silent, true)])>
							{{ $locale }}
							@if($locale === $source)
								<small class="text-muted">{{ trans('translation-tool::panel.grid.source') }}</small>
							@elseif($locale === $reference)
								<small class="text-muted">{{ trans('translation-tool::panel.grid.reference') }}</small>
							@endif
							@php $gaps = collect($missing)->filter(fn ($languages) => isset($languages[$locale]))->count(); @endphp
							@if($gaps)
								<span class="badge tm-audio-gaps" title="{{ trans_choice('translation-tool::panel.audio.missingCount', $gaps, ['count' => $gaps]) }}">{{ $gaps }}</span>
							@endif
						</th>
					@endforeach
				</tr>
			</thead>
			<tbody>
				@foreach($clips as $clip)
					@php
						// A version is a row only under a clip the folder has: one whose clip is not listed stands alone.
						$isVersion = isset($under[$clip->id]);
						$folded = $folds[$clip->id] ?? 0;
						$foldedInUse = $foldsInUse[$clip->id] ?? 0;
						// A version in use under a clip that is not: when the clips out of use are hidden, it is a row of its own.
						$underUnused = $isVersion && !isset($inUse[$under[$clip->id]]);
						// A clip with a lang key shows that key's text, and only to who may see the key; the application's own text is for clips without a key.
						$hasKey = $clip->file !== null && $clip->key !== null;
						$keyed = $hasKey && isset($texts[$clip->file][$clip->key]);
					@endphp
					<tr class="{{ $isVersion ? 'tm-audio-version' : '' }}{{ $underUnused ? ' tm-audio-under-unused' : '' }}{{ $clip->used && $clip->reachable ? '' : ' tm-audio-unused' }}{{ isset($missing[$clip->id]) ? ' tm-audio-row-gap' : '' }}" @if($isVersion) data-under="{{ $under[$clip->id] }}" @endif>
						<td class="tm-key">
							{{ $clip->label }}
							{{-- What sort of clip this is: in the application's words, or the tool's own word for a version. --}}
							@if(filled($clip->kind))
								<span class="label label-primary tm-audio-kind" @if(filled($clip->kindTitle)) title="{{ $clip->kindTitle }}" @endif>{{ $clip->kind }}</span>
							@elseif($isVersion)
								<span class="label label-primary tm-audio-kind" title="{{ trans('translation-tool::panel.audio.versionTitle') }}">{{ trans('translation-tool::panel.audio.version') }}</span>
							@endif
							@if(!$clip->used)
								<span class="label label-default" title="{{ trans('translation-tool::panel.audio.unusedTitle') }}">{{ trans('translation-tool::panel.audio.unused') }}</span>
							@elseif(!$clip->reachable)
								<span class="label label-default tm-audio-unreachable" title="{{ trans('translation-tool::panel.audio.unreachableTitle') }}">{{ trans('translation-tool::panel.audio.unreachable') }}</span>
							@elseif($clip->fixed)
								<span class="label label-info tm-audio-fixed" title="{{ trans('translation-tool::panel.audio.fixedTitle') }}">{{ trans('translation-tool::panel.audio.fixed') }}</span>
							@endif
							@if($keyed)
								<div><a class="small" href="{{ route('translation-manager.text', ['group' => $clip->file, 'key' => $clip->key]) }}">{{ $clip->file }}.<strong>{{ $clip->key }}</strong></a></div>
							@endif
							@if($folded)
								{{-- Opens the rows folded under this one. The two marks are what a folded row can't say itself; the script shows them. --}}
								<div class="tm-audio-folds{{ $foldedInUse ? '' : ' tm-audio-folds-unused' }}">
									{{-- Two counts: the second is shown while the clips out of use are hidden. --}}
									<button type="button" class="btn btn-link btn-xs tm-audio-fold" data-clip="{{ $clip->id }}" aria-expanded="false" title="{{ trans('translation-tool::panel.audio.foldTitle') }}"><span class="glyphicon glyphicon-chevron-right" aria-hidden="true"></span> <span class="tm-audio-fold-all">{{ trans_choice('translation-tool::panel.audio.versionCount', $folded, ['count' => $folded]) }}</span>@if($foldedInUse)<span class="tm-audio-fold-used">{{ trans_choice('translation-tool::panel.audio.versionCount', $foldedInUse, ['count' => $foldedInUse]) }}</span>@endif</button>
									<span class="label label-warning tm-audio-fold-differs" title="{{ trans('translation-tool::panel.audio.foldDiffers') }}">{{ trans('translation-tool::panel.audio.differs') }}</span>
									<span class="label label-danger tm-audio-fold-gap" title="{{ trans('translation-tool::panel.audio.foldMissing') }}">{{ trans('translation-tool::panel.audio.missing') }}</span>
								</div>
							@endif
						</td>
						@foreach($locales as $locale)
							@php $text = $hasKey ? ($keyed ? ($texts[$clip->file][$clip->key][$locale] ?? null) : null) : ($clip->texts[$locale] ?? null); @endphp
							<td class="tm-audio-cell{{ isset($clip->urls[$locale]) ? '' : ' tm-audio-cell-none' }}{{ isset($missing[$clip->id][$locale]) ? ' tm-audio-cell-gap' : '' }}{{ in_array($locale, $silent, true) ? ' tm-audio-silent' : '' }}">
								@if(filled($text))
									<div class="tm-audio-text" @if(HighSolutions\TranslationManager\Service::isRtl($locale)) dir="rtl" @endif>{!! nl2br(e($text)) !!}</div>
								@endif
								@if(isset($missing[$clip->id][$locale]))
									{{-- Shown while the cell has no file: an upload takes the mark away. --}}
									<span class="label label-danger tm-audio-gap" title="{{ trans('translation-tool::panel.audio.missingTitle') }}">{{ trans('translation-tool::panel.audio.missing') }}</span>
								@endif
								@include('translation-tool::audio_cell')
							</td>
						@endforeach
					</tr>
				@endforeach
			</tbody>
		</table>
	@endif
@endif
@endsection
