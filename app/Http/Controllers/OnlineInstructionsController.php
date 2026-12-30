<?php

namespace App\Http\Controllers;

use App\Models\CrmRecord;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\RuntimeException as ProcessException;
use Symfony\Component\Process\Process;

class OnlineInstructionsController extends Controller
{
    public const SAMPLE_EMAIL = 'online-intake-test@example.invalid';

    private const REPORT_TYPES = [
        'condition-and-prognosis' => 'Condition & Prognosis Report',
        'causation-and-apportionment' => 'Causation & Apportionment Report',
        'breach-of-duty-and-causation' => 'Breach of Duty & Causation Report',
        'records-only-desktop' => 'Records-Only Desktop Report',
    ];

    public function show(Request $request)
    {
        $firm = $this->instructingParty($request);

        $reportType = $request->query('report_type');
        $selectedReportType = is_string($reportType) ? (self::REPORT_TYPES[$reportType] ?? null) : null;

        return response()->view('online-instructions', [
            'firm' => $firm,
            'reportTypes' => self::REPORT_TYPES,
            'selectedReportType' => $selectedReportType,
            'submissionId' => (string) Str::uuid(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $firm = $this->instructingParty($request);
        $data = $request->validate([
            'submission_id' => ['required', 'uuid'],
            'ip_reference_number' => ['required', 'string', 'max:255'],
            'client_name' => ['required', 'string', 'max:255'],
            'client_dob' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'client_postcode' => ['required', 'string', 'max:16'],
            'client_phone' => ['nullable', 'string', 'max:40'],
            'claim_type' => ['required', 'string', 'max:255'],
            'report_type' => ['required', 'string', 'max:255'],
            'interpreter_required' => ['nullable', 'string', 'max:30'],
            'access_needs' => ['nullable', 'string', 'max:255'],
            'further_information' => ['nullable', 'string', 'max:10000'],
            'electronic_signature' => ['required', 'string', 'max:255'],
            'agree_terms' => ['accepted'],
            'agree_data_protection' => ['accepted'],
            'instruction_file' => ['nullable', 'array', 'list', 'max:5'],
            'instruction_file.*' => ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'min:1', 'max:10240'],
            'document_category' => ['nullable', 'array', 'list', 'max:5'],
            'document_category.*' => ['required', 'string', 'max:100'],
        ]);
        $files = $request->file('instruction_file', []);
        $categories = $data['document_category'] ?? [];
        if (count($files) !== count($categories) ||
            array_sum(array_map(fn ($file) => $file->getSize(), $files)) > 20 * 1024 * 1024) {
            throw ValidationException::withMessages(['instruction_file' => 'Choose a category for each PDF and keep the total at or below 20 MB.']);
        }
        if ($request->user()->email === self::SAMPLE_EMAIL) {
            abort_unless($data['client_name'] === 'ML Doctors Sample Claimant' &&
                $data['ip_reference_number'] === 'MLD-SAMPLE-ONLINE-INTAKE', 403);
        }

        $reference = 'MLD-WEB-'.strtoupper($data['submission_id']);
        $owner = $request->user();
        $existing = $this->existingReceipt($reference, $owner->id);
        if ($existing) {
            return $this->receipt($existing, 200);
        }

        if ($files) {
            $this->scan(array_map(fn ($file) => $file->getPathname(), $files));
        }

        $written = [];
        $disk = Storage::disk('local');
        try {
            $case = DB::transaction(function () use ($firm, $data, $owner, $reference, $files, $categories, $disk, &$written) {
                $case = CrmRecord::create([
                    'module' => 'cases', 'reference' => $reference, 'title' => $data['client_name'],
                    'status' => 'New', 'created_by' => $owner->id,
                    'data' => [
                        'reference' => $reference, 'status' => 'New', 'stage' => 'New',
                        'instructing_party' => $firm->data['name'] ?? $firm->title,
                        'ip_reference' => $data['ip_reference_number'],
                        'file_handler' => $owner->name, 'file_handler_email' => $owner->email,
                        'client_name' => $data['client_name'], 'date_of_birth' => $data['client_dob'],
                        'postcode' => $data['client_postcode'], 'phone' => $data['client_phone'] ?? null,
                        'accident_type_other' => $data['claim_type'], 'accident_type' => 'Other',
                        'report_type_other' => $data['report_type'], 'report_type' => 'Other',
                        'expertise_required' => $data['report_type'],
                        'notes' => $data['further_information'] ?? null,
                        'instructions_received' => now()->toDateString(),
                        'online_instruction' => [
                            'firm_id' => $firm->id,
                            'interpreter_required' => $data['interpreter_required'] ?? null,
                            'access_needs' => $data['access_needs'] ?? null,
                            'electronic_signature' => $data['electronic_signature'],
                            'declarations_accepted_at' => now()->toIso8601String(),
                        ],
                    ],
                ]);
                foreach ($files as $index => $file) {
                    $path = 'case-documents/'.Str::uuid().'.pdf';
                    $written[] = $path;
                    if (! $disk->putFileAs('case-documents', $file, basename($path))) {
                        throw new \RuntimeException('Private document storage failed.');
                    }
                    $category = match ($categories[$index]) {
                        'Letter of Instruction' => 'Instruction Letter from IP',
                        'Medical Records' => 'Medical Records',
                        default => 'Other',
                    };
                    DB::table('documents')->insert([
                        'case_id' => $case->id, 'user_id' => $owner->id, 'path' => $path,
                        'name' => Str::limit(preg_replace('/[^A-Za-z0-9._ -]/', '_', $file->getClientOriginalName()), 150, ''),
                        'category' => $category, 'category_other' => $category === 'Other' ? $categories[$index] : null,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                DB::table('audit_events')->insert([
                    'user_id' => $owner->id, 'record_id' => $case->id,
                    'action' => 'Submitted online instruction', 'created_at' => now(),
                ]);
                return $case;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $disk->delete($written);
            $existing = $this->existingReceipt($reference, $owner->id);
            if ($existing) {
                return $this->receipt($existing, 200);
            }
            throw $exception;
        } catch (\Throwable $exception) {
            $disk->delete($written);
            throw $exception;
        }

        return $this->receipt($case, 201);
    }

    private function instructingParty(Request $request): CrmRecord
    {
        abort_unless(config('online_intake.enabled'), 404);
        $user = $request->user();
        abort_if(config('online_intake.sample_only') && $user->email !== self::SAMPLE_EMAIL, 403);
        abort_unless($user->isIp() && ! $user->portal_refused_at && $user->contact_id, 403);

        $firm = $user->firm;
        abort_unless($firm && $firm->module === 'contacts' && ! $firm->isArchived(), 403);
        return $firm;
    }

    private function existingReceipt(string $reference, int $userId): ?CrmRecord
    {
        return CrmRecord::withArchived()->where('module', 'cases')->where('reference', $reference)
            ->where('created_by', $userId)->first();
    }

    private function receipt(CrmRecord $case, int $status)
    {
        return response()->json(['reference' => $case->reference], $status)
            ->header('Cache-Control', 'private, no-store');
    }

    private function scan(array $paths): void
    {
        $scanner = config('online_intake.scanner');
        abort_unless(is_string($scanner) && is_executable($scanner), 503, 'Document scanning is temporarily unavailable.');
        $database = config('online_intake.signatures');
        $daily = array_filter([
            is_file($database.'/daily.cvd') ? filemtime($database.'/daily.cvd') : false,
            is_file($database.'/daily.cld') ? filemtime($database.'/daily.cld') : false,
        ]);
        abort_unless($daily && max($daily) > now()->subDays(7)->timestamp, 503, 'Document scanning is temporarily unavailable.');
        $process = new Process([$scanner, '--database='.$database, '--no-summary', '--', ...$paths], timeout: 60);
        try {
            $process->run();
        } catch (ProcessException) {
            abort(503, 'Document scanning is temporarily unavailable.');
        }

        if ($process->getExitCode() === 1) {
            throw ValidationException::withMessages(['instruction_file' => 'A document did not pass the safety check.']);
        }
        abort_unless($process->isSuccessful(), 503, 'Document scanning is temporarily unavailable.');
    }
}
