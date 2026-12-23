@php
	use HighSolutions\TranslationManager\Access;
	use HighSolutions\TranslationManager\Actor;
	use HighSolutions\TranslationManager\AssetController as Asset;
	$access = app(Access::class);
	$translator = $access->translator();
	$backUrl = $translator ? null : config('translation-tool.back_url');
	// A link to this site uses the site's tab again; any other address gets a new tab that can't reach this one.
	$backHere = is_string($backUrl) && (preg_match('#^/(?![/\\\\])#', $backUrl) || str_starts_with($backUrl, request()->getSchemeAndHttpHost() . '/'));
	$logoutUrl = $translator ? route('translation-manager.logout') : config('translation-tool.logout_url');
	$browseView = $translator ? config('translation-tool.browse_view') : null;
	$findMode = HighSolutions\TranslationManager\Http\FindMode::chosen(request());
	$sourceLocale = app(HighSolutions\TranslationManager\Files\LangFiles::class)->sourceLocale();
	$referenceLocale = $access->grant()?->reference_locale;
	$pageChoices = HighSolutions\TranslationManager\Http\PageLanguage::choices();
	$pageLanguage = app('translator')->getLocale();
@endphp
<!DOCTYPE html>
<html lang="{{ $pageLanguage }}">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>@yield('title', trans('translation-tool::panel.title'))</title>
	<link rel="stylesheet" href="{{ Asset::url('css/bootstrap-3.4.1.min.css') }}">
	<link rel="stylesheet" href="{{ Asset::url('css/bootstrap-editable-1.5.1.css') }}">
	<link rel="stylesheet" href="{{ Asset::url('css/manager.css') }}">
