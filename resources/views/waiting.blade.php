@extends('translation-tool::super_layout')

@section('title', trans('translation-tool::panel.waiting.title') . ' · ' . trans('translation-tool::panel.title'))

@php
	use HighSolutions\TranslationManager\Models\Translation;
	use HighSolutions\TranslationManager\Service;
	use HighSolutions\TranslationManager\TextDiff;

	// "7 texts in 4 files", for the whole list and for one language.
	$amount = fn ($texts, $files) => trans_choice('translation-tool::panel.waiting.texts', $texts) . ' ' . trans_choice('translation-tool::panel.waiting.inFiles', $files);
	// The files of each language, in the order of the list; a file's number is its place on the page.
	$numbers = array_flip(array_keys($files));
	$locales = collect($files)->groupBy(fn ($rows) => $rows[0]->locale, true);
@endphp

@section('content')
<div class="tm-wait">
<h3>{{ trans('translation-tool::panel.waiting.title') }}</h3>
<p class="tm-wait-intro">{{ trans('translation-tool::panel.waiting.intro') }}</p>

@if($conflicts)
	<p><a class="text-danger" href="{{ route('translation-manager.search', ['status' => 'conflict']) }}">{{ trans_choice('translation-tool::panel.waiting.conflicts', $conflicts) }}</a></p>
@endif

@if($unwritten)
	<p class="text-danger">{{ trans_choice('translation-tool::panel.waiting.unwritten', count($unwritten)) }}</p>
@endif

@if($files)
	{{-- What waits, and the files to copy. --}}
	<div class="panel panel-default tm-wait-summary">
		<p class="tm-wait-count">
			<strong>{{ $amount(collect($files)->sum(fn ($rows) => count($rows)), count($files)) }}</strong>
			@if(!empty($pending['oldest']))
				&middot; {{ trans('translation-tool::panel.index.oldest', ['date' => $pending['oldest']->format('d-m-Y H:i')]) }}
			@endif
		</p>
		<dl class="tm-wait-files">
			@foreach($locales as $locale => $localeFiles)
				<dt>{{ $locale }}</dt>
				<dd>
					@foreach($localeFiles as $path => $rows)
						<span><a href="#tm-wait-{{ $numbers[$path] }}">lang/{{ $path }}</a> <span class="text-muted">{{ count($rows) }}</span></span>
					@endforeach
				</dd>
			@endforeach
		</dl>
		<div class="tm-tools">
			<input type="search" class="form-control tm-wait-filter" placeholder="{{ trans('translation-tool::panel.waiting.filter') }}" aria-label="{{ trans('translation-tool::panel.waiting.filter') }}">
			{{-- Shown by manager.js where the browser lets a page copy. --}}
			<button type="button" class="btn btn-default tm-wait-copy" data-done="{{ trans('translation-tool::panel.waiting.copied') }}" hidden>{{ trans('translation-tool::panel.waiting.copy') }}</button>
		</div>
	</div>

	<p class="tm-wait-legend">
		<b class="tm-minus">&minus;</b> {{ trans('translation-tool::panel.waiting.before') }}
		<b class="tm-plus">+</b> {{ trans('translation-tool::panel.waiting.now') }}
		&middot; {{ trans('translation-tool::panel.waiting.marked') }}
	</p>
	<p class="text-muted tm-wait-none" hidden>{{ trans('translation-tool::panel.waiting.noMatch') }}</p>
@endif

@forelse($locales as $locale => $localeFiles)
	<div class="tm-wait-locale">
		<div class="tm-wait-locale-title">
			<h4>{{ $locale }}</h4>
			<span>{{ $amount($localeFiles->sum(fn ($rows) => count($rows)), count($localeFiles)) }}</span>
			{{-- Filled by manager.js while the filter hides some of the language's texts. --}}
			<span class="tm-wait-shown" data-text="{{ trans('translation-tool::panel.waiting.shown') }}" hidden></span>
		</div>

		@foreach($localeFiles as $path => $rows)
			<div class="panel {{ collect($rows)->contains(fn ($row) => isset($unwritten[$row->id])) ? 'panel-danger' : 'panel-default' }} tm-wait-file" id="tm-wait-{{ $numbers[$path] }}" data-file="lang/{{ $path }}">
				<div class="panel-heading"><code>lang/{{ $path }}</code> <span class="badge">{{ count($rows) }}</span></div>
				{{-- Every file has the same two columns, so the texts line up down the page. --}}
				<table class="table">
					<colgroup><col class="tm-wait-key"><col></colgroup>
					<tbody>
						@foreach($rows as $row)
							{{-- A key deleted for good is on no page of its own; it is listed here until its removal is committed. --}}
							@php
								$deleted = in_array($row->status, Translation::GONE, true);
								$purged = $row->status === Translation::STATUS_PURGED;
								$isUnwritten = isset($unwritten[$row->id]);
								// The old text over the new one; a new text has no old one, a deleted key no new one.
								$was = $row->base_value === null ? null : (string) $row->base_value;
								$now = $deleted ? null : (string) $row->value;
								[$wasHtml, $nowHtml] = $was !== null && $now !== null ? TextDiff::marked($was, $now) : [$was === null ? null : nl2br(e($was)), $now === null ? null : nl2br(e($now))];
							@endphp
							<tr data-key="{{ $row->key }}" @class(['tm-unwritten' => $isUnwritten])>
								<td class="tm-key">
									@if($purged)
										<strong>{{ $row->key }}</strong>
									@else
										<a href="{{ $deleted ? route('translation-manager.deleted') : route('translation-manager.text', ['group' => $row->group, 'key' => $row->key]) }}"><strong>{{ $row->key }}</strong></a>
									@endif
									<div class="tm-meta">{{ app(Service::class)->changedLine($row->changed_by_name, $row->changed_at) }}</div>
								</td>
								<td @if(Service::isRtl($row->locale)) dir="rtl" @endif>
									{{-- Only where a row has a label: the box takes room even when it is empty. --}}
									@if($isUnwritten || $deleted || $was === null || $row->ai)
									<div class="tm-wait-labels">
										@if($isUnwritten)
											<span class="label label-danger">{{ trans('translation-tool::panel.waiting.notWritten') }}</span>
										@endif
										@if($deleted)
											<span class="label label-danger">{{ trans('translation-tool::panel.waiting.deleted') }}</span>
										@elseif($was === null)
											<span class="label label-success">{{ trans('translation-tool::panel.waiting.new') }}</span>
										@endif
										@if(!$deleted && $row->ai)
											<span class="label label-info" title="{{ trans('translation-tool::panel.ai.markTitle') }}">{{ trans('translation-tool::panel.ai.mark') }}</span>
										@endif
									</div>
									@endif
									@if($wasHtml !== null)
										<div class="tm-was">{!! $wasHtml !!}</div>
									@endif
									@if($nowHtml !== null)
										<div class="tm-now">{!! $nowHtml !!}</div>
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
	<p class="text-muted">{{ trans('translation-tool::panel.waiting.none') }}</p>
@endforelse
</div>
@endsection
