<?php

namespace App\Console\Commands;

use App\Models\CrmRecord;
use App\Support\KindRecords;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** One-off: turns RX… / DX… cases into Rehab/RX and Diagnostic records (see App\Support\KindRecords). Safe to run again. */
class ConvertRxDxCases extends Command
{
    protected $signature = 'crm:convert-rx-dx {--dry-run : Show what would change, then roll everything back}';

    protected $description = 'Turn RX/DX cases into Rehab/RX and Diagnostic records, moving their documents, notes and appointments';

    public function handle(): int
    {
        $cases = CrmRecord::withArchived()->where('module', 'cases')
            ->where(fn ($q) => $q->where('reference', 'like', 'RX%')->orWhere('reference', 'like', 'DX%'))
            ->orderBy('reference')->get()
            ->filter(fn (CrmRecord $c) => KindRecords::moduleFor($c->reference));

        DB::beginTransaction();
        try {
            foreach ($cases as $case) {
                $docs = DB::table('documents')->where('case_id', $case->id)->count();
                $record = KindRecords::convert($case);
                $this->line(sprintf('%s → %s #%d (%d document(s))', $record->reference, $record->module, $record->id, $docs));
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $this->option('dry-run') ? DB::rollBack() : DB::commit();
        $this->info(($this->option('dry-run') ? 'Would convert ' : 'Converted ').$cases->count().' RX/DX case(s).');

        return self::SUCCESS;
    }
}
