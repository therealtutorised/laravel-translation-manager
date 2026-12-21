@extends('translation-tool::layout')

@section('title', $group . '.' . $key . ' · ' . trans('translation-tool::panel.title'))

@section('main')
@php
	$access = app(HighSolutions\TranslationManager\Access::class);
	$service = app(HighSolutions\TranslationManager\Service::class);
	$contentGroups = app(HighSolutions\TranslationManager\ContentGroups::class);
	$contentGroup = $contentGroups->of($group, $key);
	$file = $group;
	$cells = $rows[$group][$key];
@endphp
@php
	$back = collect($menu)->pluck('files')->flatten(1)->first(fn ($item) => $item['file'] === $group && in_array($item['in'], [null, $contentGroup ?? HighSolutions\TranslationManager\Finder::NO_GROUP], true));
@endphp
<p>
	<a class="tm-panel-back" href="#" hidden>&larr; {{ trans('translation-tool::panel.find.back') }}</a>
	<a class="tm-file-link" href="{{ route('translation-manager.view', array_filter(['group' => $group, 'in' => $back['in'] ?? null])) }}">&larr; {{ trans('translation-tool::panel.text.back') }}</a>
</p>
<h3>{{ $group }}.<strong>{{ $key }}</strong></h3>
@if($contentGroup !== null)
	<p class="text-muted">{{ trans('translation-tool::panel.filters.in') }}: {{ $contentGroups->labels()[$contentGroup] ?? $contentGroup }}</p>
@endif

<table class="table table-bordered tm-grid tm-single">
	<tbody>
		@foreach($locales as $locale)
			<tr data-edit="{{ route('translation-manager.edit', ['group' => $file]) }}" data-resolve="{{ route('translation-manager.resolve', ['group' => $file]) }}" data-confirm="{{ route('translation-manager.confirm', ['group' => $file]) }}">
				<th class="tm-locale">{{ $locale }}</th>
				@include('translation-tool::cell')
			</tr>
		@endforeach
	</tbody>
</table>

<div class="tm-notes" id="tm-notes">
	<h4>{{ trans('translation-tool::panel.notes.title') }}</h4>
	@include('translation-tool::notes', ['notes' => app(HighSolutions\TranslationManager\Notes::class)->ofKey($group, $key), 'noteKey' => $key, 'noteLocales' => $languages['all']])
</div>

<h4 id="tm-history">{{ trans('translation-tool::panel.text.history') }}</h4>
@if(count($locales) > 1 && ($historyLocale !== null || !$history->isEmpty() || $toolLines))
	<form class="form-inline tm-filters" method="GET" action="{{ route('translation-manager.text', ['group' => $group]) }}#tm-history">
		<input type="hidden" name="key" value="{{ $key }}">
		{{-- Choosing a language keeps the tool's own lines shown. --}}
		@if($all)
			<input type="hidden" name="all" value="1">
		@endif
		<div class="form-group">
			<label for="tm-history-lang">{{ trans('translation-tool::panel.changes.language') }}</label>
			<select class="form-control" id="tm-history-lang" name="lang">
				<option value="">{{ trans('translation-tool::panel.filters.all') }}</option>
				@foreach($locales as $locale)
					<option value="{{ $locale }}" @selected($historyLocale === $locale)>{{ $locale }}</option>
				@endforeach
			</select>
		</div>
		<button type="submit" class="btn btn-primary">{{ trans('translation-tool::panel.filters.apply') }}</button>
	</form>
@endif
@if($history->isEmpty() && !$toolLines)
	<p class="text-muted">{{ trans($historyLocale === null ? 'translation-tool::panel.text.noHistory' : 'translation-tool::panel.changes.none') }}</p>
@else
	{{-- What the tool did after deploys is left out until asked for: those lines change no text. --}}
	@if($all)
		<p><a class="tm-tool-lines" href="{{ request()->fullUrlWithoutQuery(['all']) }}">{{ trans('translation-tool::panel.text.hideTool') }}</a></p>
	@elseif($toolLines)
		<p><a class="tm-tool-lines" href="{{ request()->fullUrlWithQuery(['all' => 1]) }}">{{ trans('translation-tool::panel.text.showTool', ['count' => $toolLines]) }}</a></p>
	@endif
	@if($history->isNotEmpty())
		@include('translation-tool::change_rows', ['changes' => $history, 'withKey' => false])
	@endif
@endif
@endsection
