<?php

namespace App\Support;

use App\Models\CrmRecord;

/**
 * A case's stage is the old CRM's case status ("Appointment scheduled"). Staff pick the stage; the case status
 * (New / Active / Awaiting report / Completed / Archived), which the dashboard, MI reports and progress use,
 * follows from it. The list and mapping are config crm_lists.case_stages.
 */
class CaseStage
{
    /** The old CRM's case_status codes => stage. */
    public const LEGACY = [
        'new' => 'New', 'instructions_sent' => 'Instructions', 'appointment_scheduled' => 'Appointment scheduled',
        'appointment_completed' => 'Appointment completed', 'report_received' => 'Report received',
        // No "Amendment requested" status here: the old one counts as Report received (still awaiting the report).
        'amendment_requested' => 'Report received', 'report_sent' => 'Report sent', 'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    /** The journey milestone each status reaches at least (Cancelled has none: it shows as Cancelled). */
    public const PROGRESS = [
        'New' => 20, 'Instructions' => 20, 'Appointment scheduled' => 40, 'Appointment completed' => 60,
        'Report received' => 70, 'Report sent' => 80, 'Completed' => 100,
    ];

    /** @return array<string, string> stage => status */
    public static function all(): array
    {
        return config('crm_lists.case_stages', []);
    }

    /** The case status for a stage, or null when it isn't a stage. */
    public static function status(?string $stage): ?string
    {
        return self::all()[(string) $stage] ?? null;
    }

    /** A stage for a case that only has a status: the stage of the same name, else the first that leads to it. */
    public static function fromStatus(?string $status): ?string
    {
        $status = (string) $status;
        if ((self::all()[$status] ?? null) === $status) {
            return $status;
        }

        return array_search($status, self::all(), true) ?: null;
    }

    /** The stage for an old CRM case_status code. */
    public static function fromLegacy(?string $code): string
    {
        return self::LEGACY[(string) $code] ?? 'New';
    }

    /** Limit a case query to one stage. A case with no stage yet counts as the stage of the same name as its status. */
    public static function filter(\Illuminate\Database\Eloquent\Builder $query, string $stage): void
    {
        $query->where(fn ($q) => $q->where('data->stage', $stage)
            ->orWhere(fn ($q) => $q->whereNull('data->stage')->where('status', $stage)));
    }

    /**
     * Cases waiting for an appointment, for the bell, the dashboard and the MI report alike: new or active,
     * without those already booked (their status is Active too).
     */
    public static function awaitingAppointment(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereIn('status', ['New', 'Active'])->where(fn ($q) => $q->whereNull('data->stage')->orWhere('data->stage', '!=', 'Appointment scheduled'));
    }

    /** The case's stage, or the stage its status stands for when it has none yet. */
    public static function of(CrmRecord $case): ?string
    {
        return ($case->data['stage'] ?? '') ?: self::fromStatus($case->status);
    }

    public static function progressFloor(CrmRecord $case): int
    {
        return self::PROGRESS[self::of($case)] ?? 0;
    }

    public static function isCancelled(CrmRecord $case): bool
    {
        return self::of($case) === 'Cancelled';
    }

    /** What to show for a case: its stage, or its status when it has none yet. */
    public static function label(CrmRecord $case): string
    {
        return ($case->data['stage'] ?? '') ?: ($case->status ?? 'New');
    }
}
