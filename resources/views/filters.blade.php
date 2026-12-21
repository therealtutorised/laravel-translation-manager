{{-- The grid's filters: $action, $withQuery, $groupOptions (name => label), $editors, $filters. --}}
{{-- A change here shows its results at once (manager.js): what depends on the filters sits in a "tm-live" block, the same number of them whatever the filters are. --}}
<form class="form-inline tm-filters tm-live-filters" method="GET" action="{{ $action }}">
	@if($withQuery)
		<div class="form-group">
			<label class="sr-only" for="tm-q">{{ trans('translation-tool::panel.filters.search') }}</label>
			<input type="search" class="form-control" id="tm-q" name="q" value="{{ $filters['q'] }}" maxlength="200" placeholder="{{ trans('translation-tool::panel.filters.search') }}">
		</div>
	@endif
	@if($groupOptions)
		<div class="form-group">
			<label for="tm-in">{{ trans('translation-tool::panel.filters.in') }}</label>
			<select class="form-control" id="tm-in" name="in">
				<option value="">{{ trans('translation-tool::panel.filters.all') }}</option>
				@foreach($groupOptions as $name => $label)
					<option value="{{ $name }}" @selected($filters['in'] === (string) $name)>{{ $label }}</option>
				@endforeach
			</select>
		</div>
	@endif
	<div class="form-group">
		<label for="tm-status">{{ trans('translation-tool::panel.filters.status') }}</label>
		<select class="form-control" id="tm-status" name="status">
			<option value="">{{ trans('translation-tool::panel.filters.any') }}</option>
			@foreach(['published', 'conflict', 'saved'] as $status)
				<option value="{{ $status }}" @selected($filters['status'] === $status)>{{ trans('translation-tool::panel.status.' . $status) }}</option>
			@endforeach
		</select>
	</div>
	@if($editors)
		<div class="form-group">
			<label for="tm-by">{{ trans('translation-tool::panel.filters.by') }}</label>
			<select class="form-control" id="tm-by" name="by">
				<option value="">{{ trans('translation-tool::panel.filters.anyone') }}</option>
				@foreach($editors as $id => $name)
					<option value="{{ $id }}" @selected($filters['by'] === $id)>{{ $name }}</option>
				@endforeach
			</select>
		</div>
	@endif
	<div class="checkbox">
		<label><input type="checkbox" name="missing" value="1" @checked($filters['missing'])> {{ trans('translation-tool::panel.filters.missing') }}</label>
	</div>
	<div class="checkbox">
		<label><input type="checkbox" name="ai" value="1" @checked($filters['ai'] ?? false)> {{ trans('translation-tool::panel.filters.ai') }}</label>
	</div>
	<div class="checkbox">
		<label><input type="checkbox" name="notes" value="1" @checked($filters['notes'] ?? false)> {{ trans('translation-tool::panel.filters.notes') }}</label>
	</div>
	<button type="submit" class="btn btn-primary">{{ trans('translation-tool::panel.filters.apply') }}</button>
	<a class="btn btn-link" href="{{ $action }}">{{ trans('translation-tool::panel.filters.clear') }}</a>
</form>
<div class="tm-live">
	@if($filters['status'] === 'conflict' && count($languages['shown']) < count($languages['all']))
		<p class="text-muted">{{ trans('translation-tool::panel.languages.conflicts') }}</p>
	@endif
</div>
