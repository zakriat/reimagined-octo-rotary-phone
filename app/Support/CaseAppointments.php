<?php

namespace App\Support;

use App\Models\CrmRecord;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Appointment history for a case (reschedules and re-examinations).
 *
 * The case's Expert Assignment fields always describe the CURRENT appointment. Every appointment
 * (including earlier ones) is also kept as an `appointments` record linked to the case, so the
 * history survives a reschedule. The case remembers which record is current in data.current_appointment_id.
 */
class CaseAppointments
{
    /** Case field => appointment record field. */
    public const FIELDS = [
        'expert' => 'expert',
        'appointment_date' => 'appointment_date',
        'appointment_time' => 'appointment_time',
        'appointment_duration' => 'appointment_duration',
        'appointment_status' => 'appointment_status',
        'venue_type' => 'venue_type',
        'venue_name' => 'venue_name',
        'venue_phone' => 'venue_phone',
        'venue_address' => 'venue_address',
        'expert_special_instructions' => 'special_instructions',
    ];

    public const KINDS = ['reschedule' => 'Reschedule', 're-examination' => 'Re-examination'];

    /** @return Collection<int, CrmRecord> newest first */
    public static function history(CrmRecord $case): Collection
    {
        return CrmRecord::where('module', 'appointments')->where('case_id', $case->id)
            ->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    /** The record that matches the case's current appointment, if there is one. */
    public static function current(CrmRecord $case, ?Collection $history = null): ?CrmRecord
    {
        $history ??= self::history($case);
        $id = $case->data['current_appointment_id'] ?? null;

        return ($id ? $history->firstWhere('id', $id) : null) ?? $history->first();
    }

    /**
     * Book a reschedule or re-examination. The current appointment is kept in the history
     * (marked "Rescheduled" for a reschedule) and the new one becomes the case's current appointment.
     */
    public static function book(CrmRecord $case, string $kind, array $input, int $userId): CrmRecord
    {
        return DB::transaction(function () use ($case, $kind, $input, $userId) {
            $case->refresh();
            $previous = self::recordCurrent($case, $userId);
            if ($previous && $kind === 'reschedule') {
                $previous->status = 'Rescheduled';
                $previous->data = array_merge($previous->data ?? [], ['appointment_status' => 'Rescheduled']);
                $previous->save();
            }

            $fields = [];
            foreach (self::FIELDS as $caseKey => $recordKey) {
                $fields[$recordKey] = $input[$caseKey] ?? null;
            }
            $fields['appointment_status'] = 'Scheduled';
            $new = CrmRecord::create([
                'module' => 'appointments',
                'case_id' => $case->id,
                'title' => $input['expert'] ?: 'Appointment',
                'status' => 'Scheduled',
                'data' => array_merge(array_filter($fields, fn ($v) => $v !== null && $v !== ''), [
                    'kind' => self::KINDS[$kind],
                    'reason' => $input['reason'],
                    'replaces_id' => $previous?->id,
                    'starts_at' => $input['appointment_date'].'T'.$input['appointment_time'],
                    'expert' => $input['expert'] ?? null,
                ]),
                'created_by' => $userId,
            ]);

            // The case's Expert Assignment fields now show the new appointment.
            $data = $case->data ?? [];
            foreach (self::FIELDS as $caseKey => $recordKey) {
                $data[$caseKey] = $input[$caseKey] ?? null;
            }
            $data['appointment_status'] = '';
            $data['current_appointment_id'] = $new->id;
            $case->data = $data;
            $case->save();

            return $new;
        });
    }

    /**
     * Make sure the case's current appointment exists as a record before it is replaced:
     * the record the case points to, an older (e.g. imported) record for the case, or a new "Initial" one.
     */
    private static function recordCurrent(CrmRecord $case, int $userId): ?CrmRecord
    {
        $data = $case->data ?? [];
        $hasCaseAppointment = trim((string) ($data['appointment_date'] ?? '')) !== '';
        $record = self::current($case);

        if (! $record && ! $hasCaseAppointment) {
            return null;
        }

        $fields = [];
        foreach (self::FIELDS as $caseKey => $recordKey) {
            if (($data[$caseKey] ?? '') !== '' && ($data[$caseKey] ?? null) !== null) {
                $fields[$recordKey] = $data[$caseKey];
            }
        }
        // "Reschedule" / "Re-examination" in the status list are actions, not statuses.
        if (in_array($fields['appointment_status'] ?? null, self::KINDS, true)) {
            unset($fields['appointment_status']);
        }
        if ($hasCaseAppointment) {
            $fields['starts_at'] = $data['appointment_date'].(! empty($data['appointment_time']) ? 'T'.$data['appointment_time'] : '');
        }

        if (! $record) {
            $record = CrmRecord::create([
                'module' => 'appointments', 'case_id' => $case->id, 'title' => ($data['expert'] ?? '') ?: 'Appointment',
                'status' => 'Scheduled', 'data' => $fields + ['kind' => 'Initial'], 'created_by' => $userId,
            ]);
        } elseif ($hasCaseAppointment) {
            // The case fields are the latest word on the current appointment (staff edit them on the Expert tab).
            $record->data = array_merge($record->data ?? [], $fields, ['kind' => $record->data['kind'] ?? 'Initial']);
            $record->save();
        }

        return $record;
    }

    /** Everything the history list shows for one appointment. */
    public static function row(CrmRecord $appt): array
    {
        $d = $appt->data ?? [];
        $when = null;
        $date = $d['appointment_date'] ?? null;
        $time = $d['appointment_time'] ?? null;
        if (! $date && ! empty($d['starts_at'])) {
            [$date, $time] = array_pad(explode('T', str_replace(' ', 'T', $d['starts_at']), 2), 2, null);
        }
        try {
            $when = $date ? \Carbon\Carbon::parse($date) : null;
        } catch (\Throwable) {
            $when = null;
        }

        return [
            'id' => $appt->id,
            'kind' => $d['kind'] ?? 'Initial',
            'status' => ($d['appointment_status'] ?? '') ?: ($appt->status ?? 'Scheduled'),
            'date' => $when ? $when->format('D d M Y') : 'Date not set',
            'time' => $time ? substr((string) $time, 0, 5) : null,
            'duration' => $d['appointment_duration'] ?? null,
            'expert' => ($d['expert'] ?? '') ?: ($appt->title !== 'Appointment' ? $appt->title : null),
            'venue' => ($d['venue_name'] ?? '') ?: ($d['location'] ?? null),
            'address' => $d['venue_address'] ?? null,
            'reason' => $d['reason'] ?? null,
            'booked' => $appt->created_at?->format('d/m/Y H:i'),
        ];
    }
}
