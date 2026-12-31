@extends('layout')

@section('content')
<div class="crumb">Case Management / Dashboard</div>
<div class="section-kicker">{{ auth()->user()->role === 'admin' ? 'Administration' : 'TEAM WORKSPACE' }}</div>
<div class="titlebar">
    <div>
        <h1 class="title">{{ auth()->user()->role === 'admin' ? 'SUPER ADMIN DASHBOARD' : 'OPERATIONS DASHBOARD' }}</h1>
        <div class="subtitle">Central view of case activity, outstanding tasks and portal administration.</div>
    </div>
    <div class="titlebar-side">
        @include('records.partials.header-timer')
        @if(auth()->user()->canAccess('cases'))
            <a class="btn primary" href="/records/cases/create">Review New Instructions</a>
        @endif
    </div>
</div>

<div class="route-page admin-dashboard">
    <div class="admin-metrics">
        @foreach($metrics as $m)
            <article class="admin-metric">
                <div class="admin-metric-label">{{ $m['label'] }}</div>
                <div class="admin-metric-value">{{ $m['value'] }}</div>
                <div class="admin-metric-note">{{ $m['note'] }}</div>
            </article>
        @endforeach
    </div>

    <div class="admin-columns">
        <section class="admin-panel">
            <div class="admin-panel-heading">
                <div>
                    <h2>{{ auth()->user()->role === 'admin' ? 'SUPER ADMIN TASK QUEUE' : 'TASK QUEUE' }}</h2>
                    <p class="admin-panel-copy">Prioritised work needing review or follow-up.</p>
                </div>
                <span class="queue-clear"><i></i>{{ $openTasks ? $openTasks.' open' : 'All queues clear' }}</span>
            </div>
            <div class="admin-task-grid">
                @foreach($taskQueue as $task)
                    <a class="admin-task-card tone-{{ $task['tone'] }}" href="{{ $task['url'] }}">
                        <span class="admin-task-icon">@include('partials.compact-motif', ['icon' => match($task['tone']) { 'coral' => 'instructions', 'amber' => 'appointments', 'blue' => 'reports', 'green' => 'financials', default => 'guide' }])</span>
                        <span class="admin-task-copy">
                            <strong>{{ $task['title'] }}</strong>
                            <small>{{ $task['desc'] }}</small>
                        </span>
                        <span class="admin-task-count">{{ $task['count'] }}</span>
                    </a>
                @endforeach
            </div>
        </section>

        <section class="admin-panel">
            <div class="admin-panel-heading">
                <div>
                    <h2>ADMINISTRATION SHORTCUTS</h2>
                    <p class="admin-panel-copy">Open the portal areas you manage most often.</p>
                </div>
            </div>
            <div class="admin-shortcuts">
                @if(auth()->user()->canAccess('cases'))
                    <a class="admin-shortcut shortcut-coral" href="/records/cases/create">
                        <span class="shortcut-icon">@include('partials.compact-motif', ['icon' => 'instructions'])</span>
                        <span><strong>Review New Instructions</strong><small>Check intake drafts and source letters</small></span>
                    </a>
                @endif
                @if(auth()->user()->role === 'admin')
                    <a class="admin-shortcut shortcut-blue" href="/settings/access">
                        <span class="shortcut-icon">@include('partials.compact-motif', ['icon' => 'profile'])</span>
                        <span><strong>Access &amp; Users</strong><small>Review case access and user requests</small></span>
                    </a>
                    <a class="admin-shortcut shortcut-green" href="/settings">
                        <span class="shortcut-icon">@include('partials.compact-motif', ['icon' => 'settings'])</span>
                        <span><strong>System Settings</strong><small>Company, profile and menu access</small></span>
                    </a>
                @endif
                @if(auth()->user()->canAccess('invoices'))
                    <a class="admin-shortcut shortcut-coral" href="/financials">
                        <span class="shortcut-icon">@include('partials.compact-motif', ['icon' => 'financials'])</span>
                        <span><strong>Billing / Financials</strong><small>Review invoices and payment status</small></span>
                    </a>
                @endif
                @if(auth()->user()->canAccess('contacts'))
                    <a class="admin-shortcut shortcut-blue" href="/records/contacts">
                        <span class="shortcut-icon">@include('partials.compact-motif', ['icon' => 'directories'])</span>
                        <span><strong>Master Directories</strong><small>Experts and instructing parties</small></span>
                    </a>
                @endif
                <a class="admin-shortcut shortcut-green" href="/mi-reports">
                    <span class="shortcut-icon">@include('partials.compact-motif', ['icon' => 'mi'])</span>
                    <span><strong>MI Reports</strong><small>Generate management case lists</small></span>
                </a>
            </div>
        </section>
    </div>

    @if(auth()->user()->canAccess('cases'))
        <section class="admin-panel dashboard-cases">
            <div class="admin-panel-heading">
                <div class="dashboard-heading-copy">
                    <span class="dashboard-heading-icon cases-heading-icon" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M4 9h9l2.5 3H28v14H4z" fill="#dceafa" stroke="#456b97" stroke-width="1.8" stroke-linejoin="round"/><path d="M4.5 14h23l-2.2 12H6.7z" fill="#eef5fb" stroke="#456b97" stroke-width="1.4"/><circle cx="24" cy="8" r="3.5" fill="#CE524E"/></svg></span>
                    <span><h2>Recent Cases</h2><p class="admin-panel-copy">Review progress and open a case record.</p></span>
                    <a class="dashboard-register-tag" href="/records/cases">CASE REGISTER</a>
                </div>
                <form method="get" action="/" class="dashboard-case-tools">
                    <div class="medical-case-search">
                        <input type="search" autocomplete="off" name="q" value="{{ request('q') }}" placeholder="Search reference or name" aria-label="Search reference or name" maxlength="100">
                        <button type="submit" class="case-search-submit">Search</button>
                    </div>
                    <select name="stage" class="medical-status-select" aria-label="Filter cases by status" onchange="this.form.submit()">
                        <option value="">All statuses</option>
                        @foreach(array_keys(\App\Support\CaseStage::all()) as $st)
                            <option value="{{ $st }}" @selected(request('stage') === $st)>{{ $st }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            <div class="table-scroll">
                <table class="sample-table">
                    <thead>
                        <tr>
                            <th>Case Reference</th>
                            <th>Client / Party</th>
                            <th>Instruction Type</th>
                            <th>Expert</th>
                            <th>Current Status</th>
                            <th>Updated</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentCases as $c)
                            <tr>
                                <td><strong>{{ $c->reference ?? '#'.$c->id }}</strong></td>
                                <td>{{ $c->title }}@if(!empty($c->data['instructing_party'])) <small style="display:block;color:#687787">{{ $c->data['instructing_party'] }}</small>@endif</td>
                                <td>{{ $c->data['case_type'] ?? '—' }}</td>
                                <td>{{ $c->data['expert'] ?? '—' }}</td>
                                <td><span class="status-pill" data-status="{{ $c->status }}">{{ \App\Support\CaseStage::label($c) }}</span></td>
                                <td>{{ $c->updated_at->format('d M Y') }}</td>
                                <td>
                                    <div class="case-row-actions">
                                        <a class="case-icon-action" href="/records/cases/{{ $c->id }}" aria-label="View {{ $c->reference ?? $c->title }}" title="View case">
                                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.3-6 9.5-6 9.5 6 9.5 6-3.3 6-9.5 6-9.5-6-9.5-6Z" fill="#e9f2f5" stroke="#456b97" stroke-width="1.8"/><circle cx="12" cy="12" r="3.2" fill="#CE524E" stroke="#253246" stroke-width="1.4"/></svg>
                                        </a>
                                        <a class="case-icon-action edit" href="/records/cases/{{ $c->id }}/edit" aria-label="Edit {{ $c->reference ?? $c->title }}" title="Edit case">
                                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 16.8-.8 4 4-.8L19 8.2 15.8 5z" fill="#ffd15a" stroke="#253246" stroke-width="1.5" stroke-linejoin="round"/><path d="m14.8 6 3.2 3.2" stroke="#CE524E" stroke-width="1.8"/><path d="M3 21h18" stroke="#456b97" stroke-width="1.5" stroke-linecap="round"/></svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align:center; padding: 24px; color: #687787;">No cases to show yet. Create a case to get started.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <div class="admin-columns dashboard-lower">
        <section class="admin-panel dashboard-attention">
            <div class="admin-panel-heading">
                <div class="dashboard-heading-copy">
                    <span class="dashboard-heading-icon warning-heading-icon" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M16 4 29 27H3z" fill="#CE524E" stroke="#B6403D" stroke-width="1.8" stroke-linejoin="round"/><path d="M16 11v8" stroke="#fff" stroke-width="2.7" stroke-linecap="round"/><circle cx="16" cy="23" r="1.5" fill="#fff"/></svg></span>
                    <span><h2>Needs Attention</h2><p class="admin-panel-copy">Upcoming and overdue items across your modules.</p></span>
                </div>
                <span class="attention-count"><i></i>{{ $due->count() }} ACTIVE</span>
            </div>
            <div class="dashboard-card-body">
            @forelse($due as $item)
                <div class="dashboard-state">
                    <div style="flex:1;">
                        {{-- An appointment is titled with the expert; staff look for the case and client. --}}
                        @php($shown = $item->module === 'appointments' && $item->parentCase ? $item->parentCase : $item)
                        <strong><a href="/records/{{ $item->module }}/{{ $item->id }}">{{ $shown->reference ? $shown->reference.' · ' : '' }}{{ $shown->title }}</a></strong>
                        <small>{{ config('crm.'.$item->module.'.label') }} · Due {{ $item->due_date->format('d M Y') }}</small>
                    </div>
                    <span class="status-pill">{{ $item->status }}</span>
                </div>
            @empty
                <div class="dashboard-state">
                    <span class="dashboard-state-icon attention-state-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="#eaf4ef" stroke="#4d8b69" stroke-width="1.5"/><path d="m7.5 12.2 3 3 6-6.3" fill="none" stroke="#4d8b69" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                    <span><strong>Nothing needs attention</strong><small>No dated work is currently outstanding.</small></span>
                </div>
            @endforelse
            </div>
        </section>

        <section class="admin-panel dashboard-activity">
            <div class="admin-panel-heading">
                <div class="dashboard-heading-copy">
                    <span class="dashboard-heading-icon activity-heading-icon" aria-hidden="true"><svg viewBox="0 0 32 32"><rect x="4" y="5" width="24" height="22" rx="5" fill="#eff5fb" stroke="#456b97" stroke-width="1.7"/><path d="M10 10h12M10 15h7" stroke="#456b97" stroke-width="1.8" stroke-linecap="round"/><path d="m10 22 4-4 3 2 5-6" fill="none" stroke="#CE524E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                    <span><h2>Latest Activity</h2><p class="admin-panel-copy">Recent updates from stored case records.</p></span>
                </div>
                <span class="activity-period">RECENT</span>
            </div>
            <div class="dashboard-card-body">
            @if($latestActivity->isNotEmpty())
                <ol class="activity-list activity-feed">
                    @foreach($latestActivity as $act)
                        @php($actKind = \App\Support\Activity::kind($act->action))
                        @php($actTitle = \App\Support\Activity::title($act->action, $act->changes ?? null))
                        @php($actRecord = $act->record_ref ?: $act->record_title)
                        @php($actAt = \Carbon\Carbon::parse($act->created_at))
                        @php($actLink = $act->record_module && $act->record_id && auth()->user()->canAccess($act->record_module) ? '/records/'.$act->record_module.'/'.$act->record_id : null)
                        @php($actUser = $act->user_name ?? 'System')
                        <li class="activity-item activity-{{ $actKind }}">
                            @include('records.partials.activity-icon', ['kind' => $actKind])
                            <div class="activity-body">
                                <p class="activity-title">
                                    @if($actLink)<a href="{{ $actLink }}">{{ $actTitle }}</a>@else{{ $actTitle }}@endif
                                    @if($actRecord && ! str_contains($actTitle, $actRecord))<span class="activity-ref">{{ $actRecord }}</span>@endif
                                </p>
                                <p class="activity-meta">
                                    <span class="activity-avatar">{{ \App\Support\Activity::initials($actUser) ?: '•' }}</span>
                                    <span>{{ $actUser }}, <time datetime="{{ $actAt->toIso8601String() }}" title="{{ $actAt->format('d M Y, H:i') }}">{{ $actAt->isToday() ? $actAt->format('H:i') : ($actAt->isYesterday() ? 'yesterday '.$actAt->format('H:i') : $actAt->format('j M, H:i')) }}</time></span>
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @else
                <div class="dashboard-state">
                    <span class="dashboard-state-icon activity-state-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="#eff5fb" stroke="#6f8cab" stroke-width="1.5"/><path d="M12 7v5l3.5 2" fill="none" stroke="#456b97" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                    <span><strong>No recent activity</strong><small>Case updates will appear here as work progresses.</small></span>
                </div>
            @endif
            </div>
        </section>
    </div>

    @if(auth()->user()->role === 'admin')
        <section class="admin-panel" id="team-time">
            <div class="admin-panel-heading">
                <div>
                    <h2>TEAM TIME TRACKING</h2>
                    <p class="admin-panel-copy">Case time recorded by team member across tracked cases.</p>
                </div>
                <span class="admin-time-access">SUPER ADMIN ONLY</span>
            </div>
            @php($fmtTime = fn ($secs) => intdiv((int) $secs, 3600) > 0 ? intdiv((int) $secs, 3600).'h '.str_pad((string) intdiv((int) $secs % 3600, 60), 2, '0', STR_PAD_LEFT).'m' : intdiv((int) $secs % 3600, 60).'m')
            @php($recordLink = fn ($e) => '/records/'.($e->module ?? 'cases').'/'.$e->case_id.'/edit')
            <div class="time-filter">
                <nav class="report-tabs" aria-label="Time period">
                    @foreach(['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'all' => 'All time'] as $key => $label)
                        <a class="report-tab {{ $timePeriod === $key ? 'active' : '' }}" href="/?time={{ $key }}#team-time" @if($timePeriod === $key)aria-current="true"@endif>{{ $label }}</a>
                    @endforeach
                </nav>
                <form method="get" action="/" class="time-custom">
                    <input type="hidden" name="time" value="custom">
                    <label>From <input type="date" name="from" value="{{ $timePeriod === 'custom' ? $timeFrom : '' }}"></label>
                    <label>To <input type="date" name="to" value="{{ $timePeriod === 'custom' ? $timeTo : '' }}"></label>
                    <button type="submit" class="btn {{ $timePeriod === 'custom' ? 'primary' : '' }}">Show</button>
                </form>
            </div>
            @if($teamTimeStats->isNotEmpty())
                <div class="table-scroll">
                    <table class="sample-table team-time-table">
                        <thead>
                            <tr>
                                <th>Team member</th>
                                <th>Total time</th>
                                <th>Sessions</th>
                                <th>Cases</th>
                                <th>Running now</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($teamTimeStats as $row)
                                <tr>
                                    <td><strong>{{ $row->name }}</strong></td>
                                    <td>{{ $fmtTime($row->total_seconds) }}</td>
                                    <td>{{ $row->sessions }}</td>
                                    <td>{{ $row->cases_count }}</td>
                                    <td>
                                        @forelse($row->running as $run)
                                            @php($runSecs = max(0, now()->timestamp - strtotime($run->started_at)))
                                            <span class="timer-user-state active"><i></i>Running on <a href="{{ $recordLink($run) }}">{{ $run->reference ?? '#'.$run->case_id }}</a>
                                                · <b data-live-timer data-seconds="{{ $runSecs }}" data-running="1">{{ sprintf('%02d:%02d:%02d', intdiv($runSecs, 3600), intdiv($runSecs % 3600, 60), $runSecs % 60) }}</b></span>
                                        @empty
                                            <span class="timer-user-state"><i></i>None</span>
                                        @endforelse
                                    </td>
                                    <td><a class="btn" href="/?{{ http_build_query(array_filter(['time' => $timePeriod, 'from' => $timePeriod === 'custom' ? $timeFrom : null, 'to' => $timePeriod === 'custom' ? $timeTo : null, 'member' => $row->user_id])) }}#team-time">Sessions</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($timeMember)
                    <div class="member-sessions">
                        <div class="member-sessions-head">
                            <strong>Sessions · {{ $timeMember->name }}</strong>
                            <a href="/?{{ http_build_query(array_filter(['time' => $timePeriod, 'from' => $timePeriod === 'custom' ? $timeFrom : null, 'to' => $timePeriod === 'custom' ? $timeTo : null])) }}#team-time" aria-label="Close sessions">✕</a>
                        </div>
                        <div class="table-scroll">
                            <table class="sample-table">
                                <thead><tr><th>Case</th><th>When</th><th>Duration</th></tr></thead>
                                <tbody>
                                    @foreach($memberSessions as $session)
                                        <tr>
                                            <td><a href="{{ $recordLink($session) }}">{{ $session->reference ?? '#'.$session->case_id }}</a> · {{ $session->client ?? '—' }}</td>
                                            <td>{{ \Carbon\Carbon::parse($session->started_at)->format('d/m/Y H:i') }} – {{ $session->ended_at ? \Carbon\Carbon::parse($session->ended_at)->format('H:i') : 'running' }}</td>
                                            <td>{{ $fmtTime($session->elapsed) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            @else
                <div class="dashboard-state">
                    <span><strong>No timer sessions {{ $timePeriod === 'all' ? 'recorded yet' : 'in this period' }}</strong><small>Start the timer at the top of a case, Rehab/RX or Diagnostic page; sessions appear here by team member.</small></span>
                </div>
            @endif
        </section>
    @endif
</div>
@endsection
