{{-- The buttons of one clip in one language: $folder, $clip, $locale, $access. The script is audio.js. --}}
@php
	$url = $clip->urls[$locale] ?? null;
	$differs = in_array($locale, $clip->differs, true);
	$download = preg_replace('/[^\pL\pN._-]+/u', '_', $clip->id) . '-' . $locale . '.mp3';
	$label = fn ($name) => trans('translation-tool::panel.audio.' . $name);
@endphp
<div class="tm-audio{{ $url ? '' : ' tm-audio-none' }}{{ $differs ? ' tm-audio-differs' : '' }}" data-folder="{{ $folder }}" data-clip="{{ $clip->id }}" data-locale="{{ $locale }}" data-audio="{{ $url }}">
	<button type="button" class="btn btn-default btn-xs tm-audio-play" title="{{ $label('play') }}" aria-label="{{ $label('play') }}"><span class="glyphicon glyphicon-play" aria-hidden="true"></span></button>
	<span class="tm-audio-missing">{{ $label('none') }}</span>
	@if($access->canChangeAudio($locale))
		<button type="button" class="btn btn-default btn-xs tm-audio-change" title="{{ $label('change') }}" aria-label="{{ $label('change') }}"><span class="glyphicon glyphicon-open" aria-hidden="true"></span></button>
	@endif
	<a class="btn btn-default btn-xs tm-audio-download" @if($url) href="{{ $url }}" @endif download="{{ $download }}" title="{{ $label('download') }}" aria-label="{{ $label('download') }}"><span class="glyphicon glyphicon-save" aria-hidden="true"></span></a>
	@if($access->canDeleteAudio())
		<button type="button" class="btn btn-default btn-xs tm-audio-delete" title="{{ $label('delete') }}" aria-label="{{ $label('delete') }}"><span class="glyphicon glyphicon-trash" aria-hidden="true"></span></button>
	@endif
	<span class="label label-warning tm-audio-differs-mark" title="{{ $label('differsTitle') }}">{{ $label('differs') }}</span>
</div>
