{{-- The form for a filled-in spreadsheet. A button with data-target="#tm-sheet-upload" opens it. --}}
<div class="collapse" id="tm-sheet-upload">
	<form class="well" method="POST" action="{{ route('translation-manager.sheet.upload') }}" enctype="multipart/form-data">
		@csrf
		<div class="form-group">
			<label for="tm-sheet-file">{{ trans('translation-tool::panel.sheet.file') }}</label>
			<input type="file" id="tm-sheet-file" name="sheet" accept=".xlsx" required>
			<p class="help-block">{{ trans('translation-tool::panel.sheet.uploadHelp') }}</p>
		</div>
		<button type="submit" class="btn btn-primary">{{ trans('translation-tool::panel.sheet.read') }}</button>
	</form>
</div>
