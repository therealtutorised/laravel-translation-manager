{{-- Downloads the rows of a grid page as a spreadsheet: $file (or null for all files) and the page's $filters. The second button opens the sheet_upload form. --}}
<a class="btn btn-default" title="{{ trans('translation-tool::panel.sheet.downloadTitle') }}"
	href="{{ route('translation-manager.sheet', array_filter(['file' => $file] + $filters, fn ($value) => $value !== null && $value !== '' && $value !== false)) }}">
	<i class="glyphicon glyphicon-download-alt"></i> {{ trans('translation-tool::panel.sheet.download') }}
</a>
<button type="button" class="btn btn-default" data-toggle="collapse" data-target="#tm-sheet-upload" aria-expanded="false" aria-controls="tm-sheet-upload">
	<i class="glyphicon glyphicon-open"></i> {{ trans('translation-tool::panel.sheet.upload') }}
</button>
