<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The legacy importer saved diagnostic and rehab companies as "Clinic" contacts with speciality
 * "Diagnostics" / "Rehabilitation". Give them their proper directory types.
 */
return new class extends Migration
{
    private const MAP = ['Diagnostics' => 'Diagnostic Company', 'Rehabilitation' => 'Rehab Company'];

    public function up(): void
    {
        $this->retype(fn (array $data) => ($data['type'] ?? null) === 'Clinic' ? (self::MAP[$data['speciality'] ?? ''] ?? null) : null);
    }

    public function down(): void
    {
        $this->retype(fn (array $data) => in_array($data['type'] ?? null, self::MAP, true) && isset(self::MAP[$data['speciality'] ?? '']) ? 'Clinic' : null);
    }

    private function retype(callable $newType): void
    {
        DB::table('crm_records')->where('module', 'contacts')->orderBy('id')->each(function ($row) use ($newType) {
            $data = json_decode($row->data ?? '[]', true) ?: [];
            if ($type = $newType($data)) {
                $data['type'] = $type;
                DB::table('crm_records')->where('id', $row->id)->update(['data' => json_encode($data)]);
            }
        });
    }
};