</head>
<body>
	{{-- Inside the side panel of an application page, the page chrome is hidden. --}}
	{{-- The tool's tab has a name, so a link with target="translation-tool" comes back to it and opens no new tab. --}}
	<script>if (window.self !== window.top) { document.documentElement.classList.add('tm-in-panel'); } else if (!window.name) { window.name = 'translation-tool'; }</script>

	<nav class="navbar navbar-default navbar-static-top">
		<div class="container-fluid">
			<div class="navbar-header">
				<button type="button" class="navbar-toggle collapsed" data-toggle="collapse" data-target="#tm-nav" aria-expanded="false">
					<span class="icon-bar"></span><span class="icon-bar"></span><span class="icon-bar"></span>
				</button>
				<a class="navbar-brand" href="{{ route('translation-manager.index') }}">{{ trans('translation-tool::panel.title') }}</a>
			</div>
			<div class="collapse navbar-collapse" id="tm-nav">
				<form class="navbar-form navbar-left" method="GET" action="{{ route('translation-manager.search') }}" role="search">
					<input type="search" name="q" class="form-control tm-search" value="{{ $filters['q'] ?? '' }}" maxlength="200" placeholder="{{ trans('translation-tool::panel.nav.search') }}" aria-label="{{ trans('translation-tool::panel.nav.search') }}">
				</form>
				<ul class="nav navbar-nav">
					<li><a href="{{ route('translation-manager.changes') }}">{{ trans('translation-tool::panel.nav.changes') }}</a></li>
					@if(HighSolutions\TranslationManager\Service::audioEnabled() && $access->hasAudio())
						<li><a href="{{ route('translation-manager.audio') }}">{{ trans('translation-tool::panel.nav.audio') }}</a></li>
					@endif
					@if($isAdmin)
						<li class="dropdown">
							{{-- The number of texts waiting for a commit, so nobody has to open the list to learn there is one. --}}
							@php
								$waitingCount = $pending['count'] ?? 0;
								$waitingTitle = $waitingCount ? trim(trans_choice('translation-tool::panel.index.waiting', $waitingCount) . ' ' . (empty($pending['oldest']) ? '' : trans('translation-tool::panel.index.oldest', ['date' => HighSolutions\TranslationManager\Service::time($pending['oldest'], 'd-m-Y')]))) : '';
							@endphp
							<a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">{{ trans('translation-tool::panel.nav.admin') }} @if($waitingCount)<span class="badge tm-waiting" title="{{ $waitingTitle }}">{{ $waitingCount }}</span>@endif <span class="caret"></span></a>
							<ul class="dropdown-menu">
								<li><a href="{{ route('translation-manager.waiting') }}">{{ trans('translation-tool::panel.nav.waiting') }} @if($waitingCount)<span class="badge tm-waiting" title="{{ $waitingTitle }}">{{ $waitingCount }}</span>@endif</a></li>
								@if(HighSolutions\TranslationManager\Service::audioEnabled())
									<li><a href="{{ route('translation-manager.audio.waiting') }}">{{ trans('translation-tool::panel.nav.audioWaiting') }}</a></li>
								@endif
								<li><a href="{{ route('translation-manager.deleted') }}">{{ trans('translation-tool::panel.nav.deleted') }}</a></li>
								<li><a href="{{ route('translation-manager.translators') }}">{{ trans('translation-tool::panel.nav.translators') }}</a></li>
								<li role="separator" class="divider"></li>
								<li>
									<form method="POST" action="{{ route('translation-manager.import') }}" class="tm-menu-form">
										@csrf
										<button type="submit" class="btn btn-link">{{ trans('translation-tool::panel.nav.import') }}</button>
									</form>
								</li>
							</ul>
						</li>
					@endif
					@if(count($languages['all']) > 1)
						{{-- Which of their languages the pages show the person. --}}
						@php $narrowed = count($languages['shown']) < count($languages['all']); @endphp
						<li class="dropdown tm-languages{{ $narrowed ? ' tm-narrowed' : '' }}">
							<a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">{{ trans('translation-tool::panel.languages.title') }} <span class="badge">{{ count($languages['shown']) }}/{{ count($languages['all']) }}</span> <span class="caret"></span></a>
							<form method="POST" action="{{ route('translation-manager.languages') }}" class="dropdown-menu">
								@csrf
								<p class="text-muted small">{{ trans('translation-tool::panel.languages.help') }}</p>
								@foreach($languages['all'] as $locale)
									<div class="checkbox">
										<label>
											<input type="checkbox" name="locales[]" value="{{ $locale }}" @checked(in_array($locale, $languages['shown'], true))>
											{{ $locale }}
											@if($locale === $sourceLocale)
												<small class="text-muted">{{ trans('translation-tool::panel.grid.source') }}</small>
											@elseif($locale === $referenceLocale)
												<small class="text-muted">{{ trans('translation-tool::panel.grid.reference') }}</small>
											@endif
										</label>
									</div>
								@endforeach
								<button type="submit" class="btn btn-primary btn-sm">{{ trans('translation-tool::panel.languages.apply') }}</button>
								<button type="submit" name="all" value="1" class="btn btn-default btn-sm" @disabled(!$narrowed)>{{ trans('translation-tool::panel.languages.all') }}</button>
							</form>
						</li>
					@endif
				</ul>
				<ul class="nav navbar-nav navbar-right">
					@if($browseView)
						<li class="tm-browse">@include($browseView)</li>
					@endif
					<li>
						<form method="POST" action="{{ route('translation-manager.find.mode') }}" class="navbar-form tm-find-form">
							@csrf
							<input type="hidden" name="mode" value="{{ $findMode ? 'off' : 'texts' }}">
							<button type="submit" class="btn btn-default tm-find-switch{{ $findMode ? ' active' : '' }}" aria-pressed="{{ $findMode ? 'true' : 'false' }}" title="{{ trans('translation-tool::panel.find.switchTitle') }}">{{ trans('translation-tool::panel.find.' . ($findMode ? 'switchOn' : 'switchOff')) }}</button>
						</form>
					</li>
					@if(count($pageChoices) > 1)
						{{-- The language of these pages. Each language stands under its own name, so it is found from any language. --}}
						<li class="dropdown tm-page-language">
							<a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false" title="{{ trans('translation-tool::panel.nav.pageLanguage') }}">{{ $pageChoices[$pageLanguage] ?? $pageLanguage }} <span class="caret"></span></a>
							<ul class="dropdown-menu">
								<li class="dropdown-header">{{ trans('translation-tool::panel.nav.pageLanguage') }}</li>
								@foreach($pageChoices as $code => $name)
									<li>
										<form method="POST" action="{{ route('translation-manager.page-language') }}" class="tm-menu-form">
											@csrf
											<button type="submit" name="language" value="{{ $code }}" class="btn btn-link{{ $code === $pageLanguage ? ' tm-current' : '' }}" @if($code === $pageLanguage) aria-current="true" @endif>{{ $name }}</button>
										</form>
									</li>
								@endforeach
							</ul>
						</li>
					@endif
					<li><p class="navbar-text">{{ Actor::current()->name }}</p></li>
					@if($backHere)
						{{-- The site's tab: the tool stays open where the person was, and a second click opens no second tab. --}}
						<li><a href="{{ $backUrl }}" target="translation-site">{{ trans('translation-tool::panel.nav.back') }}</a></li>
					@elseif($backUrl)
						<li><a href="{{ $backUrl }}" target="_blank" rel="noopener">{{ trans('translation-tool::panel.nav.back') }}</a></li>
					@endif
					@if($logoutUrl)
						<li>
							<form method="POST" action="{{ $logoutUrl }}" class="navbar-form">
								@csrf
								<button type="submit" class="btn btn-default">{{ trans('translation-tool::panel.nav.logout') }}</button>
							</form>
						</li>
					@endif
				</ul>
			</div>
		</div>
	</nav>

	{{-- The search box above swaps this whole block for the search page's (manager.js). --}}
	<div class="container-fluid" id="tm-page">
		@if(session('translation-manager.status'))
			<div class="alert alert-success">{{ session('translation-manager.status') }}</div>
		@endif
		@if($errors->any())
			<div class="alert alert-danger">
				@foreach($errors->all() as $error)
					<div>{{ $error }}</div>
				@endforeach
			</div>
		@endif
		{{-- For admins: files the check on every request could not read or write. --}}
		@if(!empty($failedFiles))
			<div class="alert alert-danger">{{ trans('translation-tool::panel.import.stuck', ['files' => implode(', ', $failedFiles)]) }}</div>
		@endif

		@yield('content')
	</div>

	@php
		$script = [
			'csrf' => csrf_token(),
			// The search words, marked in the results.
			'mark' => (string) ($filters['q'] ?? ''),
			'texts' => [
				'empty' => trans('translation-tool::panel.grid.empty'),
				'edit' => trans('translation-tool::panel.grid.edit'),
				'failed' => trans('translation-tool::panel.grid.failed'),
				'forbidden' => trans('translation-tool::panel.grid.forbidden'),
				'signedOut' => trans('translation-tool::panel.grid.signedOut'),
				'error' => trans('translation-tool::panel.grid.error'),
				'aiWorking' => trans('translation-tool::panel.ai.working'),
				'aiDone' => trans('translation-tool::panel.ai.done'),
				'aiProblems' => trans('translation-tool::panel.ai.problems'),
				'aiReload' => trans('translation-tool::panel.ai.reload'),
				'shown' => trans('translation-tool::panel.find.shown'),
				'deleteConfirm' => trans('translation-tool::panel.delete.confirm'),
			],
			// For audio.js: where a clip's buttons send, and what they say.
			'audio' => HighSolutions\TranslationManager\Service::audioEnabled() ? [
				'store' => route('translation-manager.audio.store'),
				'destroy' => route('translation-manager.audio.destroy'),
				'texts' => [
					'confirmDelete' => trans('translation-tool::panel.audio.confirmDelete'),
					'confirmVersions' => trans('translation-tool::panel.audio.confirmVersions'),
					'failed' => trans('translation-tool::panel.audio.failed'),
					'tooLarge' => trans('translation-tool::panel.audio.errors.size', ['max' => round(max(1, (int) config('translation-tool.audio.max_kb', 10240)) / 1024, 1)]),
				],
			] : null,
		];
	@endphp
	@if(HighSolutions\TranslationManager\Service::audioEnabled() && $access->hasAudio())
		{{-- The buttons of a clip beside a text: audio.js copies them into a cell's slot and takes out what the person may not do. --}}
		<template id="tm-audio-buttons">@include('translation-tool::audio_buttons', ['canChange' => true, 'canDelete' => true, 'url' => null, 'download' => ''])</template>
	@endif
	<script>
		window.TranslationManager = @json($script);
	</script>
	<script src="{{ Asset::url('js/jquery-3.7.1.min.js') }}"></script>
	<script src="{{ Asset::url('js/bootstrap-3.4.1.min.js') }}"></script>
	<script src="{{ Asset::url('js/bootstrap-editable-1.5.1.min.js') }}"></script>
	<script src="{{ Asset::url('js/jquery.tablesorter-2.31.3.min.js') }}"></script>
	<script src="{{ Asset::url('js/sortable-1.15.7.min.js') }}"></script>
	<script src="{{ Asset::url('js/manager.js') }}"></script>
	@if(HighSolutions\TranslationManager\Service::audioEnabled())
		<script src="{{ Asset::url('js/audio.js') }}"></script>
	@endif
</body>
</html>
