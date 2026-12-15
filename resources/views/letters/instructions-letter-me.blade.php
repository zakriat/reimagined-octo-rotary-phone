{{-- The old live site's version of this letter (June 2026), wording and layout unchanged; filled by App\Support\CaseLetter. --}}
z<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Instructions Letter to ME</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: Arial, sans-serif;
            font-size: 10pt;
            color: #000;
            line-height: 1.35;
            width: 100%;
        }

        /*
        |------------------------------------------------------------------
        | A4 = 842pt tall × 595pt wide
        | Header 3-H.jpg (1414×439px): 595*(439/1414) = 184.7pt → 187pt
        | Footer 3-F.jpg (1414×362px): 595*(362/1414) = 152.3pt → 154pt
        | Available content = 842 - 187 - 154 = 501pt
        |------------------------------------------------------------------
        */
        .header {
            position: fixed;
            top: 0; left: 0; right: 0;
            width: 100%;
        }
        .footer {
            position: fixed;
            bottom: 0; left: 0; right: 0;
            width: 100%;
        }
        /*
        | Letterhead in the new ML Doctors colours (navy #1c1d4f, teal #10766a), drawn as text and shapes
        | so it prints sharply. Same heights as the old 3-H.jpg / 3-F.jpg pictures, so the letter doesn't move.
        */
        .header { height: 187pt; overflow: hidden; }
        .footer { height: 154pt; overflow: hidden; }
        .lh-tagline { position: absolute; top: 15pt; left: 0; right: 0; text-align: center; color: #1c1d4f;
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 13pt; letter-spacing: .2pt; }
        .lh-tagline b { color: #10766a; font-weight: 700; padding: 0 3pt; }
        .lh-logo { position: absolute; left: 16.7pt; top: 82pt; width: 238pt; height: auto; }
        .lh-shapes-top { position: absolute; top: 0; right: 0; width: 77.4pt; height: 96.8pt; }
        .lh-shapes-bottom { position: absolute; left: 0; bottom: 0; width: 88.4pt; height: 114.5pt; }
        .lh-contact { position: absolute; top: 4pt; right: 21pt; margin: 0; padding: 0; list-style: none;
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 11pt; line-height: 1.25; color: #1c1d4f; }
        .lh-contact li { display: flex; align-items: center; justify-content: flex-end; gap: 7pt; min-height: 21pt; margin-bottom: 6.5pt; text-align: right; }
        .lh-contact svg { width: 21pt; height: 21pt; flex: none; }
        .lh-company { position: absolute; left: 0; right: 0; bottom: 9pt; text-align: center; color: #1c1d4f;
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 10.5pt; }
        .lh-company b { color: #10766a; padding: 0 3pt; }

        .content-wrapper {
            padding-top: 187pt;
            padding-bottom: 154pt;
            padding-left: 14pt;
            padding-right: 14pt;
        }

        /*
        |------------------------------------------------------------------
        | HEADER ROW: Our Ref | TITLE | Solicitor Ref + Date  (one line)
        | Right cell 30% + 9pt font prevents long refs wrapping badly
        |------------------------------------------------------------------
        */
        .header-row {
            display: table;
            width: 100%;
            margin-bottom: 7pt;
        }
        .header-left {
            display: table-cell;
            width: 65%;
            vertical-align: middle;
            font-weight: bold;
            font-size: 11pt;
            white-space: nowrap;
        }
        .header-center { display: none; }
        .header-right {
            display: table-cell;
            width: 35%;
            vertical-align: middle;
            text-align: right;
            font-size: 9pt;
            line-height: 1.4;
        }
        .report-type {
            color: #008001;
            font-weight: bold;
        }

        /* Tables — slightly slimmer padding than before */
        .main-table, .section-table {
            width: 100%;
            border-collapse: collapse;
            border: 1.5pt solid #000;
            margin-bottom: 5pt;
        }
        .main-table td, .section-table td {
            border: 1pt solid #000;
            padding: 4pt 8pt;   /* reduced top/bottom from 5pt to 4pt */
            vertical-align: top;
        }
        .table-header, .section-header {
            background-color: #f0f0f0;
            font-weight: bold;
            text-align: center;
        }

        /* Content paragraphs */
        .content-section {
            margin-bottom: 5pt;
            text-align: justify;
            line-height: 1.35;
            font-size: 10pt;
        }
        .content-section p { margin: 0; }

        /* Signature */
        .signature-section {
            margin-top: 8pt;
            font-size: 10pt;
            line-height: 1.5;
        }
        .company-name {
            font-weight: bold;
            margin-top: 8pt;
        }
    </style>
    @include('letters.partials.screen')
</head>
<body>
    @include('letters.partials.toolbar')

    <div class="header">
        <div class="lh-tagline">Medico-legal Reports<b>|</b>Rehabilitation<b>|</b>Diagnostics</div>
        <img class="lh-logo" src="/images/ml-doctors-logo.jpg" alt="ML Doctors – Medico-Legal Reporting">
        <svg class="lh-shapes-top" viewBox="1230 0 184 230" aria-hidden="true">
            <polygon points="1240,0 1390,0 1315,75" fill="#1c1d4f"/>
            <polygon points="1390,108 1452,170 1390,232 1328,170" fill="#1c1d4f"/>
            <polygon points="1305,-14 1367,48 1305,110 1243,48" fill="none" stroke="#10766a" stroke-width="6"/>
            <polygon points="1400,50 1455,105 1400,160 1345,105" fill="none" stroke="#10766a" stroke-width="6"/>
            <polygon points="1325,118 1377,170 1325,222 1273,170" fill="none" stroke="#10766a" stroke-width="6"/>
        </svg>
    </div>

    <div class="footer">
        <svg class="lh-shapes-bottom" viewBox="0 90 210 272" aria-hidden="true">
            <polygon points="0,98 120,215 85,250 0,165" fill="#10766a"/>
            <polygon points="10,250 122,362 0,362 0,260" fill="#10766a"/>
            <polygon points="105,300 167,362 43,362" fill="#10766a"/>
            <polygon points="118,148 170,200 118,252 66,200" fill="none" stroke="#1c1d4f" stroke-width="6"/>
            <polygon points="48,213 103,268 48,323 -7,268" fill="none" stroke="#1c1d4f" stroke-width="6"/>
            <polygon points="138,263 200,325 138,387 76,325" fill="none" stroke="#1c1d4f" stroke-width="6"/>
        </svg>
        <ul class="lh-contact">
            <li>www.mldoctors.com <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="12" fill="#10766a"/><g fill="none" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="6.5"/><path d="M5.5 12h13M12 5.5c2 2 2.6 4.3 2.6 6.5s-.6 4.5-2.6 6.5M12 5.5c-2 2-2.6 4.3-2.6 6.5s.6 4.5 2.6 6.5"/></g></svg></li>
            <li>info@mldoctors.com <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="12" fill="#10766a"/><g fill="none" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="5.5" y="7.5" width="13" height="9" rx="1.5"/><path d="m6 8.5 6 4.5 6-4.5"/></g></svg></li>
            <li>0161 839 3703 <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="12" fill="#10766a"/><g fill="none" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9.2 6.5 7.6 6.6c-.8.1-1.3.8-1.1 1.6.9 4.4 4.9 8.4 9.3 9.3.8.2 1.5-.3 1.6-1.1l.1-1.6c0-.4-.2-.8-.6-.9l-2.1-.8c-.4-.1-.8 0-1 .3l-.6.8c-1.7-.8-3-2.1-3.8-3.8l.8-.6c.3-.2.4-.6.3-1L9.9 7c-.1-.3-.4-.5-.7-.5Z"/></g></svg></li>
            <li>ML House, 9 North Street<br>Manchester, M8 8RE <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="12" fill="#10766a"/><g fill="none" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 18s-4.5-4.4-4.5-7.6a4.5 4.5 0 0 1 9 0C16.5 13.6 12 18 12 18Z"/><circle cx="12" cy="10.4" r="1.6"/></g></svg></li>
        </ul>
        <div class="lh-company">Company No. 06848520<b>|</b>Vat No. 971 4778 79<b>|</b>ICO No. ZA076190</div>
    </div>

    <div class="content-wrapper">

        <!-- TITLE (left) | Our Ref + Solicitor Ref + Date (right) — always one line -->
        <div class="header-row">
            <div class="header-left">
                INSTRUCTION LETTER FOR <span class="report-type">{{ strtoupper($reportType) }}</span> Report
            </div>
            <div class="header-center"></div>
            <div class="header-right">
                Our Ref: {{ $ourReference }}<br>
                IP Ref: {{ $solicitorReference }}<br>
                Date: {{ $date ?? \Carbon\Carbon::now()->format('d/m/Y') }}
            </div>
        </div>

        <table class="main-table">
            <tr>
                <td class="table-header" style="width:25%;">Report Type</td>
                <td class="table-header" style="width:25%;">Client Name</td>
                <td class="table-header" style="width:25%;">Date of Birth</td>
                <td class="table-header" style="width:25%;">Incident Date</td>
            </tr>
            <tr>
                <td style="text-align:center;">{{ $reportType }}</td>
                <td style="text-align:center;">{{ $clientName }}</td>
                <td style="text-align:center;">{{ $clientDOB }}</td>
                <td style="text-align:center;">{{ $incidentDate }}</td>
            </tr>
        </table>

        <table class="section-table">
            <tr>
                <td class="section-header" style="width:25%;">Client Address</td>
                <td class="section-header" style="width:25%;">Client's Contact</td>
                <td class="section-header" style="width:25%;">Expert Name</td>
                <td class="section-header" style="width:25%;">Instructing Party Details</td>
            </tr>
            <tr>
                <td style="vertical-align:top;">{{ $clientAddress }}</td>
                <td style="vertical-align:middle; text-align:center;">{{ $claimantContact }}</td>
                <td style="vertical-align:middle; text-align:center;">{{ $expertName }}</td>
                <td style="vertical-align:top;">{!! $instructingPartyDetails !!}</td>            </tr>
        </table>

        <div class="content-section" style="margin-top:10pt;">
            <p>We have been instructed to obtain a comprehensive, independent medical legal report in relation to the injuries sustained by the claimant. Please find attached the instruction letter received from the instructing party for your reference. Should you wish to view any aspect of the instruction or require further information, please do not hesitate to contact us.</p>
        </div>

        <div class="content-section">
            <p>It is essential for our assessment of the claimant's injuries to determine the extent and duration of any ongoing disability. Accordingly, in the <strong>Prognosis</strong> section, please provide specific comments on any continuing symptoms, limitations, or effects on daily living.</p>
        </div>

        <div class="content-section">
            <p>Where ongoing disability is identified, kindly outline the degree of pain, suffering, or inconvenience experienced, and, where possible, offer your opinion on the likely timeframe for recovery or whether the condition is expected to resolve. Please also indicate whether any continuing symptoms may be attributable to pre-existing conditions or unrelated factors.</p>
        </div>

        <div class="content-section">
            <p>To comply with the Civil Procedure Rules (CPR) Part 35 and related Practice Direction 35, please include a statement above your signature confirming that the contents of your report are true and accurate to the best of your knowledge and belief.</p>
        </div>

        <div class="content-section">
            <p>We would appreciate receiving your completed report after the appointment at your earliest convenience.</p>
            <p>We look forward to receiving the appointment details.</p>
        </div>

        <div class="signature-section">
            <p>Yours sincerely,</p>
            <div class="company-name">{{ $companyName }}</div>
        </div>

    </div>

</body>
</html>