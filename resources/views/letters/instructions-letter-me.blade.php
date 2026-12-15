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
        .header img { width: 100%; display: block; }

        .footer {
            position: fixed;
            bottom: 0; left: 0; right: 0;
            width: 100%;
        }
        .footer img { width: 100%; display: block; }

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
        <img src="/images/3-H.jpg" alt="ML Doctors Header">
    </div>


    <div class="footer">
        <img src="/images/3-F.jpg" alt="ML Doctors Footer">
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