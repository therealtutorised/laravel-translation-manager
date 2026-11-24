@php
	use HighSolutions\TranslationManager\Access;
	use HighSolutions\TranslationManager\Actor;
	use HighSolutions\TranslationManager\AssetController as Asset;
	$translator = app(Access::class)->translator();
	$backUrl = $translator ? null : config('translation-manager.back_url');
	$logoutUrl = $translator ? route('translation-manager.logout') : config('translation-manager.logout_url');
	$browseView = $translator ? config('translation-manager.browse_view') : null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>@yield('title', trans('translation-manager::panel.title'))</title>
	<link rel="stylesheet" href="{{ Asset::url('css/bootstrap-3.4.1.min.css') }}">
	<link rel="stylesheet" href="{{ Asset::url('css/bootstrap-editable-1.5.1.css') }}">
	<link rel="stylesheet" href="{{ Asset::url('css/manager.css') }}">
</head>
<body>

	<nav class="navbar navbar-default navbar-static-top">
		<div class="container-fluid">
			<div class="navbar-header">
				<button type="button" class="navbar-toggle collapsed" data-toggle="collapse" data-target="#tm-nav" aria-expanded="false">
					<span class="icon-bar"></span><span class="icon-bar"></span><span class="icon-bar"></span>
				</button>
				<a class="navbar-brand" href="{{ route('translation-manager.index') }}">{{ trans('translation-manager::panel.title') }}</a>
			</div>
			<div class="collapse navbar-collapse" id="tm-nav">
				<form class="navbar-form navbar-left" method="GET" action="{{ route('translation-manager.search') }}" role="search">
					<input type="search" name="q" class="form-control tm-search" value="{{ $filters['q'] ?? '' }}" placeholder="{{ trans('translation-manager::panel.nav.search') }}" aria-label="{{ trans('translation-manager::panel.nav.search') }}">
				</form>
				<ul class="nav navbar-nav">
					<li><a href="{{ route('translation-manager.changes') }}">{{ trans('translation-manager::panel.nav.changes') }}</a></li>
					@if($isAdmin)
						<li class="dropdown">
							<a href="#" class="dropdown-toggle" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">{{ trans('translation-manager::panel.nav.admin') }} <span class="caret"></span></a>
							<ul class="dropdown-menu">
								<li><a href="{{ route('translation-manager.waiting') }}">{{ trans('translation-manager::panel.nav.waiting') }}</a></li>
								<li><a href="{{ route('translation-manager.translators') }}">{{ trans('translation-manager::panel.nav.translators') }}</a></li>
								<li role="separator" class="divider"></li>
								<li>
									<form method="POST" action="{{ route('translation-manager.import') }}" class="tm-menu-form">
										@csrf
										<button type="submit" class="btn btn-link">{{ trans('translation-manager::panel.nav.import') }}</button>
									</form>
								</li>
							</ul>
						</li>
					@endif
				</ul>
				<ul class="nav navbar-nav navbar-right">
					@if($browseView)
						<li class="tm-browse">@include($browseView)</li>
					@endif
					<li><p class="navbar-text">{{ Actor::current()->name }}</p></li>
					@if($backUrl)
						<li><a href="{{ $backUrl }}">{{ trans('translation-manager::panel.nav.back') }}</a></li>
					@endif
					@if($logoutUrl)
						<li>
							<form method="POST" action="{{ $logoutUrl }}" class="navbar-form">
								@csrf
								<button type="submit" class="btn btn-default">{{ trans('translation-manager::panel.nav.logout') }}</button>
							</form>
						</li>
					@endif
				</ul>
			</div>
		</div>
	</nav>

	<div class="container-fluid">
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

		@yield('content')
	</div>

	@php
		$script = [
			'csrf' => csrf_token(),
			'texts' => [
				'empty' => trans('translation-manager::panel.grid.empty'),
				'edit' => trans('translation-manager::panel.grid.edit'),
				'failed' => trans('translation-manager::panel.grid.failed'),
				'forbidden' => trans('translation-manager::panel.grid.forbidden'),
				'aiWorking' => trans('translation-manager::panel.ai.working'),
				'aiDone' => trans('translation-manager::panel.ai.done'),
				'aiProblems' => trans('translation-manager::panel.ai.problems'),
				'aiReload' => trans('translation-manager::panel.ai.reload'),
			],
		];
	@endphp
	<script>
		window.TranslationManager = @json($script);
	</script>
	<script src="{{ Asset::url('js/jquery-3.7.1.min.js') }}"></script>
	<script src="{{ Asset::url('js/bootstrap-3.4.1.min.js') }}"></script>
	<script src="{{ Asset::url('js/bootstrap-editable-1.5.1.min.js') }}"></script>
	<script src="{{ Asset::url('js/jquery.tablesorter-2.31.3.min.js') }}"></script>
	<script src="{{ Asset::url('js/manager.js') }}"></script>
</body>
</html>
