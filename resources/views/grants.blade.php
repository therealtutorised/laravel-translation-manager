@extends('translation-manager::super_layout')

@section('title', trans('translation-manager::panel.grants.title') . ' · ' . trans('translation-manager::panel.title'))

@section('content')
<h3>{{ trans('translation-manager::panel.grants.title') }}</h3>
<p>{{ trans('translation-manager::panel.grants.intro') }}</p>

@php
	// The new-grant form comes back filled after a failed save.
	$rows = $grants->map(fn ($grant) => ['id' => 'tm-grant-' . $grant->user_id, 'grant' => $grant])->all();
	$rows[] = ['id' => 'tm-grant-new', 'grant' => null];
@endphp

<table class="table table-bordered tm-grants">
	<thead>
		<tr>
			<th>{{ trans('translation-manager::panel.grants.user') }}</th>
			<th>{{ trans('translation-manager::panel.grants.locales') }}</th>
			<th>{{ trans('translation-manager::panel.grants.groups') }}</th>
			<th>{{ trans('translation-manager::panel.grants.reference') }}</th>
			<th></th>
		</tr>
	</thead>
	<tbody>
		@foreach($rows as $row)
			@php
				$grant = $row['grant'];
				$form = $row['id'];
				$isNew = $grant === null;
				$old = $isNew ? fn ($field, $default) => old($field, $default) : fn ($field, $default) => $default;
				$chosenLocales = (array) $old('locales', $grant?->locales ?? []);
				$chosenGroups = (array) $old('content_groups', $grant?->content_groups ?? []);
				$chosenReference = $old('reference_locale', $grant?->reference_locale);
			@endphp
			<tr>
				<td>
					@if($isNew)
						<label class="sr-only" for="{{ $form }}-user">{{ trans('translation-manager::panel.grants.user') }}</label>
						<input type="number" min="1" class="form-control" id="{{ $form }}-user" name="user_id" form="{{ $form }}" value="{{ old('user_id') }}" placeholder="{{ trans('translation-manager::panel.grants.user') }}" required>
					@else
						<input type="hidden" name="user_id" form="{{ $form }}" value="{{ $grant->user_id }}">
						<strong>#{{ $grant->user_id }}</strong>
						@if(isset($names[$grant->user_id]))
							<div>{{ $names[$grant->user_id] }}</div>
						@endif
					@endif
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
					<select class="form-control" name="reference_locale" form="{{ $form }}" aria-label="{{ trans('translation-manager::panel.grants.reference') }}">
						<option value="">{{ trans('translation-manager::panel.grants.none') }}</option>
						@foreach($locales as $locale)
							<option value="{{ $locale }}" @selected($chosenReference === $locale)>{{ $locale }}</option>
						@endforeach
					</select>
				</td>
				<td class="text-nowrap">
					<form id="{{ $form }}" method="POST" action="{{ route('translation-manager.grants.store') }}" class="tm-inline-form">
						@csrf
						<button type="submit" class="btn btn-primary">{{ trans($isNew ? 'translation-manager::panel.grants.add' : 'translation-manager::panel.grants.save') }}</button>
					</form>
					@unless($isNew)
						<form method="POST" action="{{ route('translation-manager.grants.destroy', ['user' => $grant->user_id]) }}" class="tm-inline-form" data-confirm="{{ trans('translation-manager::panel.grants.confirmRemove', ['user' => $grant->user_id]) }}">
							@csrf
							@method('DELETE')
							<button type="submit" class="btn btn-default">{{ trans('translation-manager::panel.grants.remove') }}</button>
						</form>
					@endunless
				</td>
			</tr>
		@endforeach
	</tbody>
</table>
@endsection
