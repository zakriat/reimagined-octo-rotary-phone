<?php

namespace App\Services;

use App\Models\CrmRecord;
use App\Models\XeroConnection;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use League\OAuth2\Client\Provider\GenericProvider;
use RuntimeException;
use XeroAPI\XeroPHP\Api\AccountingApi;
use XeroAPI\XeroPHP\ApiException;
use XeroAPI\XeroPHP\Configuration;
use Illuminate\Support\Collection;
use XeroAPI\XeroPHP\Models\Accounting\Account;
use XeroAPI\XeroPHP\Models\Accounting\Address;
use XeroAPI\XeroPHP\Models\Accounting\Contact;
use XeroAPI\XeroPHP\Models\Accounting\Contacts;
use XeroAPI\XeroPHP\Models\Accounting\Invoice;
use XeroAPI\XeroPHP\Models\Accounting\Invoices;
use XeroAPI\XeroPHP\Models\Accounting\LineAmountTypes;
use XeroAPI\XeroPHP\Models\Accounting\LineItem;
use XeroAPI\XeroPHP\Models\Accounting\Payment;
use XeroAPI\XeroPHP\Models\Accounting\Phone;
use XeroAPI\XeroPHP\Models\Accounting\RequestEmpty;

class XeroService
{
    private const AUTH_URL = 'https://login.xero.com/identity/connect/authorize';
    private const TOKEN_URL = 'https://identity.xero.com/connect/token';
    private const CONNECTIONS_URL = 'https://api.xero.com/connections';

    public function isDemo(): bool
    {
        return config('services.xero.mode') === 'demo';
    }

    public function isConfigured(): bool
    {
        if ($this->isDemo()) {
            return true;
        }

        return filled(config('services.xero.client_id'))
            && filled(config('services.xero.client_secret'))
            && filled(config('services.xero.redirect_uri'));
    }

    public function oauthProvider(): GenericProvider
    {
        return new GenericProvider([
            'clientId' => (string) config('services.xero.client_id'),
            'clientSecret' => (string) config('services.xero.client_secret'),
            'redirectUri' => (string) config('services.xero.redirect_uri'),
            'urlAuthorize' => self::AUTH_URL,
            'urlAccessToken' => self::TOKEN_URL,
            'urlResourceOwnerDetails' => 'https://api.xero.com/api.xro/2.0/Organisation',
        ]);
    }

    public function authorizeUrl(string $state): string
    {
        if ($this->isDemo()) {
            return url('/xero/callback?'.http_build_query([
                'code' => 'demo-xero-auth-code',
                'state' => $state,
            ]));
        }

        return $this->oauthProvider()->getAuthorizationUrl([
            'scope' => (string) config('services.xero.scopes'),
            'state' => $state,
        ]);
    }

    public function exchangeCode(string $code, int $userId): XeroConnection
    {
        if ($this->isDemo()) {
            return XeroConnection::updateOrCreate(
                ['tenant_id' => 'demo-xero-uk-001'],
                [
                    'tenant_name' => 'Demo Company (UK) · Xero Sandbox',
                    'access_token' => 'demo-access-token-'.now()->timestamp,
                    'refresh_token' => 'demo-refresh-token-'.now()->timestamp,
                    'expires_at' => now()->addMinutes(30),
                    'connected_by' => $userId,
                    'last_error' => null,
                ]
            );
        }

        $token = $this->oauthProvider()->getAccessToken('authorization_code', ['code' => $code]);
        $accessToken = (string) $token->getToken();
        $refreshToken = (string) $token->getRefreshToken();
        $expiresAt = $token->getExpires()
            ? now()->setTimestamp((int) $token->getExpires())->subSeconds(60)
            : now()->addMinutes(29);

        if ($accessToken === '' || $refreshToken === '') {
            throw new RuntimeException('Incomplete token payload returned by Xero.');
        }

        $connectionsResponse = Http::timeout(15)
            ->withToken($accessToken)
            ->get(self::CONNECTIONS_URL);

        if (! $connectionsResponse->successful()) {
            throw new RuntimeException('Unable to retrieve connected Xero organisations.');
        }

        $tenants = $connectionsResponse->json();
        $tenant = is_array($tenants) ? ($tenants[0] ?? null) : null;
        if (! $tenant || empty($tenant['tenantId'])) {
            throw new RuntimeException('No Xero organisation was authorised.');
        }

        return XeroConnection::updateOrCreate(
            ['tenant_id' => (string) $tenant['tenantId']],
            [
                'tenant_name' => $tenant['tenantName'] ?? 'Xero Organisation',
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken,
                'expires_at' => $expiresAt,
                'connected_by' => $userId,
                'last_error' => null,
            ]
        );
    }

