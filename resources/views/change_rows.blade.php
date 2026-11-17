{{-- Change log lines: $changes, $withKey. --}}
<table class="table table-condensed table-striped tm-changes">
	<thead>
		<tr>
			<th>{{ trans('translation-manager::panel.changes.when') }}</th>
			<th>{{ trans('translation-manager::panel.changes.who') }}</th>
			@if($withKey)
				<th>{{ trans('translation-manager::panel.grid.key') }}</th>
			@endif
			<th>{{ trans('translation-manager::panel.changes.language') }}</th>
			<th>{{ trans('translation-manager::panel.changes.action') }}</th>
			<th>{{ trans('translation-manager::panel.changes.old') }}</th>
			<th>{{ trans('translation-manager::panel.changes.new') }}</th>
		</tr>
	</thead>
	<tbody>
		@foreach($changes as $change)
			<tr>
				<td class="text-nowrap">{{ $change->created_at?->format('Y-m-d H:i') }}</td>
				<td>{{ $change->user_name ?? ($change->user_id ? '#' . $change->user_id : trans('translation-manager::panel.changes.tool')) }}</td>
				@if($withKey)
					<td class="tm-key"><a href="{{ route('translation-manager.text', ['group' => $change->group, 'key' => $change->key]) }}">{{ $change->group }}.<strong>{{ $change->key }}</strong></a></td>
				@endif
				<td>{{ $change->locale }}</td>
				<td>{{ trans()->has('translation-manager::panel.actions.' . $change->action) ? trans('translation-manager::panel.actions.' . $change->action) : $change->action }}</td>
				<td @if(HighSolutions\TranslationManager\Service::isRtl($change->locale)) dir="rtl" @endif>{!! nl2br(e($change->old_value)) !!}</td>
				<td @if(HighSolutions\TranslationManager\Service::isRtl($change->locale)) dir="rtl" @endif>{!! nl2br(e($change->new_value)) !!}</td>
			</tr>
		@endforeach
	</tbody>
</table>
