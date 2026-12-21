@extends('translation-tool::super_layout')

@section('title', trans('translation-tool::panel.audioWaiting.title') . ' · ' . trans('translation-tool::panel.title'))

@php
	use HighSolutions\TranslationManager\Audio\WaitingFile;
	use HighSolutions\TranslationManager\Service;

	$text = fn ($name, $replace = []) => trans('translation-tool::panel.audioWaiting.' . $name, $replace);
	// "7 audio files in 2 folders", for the whole list; a folder's own line has the files only.
	$amount = fn ($count) => trans_choice('translation-tool::panel.audioWaiting.files', $count);
	// One panel per folder and language, as the files lie on the server; a panel's number is its place on the page.
	$panels = collect($files)->groupBy(fn ($file) => $file->folder . "\n" . $file->change->locale, true);
	$numbers = array_flip($panels->keys()->all());
	$byFolder = $panels->groupBy(fn ($rows) => $rows->first()->folder, true);
	// The directory of a panel's files, or the folder and language where the application names no place.
	$directory = fn ($rows) => ($path = $rows->first(fn ($file) => $file->path !== null)?->path) !== null && str_contains($path, '/')
		? substr($path, 0, strrpos($path, '/') + 1)
		: $rows->first()->folder . ' / ' . $rows->first()->change->locale;
	$left = ($counts[WaitingFile::MISSING] ?? 0) + ($counts[WaitingFile::UNKNOWN] ?? 0);
	$changed = $counts[WaitingFile::CHANGED] ?? 0;
	$deleted = $counts[WaitingFile::DELETED] ?? 0;
@endphp

@section('content')
<div class="tm-wait">
<h3>{{ $text('title') }}</h3>
<p class="tm-wait-intro">{{ $text('intro') }}</p>

@if(filled($hint))
	<div class="tm-wait-hint">
		<strong>{{ $text('hint') }}</strong>
		<pre>{{ $hint }}</pre>
	</div>
@endif

@if($left)
	<p class="text-danger">{{ trans_choice('translation-tool::panel.audioWaiting.left', $left) }}</p>
@endif

@if($files)
	{{-- What waits, and the lists to move the files by. --}}
	<div class="panel panel-default tm-wait-summary">
		<p class="tm-wait-count">
			<strong>{{ $amount(count($files)) }} {{ trans_choice('translation-tool::panel.audioWaiting.inFolders', count($byFolder)) }}</strong>
			&middot; {{ trans('translation-tool::panel.index.oldest', ['date' => Service::time(collect($files)->min(fn ($file) => $file->change->created_at))]) }}
		</p>
		<dl class="tm-wait-files">
			@foreach($byFolder as $folder => $folderPanels)
				<dt>{{ $folders[$folder] ?? $folder }}</dt>
				<dd>
					@foreach($folderPanels as $name => $rows)
						<span><a href="#tm-wait-{{ $numbers[$name] }}">{{ $directory($rows) }}</a> <span class="text-muted">{{ count($rows) }}</span></span>
					@endforeach
				</dd>
			@endforeach
		</dl>
		<div class="tm-tools tm-wait-moves">
			<input type="search" class="form-control tm-wait-filter" placeholder="{{ $text('filter') }}" aria-label="{{ $text('filter') }}">
			@if($changed)
				<a class="btn btn-default" href="{{ route('translation-manager.audio.waiting.changed') }}">{{ $text('changedList', ['count' => $changed]) }}</a>
				@if($canZip)
					<a class="btn btn-default" href="{{ route('translation-manager.audio.waiting.zip') }}">{{ $text('zip') }}</a>
				@endif
			@endif
			@if($deleted)
				<a class="btn btn-default" href="{{ route('translation-manager.audio.waiting.deleted') }}">{{ $text('deletedList', ['count' => $deleted]) }}</a>
			@endif
			{{-- The mark takes every listed file off the list, so the question names the ones no list holds. --}}
			<form method="POST" action="{{ route('translation-manager.audio.moved') }}" data-confirm="{{ $text('confirmMark') }}{{ $left ? ' ' . trans_choice('translation-tool::panel.audioWaiting.confirmLeft', $left) : '' }}">
				@csrf
				<input type="hidden" name="up_to" value="{{ $upTo }}">
				<button type="submit" class="btn btn-primary">{{ $text('mark') }}</button>
			</form>
		</div>
	</div>

	<p class="text-muted tm-wait-none" hidden>{{ $text('noMatch') }}</p>
