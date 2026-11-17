@extends('translation-manager::super_layout')

@section('content')
<div class="row">
	<nav class="col-sm-4 col-md-3 tm-menu" aria-label="{{ trans('translation-manager::panel.menu.title') }}">
		@forelse($menu as $name => $entry)
			<div class="panel panel-default">
				<div class="panel-heading">{{ $entry['label'] }}</div>
				<div class="list-group">
					@foreach($entry['files'] as $item)
						@php
							$active = $item['file'] === $group && ($filters['in'] ?? null) === $item['in'];
						@endphp
						<a class="list-group-item{{ $active ? ' active' : '' }}{{ $item['highlight'] ? ' highlight' : '' }}"
							href="{{ route('translation-manager.view', array_filter(['group' => $item['file'], 'in' => $item['in']])) }}">
							{{ $item['label'] }}
							@if($item['label'] !== $item['file'])
								<small>{{ $item['file'] }}</small>
							@endif
						</a>
					@endforeach
				</div>
			</div>
		@empty
			<p class="text-muted">{{ trans('translation-manager::panel.menu.empty') }}</p>
		@endforelse
	</nav>
	<main class="col-sm-8 col-md-9">
		@yield('main')
	</main>
</div>
@endsection
