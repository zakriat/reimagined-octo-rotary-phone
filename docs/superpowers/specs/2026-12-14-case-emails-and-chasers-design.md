# Case emails and automatic chasers — design

Date: 14 December 2026
Status: draft for approval

## 1. Why

Staff currently send every letter and every chaser from Outlook. The CRM can preview letters
(instruction letter to the expert, appointment letters, diagnostic and rehab instructions,
invoices) but cannot send them, and nothing reminds anyone when a report, appointment
confirmation or payment is late. That means:

- time lost copying case details into emails and remembering who to chase;
- cases slip because nobody noticed a report was overdue;
- the case file has no record of what was sent, to whom, and when.

Success: a handler can send any standard email from the case in under a minute, overdue
items are chased without anyone having to remember, and the case timeline shows every email.

## 2. Goals, non-goals, anti-goals

Goals
- Send emails from a case using templates filled with case details, with attachments from the
  case's documents.
- Keep a permanent record of every email on the case.
- Chase overdue items automatically, on rules the office manager controls.
- Give each handler a daily list of what needs chasing or doing.

Non-goals (first version)
- Reading replies into the CRM (no inbox sync). Replies go to the handler's normal mailbox.
- Text messages (SMS) to clients — next phase.
- Bulk marketing emails.

Anti-goals (would make this a failure even if it works)
- An email with medical details going to the wrong person.
- Firms or experts getting repeated or wrong chasers (chasing a report that already arrived).
- Emails silently not sending, with staff believing they did.

## 3. Sending an email from a case

### Where
- A **Send email** button on the case page, plus a send button beside each existing letter
  (instruction letter, appointment letters, diagnostic/rehab letters, invoice, remittance).
- Same button on appointments, diagnostics, rehab and invoice records (they belong to a case).

### The compose window
1. **Template** dropdown (or blank email).
2. **To** — filled automatically from the directory for the template's recipient:
   - firm (IP) → the firm's email, or the case's file handler email if set;
   - expert → the expert's email, plus the secretary's email as CC if recorded;
   - client → the client email on the case;
   - diagnostic / rehab provider → the provider's email.
   Staff can edit To / CC / BCC.
