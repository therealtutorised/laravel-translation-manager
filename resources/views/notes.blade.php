{{-- The shared notes of a file or of a key: the list and the forms. $notes, $file, $noteKey (null for the file's notes), $noteLocales (the languages a key's note can be about). --}}
@php
	$notesOf = app(HighSolutions\TranslationManager\Notes::class);
	$service = app(HighSolutions\TranslationManager\Service::class);
	$noteLocales = $noteKey === null ? [] : $noteLocales;
@endphp
<p class="text-muted">{{ trans('translation-tool::panel.notes.' . ($noteKey === null ? 'helpFile' : 'help')) }}</p>
@if($notes->isEmpty())
	<p class="text-muted">{{ trans('translation-tool::panel.notes.none') }}</p>
@else
	<ul class="list-unstyled tm-note-list">
		@foreach($notes as $note)
			<li class="tm-note">
				<div class="tm-note-head">
					<strong>{{ $note->user_name ?? '#' . $note->user_id }}</strong>
					· {{ $service::time($note->created_at) }}
					@if($note->edited())
						· {{ trans('translation-tool::panel.notes.edited') }}
					@endif
					@if($note->locale !== null)
						<span class="label label-default">{{ $note->locale }}</span>
					@endif
				</div>
				{{-- dir="auto": a note in Arabic reads from the right whatever the page's language is. --}}
				<div class="tm-note-body" dir="auto">{!! nl2br(e($note->body)) !!}</div>
				@if($notesOf->mayDelete($note))
					<div class="tm-note-actions">
						@if($notesOf->mayChange($note))
							<button type="button" class="btn btn-xs btn-default" data-toggle="collapse" data-target="#tm-note-edit-{{ $note->id }}" aria-expanded="false" aria-controls="tm-note-edit-{{ $note->id }}">{{ trans('translation-tool::panel.notes.edit') }}</button>
						@endif
						<form method="POST" action="{{ route('translation-manager.notes.destroy', ['note' => $note->id]) }}" data-confirm="{{ trans('translation-tool::panel.notes.deleteConfirm') }}">
							@csrf
							@method('DELETE')
							<button type="submit" class="btn btn-xs btn-default">{{ trans('translation-tool::panel.notes.delete') }}</button>
						</form>
					</div>
					@if($notesOf->mayChange($note))
						<form class="collapse tm-note-edit" id="tm-note-edit-{{ $note->id }}" method="POST" action="{{ route('translation-manager.notes.update', ['note' => $note->id]) }}">
							@csrf
							@method('PUT')
							<textarea class="form-control" name="body" rows="3" maxlength="{{ $notesOf::MAX }}" required dir="auto" aria-label="{{ trans('translation-tool::panel.notes.body') }}">{{ $note->body }}</textarea>
							<button type="submit" class="btn btn-sm btn-primary">{{ trans('translation-tool::panel.notes.save') }}</button>
						</form>
					@endif
				@endif
			</li>
		@endforeach
	</ul>
@endif
<form class="tm-note-add" method="POST" action="{{ route('translation-manager.notes.store', ['group' => $file]) }}">
	@csrf
	@if($noteKey !== null)
		<input type="hidden" name="key" value="{{ $noteKey }}">
	@endif
	<div class="form-group">
		<label for="tm-note-body">{{ trans('translation-tool::panel.notes.add') }}</label>
		<textarea class="form-control" id="tm-note-body" name="body" rows="3" maxlength="{{ $notesOf::MAX }}" required dir="auto"></textarea>
	</div>
	@if($noteLocales)
		<div class="form-group form-inline">
			<label for="tm-note-lang">{{ trans('translation-tool::panel.notes.about') }}</label>
			<select class="form-control" id="tm-note-lang" name="lang">
				<option value="">{{ trans('translation-tool::panel.notes.allLanguages') }}</option>
				@foreach($noteLocales as $locale)
					<option value="{{ $locale }}">{{ trans('translation-tool::panel.notes.oneLanguage', ['language' => $locale]) }}</option>
				@endforeach
			</select>
		</div>
	@endif
	<button type="submit" class="btn btn-primary">{{ trans('translation-tool::panel.notes.save') }}</button>
</form>