    public function validConnection(): ?XeroConnection
    {
        $conn = XeroConnection::latest('id')->first();
        if (! $conn) {
            return null;
        }

        if ($conn->expires_at && $conn->expires_at->isFuture()) {
            return $conn;
        }

        if ($this->isDemo()) {
            $conn->update([
                'access_token' => 'demo-access-token-'.now()->timestamp,
                'expires_at' => now()->addMinutes(30),
                'last_error' => null,
            ]);

            return $conn->fresh();
        }

        return DB::transaction(function () use ($conn) {
            $locked = XeroConnection::whereKey($conn->id)->lockForUpdate()->first();
            if (! $locked) {
                return null;
            }
            if ($locked->expires_at && $locked->expires_at->isFuture()) {
                return $locked;
            }

            try {
                $newToken = $this->oauthProvider()->getAccessToken('refresh_token', [
                    'refresh_token' => $locked->refresh_token,
                ]);
            } catch (\Throwable $e) {
                $locked->update(['last_error' => 'Token refresh failed; please reconnect Xero.']);
                throw new RuntimeException('Xero token refresh failed; please reconnect.');
            }

            $locked->update([
                'access_token' => (string) $newToken->getToken(),
                'refresh_token' => (string) ($newToken->getRefreshToken() ?: $locked->refresh_token),
                'expires_at' => $newToken->getExpires()
                    ? now()->setTimestamp((int) $newToken->getExpires())->subSeconds(60)
                    : now()->addMinutes(29),
                'last_error' => null,
            ]);

            return $locked->fresh();
        });
    }

    /** @var callable|null Guzzle handler override (used by tests to capture API calls). */
    private $httpHandler = null;

    public function withHttpHandler(callable $handler): static
    {
        $this->httpHandler = $handler;

        return $this;
    }

    public function accountingApi(XeroConnection $conn): AccountingApi
    {
        $config = Configuration::getDefaultConfiguration()->setAccessToken($conn->access_token);
        $options = ['timeout' => 15];
        if ($this->httpHandler) {
            $options['handler'] = $this->httpHandler;
        }

        return new AccountingApi(new GuzzleClient($options), $config);
    }

    public function isLinked(CrmRecord $inv): bool
    {
        return ! empty($inv->data['xero_invoice_id']);
    }

    /**
     * The Xero status the invoice should have, given its CRM status and what Xero already holds.
     * Xero never lets an approved invoice go back to draft, and only drafts can be deleted.
     */
    private function targetXeroStatus(CrmRecord $inv): string
    {
        $current = strtoupper((string) ($inv->data['xero_status'] ?? ''));

        return match ($inv->status) {
            'Draft' => in_array($current, ['AUTHORISED', 'PAID'], true) ? Invoice::STATUS_AUTHORISED : Invoice::STATUS_DRAFT,
            'Void' => in_array($current, ['', 'DRAFT', 'SUBMITTED'], true) ? Invoice::STATUS_DELETED : Invoice::STATUS_VOIDED,
            default => Invoice::STATUS_AUTHORISED,
        };
    }

    private function buildInvoice(CrmRecord $inv, string $status, ?array $contact = null, ?string $taxType = null): Invoice
    {
        if (in_array($status, [Invoice::STATUS_VOIDED, Invoice::STATUS_DELETED], true)) {
            return (new Invoice)
                ->setInvoiceId($inv->data['xero_invoice_id'])
                ->setStatus($status);
        }

        $hasExVat = isset($inv->data['fee_ex_vat']) && is_numeric($inv->data['fee_ex_vat']);
        $unitAmount = $hasExVat
            ? round((float) $inv->data['fee_ex_vat'], 2)
            : round(($inv->amount_minor ?? 0) / 100, 2);

        // Always reference the Xero contact by its ID, so name variations never create duplicates.
        $contact = (new Contact)->setContactId($contact['id'] ?? null);

        $lineItem = (new LineItem)
            ->setDescription($inv->data['description'] ?? $inv->title ?: 'Medico-legal services')
            ->setQuantity(1.0)
            ->setUnitAmount($unitAmount)
            ->setAccountCode($inv->data['account_code'] ?? '200');
        if ($taxType !== null) {
            $lineItem->setTaxType($taxType);
        }

        $invoice = (new Invoice)
            ->setType(Invoice::TYPE_ACCREC)
            ->setContact($contact)
            ->setDate(new \DateTime($inv->data['invoice_date'] ?? ($inv->created_at ?? now())->toDateString()))
            ->setDueDate(new \DateTime(($inv->due_date ?? now()->addDays(30))->toDateString()))
            ->setInvoiceNumber($inv->reference ?: ('MLD-INV-'.$inv->id))
            ->setReference($inv->data['xero_ref'] ?? $inv->reference ?: ('MLD-INV-'.$inv->id))
            ->setStatus($status)
            ->setLineAmountTypes($hasExVat ? LineAmountTypes::EXCLUSIVE : LineAmountTypes::INCLUSIVE)
            ->setLineItems([$lineItem]);

        if ($this->isLinked($inv)) {
            $invoice->setInvoiceId($inv->data['xero_invoice_id']);
        }

        return $invoice;
    }

