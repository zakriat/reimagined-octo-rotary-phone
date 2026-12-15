{{-- Copied from the old system's PDF letters (wording unchanged); filled by App\Support\CaseLetter. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Instructions Letter to Medical Expert</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: Arial, sans-serif;
            font-size: 10pt;
            color: #000;
            line-height: 1.35;
            width: 100%;
        }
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
            padding-left: 20pt;
            padding-right: 20pt;
        }
        .header-row {
            display: table;
            width: 100%;
            margin-bottom: 8pt;
        }
        .header-left {
            display: table-cell;
            width: 65%;
            vertical-align: middle;
            font-weight: bold;
            font-size: 11pt;
        }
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
        .main-table, .section-table {
            width: 100%;
            border-collapse: collapse;
            border: 1.5pt solid #000;
            margin-bottom: 6pt;
        }
        .main-table td, .section-table td {
            border: 1pt solid #000;
            padding: 4pt 8pt;
            vertical-align: top;
        }
        .table-header, .section-header {
            background-color: #f0f0f0;
            font-weight: bold;
            text-align: center;
        }
        .content-section {
            margin-bottom: 6pt;
            text-align: justify;
            line-height: 1.35;
            font-size: 10pt;
        }
        .content-section p { margin-bottom: 4pt; }
        .signature-section {
            margin-top: 10pt;
            font-size: 10pt;
            line-height: 1.5;
        }
        .company-name {
            font-weight: bold;
            margin-top: 6pt;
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

        <div class="header-row">
            <div class="header-left" style="width:20%; font-size:9pt; font-weight:normal;">
                Our Ref: {{ $case->our_ref }}
            </div>
            <div class="header-left" style="width:50%; text-align:center;">
                INSTRUCTION LETTER FOR <span class="report-type" style="color:#dc3545;">{{ strtoupper(str_replace('_', ' ', $reportType ?? 'GP')) }}</span>
            </div>
            <div class="header-right" style="width:30%;">
                Solicitor Ref: {{ $case->ip_reference_no ?? 'N/A' }}<br>
                Date: {{ now()->format('d/m/Y') }}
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
                <td style="text-align:center;">{{ ucwords(str_replace('_', ' ', $reportType ?? 'General Practitioner')) }}</td>
                <td style="text-align:center;">{{ $case->client?->full_name }}</td>
                <td style="text-align:center;">{{ $case->client?->dob ? $case->client->dob->format('d/m/Y') : 'N/A' }}</td>
                <td style="text-align:center;">{{ $case->accident_date ? $case->accident_date->format('d/m/Y') : 'N/A' }}</td>
            </tr>
        </table>

        <table class="section-table">
            <tr>
                <td class="section-header" style="width:50%;">Client Address</td>
                <td class="section-header" style="width:50%;">Instructing Party Details</td>
            </tr>
            <tr>
                <td style="vertical-align:top;">{{ $case->client?->full_address ?? 'Not specified' }}</td>
                <td style="vertical-align:top;">
                    {{ $case->instructingParty?->name ?? 'Instructing Party' }}
                    @if($case->instructingParty?->address)
                        {{ $case->instructingParty->address }}
                    @endif
                    @if($case->instructingParty?->phone)
                        Phone: {{ $case->instructingParty->phone }}
                    @endif
                    @if($case->instructingParty?->email)
                        Email: {{ $case->instructingParty->email }}
                    @endif
                </td>
            </tr>
        </table>

        <table class="section-table">
            <tr>
                <td class="section-header" style="width:50%;">Claimant's Contact Number</td>
                <td class="section-header" style="width:50%;">Expert Name</td>
            </tr>
            <tr>
                <td style="vertical-align:middle; text-align:center;">{{ $case->client?->mobile ?? $case->client?->landline ?? 'N/A' }}</td>
                <td style="vertical-align:middle; text-align:center;">{{ $expert?->name ?? 'To be confirmed' }}</td>
            </tr>
        </table>

        <div class="content-section" style="margin-top:6pt;">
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
            <div class="company-name">ML Doctors</div>
        </div>

    </div>

</body>
</html>