3. **Subject** and **body** filled from the template; editable before sending.
4. **Attachments**: tick documents already on the case, or upload new ones (uploads are saved
   to the case's documents). The template's own letter can be attached as a PDF
   (generated from the existing letter preview).
5. **Preview** shows exactly what will be sent.
6. **Send** or **Schedule** (pick a date/time).

### Safety checks before sending
- **Wrong-recipient check**: warn if the To address does not match the email held in the
  directory for that firm/expert/client, or if its domain differs from the firm's domain.
  Misdirected email is the most common data breach in medico-legal work.
- **Client emails**: warn before attaching medical reports or records to an email to a client.
- **Missing details**: block sending if a template field is empty (e.g. no appointment date
  in an appointment letter) and show which field is missing.
- **Size**: total attachments over 20 MB → warn and suggest sending as separate emails.

### Templates
- Managed in **Settings → Email templates** (admins only): name, recipient type, subject,
  body, default attachments, whether it can be used by chasers.
- Placeholders such as `{client_name}`, `{reference}`, `{ip_reference}`, `{claim_number}`,
  `{accident_date}`, `{appointment_date}`, `{appointment_time}`, `{venue}`, `{expert}`,
  `{due_date}`, `{handler_name}`, `{company_name}`, `{invoice_amount}`.
- Starter templates (built in, editable):
  1. Instruction to medical expert
  2. Appointment confirmation to client
  3. Appointment notification to firm
  4. Diagnostic instruction to provider
  5. Rehab instruction to provider
  6. Report to firm (attach report)
  7. Amendment request to expert
  8. Addendum questions to expert
  9. Invoice to firm
  10. Remittance to expert
  11. Each chaser in section 5
- Company signature and footer (from company settings) added to every email.

### From and replies
- Sent from the company address (e.g. `cases@mldoctors…`) with **Reply-To** set to the
  handler's email, so replies land with the person running the case.
- Subject always ends with the case reference, e.g. `… [MLD260131]`, so replies are easy to
  match by hand.

### What happens after sending
- The email is saved to the case: from, to, cc, subject, body, attachments, who sent it,
  when, and status (queued → sent / failed).
- Shown in a new **Emails** tab on the case and on the case timeline.
- Case dates update where the template says so, e.g. sending "Instruction to medical expert"
  fills `instructions_sent` with today's date; "Report to firm" fills `report_sent_to_ip`.
- **Failed** emails show a red banner on the case and on the sender's dashboard with the
  reason and a **Retry** button. Nothing fails silently.

## 4. Email log

- Every email (manual, scheduled or chaser) is stored permanently with the case.
- A copy of the sent email can be downloaded as `.eml`.
- Settings → **Email log**: all emails, filter by date, user, status, template.

## 5. Automatic chasers

### Rules
Each rule says: **when** something is late, **who** to chase, **which template**, **how
often**, and **when to stop**. The office manager sets them up in **Settings → Chasers**.

Starter rules (all editable, all can be switched off):

| # | Chase | Starts when | Sent to | Repeats | Stops when |
|---|-------|-------------|---------|---------|------------|
| 1 | Expert to accept instruction | instructions sent, no appointment booked after 3 working days | expert (+ secretary) | every 3 working days, max 3 | appointment added or case closed |
| 2 | Appointment confirmation | appointment within 7 days and still "Scheduled", client not confirmed | client | once, 5 days before | appointment attended/cancelled |
| 3 | Report due soon | 3 working days before `report_due` | expert | once | report received |
| 4 | Report overdue | `report_due` passed, no `report_received` | expert (+ secretary) | every 3 working days, max 4, then escalate | report received |
| 5 | Amendment overdue | `amendment_sent_to_me` + 7 working days, no amended report | expert | every 3 working days, max 3 | `amended_report_sent_to_ip` filled |
| 6 | Addendum overdue | `addendum_sent_to_me` + 10 working days, no response | expert | every 5 working days, max 3 | `addendum_response_received` filled |
| 7 | Invoice overdue | invoice "Issued" and past `due_date` | firm (invoice contact) | at 7, 30, 60 days overdue | invoice paid or void |
| 8 | Instruction not acknowledged (internal) | case created, no instruction sent in 2 working days | handler (internal) | daily | instruction sent |

### Two modes per rule
- **Review first** (default for every rule at launch): due chasers appear on the
  **To chase today** list; a handler checks and sends with one click (or skips).
- **Send automatically**: sent at the rule's time without review. The office manager can
  switch a rule to this once they trust it.

### Rules that always apply
- Only on working days (Mon–Fri, excluding England & Wales bank holidays), between 09:00
  and 17:00 UK time.
- Never chase archived, completed or closed cases.
- Re-check the stop condition immediately before sending, so a report that arrived at 10:02
  is not chased at 10:05.
- **Pause chasing** switch on each case (with a reason and an optional end date), and per
  firm / expert in the directory (e.g. expert on leave).
- At most one chaser per recipient per case per day; if several are due, they are combined.
- **Escalation**: when a rule hits its maximum, it stops emailing and creates an urgent task
  for the handler (and optionally emails the office manager).
- Every chaser is logged on the case like any other email, labelled "Chaser".

## 6. To chase today / daily summary

- New dashboard panel **To chase today**: chasers waiting for review, grouped by type, with
  Send, Edit then send, Skip (with reason), Snooze (pick date).
- **Overdue** panel: items past their stop date that have hit escalation.
- **Daily email to each handler at 08:00**: their chasers to review, escalations, reports due
  this week, appointments in the next 2 days. Switchable per user in their profile.

## 7. Settings and permissions

- Settings → **Email**: from name/address, signature, footer, test-send button showing
  whether the mail server works.
- Settings → **Email templates** and **Chasers**: admins / office manager only.
- Sending from a case: any user who can edit the case.
- Every send, template change and rule change goes in the audit log.

## 8. Constraints

- Laravel 13 app; data lives in `crm_records` with case dates in JSON `data`; documents in
  the `documents` table on the private `local` disk.
- Mail is currently `MAIL_MAILER=log`; production needs a real SMTP or mail service set in
  `.env`. Office 365 SMTP or a transactional service (e.g. Postmark) both work. The from
  domain needs SPF/DKIM set up so emails don't land in spam.
- Sending and chasers run in the background (database queue). The host must run Laravel's
  scheduler every minute (`php artisan schedule:run` via cron); on shared hosting the queue
  is processed by the scheduler with `queue:work --stop-when-empty`.
- UK GDPR: emails contain health data; TLS for sending, wrong-recipient checks, and the
  permanent log support breach handling.

## 9. Approaches considered

1. **Send through the company's Office 365 mailbox by SMTP** (recommended to start): no
   new supplier, sent items look like normal company mail. Limits: Microsoft's sending
   limits (about 10,000 a day), and sent items don't appear in Outlook's Sent folder.
2. **Microsoft Graph API (send as each handler)**: emails come from the handler's own
   mailbox and appear in their Sent folder; replies could later be read into the CRM.
   Needs an Azure app registration and admin consent; more work. Good later step.
3. **Transactional service (Postmark / Mailgun)**: best delivery tracking (delivered,
   bounced, opened). Another supplier and data processor to add to the GDPR records.

Recommended: 1 now, built so the sending method can be swapped for 2 later.

## 10. Left to the builder

- Exact database tables (suggested: `email_templates`, `case_emails`, `chaser_rules`,
  `chaser_runs`, `case_chaser_pauses`).
- PDF generation of the existing letter previews for attachments.
- Which existing date fields each starter template updates on send.
- UI placement within the existing case page tabs.

## 11. Open decisions for ML Doctors

1. Which mailbox sends: Office 365 company address, or a transactional service?
2. Should chasers to experts copy their secretary by default?
3. Are the starter rule timings in section 5 right for how you work today?