    private function apiErrorMessage(\Throwable $e): string
    {
        if ($e instanceof ApiException) {
            $body = json_decode((string) $e->getResponseBody(), true);

            return $body['Elements'][0]['ValidationErrors'][0]['Message']
                ?? $body['Message']
                ?? $body['Detail']
                ?? ('HTTP '.$e->getCode());
        }

        return $e->getMessage() ?: 'Could not reach Xero.';
    }

    private function recordInvoiceError(XeroConnection $conn, CrmRecord $inv, string $action, string $message): void
    {
        $conn->update(['last_error' => 'Invoice #'.$inv->id.' '.$action.' failed: '.$message]);
        $inv->data = array_merge($inv->data ?? [], [
            'xero_error' => $action.' failed: '.$message,
            'xero_error_at' => now()->format('d M Y H:i'),
        ]);
        $inv->save();
    }

    /** @var array<string, array{id: string, name: string, email: ?string}> Contacts resolved during this request. */
    private array $contactCache = [];

    private function normaliseName(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }

    /** The CRM directory entry (Master directories) for the instructing party, if there is one. */
    public function crmContactFor(string $name): ?CrmRecord
    {
        $key = $this->normaliseName($name);
        if ($key === '') {
            return null;
        }

        // An archived IP is still the customer on its existing invoices.
        return CrmRecord::withArchived()->where('module', 'contacts')
            ->whereRaw('LOWER(TRIM(title)) = ?', [$key])
            ->orderByRaw('archived_at IS NOT NULL')
            ->orderBy('id')
            ->first();
    }

    /** Who Xero will email the invoice to, as far as the CRM knows. */
    public function recipientEmail(CrmRecord $inv): ?string
    {
        return ($inv->data['xero_contact_email'] ?? null)
            ?: (trim((string) ($inv->data['contact_email'] ?? '')) ?: null)
            ?: ($this->crmContactFor((string) ($inv->data['instructing_party'] ?? ''))?->data['email'] ?? null);
    }

