{{-- The mark of a key or a text that has notes: $mark (count and the start of the notes, or null), $file, $key. It leads to the notes on the text's page. --}}
@if($mark !== null)
	<a class="tm-note-mark" href="{{ route('translation-manager.text', ['group' => $file, 'key' => $key]) }}#tm-notes" title="{{ $mark['peek'] }}"><i class="glyphicon glyphicon-comment" aria-hidden="true"></i><span class="sr-only">{{ trans('translation-tool::panel.notes.title') }}</span> {{ $mark['count'] }}</a>
@endif
