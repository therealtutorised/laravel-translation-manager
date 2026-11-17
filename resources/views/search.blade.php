@extends('translation-manager::layout')

@section('title', trans('translation-manager::panel.search.title') . ' · ' . trans('translation-manager::panel.title'))

@section('main')
<h3>{{ trans('translation-manager::panel.search.title') }}</h3>
<p class="text-muted">{{ trans('translation-manager::panel.search.start') }}</p>

@include('translation-manager::filters', [
	'action' => route('translation-manager.search'),
	'withQuery' => true,
	'groupOptions' => collect($menu)->mapWithKeys(fn ($entry, $name) => [$name === '' ? HighSolutions\TranslationManager\Finder::NO_GROUP : $name => $entry['label']])->all(),
])

@if($searched)
	@if($more)
		<p class="alert alert-info">{{ trans('translation-manager::panel.search.more', ['count' => HighSolutions\TranslationManager\Finder::LIMIT]) }}</p>
	@endif
	@include('translation-manager::grid')
@endif
@endsection
