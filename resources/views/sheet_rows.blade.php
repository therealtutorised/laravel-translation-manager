{{-- Cells of an uploaded spreadsheet: $entries of one case; $tool shows the tool's text, $choose the choice between the two, $why the reason. --}}
@php $service = HighSolutions\TranslationManager\Service::class; @endphp
<table class="table table-condensed table-striped tm-sheet">
	<thead>
		<tr>
			<th>{{ trans('translation-tool::panel.grid.key') }}</th>
			<th>{{ trans('translation-tool::panel.changes.language') }}</th>
			@if($tool ?? false)
				<th>{{ trans('translation-tool::panel.sheet.preview.tool') }}</th>
			@endif
			<th>{{ trans('translation-tool::panel.sheet.preview.mine') }}</th>
			@if($choose ?? false)
				<th>{{ trans('translation-tool::panel.sheet.preview.choice') }}</th>
			@endif
			@if($why ?? false)
				<th>{{ trans('translation-tool::panel.sheet.preview.why') }}</th>
			@endif
		</tr>
	</thead>
	<tbody>
		@foreach($entries as $entry)
			<tr>
				<td class="tm-key">{{ $entry['file'] }}.<strong>{{ $entry['key'] }}</strong></td>
				<td>{{ $entry['locale'] }}</td>
				@if($tool ?? false)
					<td @if($service::isRtl($entry['locale'])) dir="rtl" @endif>
						@if($entry['tool'] === null || $entry['tool'] === '')
							<span class="text-muted">{{ trans('translation-tool::panel.grid.empty') }}</span>
						@else
							{!! nl2br(e($entry['tool'])) !!}
						@endif
					</td>
				@endif
				<td @if($service::isRtl($entry['locale'])) dir="rtl" @endif>{!! nl2br(e($entry['mine'])) !!}</td>
				@if($choose ?? false)
					<td class="text-nowrap">
						<label class="radio-inline"><input type="radio" name="choices[{{ $entry['id'] }}]" value="mine"> {{ trans('translation-tool::panel.sheet.preview.useMine') }}</label>
						<label class="radio-inline"><input type="radio" name="choices[{{ $entry['id'] }}]" value="tool"> {{ trans('translation-tool::panel.sheet.preview.useTool') }}</label>
					</td>
				@endif
				@if($why ?? false)
					<td>{{ $entry['message'] ?? trans('translation-tool::panel.sheet.reasons.' . $entry['reason']) }}</td>
				@endif
			</tr>
		@endforeach
	</tbody>
</table>
