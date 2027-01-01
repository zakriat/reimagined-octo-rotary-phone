@extends('layout')

@section('content')
<div class="crumb">Case Management / {{ $def['label'] }}</div>
<div class="section-kicker">{{ $module === 'cases' ? 'MEDICAL CASES' : ($module === 'contacts' ? 'REFERENCE DATA' : 'WORKFLOW REGISTER') }}</div>
<div class="titlebar">
    <div>
        <h1 class="title">{{ ($unallocated ?? false) ? 'UNALLOCATED CASES' : ($module === 'cases' ? 'LIST OF MEDICAL CASES' : strtoupper($def['label'])) }}</h1>
        <div class="subtitle">
            @if($unallocated ?? false)
                Website instructions awaiting review.
            @elseif($module === 'cases')
                Browse the case register, with the latest updates shown first.
            @else
                Manage and filter {{ strtolower($def['label']) }} records.
            @endif
        </div>
    </div>
    @if($module === 'cases')
        @include('records.partials.header-timer')
    @endif
    @unless($module === 'cases')
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            @php($createType = $module === 'contacts' ? request('type') : null)
            @if($module === 'contacts' ? ($createType && auth()->user()->canContact($createType, 'edit')) : auth()->user()->canEdit($module))
            <a class="btn primary" href="/records/{{ $module }}/create{{ $createType ? '?type='.urlencode($createType) : '' }}">＋ {{ ['Diagnostic Company' => 'Add Diagnostic Company', 'Rehab Company' => 'Add Rehab Company', 'Expert' => 'Add Medical Expert', 'Solicitor' => 'Add Instructing Party'][$createType] ?? 'Create Record' }}</a>
            @endif
            <a class="btn" href="/records/{{ $module }}/export">Export CSV</a>
        </div>
    @endunless
</div>

