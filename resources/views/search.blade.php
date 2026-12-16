@extends('translation-tool::layout')

@section('title', trans('translation-tool::panel.search.title') . ' · ' . trans('translation-tool::panel.title'))

@section('main')
<h3>{{ trans('translation-tool::panel.search.title') }}</h3>
<p class="text-muted">{{ trans('translation-tool::panel.search.start') }}</p>

@include('translation-tool::filters', [
	'action' => route('translation-manager.search'),
	'withQuery' => true,
	'groupOptions' => collect($menu)->mapWithKeys(fn ($entry, $name) => [$name === '' ? HighSolutions\TranslationManager\Finder::NO_GROUP : $name => $entry['label']])->all(),
])

<div class="tm-live">
	@if($searched)
		@if($more)
			<p class="alert alert-info">{{ trans('translation-tool::panel.search.more', ['count' => HighSolutions\TranslationManager\Finder::LIMIT]) }}</p>
		@endif
		@if($rows !== [])
			<div class="tm-tools">
				@include('translation-tool::sheet_button', ['file' => null])
			</div>
			@include('translation-tool::sheet_upload')
		@endif
		{{-- Someone who sees one content group would read the same label on every row. --}}
		@include('translation-tool::grid', ['groupLabels' => count($menu) > 1 ? array_map(fn ($entry) => $entry['label'], $menu) : null])
	@endif
</div>
@endsection
