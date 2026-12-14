<?php

namespace App\Support;

use App\Models\CrmRecord;
use Illuminate\Support\Facades\DB;

/**
 * RX… and DX… cases are Rehab/RX and Diagnostic records of their own (module rehab / diagnostics),
 * like in the old CRM, not medical cases. The old CRM kept them in its cases table, so the first
 * import made each one a case plus a rehab/diagnostic referral; convert() merges the two into one record.
 */
class KindRecords
{
    /** 'rehab' for RX…, 'diagnostics' for DX…, null otherwise. */
    public static function moduleFor(?string $reference): ?string
    {
        return ['rehab' => 'rehab', 'diagnostic' => 'diagnostics'][CrmRecord::caseKind($reference)] ?? null;
    }

    /** A case status as a Rehab/RX or Diagnostic status (an archived case is a cancelled one). */
    public static function status(?string $caseStatus): string
    {
        return $caseStatus === 'Archived' ? 'Cancelled' : ($caseStatus ?: 'New');
    }

    /**
     * Fills the Rehab/RX or Diagnostic form fields from the case fields when they are empty, and keeps the
     * case fields too (prior-case matching and the lists read them).
     */
    public static function fill(array $data, string $module): array
    {
        $from = $module === 'rehab'
            ? ['provider' => 'rehab_company', 'rehab_treatment' => 'rehab_treatment_type', 'sessions' => 'rehab_sessions', 'mobile' => 'phone', 'address_line_1' => 'address']
            : ['provider' => 'diag_company', 'diagnostic_type' => 'diag_list', 'mobile' => 'phone', 'address' => 'address'];
        foreach ($from as $field => $caseField) {
            if (blank($data[$field] ?? null) && filled($data[$caseField] ?? null)) {
                $data[$field] = $data[$caseField];
            }
        }
        unset($data['case_id']);

        return $data;
    }

    /** Merge an RX/DX case and its referral into one Rehab/RX or Diagnostic record; returns that record. */
    public static function convert(CrmRecord $case): CrmRecord
    {
        $module = self::moduleFor($case->reference);
        if ($case->module !== 'cases' || ! $module) {
            return $case;
        }

        return DB::transaction(function () use ($case, $module) {
            $reference = $case->reference;
            $target = CrmRecord::withArchived()->where('module', $module)->where('case_id', $case->id)->orderBy('id')->first()
                ?? new CrmRecord(['module' => $module, 'created_by' => $case->created_by]);

            // Referral details win over the case's copies; empty values never wipe anything.
            $data = $case->data ?? [];
            foreach ($target->data ?? [] as $key => $value) {
                if (! blank($value)) {
                    $data[$key] = $value;
                }
            }
            $data = self::fill($data, $module);
            $data['reference'] = $reference;
            $status = self::status($case->status);
            $data['status'] = $status;

            // The reference is unique: free it on the case first.
            $case->forceFill(['reference' => null])->saveQuietly();

            $target->forceFill([
                'module' => $module,
                'reference' => $reference,
                'case_id' => null,
                'title' => $case->title,
                'status' => $status,
                'data' => $data,
                'amount_minor' => $target->amount_minor ?: $case->amount_minor,
                'due_date' => $target->due_date ?? $case->due_date,
                'created_by' => $case->created_by,
                'archived_at' => $case->archived_at,
                'archived_by' => $case->archived_by,
            ]);
            $target->created_at = $case->created_at;
            $target->save();

            CrmRecord::withArchived()->where('case_id', $case->id)->whereKeyNot($target->id)->update(['case_id' => $target->id]);
            foreach (['documents', 'case_notes', 'case_access', 'case_messages', 'time_entries'] as $table) {
                DB::table($table)->where('case_id', $case->id)->update(['case_id' => $target->id]);
            }
            DB::table('audit_events')->where('record_id', $case->id)->update(['record_id' => $target->id]);
            $case->delete();

            return $target;
        });
    }
}
