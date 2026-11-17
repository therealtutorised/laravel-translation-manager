{{-- One text: $file, $key, $locale, $cells, $conflicts, $access, $service. The save URLs sit on the row. --}}
@php
	$t = $cells[$locale] ?? null;
	$status = $t?->status ?? 'saved';
	$editable = $access->canEdit($locale, $file, $key);
	$conflict = $status === 'conflict';
	$fileText = $conflicts[$locale . '|' . $file . '|' . $key] ?? null;
	$name = $locale . '|' . $key;
@endphp
<td class="tm-cell status-{{ $status }}" title="{{ trans('translation-manager::panel.status.' . $status) }}" @if($service::isRtl($locale)) dir="rtl" @endif>
	@if($conflict)
		<div class="tm-conflict">
			<small class="text-muted">{{ trans('translation-manager::panel.conflict.file') }}</small>
			<div class="tm-conflict-file">
				@if($fileText === null)
					<em class="text-muted">{{ trans('translation-manager::panel.conflict.noKey') }}</em>
				@else
					{!! nl2br(e($fileText)) !!}
				@endif
			</div>
			@if($editable)
				<div class="tm-conflict-actions">
					<button type="button" class="btn btn-xs btn-default tm-resolve" data-keep="file" data-name="{{ $name }}">{{ trans('translation-manager::panel.conflict.keepFile') }}</button>
					<button type="button" class="btn btn-xs btn-default tm-resolve" data-keep="tool" data-name="{{ $name }}">{{ trans('translation-manager::panel.conflict.keepTool') }}</button>
				</div>
			@endif
			<small class="text-muted">{{ trans('translation-manager::panel.conflict.tool') }}</small>
		</div>
	@endif
	@if($editable)
		<a href="#" class="tm-text tm-editable status-{{ $status }}" data-name="{{ $name }}" data-text="{{ $t?->value }}" @if($conflict) data-keep="tool" @endif>{!! nl2br(e($t?->value)) !!}</a>
	@else
		<span class="tm-text status-{{ $status }}">{!! nl2br(e($t?->value)) !!}</span>
	@endif
	<div class="tm-meta">{{ $t ? $service->changedLine($t->changed_by_name, $t->changed_at) : '' }}</div>
</td>
