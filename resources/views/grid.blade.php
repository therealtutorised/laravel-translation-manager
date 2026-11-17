{{-- The key × language grid: $rows (file => key => locale => row), $locales, $conflicts. --}}
@php
	$access = app(HighSolutions\TranslationManager\Access::class);
	$service = app(HighSolutions\TranslationManager\Service::class);
	$source = app(HighSolutions\TranslationManager\Files\LangFiles::class)->sourceLocale();
	$reference = $access->grant()?->reference_locale;
@endphp
@if($rows === [])
	<p class="text-muted">{{ trans('translation-manager::panel.grid.none') }}</p>
@else
	<table class="table table-bordered table-condensed tm-grid">
		<thead>
			<tr>
				<th class="tm-key">{{ trans('translation-manager::panel.grid.key') }}</th>
				@foreach($locales as $locale)
					<th>
						{{ $locale }}
						@if($locale === $source)
							<small class="text-muted">{{ trans('translation-manager::panel.grid.source') }}</small>
						@elseif($locale === $reference)
							<small class="text-muted">{{ trans('translation-manager::panel.grid.reference') }}</small>
						@endif
					</th>
				@endforeach
			</tr>
		</thead>
		<tbody>
			@foreach($rows as $file => $keys)
				@foreach($keys as $key => $cells)
					<tr data-key="{{ $file }}.{{ $key }}" data-edit="{{ route('translation-manager.edit', ['group' => $file]) }}" data-resolve="{{ route('translation-manager.resolve', ['group' => $file]) }}">
						<td class="tm-key">
							<a href="{{ route('translation-manager.text', ['group' => $file, 'key' => $key]) }}" title="{{ trans('translation-manager::panel.grid.open') }}">{{ $file }}.<strong>{{ $key }}</strong></a>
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