@endif

@forelse($byFolder as $folder => $folderPanels)
	<div class="tm-wait-locale">
		<div class="tm-wait-locale-title">
			<h4>{{ $folders[$folder] ?? $folder }}</h4>
			<span>{{ $amount($folderPanels->sum(fn ($rows) => count($rows))) }}</span>
			{{-- Filled by manager.js while the filter hides some of the folder's files. --}}
			<span class="tm-wait-shown" data-text="{{ trans('translation-tool::panel.waiting.shown') }}" hidden></span>
		</div>

		@foreach($folderPanels as $name => $rows)
			<div class="panel {{ $rows->contains(fn ($file) => in_array($file->kind, [WaitingFile::MISSING, WaitingFile::UNKNOWN], true)) ? 'panel-danger' : 'panel-default' }} tm-wait-file" id="tm-wait-{{ $numbers[$name] }}" data-file="{{ $directory($rows) }}">
				<div class="panel-heading"><code>{{ $directory($rows) }}</code> <span class="badge">{{ count($rows) }}</span></div>
				{{-- Every panel has the same two columns, so the files line up down the page. --}}
				<table class="table">
					<colgroup><col class="tm-wait-key"><col></colgroup>
					<tbody>
						@foreach($rows as $file)
							@php $off = in_array($file->kind, [WaitingFile::MISSING, WaitingFile::UNKNOWN], true); @endphp
							<tr data-key="{{ $file->change->key }}" @class(['tm-unwritten' => $off])>
								<td class="tm-key">
									@if(isset($folders[$folder]))
										<a href="{{ route('translation-manager.audio', ['folder' => $folder]) }}"><strong>{{ $file->change->key }}</strong></a>
									@else
										<strong>{{ $file->change->key }}</strong>
									@endif
									<div class="tm-meta">{{ app(Service::class)->changedLine($file->change->user_name, $file->change->created_at) }}</div>
								</td>
								<td>
									@if($file->kind !== WaitingFile::CHANGED || $file->isBack())
									<div class="tm-wait-labels">
										@if($file->kind === WaitingFile::DELETED)
											<span class="label label-danger">{{ $text('deleted') }}</span>
										@elseif($file->kind === WaitingFile::MISSING)
											<span class="label label-danger">{{ $text('missing') }}</span>
										@elseif($file->kind === WaitingFile::UNKNOWN)
											<span class="label label-danger">{{ $text('unknown') }}</span>
										@else
											<span class="label label-warning">{{ $text('back') }}</span>
										@endif
									</div>
									@endif
									@if($file->path !== null)
										<div @class(['tm-now' => $file->kind === WaitingFile::CHANGED, 'tm-was' => $file->kind !== WaitingFile::CHANGED])><code>{{ $file->path }}</code></div>
									@endif
									{{-- The name and size of the upload, as the change log has them. --}}
									@if(filled($file->change->new_value))
										<div class="tm-meta">{{ $file->change->new_value }}</div>
									@endif
								</td>
							</tr>
						@endforeach
					</tbody>
				</table>
			</div>
		@endforeach
	</div>
@empty
	<p class="text-muted">{{ $text('none') }}</p>
@endforelse

@if($lastMark)
	<p class="text-muted tm-wait-last">{{ $text('lastMoved', ['line' => app(Service::class)->changedLine($lastMark->user_name, $lastMark->created_at)]) }}</p>
@endif
</div>
@endsection
