# Worksuite import: field mapping (draft for review)

Source: `doctorsd_crm_worksuite(4).sql` (exported 14 Dec 2026), `storage.zip` and `public.zip`.
Spreadsheets (Instructing Parties, Medical Experts, Rehab and Diagnostic companies) are used only to check counts; they match the database.

## Rules

1. **The old data wins.** If the old system has a value, it replaces whatever the new CRM holds in that field.
2. If the old system has no value for a field, the new CRM's value stays (it may be a new-only field, such as Xero links).
3. Records are matched by reference (`our_ref` = case reference). Every imported record is tagged with `legacy_source = worksuite` and `legacy_id`, so the import can be run again safely.
4. Deleted records in the old system (`deleted_at` set) are not imported. If they already exist in the new CRM, they are **archived**, not deleted.
5. Old codes are converted to the labels the new CRM forms use (for example `rta` becomes `RTA (Road Traffic Accident)`), so dropdowns show the right value.
6. Staff user accounts and passwords are not imported. Every note and document is attributed to the CRM admin, with the original date kept.

## Scope (live records only)

| Old | Count | New CRM |
|---|---|---|
| `projects` with case_type `medical_case` | 126 (MLD250151 → MLD250278) | `cases` |
| `projects` with case_type `rehab_rx` | 7 (RX0001 → RX0007) | `cases` + one linked `rehab` referral |
| `projects` with case_type `diagnostic` | 2 (DX1001, DX1002) | `cases` + one linked `diagnostics` referral |
| Deleted projects | 2 (MLD250174, MLD250257) | archived if present |
| `instructing_parties` | 672 | `contacts`, type Solicitor |
| `medical_experts` | 14 | `contacts`, type Expert |
| `rehab_instructing_parties` (live) | 3 | `contacts`, type Rehab Company |
| `diagnostic_companies` (live) | 1 | `contacts`, type Diagnostic Company |
| `case_notes` | 227 | `case_notes` |
| `case_documents` + `diagnostic_case_documents` + `project_files` | 247 + 2 + 3 | `documents` + files copied to private storage |
| Expert compliance files (`expert-documents/{id}`) | 12 files | contact documents on the expert |

The old system holds **no invoice or payment data** (every finance column on all 135 cases is empty), so no invoices are created.

## Case fields (`projects` → `cases`)

| Old column | Filled on | New field | Conversion |
|---|---|---|---|
| our_ref | 135 | reference | as is |
| ip_reference_no | 134 | ip_reference | |
| medical_ref_no | 4 | medical_ref_no | |
| previous_reference | 6 | previous_reference | |
| titles | 118 | client_title | |
| client_name | 135 | client_name + record title | |
| client_profession | 18 | client_profession | |
| client_dob | 134 | date_of_birth | dates cleaned (0000-… becomes empty) |
| client_address / address_line_1 | 135 / 18 | address | line 1 (or full address) |
| address_line_2, city, county, postcode | 2 / 18 / 1 / 17 | address_line_2, city, county, postcode | |
| client_mobile | 113 | phone | |
| client_landline | 91 | landline | |
| client_email | 31 | client_email | invalid emails reported, not saved |
| instructing_party_id | 135 | instructing_party | name of the instructing party |
| extra_data.file_handler | 126 | file_handler | |
| file_handler_email / extra_data.file_handler_email | 88 / 126 | file_handler_email | |
| accident_date | 129 | accident_date | |
| accident_type | 52 | accident_type | code → label; `other` + custom_accident_type → `Other` + accident_type_other |
| custom_accident_type | 10 | accident_type_other | |
| report_type | 91 | report_type | code → label (e.g. `orthopaedic_surgeon` → Orthopaedic Surgeon, `psychiatric` → Psychiatrist, `general_practitioners` → General Practitioners (GPs)); `other` → Other |
| custom_report_type | 17 | report_type_other | |
| case_type | 135 | service_area | medical → by report type (Psychiatrist/Psychologist → Psychology / psychiatry, else Medical report); rehab_rx → Rehabilitation; diagnostic → Diagnostics |
| case_type + accident_type | | case_type (Sector) | Clinical negligence when the accident or report type says so, otherwise Personal injury |
| (instructing party) | | party_type | Solicitor |
| case_status | 135 | status | see the status table |
| case_history | 99 | notes | |
| previous_accident_history | 5 | past_medical_history | |
| expert_name | 94 | expert | linked to the expert contact when the name matches |
| instructions_sent_date | 89 | instructions_sent and expert_instructions_sent | |
| appointment_date / appointment_time | 39 / 30 | appointment_date, appointment_time | + an Appointment record (see below) |
| appointment_status | 11 | appointment_status | Attended, DNA |
| appointment_duration | 126 | appointment_duration | minutes → `1 hour` and similar; the default 60 is skipped when there is no appointment |
| venue_type | 40 | venue_type | expert_clinic → Expert Clinic, video_call → Video Call, neutral_venue → Neutral Venue |
| venue_name, venue_phone, venue_address | 25 / 13 / 24 | venue_name, venue_phone, venue_address; venue = venue_name | |
| report_received_date | 7 | report_received | |
| report_sent_to_instructing_party_date | 7 | report_sent_to_ip | |
| custom_document_name | 1 | expert_document_type | |
| created_at | 135 | record created date | kept |

