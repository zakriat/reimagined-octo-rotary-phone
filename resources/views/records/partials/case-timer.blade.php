{{-- Case timer pill + time log (Medical case, Rehab/RX and Diagnostic pages). Needs $record and $timeEntries. --}}
        @php($runningEntry = $timeEntries->firstWhere('ended_at', null))
        @php($completedSeconds = (int) $timeEntries->sum('seconds'))
        @php($runningEntries = $timeEntries->whereNull('ended_at'))
        @php($runningSeconds = (int) $runningEntries->sum(fn($te) => max(0, now()->timestamp - strtotime($te->started_at))))
        @php($liveSeconds = $completedSeconds + $runningSeconds)
        @php($totalFormatted = sprintf('%02d:%02d:%02d', intdiv($liveSeconds, 3600), intdiv($liveSeconds % 3600, 60), $liveSeconds % 60))
        <div class="case-time-tracker">
            <div class="timer-pill">
                <form method="post" action="/cases/{{ $record->id }}/time" style="display:inline;" data-keep-enabled>
                    @csrf
                    @if($runningEntry)
                        <input type="hidden" name="action" value="stop">
                        <button type="submit" class="timer-toggle is-running" aria-label="Stop case timer"
                            title="Stop timer">
                            <svg viewBox="0 0 24 24" width="16" height="16">
                                <path d="M7 5h4v14H7zM15 5h4v14h-4z" fill="currentColor" />
                            </svg>
                        </button>
                    @else
                        <input type="hidden" name="action" value="start">
                        <button type="submit" class="timer-toggle" aria-label="Start case timer" title="Start timer">
                            <svg viewBox="0 0 24 24" width="16" height="16">
                                <path d="M8 5.5v13l10-6.5z" fill="currentColor" />
                            </svg>
                        </button>
                    @endif
                </form>
                <output class="timer-counter" data-live-timer data-seconds="{{ $liveSeconds }}"
                    data-running="{{ $runningEntries->count() }}" aria-live="off">{{ $totalFormatted }}</output>
                <button type="button" class="timer-menu-toggle" id="caseTimerMenuToggle" aria-label="Open time log"
                    aria-expanded="false">
                    <svg viewBox="0 0 24 24" width="16" height="16">
                        <path d="M5 6h14M5 12h14M5 18h9" stroke="currentColor" stroke-width="1.8"
                            stroke-linecap="round" />
                    </svg>
                </button>
            </div>

            <section class="timer-log-panel" id="caseTimerLog" aria-label="Case time log" hidden>
                <div class="headrow" style="margin-bottom:8px;padding-bottom:8px;">
                    <div>
                        <strong style="color:#05014a;">Time log</strong>
                        <small style="display:block;color:#687787;">{{ $record->reference ?? '#' . $record->id }}</small>
                    </div>
                    <button type="button" class="btn" id="closeTimerLog">×</button>
                </div>
                <div style="display:flex;justify-content:space-between;padding:6px 0;font-size:12px;">
                    <span>Total tracked</span>
                    <strong data-live-timer data-seconds="{{ $liveSeconds }}"
                        data-running="{{ $runningEntries->count() }}">{{ $totalFormatted }}</strong>
                </div>
                <div style="max-height:200px;overflow:auto;">
                    @forelse($timeEntries->take(8) as $te)
                    <div class="timer-log-entry">
                        <span>
                            <strong>{{ $te->user_name ?? 'User #' . $te->user_id }}</strong>
                            <small
                                style="display:block;color:#738091;">{{ \Carbon\Carbon::parse($te->started_at)->format('d M Y H:i') }}{{ $te->ended_at ? ' – ' . \Carbon\Carbon::parse($te->ended_at)->format('H:i') : ' (Running)' }}</small>
                        </span>
                        @if($te->ended_at)<b>{{ gmdate('H:i:s', (int) $te->seconds) }}</b>@else
                        @php($teSecs = max(0, now()->timestamp - strtotime($te->started_at)))<b data-live-timer
                            data-seconds="{{ $teSecs }}"
                            data-running="1">{{ sprintf('%02d:%02d:%02d', intdiv($teSecs, 3600), intdiv($teSecs % 3600, 60), $teSecs % 60) }}</b>@endif
                    </div>
                    @empty
                    <p style="font-size:11px;color:#778394;margin:8px 0;">No time recorded yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
<script>
    (() => {
        const timerToggle = document.getElementById('caseTimerMenuToggle');
        const timerLog = document.getElementById('caseTimerLog');
        const closeTimer = document.getElementById('closeTimerLog');
        if (timerToggle && timerLog) {
            timerToggle.addEventListener('click', () => {
                const open = timerLog.hidden;
                timerLog.hidden = !open;
                timerToggle.setAttribute('aria-expanded', String(open));
            });
            closeTimer?.addEventListener('click', () => {
                timerLog.hidden = true;
                timerToggle.setAttribute('aria-expanded', 'false');
            });
        }
    })();
</script>
