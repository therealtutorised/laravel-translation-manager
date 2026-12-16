@extends('translation-tool::layout')

@section('main')
<h3>{{ trans('translation-tool::panel.title') }}</h3>
<p>{{ trans('translation-tool::panel.index.intro') }}</p>
<p class="text-muted">{{ trans('translation-tool::panel.help') }}</p>

@if($menu)
	<p>
		<a class="btn btn-default" href="{{ route('translation-manager.sheet') }}"><i class="glyphicon glyphicon-download-alt"></i> {{ trans('translation-tool::panel.sheet.all') }}</a>
		<button type="button" class="btn btn-default" data-toggle="collapse" data-target="#tm-sheet-upload" aria-expanded="false" aria-controls="tm-sheet-upload"><i class="glyphicon glyphicon-open"></i> {{ trans('translation-tool::panel.sheet.upload') }}</button>
	</p>
	@include('translation-tool::sheet_upload')
@endif
@if($conflicts)
	<p><a class="text-danger" href="{{ route('translation-manager.search', ['status' => 'conflict']) }}">{{ trans_choice('translation-tool::panel.index.conflicts', $conflicts) }}</a></p>
@endif
@if($pending && $pending['count'])
	<p>
		<a href="{{ route('translation-manager.waiting') }}">{{ trans_choice('translation-tool::panel.index.waiting', $pending['count']) }}</a>
		@if($pending['oldest'])
			{{ trans('translation-tool::panel.index.oldest', ['date' => HighSolutions\TranslationManager\Service::time($pending['oldest'], 'd-m-Y')]) }}
		@endif
	</p>
@endif
@endsection
