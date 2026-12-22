{{-- Case timer for pages with no case open (dashboard, case list, New Instructions): the case this user is
     timing now, else the current case (as Medical Cases → Current Case). Its time log names the case. --}}
@php
    $timerCaseId = \Illuminate\Support\Facades\DB::table('time_entries')->where('user_id', auth()->id())->whereNull('ended_at')->latest('id')->value('case_id');
    $timerRecord = ($timerCaseId ? \App\Models\CrmRecord::whereIn('module', ['cases', 'rehab', 'diagnostics'])->find($timerCaseId) : null)
        ?? \App\Models\CrmRecord::where('module', 'cases')->latest('updated_at')->latest('id')->first(); // as the layout's $latestCaseId
@endphp
@if($timerRecord && auth()->user()->role !== 'client' && auth()->user()->canAccess($timerRecord->module))
    @include('records.partials.case-timer', [
        'record' => $timerRecord,
        'timeEntries' => \Illuminate\Support\Facades\DB::table('time_entries')
            ->leftJoin('users', 'users.id', '=', 'time_entries.user_id')
            ->where('case_id', $timerRecord->id)
            ->select('time_entries.*', 'users.name as user_name')
            ->latest('time_entries.id')
            ->get(),
    ])
@endif
