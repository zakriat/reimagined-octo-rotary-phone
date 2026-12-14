<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $docTitle }} · {{ $record->reference ?? '#'.$record->id }}</title>
    <style>
        body { font: 15px/1.6 Arial, sans-serif; color: #455565; margin: 0; background: #f2f4f6; }
        .actions { position: sticky; top: 0; padding: 12px 20px; text-align: right; background: #05014a; display: flex; justify-content: space-between; align-items: center; }
        .actions a { color: #fff; text-decoration: none; font-size: 13px; }
        .actions button { border: 0; border-radius: 7px; padding: 10px 16px; background: #CE524E; color: #fff; font-weight: bold; cursor: pointer; }
        .sheet { max-width: 780px; min-height: 980px; margin: 28px auto; padding: 60px 68px; background: #fff; box-shadow: 0 4px 22px #17233b18; }
        h1, h2 { color: #05014a; }
        h1 { font-size: 24px; margin-top: 32px; }
        .brand { color: #05014a; font-weight: bold; font-size: 20px; }
        .brand small { display: block; color: #087b35; font-size: 11px; letter-spacing: .12em; }
        .meta { margin-top: 24px; padding: 16px; background: #f4f6f8; border-radius: 8px; }
        .line { border-bottom: 1px solid #dce3ea; padding: 9px 0; }
        .line:last-child { border-bottom: 0; }
        footer { margin-top: 72px; border-top: 1px solid #dce3ea; padding-top: 16px; font-size: 12px; color: #687787; }
        @media print {
            body { background: #fff; }
            .actions { display: none; }
            .sheet { margin: 0; box-shadow: none; max-width: none; padding: 0; min-height: auto; }
        }
    </style>
</head>
<body>
<div class="actions">
    <a href="/records/cases/{{ $record->id }}">← Back to Case</a>
    <button type="button" onclick="window.print()">Print / Save as PDF</button>
</div>
<main class="sheet">
    <div class="brand">
        {{ strtoupper($company->name ?? 'ML DOCTORS') }}
        <small>MEDICO-LEGAL REPORTING</small>
    </div>

    <h1>{{ $docTitle }}</h1>

    <div class="meta">
        <div class="line"><b>Case reference:</b> {{ $record->reference ?? '#'.$record->id }}</div>
        <div class="line"><b>Client:</b> {{ $record->data['client_name'] ?? $record->title }}</div>
        <div class="line"><b>Recipient:</b> {{ $recipient }}</div>
        <div class="line"><b>Report / Case type:</b> {{ $record->shown('report_type') ?? ($record->data['case_type'] ?? 'Medico-Legal Report') }}</div>
        <div class="line"><b>Instructing party:</b> {{ $record->data['instructing_party'] ?? '—' }} ({{ $record->data['ip_reference'] ?? '—' }})</div>
        <div class="line"><b>Document date:</b> {{ now()->timezone('Europe/London')->format('j F Y') }}</div>
    </div>

    <h2>Case Information</h2>
    <p>{{ $record->data['notes'] ?? 'Please refer to the attached medical records and instruction details for this matter.' }}</p>

    <footer>
        {{ $company->name ?? 'ML Doctors Ltd' }} · {{ $company->email ?? 'services@mldoctors.com' }} · {{ str_replace("\n", ', ', $company->address ?? 'ML House, 9 North Street, Manchester, M8 8RE') }}
    </footer>
</main>
</body>
</html>
