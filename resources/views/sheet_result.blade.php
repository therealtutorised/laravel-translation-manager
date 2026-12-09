@extends('translation-tool::super_layout')

@section('title', trans('translation-tool::panel.sheet.result.title') . ' · ' . trans('translation-tool::panel.title'))

@section('content')
<h3>{{ trans('translation-tool::panel.sheet.result.title') }}</h3>

@if($result['saved'])
	<div class="alert alert-success">{{ trans_choice('translation-tool::panel.sheet.result.saved', $result['saved']) }}</div>
@else
	<div class="alert alert-warning">{{ trans('translation-tool::panel.sheet.result.none') }}</div>
@endif

<ul>
	@if($result['conflicts'])
		<li><a class="text-danger" href="{{ route('translation-manager.search', ['status' => 'conflict']) }}">{{ trans_choice('translation-tool::panel.sheet.result.conflicts', $result['conflicts']) }}</a></li>
	@endif
	@if($result['kept'])
		<li>{{ trans_choice('translation-tool::panel.sheet.result.kept', $result['kept']) }}</li>
	@endif
	@if($result['unseen'])
		<li>{{ trans_choice('translation-tool::panel.sheet.result.unseen', $result['unseen']) }}</li>
	@endif
	@if($result['unchosen'])
		<li>{{ trans_choice('translation-tool::panel.sheet.result.unchosen', $result['unchosen']) }}</li>
	@endif
	@if($conflicts !== [])
		<li>{{ trans_choice('translation-tool::panel.sheet.result.open', count($conflicts)) }}</li>
	@endif
	@if($refused !== [])
		<li>{{ trans_choice('translation-tool::panel.sheet.result.refused', count($refused)) }}</li>
	@endif
	@if($leftCounts !== [])
		<li>{{ trans_choice('translation-tool::panel.sheet.result.left', array_sum($leftCounts)) }}</li>
	@endif
</ul>

@if($result['failed'] !== [])
	<h4 class="text-danger">{{ trans('translation-tool::panel.sheet.result.failed') }} <span class="badge">{{ count($result['failed']) }}</span></h4>
	@include('translation-tool::sheet_rows', ['entries' => $result['failed'], 'why' => true])
@endif

@if($retry)
	<p><a class="btn btn-primary" href="{{ route('translation-manager.sheet.preview', ['token' => $retry]) }}">{{ trans('translation-tool::panel.sheet.result.retry') }}</a></p>
@endif
<p><a class="btn btn-default" href="{{ route('translation-manager.index') }}">{{ trans('translation-tool::panel.sheet.result.back') }}</a></p>
@endsection
