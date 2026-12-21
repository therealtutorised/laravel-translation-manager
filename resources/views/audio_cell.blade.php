{{-- The buttons of one clip in one language: $folder, $clip, $locale, $access. The script is audio.js. --}}
@php
	$url = $clip->urls[$locale] ?? null;
	$differs = in_array($locale, $clip->differs, true);
	$download = preg_replace('/[^\pL\pN._-]+/u', '_', $clip->id) . '-' . $locale . '.mp3';
@endphp
<div class="tm-audio{{ $url ? '' : ' tm-audio-none' }}{{ $differs ? ' tm-audio-differs' : '' }}" data-folder="{{ $folder }}" data-clip="{{ $clip->id }}" data-locale="{{ $locale }}" data-audio="{{ $url }}">
	@include('translation-tool::audio_buttons', ['canChange' => $access->canChangeAudio($locale), 'canDelete' => $access->canDeleteAudio()])
</div>
