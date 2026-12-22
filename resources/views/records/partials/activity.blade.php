{{-- Activity History: newest first, grouped by day. Each entry is a two-part row: what happened, who and when on
     the left; its changes beside it on the right (under it on narrow screens). --}}
@php
    $days = \App\Support\Activity::timeline($events);
    $total = array_sum(array_map(fn ($d) => count($d['items']), $days));
    $groups = ['created' => 'changes', 'updated' => 'changes', 'archived' => 'changes', 'restored' => 'changes', 'document' => 'documents', 'viewed' => 'documents'];
    $initials = fn (string $name) => \App\Support\Activity::initials($name);
    $shown = 3; // changes shown before "Show N more"
    $startClosed = in_array($record->module ?? null, ['cases', 'rehab', 'diagnostics'], true); // long histories start folded
    $folds = collect($days)->flatMap(fn ($d) => $d['items'])->contains(fn ($i) => count($i['changes'] ?: $i['lines']) > $shown);
@endphp
<section class="route-card activity-card{{ $startClosed && $total ? ' is-collapsed' : '' }}" data-activity>
    <div class="headrow activity-head">
        <h2>Activity History</h2>
        @if($total)
            <div class="activity-tools">
            <button type="button" class="activity-toggle" data-activity-toggle aria-expanded="{{ $startClosed ? 'false' : 'true' }}" aria-controls="activity-entries"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 15l6-6 6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span>{{ $startClosed ? 'Expand' : 'Collapse' }}</span></button>
            @if($folds)
                <div class="activity-fold-all">
                    <button type="button" data-fold="open">Expand all</button>
                    <button type="button" data-fold="close">Collapse all</button>
                </div>
            @endif
            <div class="activity-filters" role="group" aria-label="Show activity">
                <button type="button" class="is-active" data-filter="all" aria-pressed="true">All</button>
                <button type="button" data-filter="changes" aria-pressed="false">Changes</button>
                <button type="button" data-filter="documents" aria-pressed="false">Documents</button>
                <button type="button" data-filter="other" aria-pressed="false">Other</button>
            </div>
            </div>
        @endif
    </div>

    @if(! $total)
        <p class="activity-empty">No activity recorded yet.</p>
    @else
        <div class="activity-entries" id="activity-entries" @if($startClosed) hidden @endif>
        @foreach($days as $day)
            <div class="activity-day">
                <h3 class="activity-day-label">{{ $day['label'] }}</h3>
                <ol class="activity-list">
                    @foreach($day['items'] as $item)
                        <li class="activity-item activity-{{ $item['kind'] }}" data-kind="{{ $item['kind'] }}" data-group="{{ $groups[$item['kind']] ?? 'other' }}">
                            @include('records.partials.activity-icon', ['kind' => $item['kind']])
                            <div class="activity-main">
                                <p class="activity-title">{{ $item['title'] }}@if($item['count'] > 1) <span class="activity-count">×{{ $item['count'] }}</span>@endif</p>
                                <p class="activity-meta">
                                    <span class="activity-avatar">{{ $initials($item['user']) ?: '•' }}</span>
                                    <span>{{ $item['user'] }}, <time datetime="{{ $item['at']->toIso8601String() }}" title="{{ $item['at']->format('d M Y, H:i') }}">@if($item['count'] > 1){{ $item['first']->format('H:i') }}–@endif{{ $item['at']->format('H:i') }}</time></span>
                                </p>
                            </div>

                            @if($item['changes'] || $item['lines'])
                                @php($rows = $item['changes'] ?: $item['lines'])
                                @php($extra = count($rows) - $shown)
                                <div class="activity-details{{ $extra > 0 ? ' is-collapsed' : '' }}">
                                    <table class="activity-changes">
                                        <caption class="visually-hidden">Changes</caption>
                                        <tbody>
                                            @foreach($rows as $i => $change)
                                                <tr @if($i >= $shown) class="activity-extra" @endif>
                                                    @if(is_string($change))
                                                        {{-- Older entries: one line of text per change. --}}
                                                        <td colspan="2">{{ $change }}</td>
                                                    @else
                                                        <th scope="row">{{ $change['field'] }}</th>
                                                        <td>
                                                            @if(! empty($change['long']))
                                                                @if(isset($change['old'], $change['new']))
                                                                    <details class="activity-text">
                                                                        <summary><span class="activity-long">Text changed</span> <span class="activity-text-toggle">Show</span></summary>
                                                                        <div class="activity-text-grid">
                                                                            <div><small>Before</small><p>{{ $change['old'] }}</p></div>
                                                                            <div><small>After</small><p>{{ $change['new'] }}</p></div>
                                                                        </div>
                                                                    </details>
                                                                @else
                                                                    <span class="activity-long">Text changed</span>
                                                                @endif
                                                            @else
                                                                <span class="activity-old {{ $change['old'] === '—' ? 'is-empty' : '' }}">{{ $change['old'] }}</span>
                                                                <span class="activity-arrow" aria-label="changed to">→</span>
                                                                <span class="activity-new {{ $change['new'] === '—' ? 'is-empty' : '' }}">{{ $change['new'] }}</span>
                                                            @endif
                                                        </td>
                                                    @endif
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                    @if($extra > 0)
                                        <button type="button" class="activity-show-more" data-show-more data-more-label="Show {{ $extra }} more" aria-expanded="false">Show {{ $extra }} more</button>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </div>
        @endforeach
        <p class="activity-none" hidden>Nothing of this kind yet.</p>
        <button type="button" class="activity-more" hidden></button>
        </div>
    @endif
