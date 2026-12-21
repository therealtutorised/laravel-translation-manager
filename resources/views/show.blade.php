@extends('translation-tool::layout')

@php
	$label = app(HighSolutions\TranslationManager\Service::class)->fileLabel($group);
	$fileNotes = app(HighSolutions\TranslationManager\Notes::class)->ofFile($group);
	// Open after a note was saved or deleted, so the person sees what changed.
	$notesOpen = (bool) session(HighSolutions\TranslationManager\NoteController::OPEN);
@endphp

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

<div class="tm-tools tm-live">
	<input type="search" class="form-control tm-key-filter" placeholder="{{ trans('translation-tool::panel.filters.keys') }}" aria-label="{{ trans('translation-tool::panel.filters.keys') }}">
	<button type="button" class="btn btn-default" data-toggle="collapse" data-target="#tm-add" aria-expanded="false" aria-controls="tm-add">
		<i class="glyphicon glyphicon-plus"></i> {{ trans('translation-tool::panel.add.button') }}
	</button>
	@include('translation-tool::sheet_button', ['file' => $group])
	<button type="button" class="btn btn-default @if($fileNotes->isNotEmpty()) tm-has-notes @endif" data-toggle="collapse" data-target="#tm-notes" aria-expanded="{{ $notesOpen ? 'true' : 'false' }}" aria-controls="tm-notes">
		<i class="glyphicon glyphicon-comment"></i> {{ trans('translation-tool::panel.notes.button', ['count' => $fileNotes->count()]) }}
	</button>
	@if($canOrder)
		{{-- Shown once the file has an order; the first move shows it without a reload. --}}
		<form method="POST" action="{{ route('translation-manager.order.reset', ['group' => $group]) }}" class="tm-order-reset" data-confirm="{{ trans('translation-tool::panel.order.resetConfirm') }}" @if(!$ordered) hidden @endif>
			@csrf
			@method('DELETE')
			<button type="submit" class="btn btn-default">{{ trans('translation-tool::panel.order.reset') }}</button>
		</form>
	@endif
</div>
@if($isAdmin)
	{{-- Why the rows can't be moved: a filter of the page, or the key filter or a column sort (manager.js). --}}
	<p class="text-muted tm-order-off tm-live" @if($canOrder) hidden @endif>{{ trans('translation-tool::panel.order.off') }}</p>
@endif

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
<div class="collapse @if($notesOpen) in @endif" id="tm-notes">
	<div class="well tm-notes">
		@include('translation-tool::notes', ['notes' => $fileNotes, 'file' => $group, 'noteKey' => null, 'noteLocales' => []])
	</div>
</div>

<div class="tm-live">
	@include('translation-tool::grid')
</div>
@endsection
