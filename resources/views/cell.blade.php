{{-- One text: $file, $key, $locale, $cells, $conflicts, $access, $service. The save URLs sit on the row. $noteMarks, where the grid has them, marks a text with notes. --}}
@php
	$t = $cells[$locale] ?? null;
	$status = $t?->status ?? 'saved';
	$editable = $access->canEdit($locale, $file, $key);
	$conflict = $status === 'conflict';
	$fileText = $conflicts[$locale . '|' . $file . '|' . $key] ?? null;
	$name = $locale . '|' . $key;
	$ai = (bool) ($t?->ai ?? false);
@endphp
<td class="tm-cell status-{{ $status }} @if($ai) tm-ai @endif" title="{{ trans('translation-tool::panel.status.' . $status) }}" @if($service::isRtl($locale)) dir="rtl" @endif @if($ai && $editable) data-ai-name="{{ $name }}" @endif>
	@if($conflict)
		<div class="tm-conflict">
			<small class="text-muted">{{ trans('translation-tool::panel.conflict.file') }}</small>
			<div class="tm-conflict-file">
				@if($fileText === null)
					<em class="text-muted">{{ trans('translation-tool::panel.conflict.noKey') }}</em>
				@else
					{!! nl2br(e($fileText)) !!}
				@endif
			</div>
			@if($editable)
				<div class="tm-conflict-actions">
					<button type="button" class="btn btn-xs btn-default tm-resolve" data-keep="file" data-name="{{ $name }}">{{ trans('translation-tool::panel.conflict.keepFile') }}</button>
					<button type="button" class="btn btn-xs btn-default tm-resolve" data-keep="tool" data-name="{{ $name }}">{{ trans('translation-tool::panel.conflict.keepTool') }}</button>
				</div>
			@endif
			<small class="text-muted">{{ trans('translation-tool::panel.conflict.tool') }}</small>
		</div>
	@endif
	@if($editable)
		<a href="#" class="tm-text tm-editable status-{{ $status }}" data-name="{{ $name }}" data-text="{{ $t?->value }}" @if($conflict) data-keep="tool" @endif>{!! nl2br(e($t?->value)) !!}</a>
	@else
		<span class="tm-text status-{{ $status }}">{!! nl2br(e($t?->value)) !!}</span>
	@endif
	@if($ai)
		<div class="tm-ai-mark">
			<span class="label label-info" title="{{ trans('translation-tool::panel.ai.markTitle') }}">{{ trans('translation-tool::panel.ai.mark') }}</span>
			@if($editable)
				<button type="button" class="btn btn-xs btn-default tm-ai-confirm" data-scope="cell" title="{{ trans('translation-tool::panel.ai.confirmTitle') }}">{{ trans('translation-tool::panel.ai.confirm') }}</button>
			@endif
		</div>
	@endif
	@include('translation-tool::note_mark', ['mark' => $noteMarks[$file . '|' . $key . '|' . $locale] ?? null])
	<div class="tm-meta">{{ $t ? $service->changedLine($t->changed_by_name, $t->changed_at) : '' }}</div>
</td>
