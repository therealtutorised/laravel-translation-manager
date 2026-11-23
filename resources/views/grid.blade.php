{{-- The key × language grid: $rows (file => key => locale => row), $locales, $conflicts. --}}
@php
	$access = app(HighSolutions\TranslationManager\Access::class);
	$service = app(HighSolutions\TranslationManager\Service::class);
	$source = app(HighSolutions\TranslationManager\Files\LangFiles::class)->sourceLocale();
	$reference = $access->grant()?->reference_locale;
	$ai = $service::aiEnabled();

	// What the AI buttons may do, per row and per language: fill a missing text, or confirm an AI text.
	$canFill = [];
	$canConfirm = [];
	foreach ($rows as $file => $keys) {
		foreach ($keys as $key => $cells) {
			foreach ($locales as $locale) {
				if ($locale === $source || !$access->canEdit($locale, $file, $key)) {
					continue;
				}
				if ($ai && ($cells[$locale]->value ?? null) === null && trim((string) ($cells[$source]->value ?? '')) !== '') {
					$canFill[$file . '|' . $key][] = $locale;
					$canFill['|' . $locale] = true;
				}
				if ($cells[$locale]->ai ?? false) {
					$canConfirm[$file . '|' . $key] = true;
					$canConfirm['|' . $locale] = true;
				}
			}
		}
	}
	// A column covers one file; a search across files fills and confirms by row.
	$columns = count($rows) === 1;
@endphp
@if($rows === [])
	<p class="text-muted">{{ trans('translation-manager::panel.grid.none') }}</p>
@else
	<div class="alert alert-info tm-ai-status" role="status" hidden></div>
	<table class="table table-bordered table-condensed tm-grid">
		<thead>
			<tr>
				<th class="tm-key">{{ trans('translation-manager::panel.grid.key') }}</th>
				@foreach($locales as $locale)
					<th data-locale="{{ $locale }}">
						{{ $locale }}
						@if($locale === $source)
							<small class="text-muted">{{ trans('translation-manager::panel.grid.source') }}</small>
						@elseif($locale === $reference)
							<small class="text-muted">{{ trans('translation-manager::panel.grid.reference') }}</small>
						@endif
						@if($columns && (isset($canFill['|' . $locale]) || isset($canConfirm['|' . $locale])))
							<span class="tm-ai-buttons">
								@isset($canFill['|' . $locale])
									<button type="button" class="btn btn-xs btn-default tm-ai-fill" data-scope="column" data-locales="{{ $locale }}" title="{{ trans('translation-manager::panel.ai.fillTitle') }}">{{ trans('translation-manager::panel.ai.fill') }}</button>
								@endisset
								@isset($canConfirm['|' . $locale])
									<button type="button" class="btn btn-xs btn-default tm-ai-confirm" data-scope="column" title="{{ trans('translation-manager::panel.ai.confirmAllTitle') }}">{{ trans('translation-manager::panel.ai.confirmAll') }}</button>
								@endisset
							</span>
						@endif
					</th>
				@endforeach
			</tr>
		</thead>
		<tbody>
			@foreach($rows as $file => $keys)
				@foreach($keys as $key => $cells)
					<tr data-key="{{ $file }}.{{ $key }}" data-k="{{ $key }}" data-edit="{{ route('translation-manager.edit', ['group' => $file]) }}" data-resolve="{{ route('translation-manager.resolve', ['group' => $file]) }}" data-confirm="{{ route('translation-manager.confirm', ['group' => $file]) }}" @if($ai) data-ai="{{ route('translation-manager.ai', ['group' => $file]) }}" @endif>
						<td class="tm-key">
							<a href="{{ route('translation-manager.text', ['group' => $file, 'key' => $key]) }}" title="{{ trans('translation-manager::panel.grid.open') }}">{{ $file }}.<strong>{{ $key }}</strong></a>
							@if(isset($canFill[$file . '|' . $key]) || isset($canConfirm[$file . '|' . $key]))
								<span class="tm-ai-buttons">
									@isset($canFill[$file . '|' . $key])
										<button type="button" class="btn btn-xs btn-default tm-ai-fill" data-scope="row" data-locales="{{ implode(',', $canFill[$file . '|' . $key]) }}" title="{{ trans('translation-manager::panel.ai.fillTitle') }}">{{ trans('translation-manager::panel.ai.fill') }}</button>
									@endisset
									@isset($canConfirm[$file . '|' . $key])
										<button type="button" class="btn btn-xs btn-default tm-ai-confirm" data-scope="row" title="{{ trans('translation-manager::panel.ai.confirmAllTitle') }}">{{ trans('translation-manager::panel.ai.confirmAll') }}</button>
									@endisset
								</span>
							@endif
						</td>
						@foreach($locales as $locale)
							@include('translation-manager::cell')
						@endforeach
					</tr>
				@endforeach
			@endforeach
		</tbody>
	</table>
@endif
