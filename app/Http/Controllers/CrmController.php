<?php

namespace App\Http\Controllers;

use App\Models\CrmRecord;
use App\Models\User;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CrmController extends Controller
{
    private function definition(Request $r, string $module): array
    {
        abort_unless(array_key_exists($module, config('crm')), 404);
        abort_unless($r->user()->canOpen($module), 403);

        return config('crm.'.$module);
    }

    /** Edit rights on the module: create and change records, notes, uploads. */
    private function mayEdit(Request $r, string $module): void
    {
        abort_unless($r->user()->canEdit($module), 403, 'You have view-only access to this area.');
    }

    /** Delete rights on the module: archive / restore records, delete documents. */
    private function mayDelete(Request $r, string $module): void
    {
        abort_unless($r->user()->canDelete($module), 403, 'You do not have delete access to this area.');
    }

    /** Directory contacts: Medical Experts, Clients and Master Directories each have their own rights. */
    private function contactGate(Request $r, ?string $type, string $level): void
    {
        abort_unless($r->user()->canContact($type, $level), 403, $level === 'view'
            ? 'You do not have access to this part of the directory.'
            : 'You have view-only access to this part of the directory.');
    }

    /** Limits a contacts query to the types the user may see (no type counts as Master Directories). */
    private function onlyAllowedContacts($query, Request $r)
    {
        $types = $r->user()->contactTypes();

        return $query->where(fn ($q) => $q->whereIn('data->type', $types ?: ['-'])
            ->when($r->user()->canContact(null), fn ($q) => $q->orWhereNull('data->type')));
    }

    private function record(string $module, int $id, bool $withArchived = false): CrmRecord
    {
        return CrmRecord::query()->when($withArchived, fn ($q) => $q->withArchived())->where('module', $module)->findOrFail($id);
    }

    private function audit(Request $r, string $action, ?int $id = null, ?array $changes = null): void
    {
        DB::table('audit_events')->insert([
            'user_id' => $r->user()->id,
            'action' => $action,
            'changes' => $changes ? json_encode($changes) : null,
            'record_id' => $id,
            'created_at' => now(),
        ]);
    }

    public static function caseProgressPercent(CrmRecord $record, ?\Illuminate\Support\Collection $related = null): int
    {
        $related ??= CrmRecord::where('case_id', $record->id)->whereIn('module', ['invoices', 'appointments'])->get();

        return \App\Support\CaseWorkflow::progressPercent($record, $related);
    }

    public function dashboard(Request $r)
    {
        abort_unless($r->user()->active, 403);
        if ($r->user()->role === 'client') {
            return redirect('/portal');
        }

        $counts = [];
        foreach (config('crm') as $module => $def) {
            if ($r->user()->canAccess($module)) {
                $counts[$module] = CrmRecord::where('module', $module)->count();
            }
        }

        $today = now()->toDateString();
        $weekEnd = now()->addDays(7)->toDateString();

        $openCases = $r->user()->canAccess('cases')
            ? CrmRecord::where('module', 'cases')->whereNotIn('status', ['Completed', 'Archived'])->count()
            : 0;
        $newInstructions = $r->user()->canAccess('cases')
            ? CrmRecord::where('module', 'cases')->where('status', 'New')->count()
            : 0;
        $awaitingAppointment = $r->user()->canAccess('cases')
            ? CrmRecord::where('module', 'cases')->tap(\App\Support\CaseStage::awaitingAppointment(...))->count()
            : 0;
        $appointmentsThisWeek = $r->user()->canAccess('appointments')
            ? CrmRecord::where('module', 'appointments')->whereIn('status', ['Scheduled', 'Confirmed'])
                ->where('data->starts_at', '>=', $today)->where('data->starts_at', '<', now()->addDays(8)->toDateString())->count()
            : 0;
        // Same rule as the case list's "Awaiting report" snapshot and the MI report tab.
        $reportsAwaited = $r->user()->canAccess('cases')
            ? CrmRecord::where('module', 'cases')->where('status', 'Awaiting report')->count()
            : 0;
        $unpaidInvoices = $r->user()->canAccess('invoices')
            ? CrmRecord::where('module', 'invoices')->whereNotIn('status', ['Paid', 'Void'])->count()
            : 0;
        // A new case also waits for an appointment, so the total counts each case once.
        $openTasks = $unpaidInvoices + ($r->user()->canAccess('cases')
            ? CrmRecord::where('module', 'cases')->where(fn ($q) => $q->whereIn('status', ['New', 'Awaiting report'])
                ->orWhere(fn ($q) => \App\Support\CaseStage::awaitingAppointment($q)))->count()
            : 0);
        $activePortalUsers = User::where('role', 'client')->where('active', true)->count();

        $metrics = [
            ['label' => 'Open cases', 'value' => $openCases, 'note' => 'Across all services', 'tone' => 'blue'],
            ['label' => 'New Instructions', 'value' => $newInstructions, 'note' => 'Awaiting initial review', 'tone' => 'coral'],
            ['label' => 'Appointments this week', 'value' => $appointmentsThisWeek, 'note' => 'From recorded appointments', 'tone' => 'blue'],
            ['label' => 'Reports awaited', 'value' => $reportsAwaited, 'note' => 'Awaiting expert reports', 'tone' => 'coral'],
            ['label' => 'Unpaid invoices', 'value' => $unpaidInvoices, 'note' => 'Open client invoices', 'tone' => 'amber'],
            ['label' => 'Active portal users', 'value' => $activePortalUsers, 'note' => 'External accounts currently active', 'tone' => 'green'],
        ];

        $taskQueue = [
            ['icon' => '＋', 'title' => 'Instructions awaiting review', 'desc' => 'Check new instructions and intake details', 'url' => '/records/cases?status=New', 'tone' => 'coral', 'count' => $newInstructions],
            ['icon' => '◷', 'title' => 'Cases awaiting appointment', 'desc' => 'Arrange the next appointment', 'url' => '/mi-reports?tab=appointment', 'tone' => 'amber', 'count' => $awaitingAppointment],
            ['icon' => '▤', 'title' => 'Cases awaiting expert report', 'desc' => 'Follow up on outstanding reports', 'url' => '/mi-reports?tab=report', 'tone' => 'blue', 'count' => $reportsAwaited],
            ['icon' => '£', 'title' => 'Unpaid client invoices', 'desc' => 'Review invoices and due dates', 'url' => '/mi-reports?tab=payment', 'tone' => 'green', 'count' => $unpaidInvoices],
        ];

        $recentCasesQuery = CrmRecord::where('module', 'cases');
        if ($r->filled('q')) {
            $term = mb_substr($r->string('q'), 0, 100);
            $recentCasesQuery->where(function ($q) use ($term) {
                $q->where('title', 'like', '%'.$term.'%')
                    ->orWhere('reference', 'like', '%'.$term.'%');
            });
        }
        if ($r->filled('status')) {
            $recentCasesQuery->where('status', $r->string('status'));
        }
        if ($r->filled('stage')) {
            \App\Support\CaseStage::filter($recentCasesQuery, (string) $r->string('stage'));
        }
        $recentCases = $r->user()->canAccess('cases')
            ? $recentCasesQuery->latest('updated_at')->limit(10)->get()
            : collect();

        $openable = array_filter(array_keys($counts), $r->user()->canOpen(...));
        $due = CrmRecord::whereIn('module', $openable)
            ->whereNotNull('due_date')
            ->whereNotIn('status', ['Completed', 'Archived', 'Done', 'Paid', 'Void', 'Cancelled', 'Sent', 'Attended', 'Rescheduled'])
            // An appointment is over once its case has moved on, even if nobody marked it Attended.
            ->where(fn ($q) => $q->where('module', '!=', 'appointments')->orWhereNull('case_id')
                ->orWhereIn('case_id', CrmRecord::where('module', 'cases')->whereIn('status', ['New', 'Active'])
                    ->where(fn ($q) => $q->whereNull('data->appointment_status')->orWhere('data->appointment_status', '!=', 'Attended'))->select('id')))
            ->with('parentCase')
            ->orderBy('due_date')
            ->limit(8)
            ->get();

        $latestActivity = DB::table('audit_events')
            ->leftJoin('users', 'users.id', '=', 'audit_events.user_id')
            ->leftJoin('crm_records', 'crm_records.id', '=', 'audit_events.record_id')
            // Entries name clients, so staff only get those of records they may open. Without a record (e.g. a deleted case): admins only.
            ->when($r->user()->role !== 'admin', fn ($q) => $q->where(fn ($q) => $q
                ->whereIn('crm_records.module', array_diff($openable, ['contacts']))
                ->orWhere(fn ($q) => $q->where('crm_records.module', 'contacts')->whereIn('crm_records.data->type', $r->user()->contactTypes()))))
            ->select('audit_events.*', 'users.name as user_name', 'crm_records.reference as record_ref', 'crm_records.module as record_module', 'crm_records.title as record_title')
            ->latest('audit_events.created_at')
            ->limit(6)
            ->get();

        // Team Time Tracking (Super Admin): per member for the chosen period, with running timers and one member's sessions.
        $teamTimeStats = collect();
        $timePeriod = 'all';
        $timeFrom = $timeTo = null;
        $timeMember = null;
        $memberSessions = collect();
        if ($r->user()->role === 'admin') {
            $timePeriod = in_array($r->query('time'), ['today', 'week', 'month', 'all', 'custom'], true) ? $r->query('time') : 'all';
            [$from, $to] = match ($timePeriod) {
                'today' => [now()->startOfDay(), now()->endOfDay()],
                'week' => [now()->startOfWeek(), now()->endOfWeek()],
                'month' => [now()->startOfMonth(), now()->endOfMonth()],
                'custom' => [
                    strtotime((string) $r->query('from')) ? \Carbon\Carbon::parse($r->query('from'))->startOfDay() : null,
                    strtotime((string) $r->query('to')) ? \Carbon\Carbon::parse($r->query('to'))->endOfDay() : null,
                ],
                default => [null, null],
            };
            $timeFrom = $from?->format('Y-m-d');
            $timeTo = $to?->format('Y-m-d');
            $entries = DB::table('time_entries')
                ->join('users', 'users.id', '=', 'time_entries.user_id')
                ->leftJoin('crm_records', 'crm_records.id', '=', 'time_entries.case_id')
                ->select('time_entries.*', 'users.name', 'crm_records.reference', 'crm_records.module', 'crm_records.title as client')
                // A running timer always counts; finished ones by the day they started.
                ->when($from || $to, fn ($q) => $q->where(fn ($q) => $q->whereNull('time_entries.ended_at')->orWhere(fn ($q) => $q
                    ->where('time_entries.started_at', '>=', $from ?? '1970-01-01')
                    ->where('time_entries.started_at', '<=', $to ?? '9999-12-31'))))
                ->orderByDesc('time_entries.started_at')
                ->get()
                ->each(fn ($e) => $e->elapsed = $e->ended_at ? (int) $e->seconds : max(0, now()->timestamp - strtotime($e->started_at)));
            $teamTimeStats = $entries->groupBy('user_id')->map(fn ($rows) => (object) [
                'user_id' => $rows->first()->user_id,
                'name' => $rows->first()->name,
                'total_seconds' => $rows->sum('elapsed'),
                'sessions' => $rows->count(),
                'cases_count' => $rows->pluck('case_id')->unique()->count(),
                'running' => $rows->whereNull('ended_at')->values(),
            ])->sortByDesc('total_seconds')->values();
            if ($r->filled('member')) {
                $timeMember = $teamTimeStats->firstWhere('user_id', (int) $r->query('member'));
                $memberSessions = $timeMember ? $entries->where('user_id', $timeMember->user_id)->take(100)->values() : collect();
            }
        }

        return view('dashboard', compact(
            'counts',
            'due',
            'metrics',
            'taskQueue',
            'openTasks',
            'recentCases',
            'latestActivity',
            'teamTimeStats',
            'timePeriod',
            'timeFrom',
            'timeTo',
            'timeMember',
            'memberSessions',
            'today',
            'weekEnd'
        ));
    }

    public function index(Request $r, string $module)
    {
        $def = $this->definition($r, $module);
        if ($module === 'appointments') {
            return redirect('/records/cases');
        }
        $q = CrmRecord::where('module', $module);

        // Lists by case kind (reference prefix): Medical Cases = MLD…, Rehabilitation = RX…, Diagnostics = DX….
        // RX/DX rows are the RX/DX cases plus RX/DX records made with Create Record.
        $kindPrefix = array_search(['cases' => 'medical', 'rehab' => 'rehab', 'diagnostics' => 'diagnostic'][$module] ?? null, CrmRecord::CASE_KINDS, true) ?: null;
        if ($kindPrefix) {
            $modules = $module === 'cases' || ! $r->user()->canAccess('cases') ? [$module] : ['cases', $module];
            $q = CrmRecord::whereIn('module', $modules)->where('reference', 'like', $kindPrefix.'%');
        }

        if ($r->filled('q')) {
            $term = mb_substr($r->string('q'), 0, 100);
            $field = $r->string('field')->toString();
            if ($module === 'cases' && in_array($field, ['first_name', 'surname', 'client_name', 'dob', 'date_of_birth', 'postcode', 'reference', 'ip_reference', 'instructing_party', 'expert'], true)) {
                if ($field === 'reference') {
                    $q->where('reference', 'like', '%'.$term.'%');
                } elseif ($field === 'first_name') {
                    $q->where('title', 'like', $term.'%');
                } elseif ($field === 'surname') {
                    // Last word of the client's name, e.g. "Hayat" in "Akhtar Hayat".
                    $q->where(fn ($s) => $s->where('title', 'like', '% '.$term)->orWhere('title', 'like', '% '.$term.'%'));
                } elseif ($field === 'client_name') {
                    $q->where('title', 'like', '%'.$term.'%');
                } elseif (in_array($field, ['dob', 'date_of_birth'], true)) {
                    $q->where('data->date_of_birth', 'like', '%'.$term.'%');
                } else {
                    // An expert is found with or without the title ("Mr Mohammed Iqbal" / "Mohammed Iqbal").
                    $term = $field === 'expert' ? \App\Services\Intake\DirectoryMatcher::withoutTitle($term) : $term;
                    $q->where('data->'.$field, 'like', '%'.$term.'%');
                }
            } else {
                $q->where(function ($sub) use ($term) {
                    $sub->where('title', 'like', '%'.$term.'%')
                        ->orWhere('reference', 'like', '%'.$term.'%');
                });
            }
        }

        $showArchived = $r->boolean('archived') && in_array($module, CrmRecord::ARCHIVABLE, true);
        if ($showArchived) {
            $q->onlyArchived()->with('archivedBy');
        }

        if ($r->filled('status')) {
            $q->where('status', $r->string('status'));
        }
        if ($module === 'cases' && $r->filled('stage')) {
            \App\Support\CaseStage::filter($q, (string) $r->string('stage'));
        }
        // Unallocated Cases: sent through the online form or the website, not reviewed yet.
        $unallocated = $r->routeIs('cases.unallocated');
        if ($unallocated) {
            $q->where('status', 'New');
        }
        if ($module === 'cases' && ($unallocated || $r->boolean('online'))) {
            $q->whereNotNull('data->online_instruction');
        }

        if ($module === 'contacts') {
            if ($r->filled('type')) {
                $this->contactGate($r, (string) $r->string('type'), 'view');
                $q->where('data->type', $r->string('type'));
            }
            $this->onlyAllowedContacts($q, $r);
        }

        $dailyCounts = [];
        $selectedDay = $r->input('day');
        $dailyFilter = $r->input('daily', 'all');

        if ($module === 'cases' && ! $showArchived) {
            $allCases = CrmRecord::where('module', 'cases')->where('reference', 'like', $kindPrefix.'%')->get();
            $caseIds = $allCases->pluck('id');
            $dayFilterFn = function ($c) use ($selectedDay) {
                if (! $selectedDay) {
                    return true;
                }

                return $c->updated_at?->toDateString() === $selectedDay
                    || $c->created_at?->toDateString() === $selectedDay
                    || ($c->due_date && $c->due_date->toDateString() === $selectedDay);
            };

            // One card per case status (the old CRM's statuses), each filtering the table to those cases.
            $dayCases = $allCases->filter($dayFilterFn);
            $dailyCounts = ['all' => $dayCases->count()];
            foreach (array_keys(\App\Support\CaseStage::all()) as $stage) {
                $dailyCounts[$stage] = $dayCases->filter(fn ($c) => $stage === 'Completed' ? $c->status === $stage : \App\Support\CaseStage::label($c) === $stage)->count();
            }

            if ($selectedDay) {
                $q->where(function ($dq) use ($selectedDay) {
                    $dq->whereDate('updated_at', $selectedDay)
                        ->orWhereDate('created_at', $selectedDay)
                        ->orWhereDate('due_date', $selectedDay);
                });
            }

            if (\App\Support\CaseStage::status($dailyFilter)) {
                \App\Support\CaseStage::filter($q, $dailyFilter);
            }
        }

        $kindList = $kindPrefix && $module !== 'cases';
        // RX/DX lists: newest first, like the old CRM. Other lists: most recently updated first.
        $records = ($kindList ? $q->latest('created_at')->latest('id') : $q->latest('updated_at')->latest('id'))->paginate(20)->withQueryString();

        $archivedCount = ! $unallocated && in_array($module, CrmRecord::ARCHIVABLE, true)
            ? ($kindPrefix
                ? CrmRecord::onlyArchived()->whereIn('module', $kindList && $r->user()->canAccess('cases') ? ['cases', $module] : [$module])->where('reference', 'like', $kindPrefix.'%')->count()
                : CrmRecord::onlyArchived()->where('module', $module)->when($module === 'contacts' && $r->filled('type'), fn ($aq) => $aq->where('data->type', $r->string('type')))->count())
            : 0;

        // Invoices/appointments for the cases on this page, so progress needs one query, not one per row.
        $linked = in_array($module, ['cases', 'rehab', 'diagnostics'], true)
            ? CrmRecord::whereIn('case_id', $records->pluck('id'))->whereIn('module', ['invoices', 'appointments'])->get()->groupBy('case_id')
            : collect();

        // IP list "Projects Count": cases store the IP by name, so match on the names on this page.
        $projectCounts = $module === 'contacts' && $r->input('type') === 'Solicitor'
            ? CrmRecord::where('module', 'cases')->whereIn('data->instructing_party', $records->pluck('title')->filter()->all())
                ->get(['data'])->countBy(fn ($c) => $c->data['instructing_party'] ?? '')
            : collect();

        return view('records.index', compact('module', 'def', 'records', 'dailyCounts', 'selectedDay', 'dailyFilter', 'showArchived', 'archivedCount', 'linked', 'kindList', 'projectCounts', 'unallocated'));
    }

    public function form(Request $r, string $module, ?int $id = null)
    {
        $def = $this->definition($r, $module);
        if ($module === 'appointments') {
            return $this->appointmentInItsCase($id);
        }
        $record = $id ? $this->record($module, $id) : new CrmRecord;
        if (! $record->exists) {
            $this->mayEdit($r, $module);
        }
        $readOnly = ! $r->user()->canEdit($module);
        $canDelete = $r->user()->canDelete($module);
        if ($module === 'contacts') {
            $contactType = $record->exists ? ($record->data['type'] ?? null) : $r->query('type');
            $this->contactGate($r, $contactType, $record->exists ? 'view' : 'edit');
            $readOnly = ! $r->user()->canContact($contactType, 'edit');
            $canDelete = $r->user()->canContact($contactType, 'delete');
        }
        $cases = isset($def['fields']['case_id']) ? CrmRecord::where('module', 'cases')->orderBy('title')->get() : collect();
        $needContacts = in_array($module, ['cases', 'diagnostics', 'rehab'], true);
        $experts = $needContacts ? CrmRecord::where('module', 'contacts')->where('data->type', 'Expert')->orderBy('title')->get() : collect();
        $ips = ($needContacts || $module === 'invoices') ? CrmRecord::where('module', 'contacts')->where('data->type', 'Solicitor')->orderBy('title')->get() : collect();
        $clinics = $needContacts ? CrmRecord::where('module', 'contacts')->whereIn('data->type', ['Clinic', 'Other'])->orderBy('title')->get() : collect();
        // Each company dropdown lists only its own directory (Diagnostic Companies or Rehab Companies).
        $diagCompanies = $needContacts ? CrmRecord::where('module', 'contacts')->where('data->type', 'Diagnostic Company')->orderBy('title')->get() : collect();
        $rehabCompanies = $needContacts ? CrmRecord::where('module', 'contacts')->where('data->type', 'Rehab Company')->orderBy('title')->get() : collect();
        $suggestedRef = '';
        $notes = collect();
        $documents = collect();
        $related = collect();
        $events = collect();
        $timeEntries = collect();
        $priorCases = collect();
        $appointmentHistory = collect();
        $currentAppointment = null;

        if ($module === 'cases' && ! $record->exists) {
            $suggestedRef = CrmRecord::nextCaseReference('MLD');
        } elseif ($module === 'diagnostics' && ! $record->exists) {
            $suggestedRef = CrmRecord::nextCaseReference('DX');
        } elseif ($module === 'rehab' && ! $record->exists) {
            $suggestedRef = CrmRecord::nextCaseReference('RX');
        } elseif ($module === 'invoices' && ! $record->exists) {
            $suggestedRef = CrmRecord::nextReference('invoices', 'INV-MLD'.now()->format('y'));
        } elseif (in_array($module, ['rehab', 'diagnostics'], true) && $record->exists) {
            $documents = DB::table('documents')->leftJoin('users', 'users.id', '=', 'documents.user_id')
                ->where('case_id', $record->id)->select('documents.*', 'users.name as uploaded_by')
                ->latest('documents.created_at')->latest('documents.id')->get();
            $timeEntries = DB::table('time_entries')
                ->leftJoin('users', 'users.id', '=', 'time_entries.user_id')
                ->where('case_id', $record->id)
                ->select('time_entries.*', 'users.name as user_name')
                ->latest('time_entries.id')
                ->get();
        } elseif ($module === 'cases' && $record->exists) {
            $notes = DB::table('case_notes')
                ->join('users', 'users.id', '=', 'case_notes.user_id')
                ->where('case_id', $record->id)
                ->select('case_notes.*', 'users.name')
                ->latest('case_notes.created_at')
                ->get();
            $documents = DB::table('documents')->leftJoin('users', 'users.id', '=', 'documents.user_id')
                ->where('case_id', $record->id)->select('documents.*', 'users.name as uploaded_by')
                ->latest('documents.created_at')->latest('documents.id')->get();
            $allowed = array_keys(array_filter(config('crm'), fn ($v, $k) => $r->user()->canAccess($k), ARRAY_FILTER_USE_BOTH));
            $related = CrmRecord::where('case_id', $record->id)->whereIn('module', $allowed)->latest()->get();
            $priorCases = \App\Support\PriorCases::for($record);
            $appointmentHistory = \App\Support\CaseAppointments::history($record);
            $currentAppointment = \App\Support\CaseAppointments::current($record, $appointmentHistory);
            // The case timeline is built from the workflow dates (App\Support\CaseWorkflow), not the audit log.
            $timeEntries = DB::table('time_entries')
                ->leftJoin('users', 'users.id', '=', 'time_entries.user_id')
                ->where('case_id', $record->id)
                ->select('time_entries.*', 'users.name as user_name')
                ->latest('time_entries.id')
                ->get();
        }

        $xeroConnected = $module === 'invoices' ? \App\Models\XeroConnection::exists() : false;

        return view('records.form', compact(
            'readOnly',
            'canDelete',
            'module',
            'def',
            'record',
            'cases',
            'experts',
            'ips',
            'clinics',
            'diagCompanies',
            'rehabCompanies',
            'suggestedRef',
            'notes',
            'documents',
            'related',
            'events',
            'timeEntries',
            'priorCases',
            'appointmentHistory',
            'currentAppointment',
            'xeroConnected'
        ));
    }

    public function save(Request $r, string $module, ?int $id = null)
    {
        $def = $this->definition($r, $module);
        $this->mayEdit($r, $module);
        $record = $id ? $this->record($module, $id) : new CrmRecord;
        if ($module === 'cases' && ! $record->exists && $r->input('save_extra_details') === '0') {
            // New Instructions: "Save these details" was unticked, so that section is left out.
            foreach (\App\Services\Intake\IntakeFields::EXTRA as $key) {
                $r->request->remove($key);
            }
        }
        if ($module === 'contacts') {
            if ($record->exists) {
                $this->contactGate($r, $record->data['type'] ?? null, 'edit');
            }
            $this->contactGate($r, $r->input('type', $record->data['type'] ?? null), 'edit');
        }
        $this->refuseIfChanged($r, $record);
        $oldFirm = $module === 'contacts' && $record->exists && ($record->data['type'] ?? null) === 'Solicitor' ? $record->title : null;
        $rules = [];
        foreach ($def['fields'] as $key => $type) {
            $requiredKeys = ['reference', 'client_name', 'name', 'title', 'status', 'case_id', 'amount', 'starts_at', 'type'];
            if (in_array($module, ['diagnostics', 'rehab'], true)) {
                $requiredKeys = ['client_name'];
            }
            $required = in_array($key, $requiredKeys, true);
            $base = $required ? 'required' : 'nullable';
            $rules[$key] = match (true) {
                $type === 'case' => [$base, 'integer', Rule::exists('crm_records', 'id')->where('module', 'cases')],
                str_starts_with($type, 'select:') => [$base, Rule::in(explode(',', substr($type, 7)))],
                $type === 'email' => [$base, 'email', 'max:254'],
                in_array($type, ['date', 'datetime-local']) => [$base, 'date'],
                $type === 'money' => [$base, 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'],
                $type === 'number' => [$base, 'integer', 'min:0', 'max:10000'],
                str_starts_with($type, 'list:') => [$base, 'array'],
                default => [$base, 'string', 'max:'.($type === 'textarea' ? 10000 : ($key === 'qualifications' ? 1000 : 255))],
            };
        }
        if ($record->exists && isset($rules['case_id']) && $record->case_id && (int) $r->input('case_id') === (int) $record->case_id) {
            // Keeping the current link is always fine: imported appointments can belong to a rehab record.
            $rules['case_id'] = ['required', 'integer'];
        }
        if ($module === 'appointments' && $record->exists && blank($record->data['starts_at'] ?? null)) {
            $rules['starts_at'][0] = 'nullable'; // imported without a date: the rest can still be edited
        }
        foreach ($def['fields'] as $key => $type) {
            if (str_starts_with($type, 'list:')) {
                $rules[$key.'.*'] = ['nullable', 'string', Rule::in(config('crm_lists.'.substr($type, 5), []))];
                // A single value sent as plain text counts as a one-item list.
                if ($r->has($key) && ! is_array($r->input($key))) {
                    $r->merge([$key => filled($r->input($key)) ? [$r->input($key)] : null]);
                }
            }
        }
        if ($module === 'contacts' && in_array($r->input('type'), config('crm_lists.company_types'), true)) {
            // Diagnostic and rehab companies: the Basic Information fields are all required.
            foreach (['name', 'contact_person', 'email', 'phone', 'address', 'postcode'] as $key) {
                $rules[$key][0] = 'required';
            }
        }
        if ($module === 'contacts' && $r->input('type') === 'Expert' && $r->boolean('_expert_form')) {
            $rules['speciality'][0] = 'required';
        }
        if ($module === 'contacts' && $r->hasFile('compliance_files')) {
            $r->validate(
                ['compliance_files' => 'array', 'compliance_files.*' => 'file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240'],
                ['compliance_files.*.mimes' => 'Compliance documents must be PDF, Word, JPEG or PNG files.', 'compliance_files.*.max' => 'Each compliance document must be 10 MB or smaller.']
            );
        }
        if ($module === 'cases' && $record->exists) {
            // The case overview has no reference input: keep the existing one.
            $r->mergeIfMissing(['reference' => $record->reference]);
        }
        if ($module === 'cases' && ! $record->exists) {
            // The create form has no reference or status inputs: allocate them here.
            $r->mergeIfMissing([
                'reference' => CrmRecord::nextCaseReference('MLD'),
                'status' => 'New',
            ]);
        }
        if ($module === 'cases') {
            // Staff pick the stage; the case status follows it when the stage is set or changed (CaseStage).
            $stageStatus = \App\Support\CaseStage::status($r->input('stage'));
            if ($stageStatus && (! $record->exists || $r->input('stage') !== ($record->data['stage'] ?? null))) {
                $r->merge(['status' => $stageStatus]);
            } elseif (! $record->exists && blank($r->input('stage')) && ($fromStatus = \App\Support\CaseStage::fromStatus($r->input('status')))) {
                // A new case without a stage (New Instructions) starts at the stage of its status.
                $r->merge(['stage' => $fromStatus]);
            }
        }
        if (isset($rules['reference'])) {
            $rules['reference'][] = Rule::unique('crm_records', 'reference')->ignore($record->id);
        }
        if ($r->hasFile('document') && in_array($module, ['cases', 'diagnostics', 'rehab'], true)) {
            $r->validate(['document' => 'file|mimes:pdf,doc,docx,dot,dotx,rtf,odt,xls,xlsx,csv,jpg,jpeg,png,gif,webp,tif,tiff,bmp,heic,eml,msg,txt|max:25600']);
        }
        foreach (['diag_ip_report_file', 'rehab_ip_report_file', 'expert_document_file'] as $fileKey) {
            if ($r->hasFile($fileKey) && $module === 'cases') {
                $r->validate([$fileKey => 'file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240']);
            }
        }
        $data = $r->validate($rules, [], ['name' => $module === 'contacts' && in_array($r->input('type'), config('crm_lists.company_types'), true) ? 'company name' : 'name']);
        foreach ($def['fields'] as $key => $type) {
            if (str_starts_with($type, 'list:') && array_key_exists($key, $data)) {
                $data[$key] = array_values(array_filter((array) $data[$key]));
            }
        }
        if (in_array($module, ['diagnostics', 'rehab'], true)) {
            $data['status'] = $data['status'] ?? ($record->status ?: 'Requested');
            if (empty($data['reference']) && ! $record->exists) {
                $data['reference'] = $module === 'diagnostics' ? CrmRecord::nextCaseReference('DX') : CrmRecord::nextCaseReference('RX');
            }
        }
        $renamed = $oldFirm !== null && trim($data['name']) !== trim($oldFirm);
        $newFirmName = $module === 'contacts' && ($oldFirm !== null || ($data['type'] ?? null) === 'Solicitor') && ($oldFirm === null || Portal::key($data['name']) !== Portal::key($oldFirm));
        if ($newFirmName && $this->firmsNamed($data['name'], $record->id)) {
            // The portal finds a firm's cases by its name, so two firms with one name would see each other's cases.
            throw ValidationException::withMessages(['name' => 'Another instructing party is already called “'.trim($data['name']).'”. Use a different name.']);
        }
        $renamedCases = 0;
        $replacedFiles = $storedFiles = [];
        if ($module === 'contacts' && $r->hasFile('compliance_files')) {
            $docs = $record->data['compliance_documents'] ?? [];
            foreach ($r->file('compliance_files') as $check => $file) {
                if (! in_array($check, config('crm_lists.compliance_checks'), true)) {
                    continue;
                }
                foreach ($docs as $i => $doc) {
                    if (($doc['check'] ?? null) === $check) {
                        $replacedFiles[] = $doc['path'];
                        unset($docs[$i]);
                    }
                }
                $docs[] = ['name' => $file->getClientOriginalName(), 'path' => $storedFiles[] = $file->store('contact-documents', 'local'), 'check' => $check];
            }
            $data['compliance_documents'] = array_values($docs);
        }
        // What the record held before, for the "Updated: …" activity entry.
        $wasNew = ! $record->exists;
        $before = array_merge($record->data ?? [], [
            'status' => $record->status,
            'case_id' => $record->case_id,
            'due_date' => $record->due_date?->format('Y-m-d'),
            'amount' => $record->amount_minor !== null ? $record->amount_minor / 100 : null,
        ]);
        // Columns the form has no field for keep their value; an appointment's due date follows its date.
        $status = isset($def['fields']['status']) ? ($data['status'] ?? null) : ($record->status ?? ($module === 'contacts' ? 'Active' : null));
        $dueDate = isset($def['fields']['due_date']) ? ($data['due_date'] ?? null) : $record->due_date;
        if ($module === 'appointments' && $dueDate && ! empty($data['starts_at'])) {
            $dueDate = \Carbon\Carbon::parse($data['starts_at'])->toDateString();
        }
        $write = function () use ($r, $module, $record, $data, $def, $wasNew, $before, $status, $dueDate, $renamed, $oldFirm, &$renamedCases, &$storedFiles) {
            $record->fill([
                'module' => $module,
                'case_id' => $data['case_id'] ?? null,
                'reference' => $data['reference'] ?? $record->reference,
                'title' => $data['client_name'] ?? $data['name'] ?? $data['title'] ?? $data['reference'] ?? $data['expert'] ?? 'Appointment',
                'status' => $status,
                'due_date' => $dueDate,
                'amount_minor' => isset($data['amount']) ? (int) round((float) $data['amount'] * 100) : null,
                'data' => array_merge($record->data ?? [], $data),
            ]);
            if (! $record->exists) {
                $record->created_by = $r->user()->id;
            }
            $record->save();
            if ($r->hasFile('document') && in_array($module, ['cases', 'diagnostics', 'rehab'], true)) {
                $file = $r->file('document');
                $path = $storedFiles[] = $file->store('case-documents', 'local');
                // Kept on the record itself: Rehab/RX and Diagnostic records have their own Documents section.
                DB::table('documents')->insert([
                    'case_id' => $record->id,
                    'user_id' => $r->user()->id,
                    'name' => $file->getClientOriginalName(),
                    'path' => $path,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            if ($module === 'cases') {
                foreach (['diag_ip_report_file' => 'diagnostics_ip', 'rehab_ip_report_file' => 'rehab_ip', 'expert_document_file' => 'expert'] as $fileKey => $source) {
                    if ($r->hasFile($fileKey)) {
                        $file = $r->file($fileKey);
                        $path = $storedFiles[] = $file->store('case-documents', 'local');
                        DB::table('documents')->insert([
                            'case_id' => $record->id,
                            'user_id' => $r->user()->id,
                            'name' => $file->getClientOriginalName(),
                            'path' => $path,
                            'source' => $source,
                            'category' => $source === 'expert' ? ($r->input('expert_document_type') ?: null) : null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
            if ($renamed && ! $this->firmsNamed($oldFirm, $record->id)) {
                $renamedCases = $this->renameFirmOnCases($r, $oldFirm, $record->title);
            }
            $changes = $wasNew ? [] : \App\Support\Activity::changes($module, $before, $data, $def['fields']);
            $entry = $wasNew ? \App\Support\Activity::created($record) : ($changes ? \App\Support\Activity::summary($changes) : null);
            if ($entry) {
                $this->audit($r, $entry, $record->id, $changes);
            }
            $uploaded = array_filter([
                $r->hasFile('document') && in_array($module, ['cases', 'diagnostics', 'rehab'], true) ? $r->file('document')->getClientOriginalName() : null,
                ...array_map(fn ($key) => $module === 'cases' && $r->hasFile($key) ? $r->file($key)->getClientOriginalName() : null, ['diag_ip_report_file', 'rehab_ip_report_file', 'expert_document_file']),
                ...($module === 'contacts' && $r->hasFile('compliance_files') ? array_map(fn ($f) => $f->getClientOriginalName(), $r->file('compliance_files')) : []),
            ]);
            foreach ($uploaded as $name) {
                $this->audit($r, 'Uploaded document “'.$name.'”', $record->id);
            }
        };
        try {
            DB::transaction($write);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete(array_filter($storedFiles)); // nothing was saved, so nothing points to these files
            throw $e;
        }
        if ($module === 'cases' && $r->filled('intake_token') && $record->wasRecentlyCreated) {
            // Attachments from the email dropped on New Instructions join the new case.
            $added = app(\App\Services\Intake\IntakeService::class)->attachToCase((string) $r->input('intake_token'), $r->user()->id, $record->id);
            if ($r->boolean('intake_ai')) {
                $record->data = array_merge($record->data ?? [], ['ai_parsed' => true]);
                $record->save();
            }
            if ($added) {
                $this->audit($r, 'Added '.$added.' email attachment'.($added > 1 ? 's' : ''), $record->id);
            }
        }
        foreach ($replacedFiles as $path) {
            Storage::disk('local')->delete($path);
        }
        if ($module === 'contacts' && $r->input('after') === 'another') {
            return redirect('/records/contacts/create?type='.urlencode($record->data['type'] ?? ''))->with('success', '“'.$record->title.'” saved. Add the next one below.');
        }

        if ($module === 'invoices') {
            $xero = app(\App\Services\XeroService::class);
            $fresh = $record->fresh();
            // Invoices already in Xero are always kept in step; new ones go only when asked.
            if ($xero->isLinked($fresh) || $r->boolean('push_to_xero')) {
                try {
                    if (($conn = $xero->validConnection()) && ! $xero->syncSingleInvoice($conn, $fresh)) {
                        return redirect('/records/'.$module.'/'.$record->id)
                            ->with('success', 'Saved in the CRM.')
                            ->withErrors(['xero' => 'Xero was not updated: '.($fresh->data['xero_error'] ?? 'unknown error')]);
                    }
                } catch (\Throwable $e) {
                    return redirect('/records/'.$module.'/'.$record->id)
                        ->with('success', 'Saved in the CRM.')
                        ->withErrors(['xero' => 'Xero was not updated: '.$e->getMessage()]);
                }
            }
        }

        // Saving from a tab of the case overview comes back to that tab (e.g. Expert Assignment).
        $returnTab = (string) $r->input('_return_tab');
        if ($module === 'cases' && preg_match('/^[a-z_]{1,30}$/', $returnTab)) {
            $anchor = $returnTab === 'expert' && $r->hasFile('expert_document_file') ? '#expertDocuments' : '';

            return redirect('/records/cases/'.$record->id.'/edit?tab='.$returnTab.$anchor)->with('success', 'Saved successfully.');
        }

        $redirect = redirect('/records/'.$module.'/'.$record->id)
            ->with('success', 'Saved successfully.'.($renamedCases ? ' The new name is also on '.$renamedCases.' linked case'.($renamedCases === 1 ? '' : 's').'.' : ''));
        if ($renamed && $this->firmsNamed($oldFirm, $record->id)) {
            $redirect->with('warning', 'Another instructing party is also called “'.$oldFirm.'”, so cases with that name were not changed. Update this firm’s cases by hand.');
        }

        return $redirect;
    }

    /** Stop a save when someone else saved the record after this page was opened, so their changes aren't overwritten unseen. */
    private function refuseIfChanged(Request $r, CrmRecord $record): void
    {
        $version = (string) $r->input('_opened_at');
        $opened = (int) $version;
        if (! $record->exists || ! $opened || $version === $record->version()) {
            return;
        }
        $last = DB::table('audit_events')->join('users', 'users.id', '=', 'audit_events.user_id')
            ->where('record_id', $record->id)->where('action', 'like', 'Updated%')
            ->where('audit_events.created_at', '>', \Carbon\Carbon::createFromTimestamp($opened, config('app.timezone')))
            ->orderByDesc('audit_events.id')->first(['users.name', 'audit_events.action', 'audit_events.created_at']);
        $when = $last ? \Carbon\Carbon::parse($last->created_at) : $record->updated_at;

        throw ValidationException::withMessages(['_opened_at' => ($last->name ?? 'Someone else').' saved this record at '
            .$when?->format('H:i').' on '.$when?->format('d/m/Y').', after you opened it.'
            .($last ? ' '.\Illuminate\Support\Str::limit($last->action, 300).'.' : '')
            .' Your changes are not saved yet; they are still in the form. Check them, choose any files again, then save again to replace the other changes.']);
    }

    /** Is there another instructing party with this name (archived ones included)? */
    private function firmsNamed(string $name, ?int $exceptId): bool
    {
        return CrmRecord::withArchived()->where('module', 'contacts')->where('data->type', 'Solicitor')->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->pluck('title')->contains(fn ($title) => Portal::key($title) === Portal::key($name));
    }

    /**
     * Put a renamed firm's new name on its cases and referrals, which hold it as text. Invoices keep the name they were
     * issued with. The records' "last updated" stays, so the case lists don't reorder.
     */
    private function renameFirmOnCases(Request $r, string $old, string $new): int
    {
        $records = CrmRecord::withArchived()->whereIn('module', ['cases', 'diagnostics', 'rehab'])->get()
            ->filter(fn ($rec) => Portal::key($rec->data['instructing_party'] ?? '') === Portal::key($old));
        foreach ($records as $rec) {
            $changes = \App\Support\Activity::changes($rec->module, $rec->data, ['instructing_party' => $new], config('crm.'.$rec->module.'.fields'));
            $rec->timestamps = false;
            $rec->data = array_merge($rec->data, ['instructing_party' => $new]);
            $rec->save();
            if ($changes) {
                $this->audit($r, \App\Support\Activity::summary($changes), $rec->id, $changes);
            }
        }

        return $records->count();
    }

    /** Add an instructing party, medical expert or provider from a pop-up without leaving the page. */
    public function quickContact(Request $r)
    {
        $this->definition($r, 'contacts');
        $this->mayEdit($r, 'contacts');
        $this->contactGate($r, (string) $r->input('type'), 'edit');
        $data = $r->validate([
            'name' => 'required|string|max:255',
            'type' => ['required', Rule::in(['Expert', 'Solicitor', 'Diagnostic Company', 'Rehab Company', 'Insurer', 'Clinic', 'Other'])],
            'salutation' => ['nullable', Rule::in(['Dr', 'Mr', 'Miss', 'Mrs', 'Ms', 'Prof', 'Professor', 'Other'])],
            'speciality_other' => 'nullable|string|max:255',
            'secretary_mobile' => 'nullable|string|max:255',
            'sra_id' => 'nullable|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:254',
            'phone' => 'nullable|string|max:255',
            'mobile' => 'nullable|string|max:255',
            'speciality' => 'nullable|string|max:255',
            'gmc_number' => 'nullable|string|max:255',
            'qualifications' => 'nullable|string|max:1000',
            'practice_name' => 'nullable|string|max:255',
            'secretary_email' => 'nullable|email|max:254',
            'secretary_phone' => 'nullable|string|max:255',
            'reference_number' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:2000',
            'postcode' => 'nullable|string|max:20',
            'areas_of_expertise' => 'nullable|string|max:10000',
            'standard_rate' => 'nullable|numeric|min:0|max:99999999|decimal:0,2',
            'urgent_rate' => 'nullable|numeric|min:0|max:99999999|decimal:0,2',
            'court_rate' => 'nullable|numeric|min:0|max:99999999|decimal:0,2',
            'active' => 'nullable|boolean',
            'notes' => 'nullable|string|max:10000',
            'documents' => 'nullable|array|max:10',
            'documents.*' => 'file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
        ]);

        $name = trim($data['name']);
        $existing = CrmRecord::withArchived()->where('module', 'contacts')->whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower($name)])->where('data->type', $data['type'])->first();
        if ($existing) {
            $what = $data['type'] === 'Expert' ? 'A medical expert' : 'An entry';
            $message = $existing->isArchived()
                ? "{$what} with this name is archived. Restore it from the archived list in Master directories."
                : "{$what} with this name already exists.";

            return response()->json(['message' => $message, 'errors' => ['name' => [$message]]], 422);
        }

        $stored = [];
        foreach ($r->file('documents', []) as $file) {
            $stored[] = ['name' => $file->getClientOriginalName(), 'path' => $file->store('contact-documents', 'local')];
        }
        $fields = collect($data)->except(['documents', 'active'])->filter(fn ($v) => $v !== null && $v !== '')->all();
        $fields['name'] = $name;
        $fields['active'] = $r->boolean('active', true) ? 'Yes' : 'No';
        if ($stored) {
            $fields['compliance_documents'] = $stored;
        }

        try {
            $record = DB::transaction(function () use ($r, $name, $fields) {
                $record = CrmRecord::create([
                    'module' => 'contacts',
                    'title' => $name,
                    'status' => 'Active',
                    'data' => $fields,
                    'created_by' => $r->user()->id,
                ]);
                $this->audit($r, 'Quick-created contact', $record->id);

                return $record;
            });
        } catch (\Throwable $e) {
            foreach ($stored as $doc) {
                Storage::disk('local')->delete($doc['path']);
            }
            throw $e;
        }

        return response()->json([
            'id' => $record->id,
            'name' => $name,
            'speciality' => $fields['speciality'] ?? null,
            'gmc_number' => $fields['gmc_number'] ?? null,
            'standard_rate' => $fields['standard_rate'] ?? null,
            'urgent_rate' => $fields['urgent_rate'] ?? null,
            'mobile' => $fields['mobile'] ?? null,
            'type' => $fields['type'],
            'email' => $fields['email'] ?? null,
            'phone' => $fields['phone'] ?? null,
            'address' => $fields['address'] ?? null,
        ]);
    }

    public function contactDocument(Request $r, int $id, int $index)
    {
        $this->definition($r, 'contacts');
        $contact = $this->record('contacts', $id, true);
        $this->contactGate($r, $contact->data['type'] ?? null, 'view');
        $doc = $contact->data['compliance_documents'][$index] ?? null;
        abort_unless($doc && ! empty($doc['path']), 404);
        if (! Storage::disk('local')->exists($doc['path'])) {
            return $this->fileMissing($doc['name'] ?? 'document');
        }
        $this->audit($r, 'Downloaded contact document', $contact->id);

        return Storage::disk('local')->download($doc['path'], $doc['name'] ?? 'document', ['X-Content-Type-Options' => 'nosniff']);
    }

    /** Appointments have no pages of their own: open the case (Expert Assignment tab) or rehab/diagnostic record they belong to. */
    private function appointmentInItsCase(?int $id)
    {
        $parent = $id ? CrmRecord::withArchived()->find($this->record('appointments', $id, true)->case_id) : null;
        if (! $parent) {
            return redirect('/records/cases');
        }

        return redirect('/records/'.$parent->module.'/'.$parent->id.($parent->module === 'cases' && ! $parent->isArchived() ? '/edit?tab=expert' : ''));
    }

    public function show(Request $r, string $module, int $id)
    {
        $def = $this->definition($r, $module);
        if ($module === 'appointments') {
            return $this->appointmentInItsCase($id);
        }
        $record = $this->record($module, $id, true);
        $readOnly = ! $r->user()->canEdit($module);
        $canDelete = $r->user()->canDelete($module);
        if ($module === 'contacts') {
            $this->contactGate($r, $record->data['type'] ?? null, 'view');
            $readOnly = ! $r->user()->canContact($record->data['type'] ?? null, 'edit');
            $canDelete = $r->user()->canContact($record->data['type'] ?? null, 'delete');
        }
        $notes = DB::table('case_notes')
            ->join('users', 'users.id', '=', 'case_notes.user_id')
            ->where('case_id', $id)
            ->select('case_notes.*', 'users.name')
            ->latest('case_notes.created_at')
            ->get();
        $documents = DB::table('documents')->where('case_id', $id)->latest('created_at')->get();
        $allowed = array_keys(array_filter(config('crm'), fn ($v, $k) => $r->user()->canAccess($k), ARRAY_FILTER_USE_BOTH));
        $related = CrmRecord::where('case_id', $id)->whereIn('module', $allowed)->latest()->get();
        $events = DB::table('audit_events')
            ->leftJoin('users', 'users.id', '=', 'audit_events.user_id')
            ->where('record_id', $id)
            ->select('audit_events.*', 'users.name')
            ->latest('audit_events.created_at')
            ->orderByDesc('audit_events.id')
            ->get();
        $timeEntries = DB::table('time_entries')
            ->leftJoin('users', 'users.id', '=', 'time_entries.user_id')
            ->where('case_id', $id)
            ->select('time_entries.*', 'users.name as user_name')
            ->latest('time_entries.id')
            ->get();
        $company = DB::table('company_settings')->first();

        return view('records.show', compact(
            'readOnly',
            'canDelete',
            'module',
            'def',
            'record',
            'notes',
            'documents',
            'related',
            'events',
            'timeEntries',
            'company'
        ));
    }

    public function documentPreview(Request $r, int $id, string $template)
    {
        $this->definition($r, 'cases');
        $record = $this->record('cases', $id);
        // The five letters from the old system; the two invoices are listed on the case but not available yet.
        abort_unless(isset(\App\Support\CaseLetter::VIEWS[$template]), 404);

        return view(\App\Support\CaseLetter::VIEWS[$template], \App\Support\CaseLetter::data($record));
    }

    /** Archive instead of delete: the record and its history are kept, but hidden from lists, pickers and reports. */
    public function archive(Request $r, string $module, int $id)
    {
        $this->definition($r, $module);
        $this->mayDelete($r, $module);
        abort_unless(in_array($module, CrmRecord::ARCHIVABLE, true), 404);
        $record = $this->record($module, $id);
        if ($module === 'contacts') {
            $this->contactGate($r, $record->data['type'] ?? null, 'delete');
        }
        $now = now()->startOfSecond();

        $linked = DB::transaction(function () use ($r, $module, $record, $now) {
            $record->forceFill(['archived_at' => $now, 'archived_by' => $r->user()->id])->save();
            $linked = 0;
            if ($module === 'cases') {
                $linked = CrmRecord::where('case_id', $record->id)->whereIn('module', CrmRecord::ARCHIVED_WITH_CASE)
                    ->update(['archived_at' => $now, 'archived_by' => $r->user()->id]);
            }
            $this->audit($r, 'Archived '.\App\Support\Activity::name($record), $record->id);

            return $linked;
        });

        $name = $record->reference ?: $record->title;

        return redirect('/records/'.$module.($module === 'contacts' && ! empty($record->data['type']) ? '?type='.urlencode($record->data['type']) : ''))
            ->with('success', "{$name} archived".($linked ? " with {$linked} linked record(s)" : '').'. You can restore it from the archived list.');
    }

    public function restore(Request $r, string $module, int $id)
    {
        $this->definition($r, $module);
        $this->mayDelete($r, $module);
        abort_unless(in_array($module, CrmRecord::ARCHIVABLE, true), 404);
        $record = CrmRecord::onlyArchived()->where('module', $module)->findOrFail($id);
        if ($module === 'contacts') {
            $this->contactGate($r, $record->data['type'] ?? null, 'delete');
        }
        if ($module !== 'cases' && $record->case_id && ! CrmRecord::whereKey($record->case_id)->exists()) {
            return back()->withErrors(['archive' => 'Restore its case first: the case this record belongs to is archived.']);
        }

        DB::transaction(function () use ($r, $module, $record) {
            if ($module === 'cases') {
                // Bring back the linked records that were archived together with the case.
                CrmRecord::onlyArchived()->where('case_id', $record->id)->whereIn('module', CrmRecord::ARCHIVED_WITH_CASE)
                    ->where('archived_at', $record->archived_at)->update(['archived_at' => null, 'archived_by' => null]);
            }
            $record->forceFill(['archived_at' => null, 'archived_by' => null])->save();
            $this->audit($r, 'Restored '.\App\Support\Activity::name($record), $record->id);
        });

        return redirect('/records/'.$module.'/'.$record->id)->with('success', ($record->reference ?: $record->title).' restored.');
    }

    /**
     * Delete an archived case for good: the case, every record linked to it, their documents (and files), notes,
     * time, messages and activity. Super Admin only, and only after re-entering their password. A case whose
     * invoice is in Xero is kept, because deleting it here would leave the invoice in Xero.
     */
    public function deletePermanently(Request $r, int $id)
    {
        abort_unless($r->user()->role === 'admin', 403, 'Only a Super Admin can delete a case permanently.');
        $case = CrmRecord::onlyArchived()->where('module', 'cases')->findOrFail($id);
        $r->validate(['password' => 'required|current_password'], [
            'password.required' => 'Enter your password to delete this case permanently.',
            'password.current_password' => 'That password is not correct. Nothing was deleted.',
        ]);

        $linked = CrmRecord::withArchived()->where('case_id', $case->id)->get();
        if ($linked->contains(fn ($rec) => $rec->module === 'invoices' && ! empty($rec->data['xero_invoice_id']))) {
            return back()->withErrors(['password' => 'This case has an invoice in Xero, so it was not deleted. Void or delete the invoice in Xero first.']);
        }

        $ids = $linked->pluck('id')->push($case->id)->all();
        $name = \App\Support\Activity::name($case);
        $files = DB::table('documents')->whereIn('case_id', $ids)->pluck('path')->all();

        DB::transaction(function () use ($r, $ids, $case, $name) {
            DB::table('audit_events')->whereIn('record_id', $ids)->delete();
            // Notes, documents, time, messages and portal access go with their records (cascade).
            CrmRecord::withArchived()->whereIn('id', array_diff($ids, [$case->id]))->delete();
            CrmRecord::withArchived()->whereKey($case->id)->delete();
            $this->audit($r, 'Permanently deleted '.$name);
        });
        foreach ($files as $path) {
            Storage::disk('local')->delete($path);
        }

        $count = count($ids) - 1;

        return redirect('/records/cases?archived=1')->with('success', ($case->reference ?: $case->title).($count ? " and {$count} linked ".($count === 1 ? 'record was' : 'records were') : ' was').' deleted permanently.');
    }

    private function label(string $module): string
    {
        return ['cases' => 'case', 'contacts' => 'directory entry', 'diagnostics' => 'diagnostic referral', 'rehab' => 'rehab referral'][$module] ?? 'record';
    }

    /** Reschedule the case's appointment, or book a re-examination (from the Expert Assignment tab). */
    public function bookAppointment(Request $r, int $id, string $kind)
    {
        $this->definition($r, 'cases');
        $this->mayEdit($r, 'cases');
        abort_unless(array_key_exists($kind, \App\Support\CaseAppointments::KINDS), 404);
        $case = $this->record('cases', $id);

        $rules = [
            'expert' => 'nullable|string|max:255',
            'appointment_date' => 'required|date',
            'appointment_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'appointment_duration' => 'nullable|string|max:30',
            'venue_type' => 'nullable|string|max:100',
            'venue_name' => 'nullable|string|max:255',
            'venue_phone' => 'nullable|string|max:100',
            'venue_address' => 'nullable|string|max:2000',
            'expert_special_instructions' => 'nullable|string|max:10000',
            'reason' => 'required|string|max:2000',
        ];
        // The pop-up's fields are sent as appt[...] so a failed save doesn't refill the case form below it.
        $r->validateWithBag('appointment', collect($rules)->mapWithKeys(fn ($rule, $key) => ['appt.'.$key => $rule])->all(), [
            'appt.reason.required' => $kind === 'reschedule' ? 'Please give the reason for the reschedule.' : 'Please give the clinical justification for the re-examination.',
        ], ['appt.appointment_date' => 'appointment date', 'appt.appointment_time' => 'appointment time']);
        $input = array_intersect_key((array) $r->input('appt', []), $rules) + array_fill_keys(array_keys($rules), null);

        $new = \App\Support\CaseAppointments::book($case, $kind, $input, $r->user()->id);
        $this->audit($r, ($kind === 'reschedule' ? 'Rescheduled appointment to ' : 'Booked re-examination for ')
            .\Carbon\Carbon::parse($input['appointment_date'])->format('d/m/Y').' '.$input['appointment_time'], $case->id);

        $when = \Carbon\Carbon::parse($input['appointment_date'])->format('d M Y').' at '.$input['appointment_time'];

        return redirect('/records/cases/'.$case->id.'/edit?tab=expert')
            ->with('success', ($kind === 'reschedule' ? 'Appointment rescheduled to ' : 'Re-examination booked for ').$when.'.');
    }

    public function note(Request $r, int $id)
    {
        $this->definition($r, 'cases');
        $this->mayEdit($r, 'cases');
        $this->record('cases', $id);
        $data = $r->validate(['body' => 'required|string|max:10000']);
        DB::transaction(function () use ($r, $id, $data) {
            DB::table('case_notes')->insert([...$data, 'case_id' => $id, 'user_id' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($r, 'Added case note', $id);
        });

        return back()->with('success', 'Note added.');
    }

    /**
     * The record a document belongs to: a medical case, or a Rehab/RX or Diagnostic record (they keep their own
     * documents). Checks the user may open that kind of record.
     */
    private function documentOwner(Request $r, int $id): CrmRecord
    {
        $owner = CrmRecord::whereIn('module', ['cases', 'rehab', 'diagnostics'])->findOrFail($id);
        $this->definition($r, $owner->module);

        return $owner;
    }

    public function upload(Request $r, int $id)
    {
        $this->mayEdit($r, $this->documentOwner($r, $id)->module);
        $r->validate(['document' => 'required|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240'] + $this->documentTypeRules());
        $type = $this->documentType($r);
        $file = $r->file('document');
        $path = $file->store('case-documents', 'local');
        try {
            DB::transaction(function () use ($r, $id, $file, $path, $type) {
                DB::table('documents')->insert(['case_id' => $id, 'user_id' => $r->user()->id, 'name' => $file->getClientOriginalName(), 'path' => $path] + $type + ['created_at' => now(), 'updated_at' => now()]);
                $this->audit($r, 'Uploaded document “'.$file->getClientOriginalName().'”'.(($label = \App\Models\CrmRecord::documentType((object) $type)) ? ' ('.$label.')' : ''), $id);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return back()->with('success', 'Document uploaded.');
    }

    /** @return array<string, mixed> */
    private function documentTypeRules(): array
    {
        return [
            'document_type' => ['nullable', 'string', Rule::in(config('crm_lists.case_document_types'))],
            'document_type_other' => 'nullable|string|max:255',
        ];
    }

    /** category / category_other columns for a case document: the typed text is kept only for "Other". */
    private function documentType(Request $r): array
    {
        $type = $r->input('document_type') ?: null;
        $other = trim((string) $r->input('document_type_other'));

        return ['category' => $type, 'category_other' => $type === 'Other' && $other !== '' ? $other : null];
    }

    /** Change an uploaded case document's type. */
    public function updateDocument(Request $r, int $id)
    {
        $doc = DB::table('documents')->find($id);
        abort_unless($doc, 404);
        $this->mayEdit($r, $this->documentOwner($r, $doc->case_id)->module);
        $r->validate($this->documentTypeRules());
        DB::transaction(function () use ($r, $doc) {
            $type = $this->documentType($r);
            DB::table('documents')->where('id', $doc->id)->update($type + ['updated_at' => now()]);
            $old = \App\Models\CrmRecord::documentType($doc) ?? '—';
            $new = \App\Models\CrmRecord::documentType((object) $type) ?? '—';
            if ($old !== $new) {
                $this->audit($r, 'Changed document type of “'.$doc->name.'”: '.$old.' → '.$new, $doc->case_id);
            }
        });

        return back()->with('success', 'Document type saved for “'.$doc->name.'”.');
    }

    /** Opens a PDF or image in the browser; other files (Word) are downloaded instead. */
    public function viewDocument(Request $r, int $id)
    {
        $doc = DB::table('documents')->find($id);
        abort_unless($doc, 404);
        $this->documentOwner($r, $doc->case_id);
        abort_unless(Storage::disk('local')->exists($doc->path), 404);
        $extension = strtolower(pathinfo($doc->name, PATHINFO_EXTENSION));
        $type = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][$extension] ?? null;
        $this->audit($r, 'Viewed document “'.$doc->name.'”', $doc->case_id);
        if (in_array($extension, \App\Services\Intake\Gotenberg::CONVERTIBLE, true)) {
            return $this->convertedPreview($doc, $extension);
        }
        if (! $type) {
            return Storage::disk('local')->download($doc->path, $doc->name, ['X-Content-Type-Options' => 'nosniff']);
        }

        return Storage::disk('local')->response($doc->path, $doc->name, [
            'Content-Type' => $type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; plugin-types application/pdf",
        ], 'inline');
    }

    /** Previewable in the viewer pop-up: shown as they are, or turned into PDF by Gotenberg (Word, RTF, ODT, TIFF…). */
    public static function previewKind(string $name): ?string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return match (true) {
            in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true) => 'inline',
            in_array($extension, \App\Services\Intake\Gotenberg::CONVERTIBLE, true) => 'converted',
            default => null,
        };
    }

    /**
     * A Word (or other office) document as a PDF for the viewer. The PDF is kept under previews/ so it is only
     * converted once; its name changes when the file changes. When Gotenberg can't convert it, a short page
     * with a download link is shown in the viewer instead.
     */
    private function convertedPreview(object $doc, string $extension)
    {
        $disk = Storage::disk('local');
        $cached = 'previews/'.$doc->id.'-'.substr(sha1($doc->path.'|'.$disk->size($doc->path).'|'.$disk->lastModified($doc->path)), 0, 16).'.pdf';
        if (! $disk->exists($cached)) {
            $pdf = app(\App\Services\Intake\Gotenberg::class)->toPdf((string) $disk->get($doc->path), $doc->name, $extension);
            if ($pdf === null) {
                $name = e($doc->name);

                return response('<!doctype html><meta charset="utf-8"><title>'.$name.'</title>'
                    .'<body style="margin:0;display:grid;place-items:center;min-height:100vh;font:14px/1.5 system-ui,sans-serif;color:#34475c;background:#f6f8fb;text-align:center;">'
                    .'<div style="max-width:360px;padding:24px;"><strong style="display:block;color:#05014a;font-size:16px;margin-bottom:6px;">This document can\'t be shown here</strong>'
                    .'It could not be converted to PDF for viewing right now. Download it to open it on your computer.'
                    .'<p><a href="/documents/'.$doc->id.'" target="_top" style="display:inline-block;margin-top:8px;padding:9px 16px;border-radius:10px;background:#05014a;color:#fff;font-weight:700;text-decoration:none;">Download '.$name.'</a></p></div>', 200, [
                        'Content-Type' => 'text/html; charset=UTF-8',
                        'X-Content-Type-Options' => 'nosniff',
                        'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
                    ]);
            }
            foreach ($disk->files('previews') as $old) {
                if (str_starts_with(basename($old), $doc->id.'-')) {
                    $disk->delete($old);
                }
            }
            $disk->put($cached, $pdf);
        }

        return $disk->response($cached, pathinfo($doc->name, PATHINFO_FILENAME).'.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; plugin-types application/pdf",
        ], 'inline');
    }

    public function deleteDocument(Request $r, int $id)
    {
        $doc = DB::table('documents')->find($id);
        abort_unless($doc, 404);
        $this->mayDelete($r, $this->documentOwner($r, $doc->case_id)->module);
        DB::transaction(function () use ($r, $doc) {
            DB::table('documents')->where('id', $doc->id)->delete();
            $this->audit($r, 'Deleted document “'.$doc->name.'”', $doc->case_id);
        });
        if (! DB::table('documents')->where('path', $doc->path)->exists()) {
            Storage::disk('local')->delete($doc->path);
        }
        foreach (Storage::disk('local')->files('previews') as $preview) {
            if (str_starts_with(basename($preview), $doc->id.'-')) {
                Storage::disk('local')->delete($preview);
            }
        }

        return back()->with('success', '“'.$doc->name.'” deleted.');
    }

    public function download(Request $r, int $id)
    {
        $doc = DB::table('documents')->find($id);
        abort_unless($doc, 404);
        $this->documentOwner($r, $doc->case_id);
        if (! Storage::disk('local')->exists($doc->path)) {
            return $this->fileMissing($doc->name);
        }
        $this->audit($r, 'Downloaded document “'.$doc->name.'”', $doc->case_id);

        return Storage::disk('local')->download($doc->path, $doc->name, ['X-Content-Type-Options' => 'nosniff']);
    }

    /** Some documents imported from the old CRM are listed but their file was never in its archive. */
    private function fileMissing(string $name)
    {
        return back()->with('error', 'The file for “'.$name.'” is missing, so it can’t be downloaded. Please upload it again.');
    }

    public function export(Request $r, string $module)
    {
        $def = $this->definition($r, $module);
        $this->audit($r, 'Exported '.$module);

        $rows = CrmRecord::where('module', $module)->when($module === 'contacts', fn ($q) => $this->onlyAllowedContacts($q, $r));

        return response()->streamDownload(function () use ($def, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_keys($def['fields']), ',', '"', '');
            foreach ($rows->cursor() as $record) {
                $row = [];
                foreach ($def['fields'] as $key => $type) {
                    $raw = $record->data[$key] ?? '';
                    $value = is_array($raw) ? implode('; ', $raw) : (string) $raw;
                    $row[] = preg_match('/^[\s]*[=+@\-]/', $value) ? "'".$value : $value;
                }
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, $module.'.csv', ['Content-Type' => 'text/csv']);
    }
}
