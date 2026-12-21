{{-- The buttons of one clip, inside its .tm-audio box: $canChange, $canDelete, $url, $download. --}}
@php $label = fn ($name) => trans('translation-tool::panel.audio.' . $name); @endphp
<button type="button" class="btn btn-default btn-xs tm-audio-play" title="{{ $label('play') }}" aria-label="{{ $label('play') }}"><span class="glyphicon glyphicon-play" aria-hidden="true"></span></button>
<span class="tm-audio-missing">{{ $label('none') }}</span>
@if($canChange)
	<button type="button" class="btn btn-default btn-xs tm-audio-change" title="{{ $label('change') }}" aria-label="{{ $label('change') }}"><span class="glyphicon glyphicon-open" aria-hidden="true"></span></button>
@endif
<a class="btn btn-default btn-xs tm-audio-download" @if($url) href="{{ $url }}" @endif download="{{ $download }}" title="{{ $label('download') }}" aria-label="{{ $label('download') }}"><span class="glyphicon glyphicon-save" aria-hidden="true"></span></a>
@if($canDelete)
	<button type="button" class="btn btn-default btn-xs tm-audio-delete" title="{{ $label('delete') }}" aria-label="{{ $label('delete') }}"><span class="glyphicon glyphicon-trash" aria-hidden="true"></span></button>
@endif
<span class="label label-warning tm-audio-differs-mark" title="{{ $label('differsTitle') }}">{{ $label('differs') }}</span>
