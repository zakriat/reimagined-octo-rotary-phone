<?php

namespace App\Console\Commands;

use App\Models\CrmRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imported cases kept appointment times with seconds ("11:30:00"), which the case form's time dropdown didn't
 * recognise, so saving a case emptied its time (and an imported duration such as "45 minutes" the same way).
 *
 * This tidies the stored times to "11:30" and puts back a time or duration that a save emptied, taken from the
 * case's Activity History ("Appointment time 11:30:00 → —"). A value is only put back when that emptying is the
 * field's latest change and the field is still empty, so nothing anyone set or cleared since is touched.
 * Shows what it would do; --apply makes the changes.
 */
class RepairAppointmentTimes extends Command
{
    protected $signature = 'crm:repair-appointment-times {--apply : Make the changes (without it, only list them)}';

    protected $description = 'Tidy imported appointment times and restore times/durations emptied by a case save';

    private const FIELDS = ['appointment_time' => 'Appointment time', 'appointment_duration' => 'Appointment duration'];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $tidied = 0;
        $restored = [];

        CrmRecord::withArchived()->where('module', 'cases')->orderBy('id')->each(function (CrmRecord $case) use ($apply, &$tidied, &$restored) {
            $data = $case->data ?? [];
            $changed = false;

            $time = (string) ($data['appointment_time'] ?? '');
            if (($short = self::shortTime($time)) !== null && $short !== $time) {
                $data['appointment_time'] = $short;
                $changed = true;
                $tidied++;
            }

            $lines = [];
            foreach (self::FIELDS as $key => $label) {
                if (trim((string) ($data[$key] ?? '')) !== '') {
                    continue;
                }
                $last = $this->lastChange($case->id, $label);
                if (! $last || $last['new'] !== '—' || $last['old'] === '—' || $last['old'] === '') {
                    continue;
                }
                $value = $key === 'appointment_time' ? (self::shortTime($last['old']) ?? $last['old']) : $last['old'];
                $data[$key] = $value;
                $changed = true;
                $lines[] = ['field' => $label, 'old' => '—', 'new' => $value];
                $restored[] = [$case->reference ?: '#'.$case->id, $label, $value, Carbon::parse($last['at'])->format('d M Y H:i')];
            }

            if ($changed && $apply) {
                DB::transaction(function () use ($case, $data, $lines) {
                    $case->data = $data;
                    $case->save();
                    if ($lines) {
                        DB::table('audit_events')->insert([
                            'user_id' => null,
                            'action' => 'Restored: '.implode(' · ', array_map(fn ($c) => $c['field'].' — → '.$c['new'], $lines))
                                .' (emptied by an earlier save)',
                            'changes' => json_encode($lines),
                            'record_id' => $case->id,
                            'created_at' => now(),
                        ]);
                    }
                });
            }
        });

        $this->info(($apply ? 'Tidied' : 'Would tidy').' '.$tidied.' appointment time(s) to hours and minutes.');
        if ($restored) {
            $this->info(($apply ? 'Restored' : 'Would restore').' '.count($restored).' value(s):');
            $this->table(['Case', 'Field', 'Value', 'Emptied on'], $restored);
        } else {
            $this->info('No emptied appointment times or durations to restore.');
        }
        if (! $apply) {
            $this->comment('Nothing changed. Run again with --apply to make these changes.');
        }

        return self::SUCCESS;
    }

    /** "11:30:00" or "9:30" → "11:30" / "09:30"; null when it isn't a time. */
    private static function shortTime(string $value): ?string
    {
        return preg_match('/^\s*(\d{1,2}):(\d{2})/', $value, $m) ? sprintf('%02d:%s', $m[1], $m[2]) : null;
    }

    /**
     * The latest Activity History change to a field: ['old', 'new', 'at'], read from the stored changes or,
     * for entries saved before those were kept, from the entry's text ("Updated: Appointment time 11:30:00 → —").
     */
    private function lastChange(int $caseId, string $label): ?array
    {
        $events = DB::table('audit_events')->where('record_id', $caseId)
            ->where('action', 'like', '%'.$label.'%')->orderByDesc('created_at')->orderByDesc('id')->get();

        foreach ($events as $event) {
            $changes = $event->changes ? json_decode($event->changes, true) : null;
            if (is_array($changes)) {
                foreach ($changes as $c) {
                    if (($c['field'] ?? null) === $label && empty($c['long'])) {
                        return ['old' => (string) $c['old'], 'new' => (string) $c['new'], 'at' => $event->created_at];
                    }
                }

                continue;
            }
            if (! preg_match('/^(Updated|Saved|Restored):\s*/', $event->action, $m)) {
                continue;
            }
            foreach (explode(' · ', substr($event->action, strlen($m[0]))) as $part) {
                if (str_starts_with($part, $label.' ') && str_contains($part, ' → ')) {
                    [$old, $new] = array_map('trim', explode(' → ', substr($part, strlen($label) + 1), 2));
                    $new = preg_replace('/\s*\(emptied by an earlier save\)$/', '', $new);

                    return ['old' => $old, 'new' => $new, 'at' => $event->created_at];
                }
            }
        }

        return null;
    }
}
