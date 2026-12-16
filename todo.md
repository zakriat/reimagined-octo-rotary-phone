# Xero integration: to do

Open problems in the CRM ↔ Xero integration, found in the audit on 10 Dec 2026.
Most of the code is in `app/Services/XeroService.php` and `app/Http/Controllers/XeroController.php`.

## Critical

### 1. "Sync Now" sends old imported invoices to Xero, including paid ones
- `syncInvoices()` (`XeroService.php`) sends every CRM invoice not yet in Xero, whatever its status, including invoices brought over by `crm:import-legacy`.
- **Paid invoices:** a CRM invoice marked Paid is created in Xero as unpaid. The next sync copies Xero's status back and flips the CRM invoice to **Issued**.
- **Wrong date:** imported invoices have no `invoice_date`, so Xero gets the import date. Example: INV-DX1003 is dated 7 Dec 2026 but due 14 Jun 2022.
- **Errors on every sync:** imported invoices have no `instructing_party`, so since the customer-matching change each one now fails with "Add the instructing party". Every Sync Now reports these errors.
- **Already in Xero:** clean up the invoices that were pushed this way (e.g. INV-DX1003, INV-MLD250271).
- **Fix:** never send invoices marked as imported. Only send invoices created after Xero was connected, or ones a user explicitly sends.
- **Done on the importer side:** since the importer fix, every imported invoice carries `data.legacy = true` (also added to old imports when the importer is run again). `syncInvoices()` just needs to skip those.

## Medium

### 2. Xero connects to the first organisation it returns
- `exchangeCode()` uses `$tenants[0]`. If several organisations are authorised, the CRM may pick the wrong one. The current connection is a PKR "test" organisation.
- **Fix:** let the user choose the organisation after authorising, and show its name and currency on the Financials page.

### 3. Two identical payments on the same day collapse into one
- The payment idempotency key is built from amount + date + reference. Two equal instalments on the same day with no reference look identical, so Xero ignores the second.
- The balance read back from Xero is correct, but the CRM still says "Payment recorded".
- **Fix:** add a unique part to the key (e.g. a random token in the form), and confirm the payment was really created before showing success.

### 4. Currency is never sent to Xero
- The CRM invoice `currency` field is ignored, and the Financials page always shows £.
- **Fix:** send `CurrencyCode` on the invoice, and show the currency Xero returns.

### 5. Organisation without matching tax rates
- The connected "test" organisation (PKR) probably has no 20% sales tax rate. Invoices set to "20% (VAT on Income)" are stopped with a clear error, which is intended.
- **Fix:** connect the real UK (GBP) organisation, or the Xero UK demo company for testing.

## Minor

### 6. Xero buttons check a different permission from the invoice page
- `XeroController::authorizeFinance()` only checks `invoices` access. The invoice page also needs `cases` access.
- **Fix:** require both, as `CrmController::definition()` does.

### 7. Disconnect doesn't withdraw access on Xero's side
- `disconnect()` deletes the local tokens only.
- **Fix:** also call `DELETE https://api.xero.com/connections/{id}` to remove the connection in Xero.

### 8. Edits to paid invoices stay in the CRM only
- Xero locks paid invoices, so CRM edits to them are silently not sent.
- **Fix:** show a note on the invoice when its CRM data differs from what Xero holds.

### 9. An existing Xero customer with a different email
- Customer matching only fills blanks. If the Xero customer already has a different email, Xero emails that address (the panel does show who it goes to).
- **Fix:** decide which system's email wins, or offer to update the Xero customer.

## Setup still needed before going live
- `.env`: `XERO_PAYMENT_ACCOUNT_CODE` (bank account code, e.g. `090`) and `XERO_WEBHOOK_KEY`.
- Xero developer portal: set the webhook URL to `https://<domain>/xero/webhook` and turn on Invoices events. It needs public HTTPS.
- Server cron for the hourly sync: `* * * * * cd /path/to/ml-doctors-crm && php artisan schedule:run`.
- Reconnect Xero once. Emailing invoices may need the `accounting.invoices` scope adding to `XERO_SCOPES`.
- Test the whole flow against a real Xero demo company. So far it has only been tested against a fake Xero (`tests/Feature/XeroTest.php`).

## Later: invoice suggestions on the case Financials tab

Removed on 16 Dec 2026 until the Xero work. The last version that had them is commit `9f27370`
(`resources/views/records/form.blade.php`, Financials tab, using `records/partials/derived-hint.blade.php`).

**What they did:** under each empty box on the case's Financials tab, a "From the invoice: £1,018.33 [Use]" line
offered a figure from the case's first linked invoice (`$primaryInvoice`). Nothing was saved unless someone clicked
**Use**. (Before 15 Dec the boxes were filled in automatically and a save copied them into the case. That is how
case 685 got £53 / INV-MLD260003 on 14 Dec.)

| Box | Suggested from |
|---|---|
| Report fee (ex VAT) | invoice `fee_ex_vat`, else total invoiced ÷ 1.2 |
| VAT rate and amount | invoice `vat_rate_amount`, else 20% · (total − total ÷ 1.2) |
| Invoice total (inc VAT) | sum of the case's invoices (`amount_minor`) |
| Invoice number | invoice `reference` |
| Invoice date / due date | invoice `invoice_date` (else created date) / `due_date` |
| Invoice status | invoice `status` |
| Payments received | sum of the case's invoices with status Paid |
| Outstanding balance | total invoiced − paid |
| Last payment date | invoice `last_payment`, else its updated date when paid |
| Expert fee / Diag-rehab costs / Disbursements | the same keys on the invoice |
| Total case costs | expert fee + diag/rehab costs + disbursements |
| Case contribution | total invoiced − total case costs |
| Xero contact / invoice reference | invoice `xero_ref` |
| Last reconciliation | invoice `last_reconciliation` (set by the Xero sync) |
| Finance notes | invoice `notes` |

**Points to settle when bringing them back with Xero:**
- Decide whether the case boxes should just show the invoice/Xero figures (read-only) instead of being typed and
  suggested, so there is only one place for each number.
- Case contribution was suggested as the full invoice total when no costs were entered yet (e.g. £1,222.00 on
  INV-MLD260005), which overstates it. Only suggest it once costs exist, or label it.
- Only the first invoice was used for most boxes; a case with several invoices needs a rule.
- Case 685 still has the figures copied in on 14 Dec from test invoice INV-MLD260003 (not cleared yet).