    /** @return Address[] */
    private function xeroAddresses(?string $text): array
    {
        $text = trim((string) $text);
        if ($text === '') {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', $text);
        if (count($lines) === 1) {
            $lines = explode(',', $text);
        }
        $lines = array_values(array_filter(array_map('trim', $lines), fn ($l) => $l !== ''));

        $postcode = null;
        $last = count($lines) - 1;
        if ($last >= 0 && preg_match('/\b([A-Z]{1,2}\d[A-Z\d]?\s*\d[A-Z]{2})\b/i', $lines[$last], $m)) {
            $postcode = strtoupper($m[1]);
            $lines[$last] = trim(str_replace($m[1], '', $lines[$last]), " ,");
            $lines = array_values(array_filter($lines, fn ($l) => $l !== ''));
        }
        if (count($lines) > 4) {
            $lines = [...array_slice($lines, 0, 3), implode(', ', array_slice($lines, 3))];
        }

        $address = (new Address)->setAddressType(Address::ADDRESS_TYPE_POBOX);
        foreach ($lines as $i => $line) {
            $address->{'setAddressLine'.($i + 1)}($line);
        }
        if ($postcode) {
            $address->setPostalCode($postcode);
        }

        return [$address];
    }

    private function findXeroContact(AccountingApi $api, XeroConnection $conn, string $name, ?string $email): ?Contact
    {
        $key = $this->normaliseName($name);
        $active = fn (Contact $c) => strtoupper((string) $c->getContactStatus()) !== 'ARCHIVED';

        $byName = collect($api->getContacts($conn->tenant_id, null, null, null, null, null, false, false, $name)->getContacts() ?? [])
            ->filter($active)
            ->first(fn (Contact $c) => $this->normaliseName((string) $c->getName()) === $key);
        if ($byName) {
            return $byName;
        }

        if ($email) {
            $byEmail = collect($api->getContacts($conn->tenant_id, null, null, null, null, null, false, false, $email)->getContacts() ?? [])
                ->filter($active)
                ->filter(fn (Contact $c) => strcasecmp((string) $c->getEmailAddress(), $email) === 0)
                ->values();
            if ($byEmail->count() === 1) {
                return $byEmail->first();
            }
        }

        return null;
    }

    /**
     * Find the invoice's customer in Xero (by stored ID, then exact name, then email) or create it,
     * fill in details Xero is missing, and remember the Xero contact ID in the CRM.
     *
     * @return array{id: string, name: string, email: ?string}
     */
    public function resolveContact(XeroConnection $conn, CrmRecord $inv): array
    {
        $name = preg_replace('/\s+/u', ' ', trim((string) ($inv->data['instructing_party'] ?? '')));
        if ($name === '') {
            throw new RuntimeException('Add the instructing party (who the invoice is addressed to) before sending it to Xero.');
        }
        $key = $this->normaliseName($name);

        if (! empty($inv->data['xero_contact_id']) && $this->normaliseName((string) ($inv->data['xero_contact_name_crm'] ?? '')) === $key) {
            return [
                'id' => $inv->data['xero_contact_id'],
                'name' => $inv->data['xero_contact_name'] ?? $name,
                'email' => $inv->data['xero_contact_email'] ?? null,
            ];
        }
        if (isset($this->contactCache[$key])) {
            return $this->contactCache[$key];
        }

        $crm = $this->crmContactFor($name);
        $email = trim((string) ($inv->data['contact_email'] ?? '')) ?: (trim((string) ($crm?->data['email'] ?? '')) ?: null);
        $phone = trim((string) ($crm?->data['phone'] ?? '')) ?: null;
        $address = $crm?->data['address'] ?? null;

        if ($this->isDemo()) {
            $found = [
                'id' => $crm?->data['xero_contact_id'] ?? ('demo-contact-'.substr(md5($key), 0, 12)),
                'name' => $name,
                'email' => $email,
            ];
        } else {
            $api = $this->accountingApi($conn);
            $xc = null;

            if ($storedId = $crm?->data['xero_contact_id'] ?? null) {
                $xc = collect($api->getContacts($conn->tenant_id, null, null, null, [$storedId])->getContacts() ?? [])
                    ->first(fn (Contact $c) => strtoupper((string) $c->getContactStatus()) !== 'ARCHIVED');
            }
            $xc ??= $this->findXeroContact($api, $conn, $name, $email);

            if ($xc) {
                // Fill only what Xero is missing; never overwrite details the accounts team keeps in Xero.
                $patch = (new Contact)->setContactId($xc->getContactId());
                $changed = false;
                if ($email && blank($xc->getEmailAddress())) {
                    $patch->setEmailAddress($email);
                    $changed = true;
                }
                $hasAddress = collect($xc->getAddresses() ?? [])->contains(fn (Address $a) => filled($a->getAddressLine1()));
                if (! $hasAddress && ($addresses = $this->xeroAddresses($address))) {
                    $patch->setAddresses($addresses);
                    $changed = true;
                }
                $hasPhone = collect($xc->getPhones() ?? [])->contains(fn (Phone $p) => filled($p->getPhoneNumber()));
                if (! $hasPhone && $phone) {
                    $patch->setPhones([(new Phone)->setPhoneType(Phone::PHONE_TYPE__DEFAULT)->setPhoneNumber($phone)]);
                    $changed = true;
                }
                if ($changed) {
                    $xc = $api->updateContact($conn->tenant_id, $xc->getContactId(), (new Contacts)->setContacts([$patch]))->getContacts()[0] ?? $xc;
                }
            } else {
                $new = (new Contact)->setName($name);
                if ($email) {
                    $new->setEmailAddress($email);
                }
                if ($addresses = $this->xeroAddresses($address)) {
                    $new->setAddresses($addresses);
                }
                if ($phone) {
                    $new->setPhones([(new Phone)->setPhoneType(Phone::PHONE_TYPE__DEFAULT)->setPhoneNumber($phone)]);
                }
                $xc = $api->createContacts($conn->tenant_id, (new Contacts)->setContacts([$new]), true, 'mld-crm-contact-'.md5($key))
                    ->getContacts()[0] ?? null;
                if (! $xc || ! $xc->getContactId()) {
                    throw new RuntimeException('Xero did not return the new contact for '.$name.'.');
                }
            }

            $found = [
                'id' => (string) $xc->getContactId(),
                'name' => (string) ($xc->getName() ?: $name),
                'email' => $xc->getEmailAddress() ?: null,
            ];
        }

        if ($crm && ($crm->data['xero_contact_id'] ?? null) !== $found['id']) {
            $crm->data = array_merge($crm->data ?? [], ['xero_contact_id' => $found['id']]);
            $crm->save();
        }

        return $this->contactCache[$key] = $found;
    }

    private const KNOWN_TAX_CODES = [
        'OUTPUT2' => 20.0,
        'RROUTPUT' => 5.0,
        'ZERORATEDOUTPUT' => 0.0,
        'EXEMPTOUTPUT' => 'exempt',
        'NONE' => 'none',
    ];

    /** What the CRM's VAT field asks for: a percentage, 'exempt', 'none', a raw Xero tax code, or null for "not set". */
    private function wantedTax(CrmRecord $inv): float|string|null
    {
        $raw = strtoupper(trim((string) ($inv->data['vat_rate'] ?? '')));

        if ($raw === '') {
            $fee = $inv->data['fee_ex_vat'] ?? null;
            $vat = $inv->data['vat_amount'] ?? null;
            if (is_numeric($fee) && is_numeric($vat) && (float) $fee > 0) {
                return round((float) $vat / (float) $fee * 100);
            }

            return null;
        }
        if (array_key_exists($raw, self::KNOWN_TAX_CODES)) {
            return self::KNOWN_TAX_CODES[$raw];
        }
        if (str_contains($raw, 'EXEMPT')) {
            return 'exempt';
        }
        if (in_array($raw, ['NO VAT', 'OUTSIDE SCOPE', 'N/A'], true)) {
            return 'none';
        }
        if (is_numeric(rtrim($raw, '% '))) {
            return (float) rtrim($raw, '% ');
        }

        return 'code:'.$raw;
    }

    /** @return array<string, array{name: string, rate: float}> Active sales tax rates of the connected organisation. */
    private function salesTaxRates(XeroConnection $conn): array
    {
        return Cache::remember('xero-tax-rates-'.$conn->tenant_id, now()->addHour(), function () use ($conn) {
            return collect($this->accountingApi($conn)->getTaxRates($conn->tenant_id)->getTaxRates() ?? [])
                ->filter(fn ($t) => strtoupper((string) $t->getStatus()) === 'ACTIVE' && $t->getCanApplyToRevenue() !== false)
                ->mapWithKeys(fn ($t) => [(string) $t->getTaxType() => ['name' => (string) $t->getName(), 'rate' => (float) $t->getEffectiveRate()]])
                ->all();
        });
    }

    /**
     * Map the CRM VAT type to one of the organisation's own Xero tax rates.
     *
     * @return array{type: string, name: string}|null null leaves Xero to use the account's default tax rate.
     */
    public function resolveTaxType(XeroConnection $conn, CrmRecord $inv): ?array
    {
        $want = $this->wantedTax($inv);
        if ($want === null) {
            return null;
        }

        if ($this->isDemo()) {
            $type = match (true) {
                $want === 'exempt' => 'EXEMPTOUTPUT',
                $want === 'none' => 'NONE',
                is_string($want) => substr($want, 5),
                $want == 0.0 => 'ZERORATEDOUTPUT',
                default => 'OUTPUT2',
            };

            return ['type' => $type, 'name' => $type];
        }

        $rates = collect($this->salesTaxRates($conn));
        $raw = strtoupper(trim((string) ($inv->data['vat_rate'] ?? '')));
        if ($raw !== '' && $rates->has($raw)) {
            return ['type' => $raw, 'name' => $rates[$raw]['name']];
        }

        $isExempt = fn ($r, $type) => str_contains(strtoupper($type), 'EXEMPT') || str_contains(strtolower($r['name']), 'exempt');
        $isNone = fn ($r, $type) => strtoupper($type) === 'NONE' || preg_match('/\bno (vat|tax)\b/i', $r['name']);

        $match = match (true) {
            $want === 'exempt' => $rates->filter($isExempt),
            $want === 'none' => $rates->filter($isNone),
            is_string($want) => collect(),
            default => $rates
                ->filter(fn ($r, $type) => abs($r['rate'] - $want) < 0.01 && ! $isExempt($r, $type) && ! $isNone($r, $type))
                ->sortBy(fn ($r, $type) => $want == 0.0
                    ? (str_contains(strtoupper($type.' '.$r['name']), 'ZERO') ? 0 : 1)
                    : (str_starts_with(strtoupper($type), 'OUTPUT') ? 0 : 1)),
        };

        if ($match->isEmpty()) {
            $label = match (true) {
                $want === 'exempt' => 'VAT-exempt sales',
                $want === 'none' => 'sales with no VAT',
                is_string($want) => 'tax code '.substr($want, 5),
                default => rtrim(rtrim(number_format($want, 2), '0'), '.').'% sales tax',
            };
            throw new RuntimeException('The Xero organisation "'.$conn->tenant_name.'" has no active tax rate for '.$label.'. Check the invoice\'s VAT type, or that the CRM is connected to the right Xero organisation.');
        }

        $type = (string) $match->keys()->first();

        return ['type' => $type, 'name' => $match->first()['name']];
    }

    /**
     * Create the invoice in Xero, or update / approve / void the one already linked to it.
     */
    public function syncSingleInvoice(XeroConnection $conn, CrmRecord $inv): bool
    {
        $linked = $this->isLinked($inv);
        $current = strtoupper((string) ($inv->data['xero_status'] ?? ''));
        $target = $this->targetXeroStatus($inv);
        $voiding = in_array($target, [Invoice::STATUS_VOIDED, Invoice::STATUS_DELETED], true);

        if (! $linked && $voiding) {
            return true; // Nothing in Xero to void.
        }
        if ($linked && in_array($current, ['VOIDED', 'DELETED'], true)) {
            return true; // Already cancelled in Xero; it cannot be edited any more.
        }
        if ($linked && $current === 'PAID' && ! $voiding) {
            return true; // Xero locks paid invoices; Xero stays the source of truth.
        }

        $action = $linked ? ($voiding ? 'Void' : 'Update') : 'Create';
        $contact = null;
        $tax = null;
        if (! $voiding) {
            try {
                $contact = $this->resolveContact($conn, $inv);
                $tax = $this->resolveTaxType($conn, $inv);
            } catch (ApiException|\GuzzleHttp\Exception\GuzzleException|RuntimeException $e) {
                $this->recordInvoiceError($conn, $inv, $action, $this->apiErrorMessage($e));

                return false;
            }
            $inv->data = array_merge($inv->data ?? [], [
                'xero_contact_id' => $contact['id'],
                'xero_contact_name' => $contact['name'],
                'xero_contact_name_crm' => $inv->data['instructing_party'] ?? null,
                'xero_contact_email' => $contact['email'],
                'xero_tax_type' => $tax['type'] ?? null,
                'xero_tax_name' => $tax['name'] ?? null,
            ]);
        }

        if ($this->isDemo()) {
            $total = round(($inv->amount_minor ?? 0) / 100, 2);
            $paid = (float) ($inv->data['payments_received'] ?? 0);
            $inv->data = array_merge($inv->data ?? [], [
                'xero_invoice_id' => $inv->data['xero_invoice_id'] ?? ('demo-xero-inv-'.$inv->id),
                'xero_ref' => $inv->data['xero_ref'] ?? $inv->reference ?? ('MLD-INV-'.$inv->id),
                'xero_status' => $inv->status === 'Paid' ? 'PAID' : $target,
                'payments_received' => $inv->status === 'Paid' ? number_format($total, 2, '.', '') : number_format($paid, 2, '.', ''),
                'outstanding_balance' => ($inv->status === 'Paid' || $voiding) ? '0.00' : number_format(max(0, $total - $paid), 2, '.', ''),
                'last_reconciliation' => now()->format('d M Y H:i'),
                'xero_error' => null,
            ]);
            $inv->save();

            return true;
        }

        $invoices = (new Invoices)->setInvoices([$this->buildInvoice($inv, $target, $contact, $tax['type'] ?? null)]);
        $idempotencyKey = 'mld-crm-inv-'.$inv->id.'-'.substr(md5((string) $invoices), 0, 12);

        try {
            $api = $this->accountingApi($conn);
            $result = $linked
                ? $api->updateInvoice($conn->tenant_id, $inv->data['xero_invoice_id'], $invoices, null, $idempotencyKey)
                : $api->createInvoices($conn->tenant_id, $invoices, true, null, $idempotencyKey);
        } catch (ApiException|\GuzzleHttp\Exception\GuzzleException $e) {
            $this->recordInvoiceError($conn, $inv, $action, $this->apiErrorMessage($e));

            return false;
        }

        /** @var Invoice|null $xeroInv */
        $xeroInv = $result->getInvoices()[0] ?? null;
        $fields = [
            'xero_invoice_id' => $xeroInv?->getInvoiceId() ?? ($inv->data['xero_invoice_id'] ?? null),
            'xero_status' => $xeroInv?->getStatus() ?? $target,
            'last_reconciliation' => now()->format('d M Y H:i'),
            'xero_error' => null,
        ];
        if (! $linked) {
            $fields['xero_ref'] = $xeroInv?->getInvoiceNumber() ?? $inv->reference;
        }
        if ($xeroInv && $xeroInv->getAmountPaid() !== null) {
            $fields['payments_received'] = number_format((float) $xeroInv->getAmountPaid(), 2, '.', '');
        }
        if ($xeroInv && $xeroInv->getAmountDue() !== null) {
            $fields['outstanding_balance'] = number_format((float) $xeroInv->getAmountDue(), 2, '.', '');
        }
        if ($xeroInv && $xeroInv->getSentToContact() !== null) {
            $fields['xero_sent_to_contact'] = (bool) $xeroInv->getSentToContact();
        }
        if (! $voiding && $xeroInv && $xeroInv->getTotal() !== null) {
            $xeroTotal = round((float) $xeroInv->getTotal(), 2);
            $crmTotal = round(($inv->amount_minor ?? 0) / 100, 2);
            $fields['xero_total'] = number_format($xeroTotal, 2, '.', '');
            $fields['xero_warning'] = abs($xeroTotal - $crmTotal) > 0.01
                ? 'Xero total is '.number_format($xeroTotal, 2).' but the CRM total is '.number_format($crmTotal, 2).'. Check the fee, VAT type and total on this invoice.'
                : null;
        }
        $inv->data = array_merge($inv->data ?? [], $fields);
        $inv->save();

        return true;
    }

    /**
     * Approve the invoice in Xero (if it is still a draft) and have Xero email it to the contact.
     */
    public function approveAndSend(XeroConnection $conn, CrmRecord $inv): void
    {
        if (! $this->recipientEmail($inv)) {
            throw new RuntimeException('Add a contact email to this invoice (or to the instructing party in Master directories) before sending it.');
        }
        if ($inv->status === 'Void') {
            throw new RuntimeException('A void invoice cannot be sent.');
        }

        if ($inv->status === 'Draft') {
            $inv->status = 'Issued';
            $inv->data = array_merge($inv->data ?? [], ['status' => 'Issued']);
            $inv->save();
        }

        if (! $this->syncSingleInvoice($conn, $inv)) {
            throw new RuntimeException('Xero rejected the invoice: '.($inv->data['xero_error'] ?? 'unknown error'));
        }

        if (! $this->isDemo()) {
            try {
                $this->accountingApi($conn)->emailInvoice(
                    $conn->tenant_id,
                    $inv->data['xero_invoice_id'],
                    new RequestEmpty,
                    // Same key for repeat clicks within a minute, so the client is not emailed twice.
                    'mld-crm-email-'.$inv->id.'-'.now()->format('YmdHi')
                );
            } catch (ApiException|\GuzzleHttp\Exception\GuzzleException $e) {
                $message = $this->apiErrorMessage($e);
                $this->recordInvoiceError($conn, $inv, 'Email', $message);
                throw new RuntimeException('Xero could not email the invoice: '.$message);
            }
        }

        $inv->data = array_merge($inv->data ?? [], [
            'xero_sent_to_contact' => true,
            'xero_sent_at' => now()->format('d M Y H:i'),
            'xero_sent_to' => $this->recipientEmail($inv),
            'xero_error' => null,
        ]);
        $inv->save();
    }

    /**
     * Record a payment against the invoice in Xero, then copy the new balance back to the CRM.
     */
    public function recordPayment(XeroConnection $conn, CrmRecord $inv, float $amount, string $date, ?string $reference = null): void
    {
        $accountCode = (string) config('services.xero.payment_account_code');
        if (! $this->isDemo() && $accountCode === '') {
            throw new RuntimeException('Set XERO_PAYMENT_ACCOUNT_CODE in .env to the code of the Xero bank account payments go into.');
        }
        if ($inv->status === 'Void') {
            throw new RuntimeException('A payment cannot be recorded against a void invoice.');
        }
        if ($amount <= 0) {
            throw new RuntimeException('Enter a payment amount above zero.');
        }

        if ($inv->status === 'Draft') {
            $inv->status = 'Issued';
            $inv->data = array_merge($inv->data ?? [], ['status' => 'Issued']);
            $inv->save();
        }
        if (! $this->isLinked($inv) || in_array(strtoupper((string) ($inv->data['xero_status'] ?? '')), ['DRAFT', 'SUBMITTED'], true)) {
            if (! $this->syncSingleInvoice($conn, $inv)) {
                throw new RuntimeException('Xero rejected the invoice: '.($inv->data['xero_error'] ?? 'unknown error'));
            }
        }

        if ($this->isDemo()) {
            $total = round(($inv->amount_minor ?? 0) / 100, 2);
            $paid = round((float) ($inv->data['payments_received'] ?? 0) + $amount, 2);
            if ($paid > $total + 0.005) {
                throw new RuntimeException('Payment is more than the amount outstanding.');
            }
            $due = round($total - $paid, 2);
            $inv->status = $due <= 0 ? 'Paid' : 'Issued';
            $inv->data = array_merge($inv->data ?? [], [
                'status' => $inv->status,
                'xero_status' => $due <= 0 ? 'PAID' : 'AUTHORISED',
                'payments_received' => number_format($paid, 2, '.', ''),
                'outstanding_balance' => number_format($due, 2, '.', ''),
                'last_payment' => $date.' · Xero',
                'last_reconciliation' => now()->format('d M Y H:i'),
                'xero_error' => null,
            ]);
            $inv->save();

            return;
        }

        $payment = (new Payment)
            ->setInvoice((new Invoice)->setInvoiceId($inv->data['xero_invoice_id']))
            ->setAccount((new Account)->setCode($accountCode))
            ->setAmount(round($amount, 2))
            ->setDate($date);
        if (filled($reference)) {
            $payment->setReference($reference);
        }

        try {
            $this->accountingApi($conn)->createPayment(
                $conn->tenant_id,
                $payment,
                'mld-crm-pay-'.$inv->id.'-'.substr(md5($amount.'|'.$date.'|'.$reference), 0, 12)
            );
        } catch (ApiException|\GuzzleHttp\Exception\GuzzleException $e) {
            $message = $this->apiErrorMessage($e);
            $this->recordInvoiceError($conn, $inv, 'Payment', $message);
            throw new RuntimeException('Xero rejected the payment: '.$message);
        }

        $this->pullInvoiceStatuses($conn, collect([$inv]));
        $inv->refresh();
        $inv->data = array_merge($inv->data ?? [], ['last_payment' => $date.' · Xero', 'xero_error' => null]);
        $inv->save();
    }

    public function pullInvoiceStatuses(XeroConnection $conn, ?Collection $only = null): int
    {
        $matched = ($only ?? CrmRecord::where('module', 'invoices')->get())
            ->filter(fn (CrmRecord $inv) => $this->isLinked($inv));

        if ($matched->isEmpty()) {
            return 0;
        }

        $updated = 0;

        if ($this->isDemo()) {
            foreach ($matched as $inv) {
                $inv->data = array_merge($inv->data ?? [], [
                    'last_reconciliation' => now()->format('d M Y H:i'),
                ]);
                $inv->save();
                $updated++;
            }

            return $updated;
        }

        $api = $this->accountingApi($conn);

        foreach ($matched->chunk(25) as $chunk) {
            $ids = $chunk->map(fn (CrmRecord $inv) => $inv->data['xero_invoice_id'])->filter()->values()->all();
            if ($ids === []) {
                continue;
            }

            try {
                $response = $api->getInvoices($conn->tenant_id, null, null, null, $ids);
                $byXeroId = collect($response->getInvoices() ?? [])->keyBy(fn (Invoice $i) => (string) $i->getInvoiceId());
            } catch (ApiException|\GuzzleHttp\Exception\GuzzleException $e) {
                $conn->update(['last_error' => 'Status pull failed: '.$this->apiErrorMessage($e)]);
                continue;
            }

            foreach ($chunk as $inv) {
                /** @var Invoice|null $xeroInv */
                $xeroInv = $byXeroId->get($inv->data['xero_invoice_id'] ?? '');
                if (! $xeroInv) {
                    continue;
                }

                $xeroStatus = strtoupper((string) ($xeroInv->getStatus() ?? 'AUTHORISED'));
                $crmStatus = match ($xeroStatus) {
                    'PAID' => 'Paid',
                    'VOIDED', 'DELETED' => 'Void',
                    'DRAFT', 'SUBMITTED' => 'Draft',
                    default => 'Issued',
                };

                $fullyPaid = $xeroInv->getFullyPaidOnDate();
                $inv->status = $crmStatus;
                $inv->data = array_merge($inv->data ?? [], [
                    'status' => $crmStatus,
                    'xero_status' => $xeroStatus,
                    'xero_sent_to_contact' => (bool) $xeroInv->getSentToContact(),
                    'payments_received' => number_format((float) ($xeroInv->getAmountPaid() ?? 0), 2, '.', ''),
                    'outstanding_balance' => number_format((float) ($xeroInv->getAmountDue() ?? 0), 2, '.', ''),
                    'last_payment' => $fullyPaid instanceof \DateTimeInterface ? $fullyPaid->format('Y-m-d').' · Xero' : ($inv->data['last_payment'] ?? null),
                    'last_reconciliation' => now()->format('d M Y H:i'),
                ]);
                $inv->save();
                $updated++;
            }
        }

        return $updated;
    }

    /**
     * @param  bool  $push  Also create new invoices and void cancelled ones in Xero (the "Sync Now" button).
     *                      The scheduled job only pulls, so nothing reaches Xero without someone choosing to send it.
     */
    public function syncInvoices(XeroConnection $conn, bool $push = true): array
    {
        $synced = 0;
        $errors = 0;

        if ($push) {
            $toPush = CrmRecord::where('module', 'invoices')->get()->filter(function (CrmRecord $inv) {
                $xeroStatus = strtoupper((string) ($inv->data['xero_status'] ?? ''));

                return $inv->status === 'Void'
                    ? $this->isLinked($inv) && ! in_array($xeroStatus, ['VOIDED', 'DELETED'], true)
                    : ! $this->isLinked($inv);
            });

            foreach ($toPush as $inv) {
                if ($this->syncSingleInvoice($conn, $inv)) {
                    $synced++;
                } else {
                    $errors++;
                }
            }
        }

        $updated = $this->pullInvoiceStatuses($conn);

        if ($errors === 0) {
            $conn->update([
                'last_synced_at' => now(),
                'last_error' => null,
            ]);
        }

        return ['synced' => $synced, 'updated' => $updated, 'errors' => $errors];
    }

    public function verifyWebhookSignature(string $payload, string $signature): bool
    {
        $key = (string) config('services.xero.webhook_key');
        if ($key === '' || $signature === '') {
            return false;
        }

        return hash_equals(base64_encode(hash_hmac('sha256', $payload, $key, true)), $signature);
    }

    /**
     * Refresh the CRM invoices named in a Xero webhook (payments, approvals, voids made in Xero).
     */
    public function handleWebhookEvents(array $events): int
    {
        $conn = $this->validConnection();
        if (! $conn) {
            return 0;
        }

        $ids = collect($events)
            ->filter(fn ($e) => is_array($e)
                && strtoupper((string) ($e['eventCategory'] ?? '')) === 'INVOICE'
                && ($e['tenantId'] ?? null) === $conn->tenant_id)
            ->pluck('resourceId')
            ->filter()
            ->unique();

        if ($ids->isEmpty()) {
            return 0;
        }

        $invoices = CrmRecord::where('module', 'invoices')->get()
            ->filter(fn (CrmRecord $inv) => $ids->contains($inv->data['xero_invoice_id'] ?? null));

        return $this->pullInvoiceStatuses($conn, $invoices);
    }

    public function disconnect(): void
    {
        XeroConnection::query()->delete();
    }
}
