{{-- Copied from the old system's PDF letters (wording unchanged); filled by App\Support\CaseLetter. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Rehabilitation Instructions Letter</title>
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
        .highlight {
            color: #0284c7;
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

        @php
            $treatmentType = $rehab?->effective_treatment_type ?: 'Not specified';
            $rehabProvider = $rehab?->rehabCompany?->party_name ?? 'the rehabilitation provider';
            $expertName = $case->currentAppointment?->medicalExpert?->name ?? 'the instructing expert';
        @endphp

        <div class="header-row">
            <div class="header-left" style="width:45%; font-size:9pt; font-weight:normal;">
                {{ $rehabProvider }}
            </div>
            <div class="header-right" style="width:55%;">
                <strong>Date:</strong> {{ now()->format('d/m/Y') }}<br>
                <strong>Our Ref:</strong> {{ $case->our_ref }}<br>
                <strong>Solicitor Ref:</strong> {{ $case->ip_reference_no ?? 'N/A' }}
            </div>
        </div>

        <div style="text-align:center; font-weight:bold; font-size:11pt; margin-bottom:8pt;">
            INSTRUCTION LETTER FOR <span style="color:#008001;">{{ strtoupper($treatmentType) }}</span>
        </div>

        <table class="main-table">
            <tr>
                <td class="table-header" style="width:20%;">Rehab Treatment Type</td>
                <td class="table-header" style="width:15%;">No of Sessions</td>
                <td class="table-header" style="width:25%;">Client Name</td>
                <td class="table-header" style="width:20%;">Date of Birth</td>
                <td class="table-header" style="width:20%;">Incident Date</td>
            </tr>
            <tr>
                <td style="text-align:center;">{{ $treatmentType }}</td>
                <td style="text-align:center;">{{ $rehab?->number_of_sessions ?? 'N/A' }}</td>
                <td style="text-align:center;">{{ $case->client?->full_name }}</td>
                <td style="text-align:center;">{{ $case->client?->dob ? $case->client->dob->format('d/m/Y') : 'N/A' }}</td>
                <td style="text-align:center;">{{ $case->accident_date ? $case->accident_date->format('d/m/Y') : 'N/A' }}</td>
            </tr>
        </table>

        <table class="section-table">
            <tr>
                <td class="section-header" style="width:50%;">Client Address</td>
                <td class="section-header" style="width:50%;">Instructing Party</td>
            </tr>
            <tr>
                <td style="vertical-align:top;">{{ $case->client?->full_address ?? 'Not specified' }}</td>
                <td style="vertical-align:top;">
                    {{ $case->instructingParty?->name ?? 'Instructing Party' }}<br>
                    {{ $case->instructingParty?->address ?? '' }}
                </td>
            </tr>
            <tr>
                <td class="section-header" style="width:50%;">Claimant's Contact Number</td>
                <td class="section-header" style="width:50%;">Expert Name</td>
            </tr>
            <tr>
                <td style="vertical-align:middle; text-align:center;">{{ $case->client?->mobile ?? $case->client?->landline ?? 'N/A' }}</td>
                <td style="vertical-align:middle; text-align:center;">{{ $case->currentAppointment?->medicalExpert?->name ?? 'N/A' }}</td>
            </tr>
        </table>

        <div class="content-section" style="margin-top:6pt;">
            <p>We are writing to formally instruct <strong style="color:#008001;">{{ $rehabProvider }}</strong> to arrange a course of <strong style="color:#008001;">{{ $treatmentType }}</strong> as recommended by <strong style="color:#008001;">{{ $expertName }}</strong> in their initial medical report on the above-named client.</p>
        </div>

        <div class="content-section">
            <p>For your attention and reference, we have attached a copy of the initial report by <strong style="color:#008001;">{{ $expertName }}</strong>.</p>
        </div>

        <div class="content-section">
            <p>Please schedule the appointment for the initial assessment and send us the details at the earliest convenience.</p>
        </div>

        <div class="content-section">
            <p>Please deliver the treatment in accordance with professional and clinical standards and furnish updates on progress, non-attendance, or completion as necessary.</p>
        </div>

        <div class="content-section">
            <p>Should you require any further information, please let us know and we will be happy to assist.</p>
        </div>

        <div class="content-section">
            <p>We look forward to receiving your confirmation of the appointment and treatment plan.</p>
        </div>

        <div class="signature-section">
            <p>Yours sincerely,</p>
            <div class="company-name">ML Doctors</div>
        </div>

    </div>

</body>
</html>
