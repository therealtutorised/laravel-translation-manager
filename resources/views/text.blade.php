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

<h4 id="tm-history">{{ trans('translation-tool::panel.text.history') }}</h4>
@if(count($locales) > 1 && ($historyLocale !== null || !$history->isEmpty()))
	<form class="form-inline tm-filters" method="GET" action="{{ route('translation-manager.text', ['group' => $group]) }}#tm-history">
		<input type="hidden" name="key" value="{{ $key }}">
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
@if($history->isEmpty())
	<p class="text-muted">{{ trans($historyLocale === null ? 'translation-tool::panel.text.noHistory' : 'translation-tool::panel.changes.none') }}</p>
@else
	@include('translation-tool::change_rows', ['changes' => $history, 'withKey' => false])
@endif
@endsection
