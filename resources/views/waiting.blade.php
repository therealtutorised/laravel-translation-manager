@extends('translation-tool::super_layout')

@section('title', trans('translation-tool::panel.waiting.title') . ' · ' . trans('translation-tool::panel.title'))

@section('content')
<h3>{{ trans('translation-tool::panel.waiting.title') }}</h3>
<p>{{ trans('translation-tool::panel.waiting.intro') }}</p>

@if($conflicts)
	<p><a class="text-danger" href="{{ route('translation-manager.search', ['status' => 'conflict']) }}">{{ trans_choice('translation-tool::panel.waiting.conflicts', $conflicts) }}</a></p>
@endif

@forelse($files as $path => $rows)
	<div class="panel panel-default">
		<div class="panel-heading"><code>lang/{{ $path }}</code> <span class="badge">{{ count($rows) }}</span></div>
		<table class="table table-condensed">
			<thead>
				<tr>
					<th>{{ trans('translation-tool::panel.grid.key') }}</th>
					<th>{{ trans('translation-tool::panel.waiting.before') }}</th>
					<th>{{ trans('translation-tool::panel.waiting.now') }}</th>
					<th>{{ trans('translation-tool::panel.changes.who') }}</th>
				</tr>
			</thead>
			<tbody>
				@foreach($rows as $row)
					<tr>
						<td class="tm-key"><a href="{{ route('translation-manager.text', ['group' => $row->group, 'key' => $row->key]) }}">{{ $row->group }}.<strong>{{ $row->key }}</strong></a></td>
						<td @if(HighSolutions\TranslationManager\Service::isRtl($row->locale)) dir="rtl" @endif>{!! nl2br(e($row->base_value)) !!}</td>
						<td @if(HighSolutions\TranslationManager\Service::isRtl($row->locale)) dir="rtl" @endif>
							@if($row->ai)
								<span class="label label-info" title="{{ trans('translation-tool::panel.ai.markTitle') }}">{{ trans('translation-tool::panel.ai.mark') }}</span>
							@endif
							{!! nl2br(e($row->value)) !!}
						</td>
						<td class="text-nowrap">{{ app(HighSolutions\TranslationManager\Service::class)->changedLine($row->changed_by_name, $row->changed_at) }}</td>
					</tr>
				@endforeach
			</tbody>
		</table>
	</div>
@empty
	<p class="text-muted">{{ trans('translation-tool::panel.waiting.none') }}</p>
@endforelse
@endsection
