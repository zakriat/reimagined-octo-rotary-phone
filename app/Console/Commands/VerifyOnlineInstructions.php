<?php

namespace App\Console\Commands;

use App\Http\Controllers\OnlineInstructionsController;
use App\Models\CrmRecord;
use App\Models\User;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class VerifyOnlineInstructions extends Command
{
    protected $signature = 'crm:verify-online-intake';

    protected $description = 'Verify production intake with a dedicated fictional instruction and two sample PDFs';

    public function handle(): int
    {
        if (! config('online_intake.enabled') || ! config('online_intake.sample_only')) {
            $this->error('Enable sample-only intake before running this verification.');
            return self::FAILURE;
        }

        $origin = rtrim(config('app.url'), '/');
        if (! str_starts_with($origin, 'https://')) {
            $this->error('The deployed CRM must have its HTTPS APP_URL configured.');
            return self::FAILURE;
        }

        $email = OnlineInstructionsController::SAMPLE_EMAIL;
        $password = Str::random(64);
        $account = null;

        try {
            $account = DB::transaction(function () use ($email, $password) {
                $account = User::where('email', $email)->first();
                if ($account) {
                    if (! $account->isIp() || $account->portal_scope !== 'own' ||
                        $account->firm?->reference !== 'MLD-ONLINE-INTAKE-TEST-FIRM') {
                        throw new RuntimeException('The test address already belongs to a different account.');
                    }
                    $account->update(['password' => $password, 'active' => true]);
                    return $account;
                }

                $administrator = User::where('role', 'admin')->where('active', true)->firstOrFail();
                $firm = CrmRecord::create([
                    'module' => 'contacts', 'reference' => 'MLD-ONLINE-INTAKE-TEST-FIRM',
                    'title' => 'ML Doctors Sample-Only Test Firm', 'status' => 'Active',
                    'created_by' => $administrator->id,
                    'data' => ['type' => 'Solicitor', 'name' => 'ML Doctors Sample-Only Test Firm'],
                ]);

                return User::create([
                    'name' => 'ML Doctors Sample File Handler', 'email' => $email, 'password' => $password,
                    'role' => 'client', 'portal_type' => 'ip_handler', 'portal_scope' => 'own',
                    'contact_id' => $firm->id, 'active' => true,
                ]);
            });

            $client = Http::withOptions(['cookies' => new CookieJar, 'allow_redirects' => false])
                ->timeout(120);
            $client->post($origin.'/login', [
                '_token' => $this->csrf($client->get($origin.'/login')),
                'email' => $email, 'password' => $password,
            ])->redirect() || throw new RuntimeException('Sample account authentication failed.');

            $page = $client->get($origin.'/online-instructions');
            $token = $this->csrf($page);
            if (! preg_match('/name="submission_id" value="([a-f0-9-]{36})"/i', $page->body(), $match)) {
                throw new RuntimeException('The signed-in intake form did not render.');
            }

            $statement = $this->pdf('Sample Letter of Instruction');
            $medical = $this->pdf('Sample Medical Records');
            $receipt = $client->acceptJson()
                ->attach('instruction_file[0]', $statement, 'sample-instruction.pdf', ['Content-Type' => 'application/pdf'])
                ->attach('instruction_file[1]', $medical, 'sample-medical-records.pdf', ['Content-Type' => 'application/pdf'])
                ->post($origin.'/online-instructions', [
                    '_token' => $token, 'submission_id' => $match[1],
                    'ip_reference_number' => 'MLD-SAMPLE-ONLINE-INTAKE',
                    'client_name' => 'ML Doctors Sample Claimant', 'client_dob' => '1980-06-15',
                    'client_postcode' => 'M8 8RE', 'claim_type' => 'Road Traffic Accident (RTA)',
                    'report_type' => 'Orthopaedic report', 'electronic_signature' => $account->name,
                    'agree_terms' => 'on', 'agree_data_protection' => 'on',
                    'document_category[0]' => 'Letter of Instruction', 'document_category[1]' => 'Medical Records',
                ]);

            if ($receipt->status() !== 201) {
                throw new RuntimeException('Sample submission did not produce a receipt. HTTP '.$receipt->status());
            }

            $case = CrmRecord::where('module', 'cases')->where('created_by', $account->id)
                ->where('reference', $receipt->json('reference'))->where('status', 'New')->sole();
            $documents = DB::table('documents')->where('case_id', $case->id)->orderBy('id')->get();
            $files = [$statement, $medical];
            if ($documents->count() !== count($files)) {
                throw new RuntimeException('Expected two attachments on the new instruction.');
            }

            foreach ($documents as $index => $document) {
                $path = $origin.'/documents/'.$document->id;
                if (Storage::disk('local')->get($document->path) !== $files[$index]
                    || ! in_array($client->get($path)->status(), [403, 404], true)
                    || ! in_array(Http::withoutRedirecting()->get($path)->status(), [302, 401, 403], true)) {
                    throw new RuntimeException('A document failed private storage or download authorization checks.');
                }
            }

            $this->info('New Instructions reference: '.$case->reference);
            $this->info('Staff case URL: '.$origin.'/records/cases/'.$case->id);
            $this->info('Staff document IDs: '.$documents->pluck('id')->implode(', '));
            $this->info('Both PDFs were scanned, stored intact and blocked for the sample account and anonymous visitors.');
            return self::SUCCESS;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        } finally {
            if ($account) {
                $account->update(['active' => false]);
                DB::table('sessions')->where('user_id', $account->id)->delete();
            }
        }
    }

    private function csrf(Response $response): string
    {
        if (! $response->ok() || ! preg_match('/name="_token" value="([^"]+)"/', $response->body(), $match)) {
            throw new RuntimeException('Could not read the deployed form. HTTP '.$response->status());
        }
        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5);
    }

    private function pdf(string $label): string
    {
        $contents = 'BT /F1 18 Tf 60 710 Td ('.$label.' - fictional fixture) Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($contents)." >>\nstream\n".$contents."\nendstream",
        ];
        $pdf = "%PDF-1.4\n%".str_repeat("X", 1200)."\n";
        $table = "xref\n0 6\n0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $table .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        return $pdf.$table."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
