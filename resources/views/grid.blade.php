{{-- The key × language grid: $rows (file => key => locale => row), $locales, $conflicts. $order ([file, key] pairs) overrides the row order. $canOrder: the rows of the file $group can be dragged. $numbers ("file|key" => number): each key's place in its file, shown in a column of its own. $groupLabels (content group => label) puts each key's content group on its row. --}}
@php
	$access = app(HighSolutions\TranslationManager\Access::class);
	$service = app(HighSolutions\TranslationManager\Service::class);
	$source = app(HighSolutions\TranslationManager\Files\LangFiles::class)->sourceLocale();
	$reference = $access->grant()?->reference_locale;
	$ai = $service::aiEnabled();
	// Only a search across files names the content group of each key ("" is the group of keys no group claims).
	$groupLabels ??= null;
	$contentGroups = $groupLabels === null ? null : app(HighSolutions\TranslationManager\ContentGroups::class);
	// The AI fills from the source text; with the source column hidden, the rows don't hold it.
	$sourced = $ai && $source !== null && !in_array($source, $locales, true) ? app(HighSolutions\TranslationManager\Finder::class)->withText($rows, $source) : null;

	// What the AI buttons may do, per row and per language: fill a missing text, or confirm an AI text.
	$canFill = [];
	$canConfirm = [];
	foreach ($rows as $file => $keys) {
		foreach ($keys as $key => $cells) {
			$hasSource = $sourced === null ? trim((string) ($cells[$source]->value ?? '')) !== '' : isset($sourced[$file . '|' . $key]);
			foreach ($locales as $locale) {
				if ($locale === $source || !$access->canEdit($locale, $file, $key)) {
					continue;
				}
				if ($ai && ($cells[$locale]->value ?? null) === null && $hasSource) {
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
	$canDelete = $access->isAdmin();
	$canOrder ??= false;
	$numbers ??= null;
	$order ??= collect($rows)->flatMap(fn ($keys, $file) => array_map(fn ($key) => [(string) $file, (string) $key], array_keys($keys)))->all();
	// The clips of the keys, for people who may open the audio page: their cells get the clip's buttons.
	$audioClips = app(HighSolutions\TranslationManager\Audio\KeyClips::class)->of($order, $locales);
	$audioRights = $audioClips ? app(HighSolutions\TranslationManager\Audio\KeyClips::class)->rights($locales) : [];
@endphp
@if($rows === [])
	<p class="text-muted">{{ trans('translation-tool::panel.grid.none') }}</p>
@else
	<div class="alert alert-info tm-ai-status" role="status" hidden></div>
	@if($audioClips)
		{{-- Hides the clips' buttons in the cells; the browser keeps the choice (audio.js). --}}
		<label class="checkbox-inline tm-audio-switch"><input type="checkbox" class="tm-audio-show" checked> {{ trans('translation-tool::panel.audio.showInGrid') }}</label>
	@endif
	<table class="table table-bordered table-condensed tm-grid" @if($canOrder) data-order="{{ route('translation-manager.order', ['group' => $group]) }}" @endif>
		<thead>
			<tr>
				@if($numbers !== null)
					{{-- Sorting by it gives the file's own order back; across several files it would mix them. --}}
					<th class="tm-number @if(!$columns) sorter-false @endif" title="{{ trans('translation-tool::panel.order.number') }}">#</th>
				@endif
				<th class="tm-key">{{ trans('translation-tool::panel.grid.key') }}</th>
				@foreach($locales as $locale)
					<th data-locale="{{ $locale }}">
						{{ $locale }}
						@if($locale === $source)
							<small class="text-muted">{{ trans('translation-tool::panel.grid.source') }}</small>
						@elseif($locale === $reference)
							<small class="text-muted">{{ trans('translation-tool::panel.grid.reference') }}</small>
						@endif
						@if($columns && (isset($canFill['|' . $locale]) || isset($canConfirm['|' . $locale])))
							<span class="tm-ai-buttons">
								@isset($canFill['|' . $locale])
									<button type="button" class="btn btn-xs btn-default tm-ai-fill" data-scope="column" data-locales="{{ $locale }}" title="{{ trans('translation-tool::panel.ai.fillTitle') }}">{{ trans('translation-tool::panel.ai.fill') }}</button>
								@endisset
								@isset($canConfirm['|' . $locale])
									<button type="button" class="btn btn-xs btn-default tm-ai-confirm" data-scope="column" title="{{ trans('translation-tool::panel.ai.confirmAllTitle') }}">{{ trans('translation-tool::panel.ai.confirmAll') }}</button>
								@endisset
							</span>
						@endif
					</th>
				@endforeach
				@if($canDelete)
					<th class="tm-actions sorter-false"></th>
				@endif
			</tr>
		</thead>
		<tbody>
			@foreach($order as [$file, $key])
				@php $cells = $rows[$file][$key]; @endphp
					<tr data-key="{{ $file }}.{{ $key }}" data-k="{{ $key }}" data-edit="{{ route('translation-manager.edit', ['group' => $file]) }}" data-resolve="{{ route('translation-manager.resolve', ['group' => $file]) }}" data-confirm="{{ route('translation-manager.confirm', ['group' => $file]) }}" @if($ai) data-ai="{{ route('translation-manager.ai', ['group' => $file]) }}" @endif>
						@if($numbers !== null)
							<td class="tm-number" data-file="{{ $file }}">{{ $numbers[$file . '|' . $key] ?? '' }}</td>
						@endif
						<td class="tm-key">
							@if($canOrder)
								<span class="tm-move glyphicon glyphicon-menu-hamburger" title="{{ trans('translation-tool::panel.order.move') }}" aria-hidden="true"></span>
							@endif
							<a href="{{ route('translation-manager.text', ['group' => $file, 'key' => $key]) }}" title="{{ trans('translation-tool::panel.grid.open') }}">{{ $file }}.<strong>{{ $key }}</strong></a>
							@if(isset($canFill[$file . '|' . $key]) || isset($canConfirm[$file . '|' . $key]))
								<span class="tm-ai-buttons">
									@isset($canFill[$file . '|' . $key])
										<button type="button" class="btn btn-xs btn-default tm-ai-fill" data-scope="row" data-locales="{{ implode(',', $canFill[$file . '|' . $key]) }}" title="{{ trans('translation-tool::panel.ai.fillTitle') }}">{{ trans('translation-tool::panel.ai.fill') }}</button>
									@endisset
									@isset($canConfirm[$file . '|' . $key])
										<button type="button" class="btn btn-xs btn-default tm-ai-confirm" data-scope="row" title="{{ trans('translation-tool::panel.ai.confirmAllTitle') }}">{{ trans('translation-tool::panel.ai.confirmAll') }}</button>
									@endisset
								</span>
							@endif
							@if($groupLabels !== null && isset($groupLabels[$in = $contentGroups->of($file, $key) ?? '']))
								<small class="tm-in text-muted" title="{{ trans('translation-tool::panel.filters.in') }}">{{ $groupLabels[$in] }}</small>
							@endif
						</td>
						@foreach($locales as $locale)
							@include('translation-tool::cell')
						@endforeach
						@if($canDelete)
							<td class="tm-actions">
								<button type="button" class="btn btn-xs btn-default tm-delete" data-url="{{ route('translation-manager.delete', ['group' => $file]) }}" title="{{ trans('translation-tool::panel.delete.button') }}" aria-label="{{ trans('translation-tool::panel.delete.button') }}"><i class="glyphicon glyphicon-trash" aria-hidden="true"></i></button>
							</td>
						@endif
					</tr>
			@endforeach
		</tbody>
	</table>
@endif
