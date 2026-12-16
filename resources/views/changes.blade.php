@extends('translation-tool::super_layout')

@section('title', trans('translation-tool::panel.changes.title') . ' · ' . trans('translation-tool::panel.title'))

@section('content')
<h3>{{ trans('translation-tool::panel.changes.title') }}</h3>

<form class="form-inline tm-filters" method="GET" action="{{ route('translation-manager.changes') }}">
	<div class="form-group">
		<label for="tm-file">{{ trans('translation-tool::panel.changes.file') }}</label>
		<select class="form-control" id="tm-file" name="file">
			<option value="">{{ trans('translation-tool::panel.changes.allFiles') }}</option>
			@foreach($files as $name)
				<option value="{{ $name }}" @selected($file === $name)>{{ $name }}</option>
			@endforeach
		</select>
	</div>
	<div class="form-group">
		<label for="tm-by">{{ trans('translation-tool::panel.filters.by') }}</label>
		<select class="form-control" id="tm-by" name="by">
			<option value="">{{ trans('translation-tool::panel.filters.anyone') }}</option>
			@foreach($editors as $id => $name)
				<option value="{{ $id }}" @selected($by === $id)>{{ $name }}</option>
			@endforeach
		</select>
	</div>
	{{-- What the tool did after deploys is left out until asked for: those lines change no text. --}}
	<div class="checkbox">
		<label><input type="checkbox" name="all" value="1" @checked($all)> {{ trans('translation-tool::panel.changes.showTool') }}</label>
	</div>
	<button type="submit" class="btn btn-primary">{{ trans('translation-tool::panel.filters.apply') }}</button>
	<a class="btn btn-link" href="{{ route('translation-manager.changes') }}">{{ trans('translation-tool::panel.filters.clear') }}</a>
</form>

@if($changes->isEmpty())
	<p class="text-muted">{{ trans('translation-tool::panel.changes.none') }}</p>
@else
	@include('translation-tool::change_rows', ['changes' => $changes, 'withKey' => true])
@endif
@if($newest || $older)
	<ul class="pager">
		@if($newest)
			<li class="previous"><a href="{{ $newest }}">&larr; {{ trans('translation-tool::panel.changes.newest') }}</a></li>
		@endif
		@if($older)
			<li class="next"><a href="{{ $older }}">{{ trans('translation-tool::panel.changes.older') }} &rarr;</a></li>
		@endif
	</ul>
@endif
@endsection
