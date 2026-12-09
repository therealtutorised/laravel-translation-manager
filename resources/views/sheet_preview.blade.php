@extends('translation-tool::super_layout')

@section('title', trans('translation-tool::panel.sheet.preview.title') . ' · ' . trans('translation-tool::panel.title'))

@section('content')
@php $saves = $changes !== [] || $both !== []; @endphp
<h3>{{ trans('translation-tool::panel.sheet.preview.title') }}</h3>
<p>{{ trans('translation-tool::panel.sheet.preview.' . ($saves ? 'intro' : 'nothing')) }}</p>
@if($ignored)
	<p class="text-muted">{{ trans_choice('translation-tool::panel.sheet.preview.ignored', $ignored) }}</p>
@endif
@if($columns !== [])
	<p class="text-muted">{{ trans('translation-tool::panel.sheet.preview.columns', ['columns' => implode(', ', $columns)]) }}</p>
@endif

<form method="POST" action="{{ route('translation-manager.sheet.confirm', ['token' => $token]) }}">
	@csrf
	{{-- The rows this page lists: only these are saved, and the choice for the rest holds only for these. --}}
	<input type="hidden" name="seen" value="{{ implode(',', array_column(array_merge($changes, $both), 'id')) }}">

	@if($changes !== [])
		<h4>{{ trans('translation-tool::panel.sheet.preview.changes') }} <span class="badge">{{ count($changes) }}</span></h4>
		<p>{{ trans('translation-tool::panel.sheet.preview.changesHelp') }}</p>
		@include('translation-tool::sheet_rows', ['entries' => $changes, 'tool' => true])
	@endif

	@if($both !== [])
		<h4>{{ trans('translation-tool::panel.sheet.preview.both') }} <span class="badge">{{ count($both) }}</span></h4>
		<p>{{ trans('translation-tool::panel.sheet.preview.bothHelp') }}</p>
		<p>
			{{ trans('translation-tool::panel.sheet.preview.rest') }}
			<label class="radio-inline"><input type="radio" name="rest" value="mine"> {{ trans('translation-tool::panel.sheet.preview.restMine') }}</label>
			<label class="radio-inline"><input type="radio" name="rest" value="tool"> {{ trans('translation-tool::panel.sheet.preview.restTool') }}</label>
		</p>
		@include('translation-tool::sheet_rows', ['entries' => $both, 'tool' => true, 'choose' => true])
	@endif

	@if($saves)
		<p>
			<button type="submit" class="btn btn-primary">{{ trans('translation-tool::panel.sheet.preview.save') }}</button>
			<a class="btn btn-link" href="{{ route('translation-manager.index') }}">{{ trans('translation-tool::panel.sheet.preview.cancel') }}</a>
		</p>
	@else
		<p><a class="btn btn-default" href="{{ route('translation-manager.index') }}">{{ trans('translation-tool::panel.sheet.result.back') }}</a></p>
	@endif
</form>

@if($conflicts !== [])
	<h4>{{ trans('translation-tool::panel.sheet.preview.conflicts') }} <span class="badge">{{ count($conflicts) }}</span></h4>
	<p>{{ trans('translation-tool::panel.sheet.preview.conflictsHelp') }}</p>
	@include('translation-tool::sheet_rows', ['entries' => $conflicts, 'tool' => true])
@endif

@if($refused !== [])
	<h4>{{ trans('translation-tool::panel.sheet.preview.refused') }} <span class="badge">{{ count($refused) }}</span></h4>
	<p>{{ trans('translation-tool::panel.sheet.preview.refusedHelp') }}</p>
	@include('translation-tool::sheet_rows', ['entries' => $refused, 'why' => true])
@endif

@if($left !== [])
	<h4>{{ trans('translation-tool::panel.sheet.preview.left') }} <span class="badge">{{ array_sum($leftCounts) }}</span></h4>
	<p>{{ trans('translation-tool::panel.sheet.preview.leftHelp') }}</p>
	<ul>
		@foreach($leftCounts as $reason => $count)
			<li>{{ trans('translation-tool::panel.sheet.reasons.' . $reason) }} <span class="badge">{{ $count }}</span></li>
		@endforeach
	</ul>
	@if(array_sum($leftCounts) > count($left))
		<p class="text-muted">{{ trans('translation-tool::panel.sheet.preview.leftMore', ['shown' => count($left)]) }}</p>
	@endif
	@include('translation-tool::sheet_rows', ['entries' => $left, 'why' => true])
@endif
@endsection