Status mapping:

| Old case_status | Count | New status |
|---|---|---|
| new | 46 | New |
| instructions_sent | 50 | Active |
| appointment_scheduled | 32 | Awaiting report |
| report_sent | 7 | Completed |

The old columns for reschedule, re-examination, amendments, addendums, Part 35, finance and the IP rehab/diagnostic reports are empty on every live case. They are mapped anyway (to the matching new fields) in case a later export has them.

## Rehab (11 cases have rehab details, including the 7 RX cases)

| Old column | New case field | New rehab referral field |
|---|---|---|
| rehab_instructing_party_id | rehab_company | provider |
| rehab_type (`rehab_from_ml`) | rehab_source_type = ml | |
| rehab_type_mc / rehab_case_treatment (`cbt`) | rehab_treatment_type | rehab_treatment = CBT (Cognitive Behavioural Therapy) |
| number_of_sessions | rehab_sessions | sessions |
| rehab_date_of_instruction | rehab_instruction_date | |
| rehab_ml_party_name, contact_person, email, phone, address, postcode | rehab_party_name, rehab_contact_person, rehab_email, rehab_phone, rehab_address, rehab_postcode | |
| rehab_ml_report_received / sent | rehab_report_received / rehab_report_sent | |
| client details from the case | | client_name, title, date_of_birth, address lines, landline, mobile, client_email, ip_reference, medical_ref_no, accident_date, report_type |

RX references are kept (RX0001–RX0007) on both the case and its referral.

## Diagnostics (DX1001, DX1002)

| Old column | New case field | New diagnostic referral field |
|---|---|---|
| diagnostic_company_id | diag_company | provider |
| list_of_diagnostics (`x_ray`) | diag_list | diagnostic_type = X-Ray |
| reporttype_dia | | report_type |
| client details from the case | | as for rehab |

## Appointments

The old system keeps one appointment on each case (39 cases have a date). Each becomes one Appointment record: expert, start (date + time, 09:00 if no time), location (venue name, else address, else venue type), status (Attended → Attended, DNA → Cancelled with a "DNA" note, otherwise Scheduled), and special instructions as notes.

## Directories

**Instructing parties → Solicitor:** name, contact_person, email, phone, address, reference_number → `sra_id` (the export labels it "SRA ID"), is_active → active.

**Medical experts → Expert:** title → salutation, name, specialization (code → label; `other` → Other + speciality_other), email, phone, mobile, secretary email/phone/mobile, address, practice_name, gmc_number, qualifications, areas_of_expertise, standard/urgent/court rates, is_active, notes, compliance_checks (`ico` → ICO, `indemnity_insurance` → Indemnity Insurance, `gmc_check` → GMC Check). The compliance files in `expert-documents/{id}/` are attached to the expert, typed by file name (cv, ico, indemnity_insurance, agreement, consulting_room_pictures).

**Rehab and diagnostic companies:** party_name, contact_person, email, phone, address, postcode, billing_address, payment_terms, invoice_contact, preferred_payment_method → payment_method, required_document_types → document_types, document_preferences, communication_preferences, supported treatment or diagnostic types, specializations, service_areas, status → active. Scan.com is both a rehab party and a diagnostic company: two contacts, one of each type.

## Notes

Each old note keeps its original created date and becomes a case note. The old type is shown as a prefix when it is not general (for example "[Status change] …"). The 125 automatic "system" notes are imported as well. Duplicates of notes already in the CRM are not added again.

## Documents and files

- Files are copied into the CRM's private storage under their old relative path (`medical-cases/{old id}/…`), so the 235 existing CRM document rows that point there start working.
- Each old document row becomes (or updates) a CRM document in the case's **Uploaded Case Documents** tab: name = original name (else the file name), `category` = the old document type, `source` left empty (not `expert`), original date kept.
- Case document types and Expert Documents types are **two separate lists**. An old case document typed "Medical Report" or "Expert Invoice" stays a case document; it is not moved into Expert Documents.

### Case document types (old `document_types`, used for Uploaded Case Documents)

**Decision (14 Dec):** the dropdown offers **all 44 types** (the 35 the user listed plus the 9 marked *), in the order below, with Other last.

