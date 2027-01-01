<?php

namespace App\Http\Controllers;

use App\Models\CrmRecord;
use App\Models\User;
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

    /** The form's choices that have an equivalent in the CRM lists; anything else is saved as "Other" with its text. */
    private const ACCIDENT_TYPES = [
        'Road Traffic Accident (RTA)' => 'RTA (Road Traffic Accident)',
        'Cycling or E-Bike Accident' => 'Bicycle Injury',
        'Workplace Accident (Employer/Public Liability)' => 'Injury at Work',
        'Clinical Negligence' => 'Clinical Negligence',
        'Public Liability Claim' => 'Public Liability',
    ];

    private const EXPERT_TYPES = [
        'Orthopaedic Consultant (Spinal / Limbs)' => 'Orthopaedic Surgeon',
        'Consultant Psychiatrist' => 'Psychiatrist',
        'Clinical Psychologist' => 'Psychologist',
        'Consultant Neurologist' => 'Neurologist',
        'ENT & Audiology Specialist' => 'ENT',
        'Dental & Maxillofacial Surgeon' => 'Oral And Maxillofacial Surgeon',
        'Plastic & Reconstructive Surgeon' => 'Plastic Surgeon',
        'General Practitioner (GP)' => 'General Practitioners (GPs)',
        'Rheumatology Consultant' => 'Rheumatologist',
        'Vascular Surgery Specialist' => 'Vascular Surgeon',
        'Accident & Emergency (A&E) Consultant' => 'Emergency Medicine',
        'Life Expectancy & Actuarial Expert' => 'Life Expectancy Report',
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
            'solicitor_phone' => ['nullable', 'string', 'max:40'],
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

        $submissionId = strtolower($data['submission_id']);
        $owner = $request->user();
        $existing = $this->existingReceipt($submissionId, $owner->id);
        if ($existing) {
            return $this->receipt($existing, 200);
        }

        if ($files) {
            $this->scan(array_map(fn ($file) => $file->getPathname(), $files));
        }

        $disk = Storage::disk('local');
        for ($attempt = 1; ; $attempt++) {
            $written = [];
            try {
                $case = DB::transaction(function () use ($firm, $data, $owner, $submissionId, $files, $categories, $disk, &$written) {
                    // One submission at a time per login, so sending the form twice can't make two cases.
                    User::whereKey($owner->id)->lockForUpdate()->first();
                    if ($existing = $this->existingReceipt($submissionId, $owner->id)) {
                        return $existing;
                    }
                    // The deployment check's sample case must not use up a real case number.
                    $reference = $owner->email === self::SAMPLE_EMAIL
                        ? 'MLD-WEB-'.strtoupper($submissionId)
                        : CrmRecord::nextCaseReference('MLD');
                    $accidentType = self::ACCIDENT_TYPES[$data['claim_type']] ?? 'Other';
                    $reportType = self::EXPERT_TYPES[$data['report_type']] ?? 'Other';
                    $case = CrmRecord::create([
                        'module' => 'cases', 'reference' => $reference, 'title' => $data['client_name'],
                        'status' => 'New', 'created_by' => $owner->id,
                        'data' => [
                            'reference' => $reference, 'status' => 'New', 'stage' => 'New',
                            'instructing_party' => $firm->data['name'] ?? $firm->title,
                            'ip_reference' => $data['ip_reference_number'],
                            'file_handler' => $owner->name, 'file_handler_email' => $owner->email,
                            'file_handler_phone' => $data['solicitor_phone'] ?? null,
                            'client_name' => $data['client_name'], 'date_of_birth' => $data['client_dob'],
                            'postcode' => $data['client_postcode'], 'phone' => $data['client_phone'] ?? null,
                            'accident_type' => $accidentType,
                            'accident_type_other' => $accidentType === 'Other' ? $data['claim_type'] : null,
                            'report_type' => $reportType,
                            'report_type_other' => $reportType === 'Other' ? $data['report_type'] : null,
                            'expertise_required' => $data['report_type'],
                            'notes' => $data['further_information'] ?? null,
                            'instructions_received' => now()->toDateString(),
                            'online_instruction' => [
                                'submission_id' => $submissionId,
                                'firm_id' => $firm->id,
                                'claim_type' => $data['claim_type'],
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
                break;
            } catch (UniqueConstraintViolationException $exception) {
                // Someone else took the same case number a moment earlier: try again with the next one.
                $disk->delete($written);
                if ($attempt === 3) {
                    throw $exception;
                }
            } catch (\Throwable $exception) {
                $disk->delete($written);
                throw $exception;
            }
        }

        return $this->receipt($case, $case->wasRecentlyCreated ? 201 : 200);
    }

    protected function instructingParty(Request $request): CrmRecord
    {
        abort_unless(config('online_intake.enabled'), 404);
        $user = $request->user();
        abort_if(config('online_intake.sample_only') && $user->email !== self::SAMPLE_EMAIL, 403);
        abort_unless($user->isIp() && ! $user->portal_refused_at && $user->contact_id, 403);

        $firm = $user->firm;
        abort_unless($firm && $firm->module === 'contacts' && ($firm->data['type'] ?? null) === 'Solicitor' && ! $firm->isArchived(), 403);
        return $firm;
    }

    private function existingReceipt(string $submissionId, int $userId): ?CrmRecord
    {
        return CrmRecord::withArchived()->where('module', 'cases')
            ->where('created_by', $userId)->where('data->online_instruction->submission_id', $submissionId)->first();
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
        // Files the scanner can't look inside (password-protected, or over its limits) are refused, not passed as clean.
        $process = new Process([$scanner, '--database='.$database, '--no-summary', '--alert-encrypted=yes',
            '--alert-exceeds-max=yes', '--', ...$paths], timeout: 60);
        try {
            $process->run();
        } catch (ProcessException) {
            abort(503, 'Document scanning is temporarily unavailable.');
        }

        if ($process->getExitCode() === 1) {
            throw ValidationException::withMessages(['instruction_file' => str_contains($process->getOutput(), 'Heuristics.Encrypted')
                ? 'A document is password-protected, so it could not be checked. Remove the password and upload it again.'
                : 'A document did not pass the safety check.']);
        }
        abort_unless($process->isSuccessful(), 503, 'Document scanning is temporarily unavailable.');
    }
}
