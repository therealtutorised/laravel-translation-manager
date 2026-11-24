@php
	use HighSolutions\TranslationManager\AssetController as Asset;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>{{ trans('translation-manager::panel.login.title') }} · {{ trans('translation-manager::panel.title') }}</title>
	<link rel="stylesheet" href="{{ Asset::url('css/bootstrap-3.4.1.min.css') }}">
	<link rel="stylesheet" href="{{ Asset::url('css/manager.css') }}">
</head>
<body>
	<div class="container tm-login">
		<h1>{{ trans('translation-manager::panel.title') }}</h1>
		<div class="panel panel-default">
			<div class="panel-body">
				<h2>{{ trans('translation-manager::panel.login.title') }}</h2>
				@if($errors->any())
					<div class="alert alert-danger" role="alert">
						@foreach($errors->all() as $error)
							<div>{{ $error }}</div>
						@endforeach
					</div>
				@endif
				<form method="POST" action="{{ route('translation-manager.login.submit') }}">
					@csrf
					<div class="form-group">
						<label for="tm-username">{{ trans('translation-manager::panel.login.username') }}</label>
						<input type="text" class="form-control" id="tm-username" name="username" value="{{ old('username') }}" autocomplete="username" required autofocus>
					</div>
					<div class="form-group">
						<label for="tm-password">{{ trans('translation-manager::panel.login.password') }}</label>
						<input type="password" class="form-control" id="tm-password" name="password" autocomplete="current-password" required>
					</div>
					<button type="submit" class="btn btn-primary">{{ trans('translation-manager::panel.login.submit') }}</button>
				</form>
			</div>
		</div>
		@if($appLoginUrl)
			<p><a href="{{ $appLoginUrl }}">{{ trans('translation-manager::panel.login.admins') }}</a></p>
		@endif
	</div>
</body>
</html>
