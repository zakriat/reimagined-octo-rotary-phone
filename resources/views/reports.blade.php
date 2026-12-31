@extends('layout')

@section('content')
<div class="crumb">Case Management / MI Reports</div>
<div class="section-kicker">MANAGEMENT INFORMATION</div>
<div class="titlebar">
    <div>
        <h1 class="title">MI REPORTS</h1>
        <div class="subtitle">Generate operational case lists from the live case register and billing records.</div>
    </div>
    <div class="titlebar-side">
        @include('records.partials.header-timer')
        <a class="btn primary" href="/records/{{ $exportModule }}/export">Download CSV</a>
    </div>
</div>

<div class="route-page">
    <section class="route-card">
        <div class="report-tabs" role="tablist" aria-label="MI report types">
            @foreach([
                'date' => 'Cases by Date Range',
                'ip' => 'Cases by IP',
                'appointment' => 'Awaiting Appointment',
                'report' => 'Awaiting Expert Report',
                'payment' => 'Awaiting Payment',
                'type' => 'By Case Type',
                'paid' => 'Paid Cases',
            ] as $key => $label)
                <a class="report-tab {{ $tab === $key ? 'active' : '' }}" href="/mi-reports?tab={{ $key }}">{{ $label }}</a>
            @endforeach
        </div>

        @if(in_array($tab, ['date', 'ip', 'type'], true))
            <form method="get" action="/mi-reports" style="display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end; margin-bottom:16px;">
                <input type="hidden" name="tab" value="{{ $tab }}">
                @if($tab === 'date')
                    <div>
                        <label for="fromDate">From date</label>
                        <input id="fromDate" name="from" type="date" value="{{ $from }}">
                    </div>
                    <div>
                        <label for="toDate">To date</label>
                        <input id="toDate" name="to" type="date" value="{{ $to }}">
                    </div>
                @elseif($tab === 'ip')
                    <div style="min-width:240px;">
                        <label for="ipSelect">Instructing Party</label>
                        <select id="ipSelect" name="ip">
                            <option value="">All instructing parties</option>
                            @foreach($instructingParties as $party)
                                <option value="{{ $party }}" @selected($ip === $party)>{{ $party }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif($tab === 'type')
                    <div style="min-width:240px;">
                        <label for="typeSelect">Case Type</label>
                        <select id="typeSelect" name="case_type">
                            <option value="">All case types</option>
                            @foreach($caseTypes as $ct)
                                <option value="{{ $ct }}" @selected($caseType === $ct)>{{ $ct }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <button type="submit" class="btn primary">Generate Report</button>
            </form>
        @endif

        <p style="font-size:12px; color:#687787; margin:0 0 12px;">Showing {{ $reportRecords->firstItem() ?? 0 }}–{{ $reportRecords->lastItem() ?? 0 }} of {{ $reportRecords->total() }} matching record{{ $reportRecords->total() === 1 ? '' : 's' }}</p>

        <div class="table-scroll">
            <table class="sample-table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Title / Client</th>
                        <th>Instructing Party / Details</th>
                        <th>Due Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($reportRecords as $rec)
                        <tr>
                            <td><strong>{{ $rec->reference ?? '#'.$rec->id }}</strong></td>
                            <td><a href="/records/{{ $rec->module }}/{{ $rec->id }}">{{ $rec->title }}</a></td>
                            <td>{{ $rec->data['instructing_party'] ?? ($rec->data['description'] ?? ($rec->data['expert'] ?? '—')) }}</td>
                            <td>{{ $rec->due_date ? $rec->due_date->format('d M Y') : '—' }}</td>
                            <td><span class="status-pill">{{ $rec->status ?? '—' }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align:center; padding:22px; color:#687787;">No matching cases or invoices were found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="medical-list-foot">
            <span></span>
            {{ $reportRecords->links('partials.pagination') }}
        </div>
    </section>
</div>
@endsection
