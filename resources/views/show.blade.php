@extends('translation-tool::layout')

@php $label = app(HighSolutions\TranslationManager\Service::class)->fileLabel($group); @endphp

@section('title', $label . ' · ' . trans('translation-tool::panel.title'))

@section('main')
<h3>
	{{ $label }}
	@if($label !== $group)
		<small>{{ $group }}</small>
	@endif
</h3>
<p class="text-muted">{{ trans('translation-tool::panel.help') }}</p>

@include('translation-tool::filters', [
	'action' => route('translation-manager.view', ['group' => $group]),
	'withQuery' => false,
	'groupOptions' => $inFile,
])

<div class="tm-tools">
	<input type="search" class="form-control tm-key-filter" placeholder="{{ trans('translation-tool::panel.filters.keys') }}" aria-label="{{ trans('translation-tool::panel.filters.keys') }}">
	<button type="button" class="btn btn-default" data-toggle="collapse" data-target="#tm-add" aria-expanded="false" aria-controls="tm-add">
		<i class="glyphicon glyphicon-plus"></i> {{ trans('translation-tool::panel.add.button') }}
	</button>
	@include('translation-tool::sheet_button', ['file' => $group])
</div>

<div class="collapse" id="tm-add">
	<form class="well" method="POST" action="{{ route('translation-manager.add', ['group' => $group]) }}">
		@csrf
		<div class="form-group">
			<label for="tm-add-keys">{{ trans('translation-tool::panel.add.lines') }}</label>
			<textarea class="form-control" id="tm-add-keys" rows="3" name="keys"></textarea>
		</div>
		<button type="submit" class="btn btn-primary">{{ trans('translation-tool::panel.add.submit') }}</button>
	</form>
</div>
@include('translation-tool::sheet_upload')

@include('translation-tool::grid')
@endsection
