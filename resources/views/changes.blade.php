@extends('translation-manager::super_layout')

@section('title', trans('translation-manager::panel.changes.title') . ' · ' . trans('translation-manager::panel.title'))

@section('content')
<h3>{{ trans('translation-manager::panel.changes.title') }}</h3>

<form class="form-inline tm-filters" method="GET" action="{{ route('translation-manager.changes') }}">
	<div class="form-group">
		<label for="tm-file">{{ trans('translation-manager::panel.changes.file') }}</label>
		<select class="form-control" id="tm-file" name="file">
			<option value="">{{ trans('translation-manager::panel.changes.allFiles') }}</option>
			@foreach($files as $name)
				<option value="{{ $name }}" @selected($file === $name)>{{ $name }}</option>
			@endforeach
		</select>
	</div>
	<div class="form-group">
		<label for="tm-by">{{ trans('translation-manager::panel.filters.by') }}</label>
		<select class="form-control" id="tm-by" name="by">
			<option value="">{{ trans('translation-manager::panel.filters.anyone') }}</option>
			@foreach($editors as $id => $name)
				<option value="{{ $id }}" @selected((int) $by === $id)>{{ $name }}</option>
			@endforeach
		</select>
	</div>
	<button type="submit" class="btn btn-primary">{{ trans('translation-manager::panel.filters.apply') }}</button>
	<a class="btn btn-link" href="{{ route('translation-manager.changes') }}">{{ trans('translation-manager::panel.filters.clear') }}</a>
</form>

@if($changes->isEmpty())
	<p class="text-muted">{{ trans('translation-manager::panel.changes.none') }}</p>
@else
	@include('translation-manager::change_rows', ['changes' => $changes, 'withKey' => true])
@endif
@if($newest || $older)
	<ul class="pager">
		@if($newest)
			<li class="previous"><a href="{{ $newest }}">&larr; {{ trans('translation-manager::panel.changes.newest') }}</a></li>
		@endif
		@if($older)
			<li class="next"><a href="{{ $older }}">{{ trans('translation-manager::panel.changes.older') }} &rarr;</a></li>
		@endif
	</ul>
@endif
@endsection