| Group | Types (number of old documents using it) |
|---|---|
| Correspondence | Appointment Letter, Appointment Letter to Client (5), Appointment Letter to IP (14), General Correspondence, Instruction Letter from IP (93), Instruction Letter to Medical Expert (4), Instructions Letter Diagnostic, Instructions Letter Rehab Treatment (13), Instructions Letter to ME (50), Other (15) |
| Invoices | Addendum Invoice, Client Invoice, Expert Invoice (1), Instructing Party Invoice, Invoice, Medical Expert Invoice (2), Part 35 Invoice, Remittance Receipt * |
| Medical records | CBT Records, Counselling Records, GP Records (23), Hospital Records, Medical Records (22), Occupational Health Records, Physiotherapy Records * |
| Reports | Addendum *, Addendum Report, Amended, Amended Report, Engineer's Report, Forensic Report, Medical Report (5), Occupational Therapy Report, Part 35, Part 35 Response, Previous Medical Report *, Psychiatric Report *, Report Received from ME * |
| Scans | CT Scan, DEXA Scan, MRI Scan, Rehab Treatment Report *, Ultrasound Scan *, X-Rays * |

All 247 old documents use one of 12 types, every one of them on the user's list.

### "Other" with a custom value

The old system stored a custom name when a document's type was Other (`case_documents.custom_name`), and showed that name instead of "Other". 6 old documents have one (for example "Appeal & other hearings", "Notes from the client", "Claim Notification Form"). 9 more are Other with no custom name.

New CRM changes needed (separate from the import):

1. **Type dropdown on upload:** the Uploaded Case Documents tab gets a "Document type" dropdown with the 44 types, kept in `config/crm_lists.php` as `case_document_types`.
2. **Other opens a box:** choosing Other shows a "Please specify" text box. It uses the same `records.partials.select-other` behaviour as the other Other dropdowns.
3. **Saved:** `documents` gets a new `category_other` column (migration). `category` = "Other", `category_other` = the typed value.
4. **Shown:** wherever a document's type appears (the document list on the case, etc.), the custom value is shown in place of "Other". It falls back to "Other" when nothing was typed.
5. **Editable:** a document's type and custom value can be changed after upload. The dropdown reopens with Other selected and the custom text filled in.

Import: `custom_name` → `category` = Other and `category_other` = the custom name.

The Expert Documents list stays as it is: Medical Report, Expert Invoice, Amended Report, Addendum Report, Addendum Invoice, Part 35 Response, Part 35 Invoice.

### Other values in every imported field

Each old "other" + custom value pair lands in the new CRM's matching `_other` field, so the form reopens with Other selected and the text filled in, and the case page shows the custom text:

| Old | New |
|---|---|
| accident_type `other` + custom_accident_type | accident_type = Other, accident_type_other |
| report_type `other` + custom_report_type | report_type = Other, report_type_other |
| rehab treatment `other` + custom_rehab_treatment | rehab_treatment(_type) = Other, rehab_treatment_other |
| list_of_diagnostics (not on the list) | diag_list / diagnostic_type = Other, diag_list_other / diagnostic_type_other |
| expert specialization `other` + custom_specialization | speciality = Other, speciality_other |
| company payment terms / method not on the list | payment_terms / payment_method = Other, payment_terms_other / payment_method_other |
| case_documents custom_name | documents.category = Other, category_other |

A custom value from the old system that matches an item on the new list exactly (for example custom report type "ENT") is saved as that item instead of Other.
- 227 of the 247 files exist in the zips. The 20 missing files are listed in the import report.
- `diagnostic_case_documents` (2) and `project_files` (3, on RX0002) are attached to their cases.
- Not copied: sessions, cache, logs, debugbar, `temp/ai-uploads`, Worksuite assets.

## Open decisions

1. **Files with no document record:** 111 files sit in live cases' folders without any row in `case_documents`. Many belong to *other, older* cases: the old CRM reused case ids, so for example folder 146 (now MLD250153) holds letters for MLD250060/MLD250061. They are therefore **not imported by default**; `--with-unlinked-files` adds them if wanted.
2. **Records in the new CRM that are not in the old system:** 113 appointment records (only 39 cases have an appointment in the old data), 17 rehab and 6 diagnostic referrals (old data has 11 and 2), 46 more notes than the old data, and the test cases (MLD260134–141, DX1003, "Placeat et vel dolo"). Leave them, or archive them so the CRM matches the old system?

## How to run (built 14 Dec 2026)

```sh
php artisan migrate   # adds documents.category_other
php artisan crm:import-worksuite "/path/doctorsd_crm_worksuite(4).sql" --storage-zip=/path/storage.zip --public-zip=/path/public.zip --dry-run
php artisan crm:import-worksuite "/path/doctorsd_crm_worksuite(4).sql" --storage-zip=/path/storage.zip --public-zip=/path/public.zip
```

Notes from the build:
- Rehab and diagnostic referrals keep an empty reference: `reference` is unique across the CRM, so the RX/DX number stays on the case.
- Six instructing parties have the same name twice in the old CRM (e.g. United Solicitors); each pair becomes one contact.
- Expert `compliance_checks` comes in two formats (a list, or an object with documents and their original names); both are read.
