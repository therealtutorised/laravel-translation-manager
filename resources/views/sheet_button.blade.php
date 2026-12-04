{{-- Downloads the rows of a grid page as a spreadsheet: $file (or null for all files) and the page's $filters. --}}
<a class="btn btn-default" title="{{ trans('translation-tool::panel.sheet.downloadTitle') }}"
	href="{{ route('translation-manager.sheet', array_filter(['file' => $file] + $filters, fn ($value) => $value !== null && $value !== '' && $value !== false)) }}">
	<i class="glyphicon glyphicon-download-alt"></i> {{ trans('translation-tool::panel.sheet.download') }}
</a>
