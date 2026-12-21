@extends('translation-tool::super_layout')

@section('title', trans('translation-tool::panel.translators.title') . ' · ' . trans('translation-tool::panel.title'))

@section('content')
<h3>{{ trans('translation-tool::panel.translators.title') }}</h3>
<p>{{ trans('translation-tool::panel.translators.intro') }}</p>

@php
	// A failed save comes back with the form's own values; "row" says which form it was.
	$failedRow = old('row');
	$rows = $accounts->map(fn ($account) => ['id' => (string) $account->id, 'account' => $account])->all();
	$rows[] = ['id' => 'new', 'account' => null];
@endphp

<table class="table table-bordered tm-grants">
	<thead>
		<tr>
			<th>{{ trans('translation-tool::panel.translators.account') }}</th>
			<th>{{ trans('translation-tool::panel.translators.locales') }}</th>
			<th>{{ trans('translation-tool::panel.translators.groups') }}</th>
			<th>{{ trans('translation-tool::panel.translators.reference') }}</th>
			<th></th>
		</tr>
	</thead>
	<tbody>
		@foreach($rows as $row)
			@php
				$account = $row['account'];
				$grant = $account?->grant;
				$isNew = $account === null;
				$form = 'tm-translator-' . $row['id'];
				$old = $failedRow === $row['id'] ? fn ($field, $default) => old($field, $default) : fn ($field, $default) => $default;
				$chosenLocales = (array) $old('locales', $grant?->locales ?? []);
				$chosenGroups = (array) $old('content_groups', $grant?->content_groups ?? []);
				$chosenReference = $old('reference_locale', $grant?->reference_locale);
			@endphp
			<tr>
				<td class="tm-account">
					@if($isNew)
						<strong>{{ trans('translation-tool::panel.translators.new') }}</strong>
					@endif
					{{-- The data-*ignore attributes keep password managers from filling the admin's own sign-in here. --}}
					<input type="hidden" name="row" value="{{ $row['id'] }}" form="{{ $form }}">
					<label for="{{ $form }}-name">{{ trans('translation-tool::panel.translators.name') }}</label>
					<input type="text" class="form-control" id="{{ $form }}-name" name="name" form="{{ $form }}" value="{{ $old('name', $account?->name) }}" maxlength="100" required>
					<label for="{{ $form }}-username">{{ trans('translation-tool::panel.translators.username') }}</label>
					<input type="text" class="form-control" id="{{ $form }}-username" name="username" form="{{ $form }}" value="{{ $old('username', $account?->username) }}" maxlength="100" autocomplete="off" data-lpignore="true" data-1p-ignore data-bwignore required>
					<label for="{{ $form }}-password">{{ trans($isNew ? 'translation-tool::panel.translators.password' : 'translation-tool::panel.translators.newPassword') }}</label>
					<input type="password" class="form-control" id="{{ $form }}-password" name="password" form="{{ $form }}" minlength="12" autocomplete="new-password" data-lpignore="true" data-1p-ignore data-bwignore @required($isNew)>
				</td>
				<td>
					@foreach($locales as $locale)
						<label class="checkbox-inline"><input type="checkbox" name="locales[]" value="{{ $locale }}" form="{{ $form }}" @checked(in_array($locale, $chosenLocales, true))> {{ $locale }}</label>
					@endforeach
				</td>
				<td>
					@foreach($labels as $name => $label)
						<div class="checkbox"><label><input type="checkbox" name="content_groups[]" value="{{ $name }}" form="{{ $form }}" @checked(in_array((string) $name, $chosenGroups, true))> {{ $label }}</label></div>
					@endforeach
					@if($audio)
						{{-- Not a content group: it opens the audio page, in the account's languages. --}}
						<div class="checkbox tm-audio-group"><label><input type="checkbox" name="content_groups[]" value="{{ HighSolutions\TranslationManager\Access::AUDIO_GROUP }}" form="{{ $form }}" @checked(in_array(HighSolutions\TranslationManager\Access::AUDIO_GROUP, $chosenGroups, true))> {{ trans('translation-tool::panel.audio.group') }}</label></div>
					@endif
				</td>
				<td>
					<select class="form-control" name="reference_locale" form="{{ $form }}" aria-label="{{ trans('translation-tool::panel.translators.reference') }}">
						<option value="">{{ trans('translation-tool::panel.translators.none') }}</option>
						@foreach($locales as $locale)
							<option value="{{ $locale }}" @selected($chosenReference === $locale)>{{ $locale }}</option>
						@endforeach
					</select>
				</td>
				<td class="text-nowrap">
					<form id="{{ $form }}" method="POST" action="{{ $isNew ? route('translation-manager.translators.store') : route('translation-manager.translators.update', ['account' => $account->id]) }}" class="tm-inline-form">
						@csrf
						@unless($isNew)
							@method('PUT')
						@endunless
						<button type="submit" class="btn btn-primary">{{ trans($isNew ? 'translation-tool::panel.translators.add' : 'translation-tool::panel.translators.save') }}</button>
					</form>
					@unless($isNew)
						<form method="POST" action="{{ route('translation-manager.translators.destroy', ['account' => $account->id]) }}" class="tm-inline-form" data-confirm="{{ trans('translation-tool::panel.translators.confirmRemove', ['name' => $account->name]) }}">
							@csrf
							@method('DELETE')
							<button type="submit" class="btn btn-default">{{ trans('translation-tool::panel.translators.remove') }}</button>
						</form>
					@endunless
				</td>
			</tr>
		@endforeach
	</tbody>
</table>
@endsection