<div class="route-page">
    <section class="route-card">
        @if($module === 'contacts')
            <div class="report-tabs" role="tablist" aria-label="Master directories">
                @if(auth()->user()->canContact('Expert'))
                    <a class="report-tab {{ request('type') === 'Expert' ? 'active' : '' }}" href="/records/contacts?type=Expert">List of Experts</a>
                @endif
                @if(auth()->user()->canContact('Solicitor'))
                    <a class="report-tab {{ request('type') === 'Solicitor' ? 'active' : '' }}" href="/records/contacts?type=Solicitor">List of IPs</a>
                @endif
                @if(auth()->user()->canContact('Diagnostic Company'))
                    <a class="report-tab {{ request('type') === 'Diagnostic Company' ? 'active' : '' }}" href="/records/contacts?type=Diagnostic+Company">Diagnostic Companies</a>
                @endif
                @if(auth()->user()->canContact('Rehab Company'))
                    <a class="report-tab {{ request('type') === 'Rehab Company' ? 'active' : '' }}" href="/records/contacts?type=Rehab+Company">Rehab Companies</a>
                @endif
                <a class="report-tab {{ !request('type') ? 'active' : '' }}" href="/records/contacts">All Contacts</a>
            </div>
        @endif

        <div class="medical-list-head">
            <div>
                <h2>{{ $showArchived ? 'ARCHIVED ' : '' }}{{ $module === 'cases' ? 'MEDICAL CASE REGISTER' : strtoupper($def['label']) }}</h2>
                <p class="label">
                    @if($showArchived)
                        Archived records are kept with their history. Open one to restore it.
                    @else
                        {{ $module === 'cases' ? 'Most recently updated cases appear first. Click a row to open the case.' : (($kindList ?? false) ? 'Newest first. Click a row to open it.' : 'Most recently updated records appear first. Click a row to open it.') }}
                    @endif
                </p>
                @if(in_array($module, \App\Models\CrmRecord::ARCHIVABLE, true))
                    @php($archiveQuery = array_filter(['type' => request('type')]))
                    @if($showArchived)
                        <a class="archive-toggle" href="/records/{{ $module }}{{ $archiveQuery ? '?'.http_build_query($archiveQuery) : '' }}">← Back to current records</a>
                    @else
                        <a class="archive-toggle" href="/records/{{ $module }}?{{ http_build_query($archiveQuery + ['archived' => 1]) }}">View archived ({{ $archivedCount }})</a>
                    @endif
                @endif
            </div>
            <form method="get" action="{{ ($unallocated ?? false) ? route('cases.unallocated') : '/records/'.$module }}" class="medical-list-tools">
                @if(request('type'))
                    <input type="hidden" name="type" value="{{ request('type') }}">
                @endif
                @if($showArchived)
                    <input type="hidden" name="archived" value="1">
                @endif
                <div class="medical-case-search">
                    @if($module === 'cases')
                        <select name="field" aria-label="Search by">
                            <option value="">All fields</option>
                            <option value="first_name" @selected(request('field') === 'first_name')>First name</option>
                            <option value="surname" @selected(request('field') === 'surname')>Surname</option>
                            <option value="client_name" @selected(request('field') === 'client_name')>Client name</option>
                            <option value="dob" @selected(request('field') === 'dob')>DoB</option>
                            <option value="postcode" @selected(request('field') === 'postcode')>Postcode</option>
                            <option value="reference" @selected(request('field') === 'reference')>MLD Ref No</option>
                            <option value="ip_reference" @selected(request('field') === 'ip_reference')>IP Ref No</option>
                            <option value="instructing_party" @selected(request('field') === 'instructing_party')>IP name</option>
                            <option value="expert" @selected(request('field') === 'expert')>ME name</option>
                        </select>
                    @endif
                    <input name="q" type="search" autocomplete="off" value="{{ request('q') }}" placeholder="Enter search term" aria-label="Search term" maxlength="100">
                    <button type="submit" class="case-search-submit">Search</button>
                </div>
                @if($module === 'cases')
                    {{-- The same stages the Status column shows. --}}
                    <select name="stage" class="medical-status-select" aria-label="Filter by case status" onchange="this.form.submit()">
                        <option value="">All statuses</option>
                        @foreach(array_keys(\App\Support\CaseStage::all()) as $stage)
                            <option value="{{ $stage }}" @selected(request('stage') === $stage)>{{ $stage }}</option>
                        @endforeach
                    </select>
                @elseif(isset($def['fields']['status']))
                    <select name="status" class="medical-status-select" aria-label="Filter by case status" onchange="this.form.submit()">
                        <option value="">All statuses</option>
                        @php($statusOptions = explode(',', substr($def['fields']['status'], 7)))
                        @if($kindList ?? false)
                            @php($statusOptions = array_values(array_unique(array_merge(explode(',', substr(config('crm.cases.fields.status'), 7)), $statusOptions))))
                        @endif
                        @foreach($statusOptions as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                @endif
            </form>
        </div>

        @if($module === 'cases' && !empty($dailyCounts))
            <section class="daily-case-breakdown">
                <div class="daily-breakdown-head">
                    <div>
                        <span class="daily-breakdown-kicker">DAILY CASE SNAPSHOT</span>
                        <h3>CASE ACTIVITY BY DAY</h3>
                        <p>Review the cases and workflow stages recorded for a selected date.</p>
                    </div>
                    <form method="get" action="/records/cases" style="min-width:180px;">
                        @if($dailyFilter !== 'all')<input type="hidden" name="daily" value="{{ $dailyFilter }}">@endif
                        <label for="dailyCaseDate">SELECT DAY</label>
                        <div class="day-picker">
                            <input id="dailyCaseDate" name="day" type="date" value="{{ $selectedDay }}" onchange="this.form.submit()">
                            @if($selectedDay)
                                <a class="day-clear" href="/records/cases{{ $dailyFilter !== 'all' ? '?'.http_build_query(['daily' => $dailyFilter]) : '' }}" aria-label="Clear selected day" title="Clear selected day">✕ Clear</a>
                            @endif
                        </div>
                    </form>
                </div>
                <div class="daily-case-metrics">
                    @foreach(['all' => 'ALL CASES'] + array_combine(array_keys(\App\Support\CaseStage::all()), array_map('strtoupper', array_keys(\App\Support\CaseStage::all()))) as $key => $label)
                        <a class="daily-metric-card {{ $dailyFilter === $key ? 'selected' : '' }}" @if($key === 'Completed') title="All finished cases, including those with the report sent" @endif href="/records/cases?{{ http_build_query(array_filter(['daily' => $key, 'day' => $selectedDay])) }}">
                            <b>{{ $dailyCounts[$key] ?? 0 }}</b>
                            <span>{{ $label }}</span>
                        </a>
                    @endforeach
                </div>
                <div class="daily-breakdown-foot">
                    <span>{{ $selectedDay ? 'Showing cases with activity on '.$selectedDay : 'Showing all cases across all dates' }}</span>
                    <a class="btn" href="/records/cases">SHOW ALL CASES</a>
                </div>
            </section>
        @endif

        <div class="table-scroll">
            @php($contactList = $module === 'contacts' && in_array(request('type'), ['Expert', 'Solicitor'], true) ? request('type') : null)
            <table class="sample-table medical-case-table {{ $module === 'cases' ? 'is-cases' : (($kindList ?? false) ? 'is-kind' : (['Expert' => 'is-experts', 'Solicitor' => 'is-ips'][$contactList] ?? 'is-records')) }}">
                <thead>
                    <tr>
                        @if($contactList === 'Expert')
                            <th>Name</th>
                            <th>Specialization</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th>Created</th>
                        @elseif($contactList === 'Solicitor')
                            <th>Name</th>
                            <th>Contact Person</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>SRA ID</th>
                            <th>Status</th>
                            <th>Projects Count</th>
                            <th>Created</th>
                        @elseif($kindList ?? false)
                            <th>Our Reference</th>
                            <th>Client's Name</th>
                            <th>Instructing Party</th>
                            <th>{{ $module === 'rehab' ? 'Rehab Company' : 'Diagnostic Company' }}</th>
                            <th>Report Type</th>
                            <th>Accident Date</th>
                            <th>Status</th>
                            <th>Invoice Amount</th>
                            <th>Created</th>
                        @else
                        <th>{{ $module === 'cases' ? 'Our Ref' : 'Ref / ID' }}</th>
                        @endif
                        @if($module === 'cases')
                            <th>IP Ref</th>
                            <th>Client</th>
                            <th>IP</th>
                            <th>ME</th>
                            <th>Report Type</th>
                            <th>Status</th>
                            <th>Progress</th>
                        @elseif(! ($kindList ?? false) && ! $contactList)
                            <th>Name / Title</th>
                            <th>{{ $module === 'contacts' ? 'Type' : 'Status' }}</th>
                            <th>Updated</th>
                        @endif
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($records as $record)
                        {{-- RX/DX lists hold RX/DX cases and RX/DX records: each row opens its own record. --}}
                        @php($rowModule = ($kindList ?? false) ? $record->module : $module)
                        {{-- A Rehab/RX or Diagnostic row opens its page (the edit page, like in the old CRM). --}}
                        <tr data-row-href="/records/{{ $rowModule }}/{{ $record->id }}{{ ($kindList ?? false) && $rowModule !== 'cases' ? '/edit' : '' }}" tabindex="0"
                            aria-label="Open {{ $module === 'cases' ? 'case ' : '' }}{{ $record->reference ?? $record->title }}"
                            title="Click to open {{ $module === 'cases' ? 'case' : 'record' }}">
                            @if($contactList)
                                @php($d = $record->data ?? [])
                                @php($active = ($d['active'] ?? 'Yes') !== 'No')
                                <td>
                                    <strong>{{ $record->title }}</strong>
                                    @if($contactList === 'Expert' && ($d['email'] ?? null))
                                        <small class="case-updated">{{ $d['email'] }}</small>
                                    @endif
                                    @if($record->archived_at)
                                        <small class="case-updated">Archived {{ $record->archived_at->format('Y-m-d') }}</small>
                                    @endif
                                </td>
                                @if($contactList === 'Expert')
                                    @php($spec = ($d['speciality'] ?? '') === 'Other' && ! empty($d['speciality_other']) ? $d['speciality_other'] : ($d['speciality'] ?? null))
                                    <td>@if($spec)<span class="status-pill is-on">{{ $spec }}</span>@else - @endif</td>
                                @else
                                    <td>{{ $d['contact_person'] ?? '' ?: '-' }}</td>
                                    <td>{{ $d['email'] ?? '' ?: '-' }}</td>
                                @endif
                                <td>{{ $d['phone'] ?? '' ?: '-' }}</td>
                                @if($contactList === 'Solicitor')
                                    <td>{{ $d['sra_id'] ?? '' ?: '-' }}</td>
                                @endif
                                <td><span class="status-pill {{ $active ? 'is-on' : 'is-off' }}">{{ $active ? 'Active' : 'Inactive' }}</span></td>
                                @if($contactList === 'Solicitor')
                                    <td>{{ $projectCounts[$record->title] ?? 0 }}</td>
                                @endif
                                <td>{{ $record->created_at?->format('d M Y') }}<small class="case-updated">{{ $record->created_at?->format('H:i') }}</small></td>
                            @elseif($kindList ?? false)
                                @php($d = $record->data ?? [])
                                @php($isCase = $record->module === 'cases')
                                @php($invoiceMinor = $isCase
                                    ? ($linked[$record->id] ?? collect())->where('module', 'invoices')->where('status', '!=', 'Void')->sum('amount_minor')
                                    : (int) $record->amount_minor)
                                @php($invoiceAmount = $invoiceMinor ? $invoiceMinor / 100 : ($isCase ? ($d['invoice_total_inc_vat'] ?? $d['fee_ex_vat'] ?? null) : null))
                                @php($accident = $d['accident_date'] ?? null)
                                <td>
                                    <strong>{{ $record->reference }}</strong>
                                    @if($record->archived_at)
                                        <small class="case-updated">Archived {{ $record->archived_at->format('Y-m-d') }}{{ $record->archivedBy ? ' by '.$record->archivedBy->name : '' }}</small>
                                    @endif
                                </td>
                                <td>{{ $record->title }}</td>
                                <td>{{ $d['instructing_party'] ?? '—' }}</td>
                                <td>{{ ($isCase ? ($d[$module === 'rehab' ? 'rehab_company' : 'diag_company'] ?? null) : null) ?? $d['provider'] ?? '—' }}</td>
                                <td>{{ $record->shown('report_type') ?? '—' }}</td>
                                <td>{{ $accident && strtotime($accident) ? date('d/m/Y', strtotime($accident)) : '—' }}</td>
                                <td><span class="status-pill" data-status="{{ $record->status }}">{{ $record->status ?? 'New' }}</span></td>
                                <td>{{ is_numeric($invoiceAmount) && $invoiceAmount > 0 ? '£'.number_format((float) $invoiceAmount, 2) : '—' }}</td>
                                <td>{{ $record->created_at?->format('d/m/Y') }}</td>
                            @else
                            <td>
                                <strong>{{ $record->reference ?? '#'.$record->id }}</strong>
                                @if($record->archived_at)
                                    <small class="case-updated">Archived {{ $record->archived_at->format('Y-m-d') }}{{ $record->archivedBy ? ' by '.$record->archivedBy->name : '' }}</small>
                                @else
                                    <small class="case-updated">Updated {{ $record->updated_at->format('Y-m-d') }}</small>
                                @endif
                            </td>
                            @endif
                            @if($module === 'cases')
                                @php($pct = \App\Http\Controllers\CrmController::caseProgressPercent($record, $linked[$record->id] ?? collect()))
                                <td>{{ $record->data['ip_reference'] ?? '—' }}</td>
                                <td>{{ $record->title }}</td>
                                <td>{{ $record->data['instructing_party'] ?? '—' }}</td>
                                <td>{{ $record->data['expert'] ?? '—' }}</td>
                                <td>{{ $record->shown('report_type') ?? ($record->data['case_type'] ?? '—') }}</td>
                                <td><span class="status-pill" data-status="{{ $record->status }}">{{ \App\Support\CaseStage::label($record) }}</span></td>
                                <td>
                                    @if(\App\Support\CaseStage::isCancelled($record))
                                        <div class="case-row-progress"><strong>Cancelled</strong></div>
                                    @else
                                    <div class="case-row-progress" role="progressbar" aria-label="Case progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}">
                                        <strong>{{ $pct }}%</strong><span><i style="width:{{ $pct }}%"></i></span>
                                    </div>
                                    @endif
                                </td>
                            @elseif(! ($kindList ?? false) && ! $contactList)
                                <td>{{ $record->title }}</td>
                                <td><span class="status-pill">{{ $module === 'contacts' ? (['Solicitor' => 'Instructing Party'][$record->data['type'] ?? ''] ?? ($record->data['type'] ?? '—')) : ($record->status ?? ($record->data['type'] ?? '—')) }}</span></td>
                                <td>{{ $record->updated_at->format('d M Y H:i') }}</td>
                            @endif
                            <td>
                                <div class="case-row-actions">
                                    <a class="case-icon-action" href="/records/{{ $rowModule }}/{{ $record->id }}" aria-label="View {{ $record->reference ?? $record->title }}" title="View">
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.3-6 9.5-6 9.5 6 9.5 6-3.3 6-9.5 6-9.5-6-9.5-6Z" fill="#e9f2f5" stroke="#456b97" stroke-width="1.8"/><circle cx="12" cy="12" r="3.2" fill="#CE524E" stroke="#253246" stroke-width="1.4"/></svg>
                                    </a>
                                    @if($record->archived_at)
                                    @if(auth()->user()->canDelete($rowModule))
                                    <form method="post" action="/records/{{ $rowModule }}/{{ $record->id }}/restore" style="display:inline;">
                                        @csrf
                                        <button type="submit" class="btn archive-restore-btn" aria-label="Restore {{ $record->reference ?? $record->title }}">Restore</button>
                                    </form>
                                    @endif
                                    @else
                                    <a class="case-icon-action edit" href="/records/{{ $rowModule }}/{{ $record->id }}/edit" aria-label="Edit {{ $record->reference ?? $record->title }}" title="Edit">
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 16.8-.8 4 4-.8L19 8.2 15.8 5z" fill="#ffd15a" stroke="#253246" stroke-width="1.5" stroke-linejoin="round"/><path d="m14.8 6 3.2 3.2" stroke="#CE524E" stroke-width="1.8"/><path d="M3 21h18" stroke="#456b97" stroke-width="1.5" stroke-linecap="round"/></svg>
                                    </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $module === 'cases' ? 9 : (($kindList ?? false) ? 10 : ['Expert' => 6, 'Solicitor' => 9][$contactList] ?? 5) }}" style="text-align:center; padding: 24px; color: #687787;">
                                {{ request()->anyFilled(['q', 'status', 'stage', 'online', 'day']) || request('daily', 'all') !== 'all' ? 'No records match your search. Try another word or clear the filters.' : ($showArchived ? 'No archived records.' : 'No records found. Create a record to get started.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="medical-list-foot">
            <span>Showing {{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} of {{ $records->total() }} records · {{ ($kindList ?? false) ? 'newest first' : 'most recently updated first' }}</span>
            {{ $records->links('partials.pagination') }}
        </div>
    </section>
</div>
<script>
// Click (or Enter) anywhere on a row opens the record; links, buttons and forms inside keep their own action.
document.querySelectorAll('tr[data-row-href]').forEach((row) => {
    const open = (e) => {
        if (e.target.closest('a, button, input, select, textarea, form, label')) return;
        if (window.getSelection && String(window.getSelection()).length) return;
        if (e.metaKey || e.ctrlKey) { window.open(row.dataset.rowHref, '_blank'); return; }
        window.location.href = row.dataset.rowHref;
    };
    row.addEventListener('click', open);
    row.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target === row) open(e); });
});
</script>
@endsection
