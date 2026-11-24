@extends('translation-manager::super_layout')

@section('title', trans('translation-manager::panel.translators.title') . ' · ' . trans('translation-manager::panel.title'))

@section('content')
<h3>{{ trans('translation-manager::panel.translators.title') }}</h3>
<p>{{ trans('translation-manager::panel.translators.intro') }}</p>

@php
	// A failed save comes back with the form's own values; "row" says which form it was.
	$failedRow = old('row');
	$rows = $accounts->map(fn ($account) => ['id' => (string) $account->id, 'account' => $account])->all();
	$rows[] = ['id' => 'new', 'account' => null];
@endphp

<table class="table table-bordered tm-grants">
	<thead>
		<tr>
			<th>{{ trans('translation-manager::panel.translators.account') }}</th>
			<th>{{ trans('translation-manager::panel.translators.locales') }}</th>
			<th>{{ trans('translation-manager::panel.translators.groups') }}</th>
			<th>{{ trans('translation-manager::panel.translators.reference') }}</th>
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
						<strong>{{ trans('translation-manager::panel.translators.new') }}</strong>
					@endif
					<input type="hidden" name="row" value="{{ $row['id'] }}" form="{{ $form }}">
					<label for="{{ $form }}-name">{{ trans('translation-manager::panel.translators.name') }}</label>
					<input type="text" class="form-control" id="{{ $form }}-name" name="name" form="{{ $form }}" value="{{ $old('name', $account?->name) }}" maxlength="100" required>
					<label for="{{ $form }}-username">{{ trans('translation-manager::panel.translators.username') }}</label>
					<input type="text" class="form-control" id="{{ $form }}-username" name="username" form="{{ $form }}" value="{{ $old('username', $account?->username) }}" maxlength="100" autocomplete="off" required>
					<label for="{{ $form }}-password">{{ trans($isNew ? 'translation-manager::panel.translators.password' : 'translation-manager::panel.translators.newPassword') }}</label>
					<input type="password" class="form-control" id="{{ $form }}-password" name="password" form="{{ $form }}" minlength="12" autocomplete="new-password" @required($isNew)>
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
				</td>
				<td>
					<select class="form-control" name="reference_locale" form="{{ $form }}" aria-label="{{ trans('translation-manager::panel.translators.reference') }}">
						<option value="">{{ trans('translation-manager::panel.translators.none') }}</option>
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
						<button type="submit" class="btn btn-primary">{{ trans($isNew ? 'translation-manager::panel.translators.add' : 'translation-manager::panel.translators.save') }}</button>
					</form>
					@unless($isNew)
						<form method="POST" action="{{ route('translation-manager.translators.destroy', ['account' => $account->id]) }}" class="tm-inline-form" data-confirm="{{ trans('translation-manager::panel.translators.confirmRemove', ['name' => $account->name]) }}">
							@csrf
							@method('DELETE')
							<button type="submit" class="btn btn-default">{{ trans('translation-manager::panel.translators.remove') }}</button>
						</form>
					@endunless
				</td>
			</tr>
		@endforeach
	</tbody>
</table>
@endsection