</section>

@if($total)
    <script>
        (() => {
            const card = document.currentScript.previousElementSibling;
            const items = [...card.querySelectorAll('.activity-item')];
            const more = card.querySelector('.activity-more');
            const none = card.querySelector('.activity-none');
            const limit = 15;
            let filter = 'all';
            let expanded = false;
            const apply = () => {
                const matching = items.filter((li) => filter === 'all' || li.dataset.group === filter);
                items.forEach((li) => { li.hidden = true; });
                matching.forEach((li, i) => { li.hidden = ! expanded && i >= limit; });
                card.querySelectorAll('.activity-day').forEach((day) => {
                    day.hidden = ! day.querySelector('.activity-item:not([hidden])');
                });
                none.hidden = matching.length > 0;
                more.hidden = expanded || matching.length <= limit;
                more.textContent = 'Show all ' + matching.length + ' entries';
            };
            card.querySelectorAll('[data-filter]').forEach((btn) => btn.addEventListener('click', () => {
                filter = btn.dataset.filter;
                card.querySelectorAll('[data-filter]').forEach((b) => {
                    b.classList.toggle('is-active', b === btn);
                    b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
                });
                apply();
            }));
            more.addEventListener('click', () => { expanded = true; apply(); });
            const setOpen = (details, open) => {
                details.classList.toggle('is-collapsed', ! open);
                const btn = details.querySelector('[data-show-more]');
                btn.textContent = open ? 'Show fewer' : btn.dataset.moreLabel;
                btn.setAttribute('aria-expanded', String(open));
            };
            card.querySelectorAll('[data-show-more]').forEach((btn) => btn.addEventListener('click', () => {
                const details = btn.closest('.activity-details');
                setOpen(details, details.classList.contains('is-collapsed'));
            }));
            card.querySelectorAll('[data-fold]').forEach((btn) => btn.addEventListener('click', () => {
                card.querySelectorAll('[data-show-more]').forEach((b) => setOpen(b.closest('.activity-details'), btn.dataset.fold === 'open'));
            }));
            // Hide or show the whole list; the filter and expand buttons go with it.
            const toggle = card.querySelector('[data-activity-toggle]');
            toggle.addEventListener('click', () => {
                const open = toggle.getAttribute('aria-expanded') !== 'true';
                toggle.setAttribute('aria-expanded', String(open));
                toggle.querySelector('span').textContent = open ? 'Collapse' : 'Expand';
                card.classList.toggle('is-collapsed', ! open);
                card.querySelector('#activity-entries').hidden = ! open;
            });
            apply();
        })();
    </script>
@endif
