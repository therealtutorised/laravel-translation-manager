{{-- Change log lines: $changes, $withKey. --}}
<table class="table table-condensed table-striped tm-changes">
	<thead>
		<tr>
			<th>{{ trans('translation-tool::panel.changes.when') }}</th>
			<th>{{ trans('translation-tool::panel.changes.who') }}</th>
			@if($withKey)
				<th>{{ trans('translation-tool::panel.grid.key') }}</th>
			@endif
			<th>{{ trans('translation-tool::panel.changes.language') }}</th>
			<th>{{ trans('translation-tool::panel.changes.action') }}</th>
			<th>{{ trans('translation-tool::panel.changes.old') }}</th>
			<th>{{ trans('translation-tool::panel.changes.new') }}</th>
		</tr>
	</thead>
	<tbody>
		@foreach($changes as $change)
			<tr>
				<td class="text-nowrap">{{ HighSolutions\TranslationManager\Service::time($change->created_at) }}</td>
				<td>{{ $change->user_name ?? ($change->user_id ? '#' . $change->user_id : trans('translation-tool::panel.changes.tool')) }}</td>
				@if($withKey)
					@if($change->action === HighSolutions\TranslationManager\Models\Change::ACTION_AUDIO_MOVED)
						{{-- A mark that the audio files were moved: about no clip, and its number is of files. --}}
						<td class="tm-key"><span class="glyphicon glyphicon-volume-up" aria-hidden="true"></span> {{ trans_choice('translation-tool::panel.audioWaiting.files', (int) $change->new_value) }}</td>
					@elseif(($audioFolder = $change->audioFolder()) !== null)
						{{-- A line about an audio clip: its folder on the audio page, while that page is on. --}}
						<td class="tm-key"><span class="glyphicon glyphicon-volume-up" aria-hidden="true"></span> @if(HighSolutions\TranslationManager\Service::audioEnabled())<a href="{{ route('translation-manager.audio', ['folder' => $audioFolder]) }}">{{ $audioFolder }} / <strong>{{ $change->key }}</strong></a>@else{{ $audioFolder }} / <strong>{{ $change->key }}</strong>@endif</td>
					@else
						<td class="tm-key"><a href="{{ route('translation-manager.text', ['group' => $change->group, 'key' => $change->key]) }}">{{ $change->group }}.<strong>{{ $change->key }}</strong></a></td>
					@endif
				@endif
				<td>{{ $change->locale }}</td>
				<td>{{ trans()->has('translation-tool::panel.actions.' . $change->labelKey()) ? trans('translation-tool::panel.actions.' . $change->labelKey()) : $change->action }}</td>
				<td @if(HighSolutions\TranslationManager\Service::isRtl($change->locale)) dir="rtl" @endif>{!! nl2br(e($change->old_value)) !!}</td>
				<td @if(HighSolutions\TranslationManager\Service::isRtl($change->locale)) dir="rtl" @endif>@if($change->action !== HighSolutions\TranslationManager\Models\Change::ACTION_AUDIO_MOVED){!! nl2br(e($change->new_value)) !!}@endif</td>
			</tr>
		@endforeach
	</tbody>
</table>
