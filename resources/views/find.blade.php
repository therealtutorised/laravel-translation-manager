@extends('translation-tool::layout')

@section('title', trans('translation-tool::panel.find.title') . ' · ' . trans('translation-tool::panel.title'))

@section('main')
<h3>{{ trans('translation-tool::panel.find.title') }}</h3>
@if($shown === 0 && $unknown === 0 && $hidden === 0 && $deleted === [])
	<p><strong>{{ trans('translation-tool::panel.find.nothing') }}</strong></p>
	<p class="text-muted">{{ trans('translation-tool::panel.find.nothingWhy') }}</p>
@else
	<p class="text-muted">
		{{ trans_choice('translation-tool::panel.find.count', $shown, ['count' => $shown]) }}
		@if($hidden) {{ trans_choice('translation-tool::panel.find.hidden', $hidden, ['count' => $hidden]) }} @endif
		@if($unknown) {{ trans_choice('translation-tool::panel.find.unknown', $unknown, ['count' => $unknown]) }} @endif
	</p>
	{{-- Admins only: a key deleted in the tool, which the page shows as itself. --}}
	@foreach($deleted as $item)
		<p>
			{{ $item['file'] }}.<strong>{{ $item['key'] }}</strong><br>
			@if($item['restorable'])
				{{ trans('translation-tool::panel.find.deleted') }}
				<a class="tm-file-link" href="{{ route('translation-manager.deleted') }}">{{ trans('translation-tool::panel.nav.deleted') }}</a>
			@else
				{{ trans('translation-tool::panel.find.purged') }}
			@endif
		</p>
	@endforeach
	@if($shown)
		@include('translation-tool::grid')
	@endif
@endif
@endsection
