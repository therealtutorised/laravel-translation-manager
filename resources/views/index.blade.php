@extends('translation-manager::layout')

@section('main')
<h3>{{ trans('translation-manager::panel.title') }}</h3>
<p>{{ trans('translation-manager::panel.index.intro') }}</p>
<p class="text-muted">{{ trans('translation-manager::panel.help') }}</p>

@if($conflicts)
	<p><a class="text-danger" href="{{ route('translation-manager.search', ['status' => 'conflict']) }}">{{ trans_choice('translation-manager::panel.index.conflicts', $conflicts) }}</a></p>
@endif
@if($waiting)
	<p><a href="{{ route('translation-manager.waiting') }}">{{ trans_choice('translation-manager::panel.index.waiting', $waiting) }}</a></p>
@endif
@endsection
