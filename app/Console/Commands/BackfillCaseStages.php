<?php

namespace App\Console\Commands;

use App\Models\CrmRecord;
use App\Services\Worksuite\SqlDump;
use App\Support\CaseStage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Gives every medical case a stage (the old CRM's case status), once.
 *
 * - A case imported from the old CRM gets its old status as the stage, and the status that stage now leads to
 *   ("Appointment scheduled" becomes Active, it was Awaiting report). If its status was changed in the new CRM
 *   since the import, that status is kept and the stage is taken from it instead.
 * - Any other case gets a stage from its current status, which stays as it is.
 *
 * Cases that already have a stage are left alone. Shows what it would do; --apply makes the changes.
 */
class BackfillCaseStages extends Command
{
    protected $signature = 'crm:backfill-case-stages
        {sql : Path to the old CRM .sql export (the one used for crm:import-worksuite)}
        {--apply : Make the changes (without it, only list them)}';

    protected $description = 'Give every medical case a stage from the old CRM status (or from its current status)';

    /** How the importer mapped the old status before stages existed. */
    private const IMPORTED_AS = [
        'instructions_sent' => 'Active', 'appointment_scheduled' => 'Awaiting report', 'appointment_completed' => 'Awaiting report',
        'report_received' => 'Awaiting report', 'amendment_requested' => 'Awaiting report', 'report_sent' => 'Completed',
        'completed' => 'Completed', 'cancelled' => 'Archived',
    ];

    public function handle(): int
    {
        $dump = new SqlDump($this->argument('sql'));
        if (! $dump->hasTable('projects')) {
            $this->error('This does not look like the old CRM export: table projects is missing.');

            return self::FAILURE;
        }
        $old = collect($dump->rows('projects'))->keyBy(fn ($p) => 'case-'.$p['id']);
        $apply = (bool) $this->option('apply');
        $rows = [];
        $statusChanges = 0;

        CrmRecord::withArchived()->where('module', 'cases')->orderBy('reference')->each(function (CrmRecord $case) use ($old, $apply, &$rows, &$statusChanges) {
            $data = $case->data ?? [];
            if (filled($data['stage'] ?? null)) {
                return;
            }
            $p = ($data['legacy_source'] ?? null) === 'worksuite' ? $old->get($data['legacy_id'] ?? '') : null;
            $code = $p ? trim((string) ($p['case_status'] ?? 'new')) ?: 'new' : null;
            $note = '';
            if ($p && $case->status === (self::IMPORTED_AS[$code] ?? 'New')) {
                $stage = CaseStage::fromLegacy($code);
                $status = CaseStage::status($stage) ?? $case->status;
                $note = 'from the old CRM';
            } else {
                $stage = CaseStage::fromStatus($case->status) ?? 'New';
                $status = $case->status;
                $note = $p ? 'status changed in the new CRM since the import: kept' : 'new-CRM case: from its status';
            }
            $rows[] = [$case->reference, $p ? $code : '—', $stage, $case->status === $status ? $status : $case->status.' → '.$status, $note];
            if ($case->status !== $status) {
                $statusChanges++;
            }

            if ($apply) {
                DB::transaction(function () use ($case, $data, $stage, $status) {
                    $before = $case->status;
                    $case->data = array_merge($data, ['stage' => $stage, 'status' => $status]);
                    $case->status = $status;
                    $case->save();
                    if ($before !== $status) {
                        $changes = [['field' => 'Status group', 'old' => (string) $before, 'new' => $status]];
                        DB::table('audit_events')->insert([
                            'user_id' => null,
                            'action' => "Updated: Status group {$before} → {$status} (status {$stage}, from the old CRM)",
                            'changes' => json_encode($changes),
                            'record_id' => $case->id,
                            'created_at' => now(),
                        ]);
                    }
                });
            }
        });

        if ($rows) {
            $this->table(['Case', 'Old CRM status', 'Stage', 'Status', 'Note'], $rows);
        }
        $this->info(($apply ? 'Gave ' : 'Would give ').count($rows).' case(s) a stage; '.$statusChanges.' status change(s).');
        if (! $apply) {
            $this->comment('Nothing changed. Run again with --apply to make these changes.');
        }

        return self::SUCCESS;
    }
}
