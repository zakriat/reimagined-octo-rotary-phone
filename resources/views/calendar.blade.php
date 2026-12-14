@extends('layout')

@section('content')
<div class="crumb">Case Management / Calendar</div>
<div class="section-kicker">TEAM SCHEDULE</div>
<div class="titlebar">
    <div>
        <h1 class="title">CALENDAR</h1>
        <div class="subtitle">Appointments, reports awaiting receipt, and payments due for
            {{ $monthDate->format('F Y') }}.</div>
    </div>
    <form method="get" action="/calendar" style="display:flex; gap:8px; align-items:center;">
        <input type="month" name="month" value="{{ $month }}" aria-label="Select month" style="width:auto;">
        <button type="submit" class="btn primary">Show month</button>
    </form>
</div>

<div class="route-page">
    <section class="route-card">
        <div class="headrow">
            <h2>{{ $monthDate->format('F Y') }}</h2>
            <span class="tag">Colour coded</span>
        </div>
        <div style="display:flex; gap:14px; flex-wrap:wrap; margin-bottom:12px; font-size:12px;">
            <span style="display:inline-flex;align-items:center;gap:6px;"><i
                    style="width:10px;height:10px;border-radius:50%;background:#4d9cb4;display:inline-block;"></i>Appointments
            </span>
            <span style="display:inline-flex;align-items:center;gap:6px;"><i
                    style="width:10px;height:10px;border-radius:50%;background:#CE524E;display:inline-block;"></i>Reports
            </span>
            <span style="display:inline-flex;align-items:center;gap:6px;"><i
                    style="width:10px;height:10px;border-radius:50%;background:#388452;display:inline-block;"></i>Payments</span>
        </div>

        <div class="calendar-week">
            @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)
                <span>{{ $d }}</span>
            @endforeach
        </div>

        @php($startGrid = $monthDate->copy()->startOfWeek(\Carbon\Carbon::MONDAY))
        @php($endGrid = $monthDate->copy()->endOfMonth()->endOfWeek(\Carbon\Carbon::SUNDAY))
        @php($todayStr = now()->timezone('Europe/London')->toDateString())

        <div class="calendar-grid">
            @for($cur = $startGrid->copy(); $cur->lte($endGrid); $cur->addDay())
            @php($dayKey = $cur->toDateString())
            @php($dayEvents = $eventsByDate[$dayKey] ?? [])
            <div
                class="calendar-day {{ $cur->month !== $monthDate->month ? 'muted' : '' }} {{ $dayKey === $todayStr ? 'today' : '' }}">
                <b>{{ $cur->day }}</b>
                @foreach($dayEvents as $ev)
                    <a class="calendar-event {{ $ev['kind'] }}" href="/records/{{ $ev['module'] }}/{{ $ev['id'] }}">
                        {{ $ev['title'] }}
                    </a>
                @endforeach
            </div>
            @endfor
        </div>
    </section>

    <section class="route-card">
        <div class="headrow">
            <h2>Upcoming &amp; Scheduled Work ({{ $monthDate->format('F Y') }})</h2>
        </div>
        <div class="table-scroll">
            <table class="sample-table">
                <thead>
                    <tr>
                        <th>Date / Time</th>
                        <th>Record</th>
                        <th>Type</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($events as $event)
                        <tr>
                            <td>{{ \Carbon\Carbon::parse($event['date'])->format('d M Y H:i') }}</td>
                            <td><a
                                    href="/records/{{ $event['record']->module }}/{{ $event['record']->id }}">{{ $event['record']->title }}</a>
                            </td>
                            <td>{{ config('crm.' . $event['record']->module . '.label') }}</td>
                            <td><span class="status-pill">{{ $event['record']->status ?? '—' }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" style="text-align:center;padding:20px;color:#687787;">No events scheduled for
                                this month.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection