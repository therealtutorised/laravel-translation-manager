@extends('translation-tool::layout')

@section('main')
<h3>{{ trans('translation-tool::panel.title') }}</h3>
<p>{{ trans('translation-tool::panel.index.intro') }}</p>
<p class="text-muted">{{ trans('translation-tool::panel.help') }}</p>

@if($conflicts)
	<p><a class="text-danger" href="{{ route('translation-manager.search', ['status' => 'conflict']) }}">{{ trans_choice('translation-tool::panel.index.conflicts', $conflicts) }}</a></p>
@endif
@if($waiting)
	<p><a href="{{ route('translation-manager.waiting') }}">{{ trans_choice('translation-tool::panel.index.waiting', $waiting) }}</a></p>
@endif
@endsection
