@extends('translation-tool::super_layout')

@section('title', trans('translation-tool::panel.deleted.title') . ' · ' . trans('translation-tool::panel.title'))

@section('content')
@php $service = app(HighSolutions\TranslationManager\Service::class); @endphp
<h3>{{ trans('translation-tool::panel.deleted.title') }}</h3>
<p>{{ trans('translation-tool::panel.deleted.intro') }}</p>

@if($keys === [])
	<p class="text-muted">{{ trans('translation-tool::panel.deleted.none') }}</p>
@else
	<table class="table table-condensed table-striped tm-deleted">
		<thead>
			<tr>
				<th>{{ trans('translation-tool::panel.grid.key') }}</th>
				<th>{{ trans('translation-tool::panel.deleted.texts') }}</th>
				<th>{{ trans('translation-tool::panel.deleted.by') }}</th>
				<th></th>
			</tr>
		</thead>
		<tbody>
			@foreach($keys as $item)
				@php
					$last = collect($item['rows'])->sortByDesc('changed_at')->first();
					$waiting = collect($item['rows'])->contains(fn ($row) => $row->base_value !== null);
				@endphp
				<tr>
					<td class="tm-key">
						{{ $item['file'] }}.<strong>{{ $item['key'] }}</strong>
						@if($waiting)
							<div><span class="label label-warning" title="{{ trans('translation-tool::panel.deleted.waitingTitle') }}">{{ trans('translation-tool::panel.status.published') }}</span></div>
						@endif
					</td>
					<td>
						@foreach($item['rows'] as $row)
							@if($row->value !== null)
								<div class="tm-deleted-text"><span class="label label-default">{{ $row->locale }}</span> <span @if($service::isRtl($row->locale)) dir="rtl" @endif>{!! nl2br(e($row->value)) !!}</span></div>
							@endif
						@endforeach
					</td>
					<td class="text-nowrap">{{ $last ? $service->changedLine($last->changed_by_name, $last->changed_at) : '' }}</td>
					<td class="tm-deleted-actions">
						<form method="POST" action="{{ route('translation-manager.undelete', ['group' => $item['file']]) }}">
							@csrf
							<input type="hidden" name="key" value="{{ $item['key'] }}">
							<button type="submit" class="btn btn-xs btn-default">{{ trans('translation-tool::panel.deleted.restore') }}</button>
						</form>
						<form method="POST" action="{{ route('translation-manager.purge', ['group' => $item['file']]) }}" data-confirm="{{ trans('translation-tool::panel.deleted.purgeConfirm', ['key' => $item['file'] . '.' . $item['key']]) }}">
							@csrf
							<input type="hidden" name="key" value="{{ $item['key'] }}">
							<button type="submit" class="btn btn-xs btn-danger">{{ trans('translation-tool::panel.deleted.purge') }}</button>
						</form>
					</td>
				</tr>
			@endforeach
		</tbody>
	</table>
@endif
@if($newer || $older)
	<ul class="pager">
		@if($newer)
			<li class="previous"><a href="{{ $newer }}">&larr; {{ trans('translation-tool::panel.deleted.newer') }}</a></li>
		@endif
		@if($older)
			<li class="next"><a href="{{ $older }}">{{ trans('translation-tool::panel.changes.older') }} &rarr;</a></li>
		@endif
	</ul>
@endif
@endsection
