{{-- Copied from the old system's PDF letters (wording unchanged); filled by App\Support\CaseLetter. --}}
<!DOCTYPE html>
<html lang="en">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Appointment Letter to Client</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 9.5pt;
            color: #333;
            line-height: 1.35;
            width: 100%;
        }

        .header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            width: 100%;
        }

        .header img {
            width: 100%;
            display: block;
        }

        .footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            width: 100%;
        }

        .footer img {
            width: 100%;
            display: block;
        }

        .content-wrapper {
            padding-top: 187pt;
            padding-bottom: 154pt;
            padding-left: 20pt;
            padding-right: 20pt;
        }

        .date-row {
            font-weight: bold;
            margin-bottom: 8pt;
        }

        .meta-row {
            display: table;
            width: 100%;
            margin-bottom: 8pt;
        }

        .meta-left {
            display: table-cell;
            width: 55%;
            vertical-align: top;
            line-height: 1.4;
        }

        .meta-right {
            display: table-cell;
            width: 45%;
            vertical-align: top;
            line-height: 1.4;
            text-align: right;
        }

        .greeting {
            margin-bottom: 5pt;
            font-weight: bold;
        }

        .subject {
            margin-bottom: 8pt;
            text-decoration: underline;
            font-weight: bold;
        }

        .para {
            margin-bottom: 6pt;
        }

        .appt-table {
            width: 100%;
            border-collapse: collapse;
            border: 1pt solid #000;
            margin: 8pt 0;
        }

        .appt-table td {
            border: 1pt solid #000;
            padding: 5pt 8pt;
            vertical-align: top;
        }

        .appt-table .label {
            width: 30%;
            background-color: #f5f5f5;
            font-weight: bold;
        }

        .closing {
            margin-top: 10pt;
        }

        .company-name {
            font-weight: bold;
            margin-top: 4pt;
        }

        .highlight-notice {
            background-color: #fef2f2;
            border-left: 3pt solid #ef4444;
            padding: 6pt 8pt;
            margin: 6pt 0;
            color: #991b1b;
            font-weight: bold;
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

        <div class="date-row">{{ now()->format('jS F Y') }}</div>

        <div class="meta-row">
            <div class="meta-left">
                <strong>{{ $case->client?->full_name }}</strong><br>
                @if($case->client?->address_line_1)
                    {{ $case->client->address_line_1 }}<br>
                @endif
                @if($case->client?->address_line_2)
                    {{ $case->client->address_line_2 }}<br>
                @endif
                @if($case->client?->city)
                    {{ $case->client->city }}<br>
                @endif
                @if($case->client?->postcode)
                    {{ $case->client->postcode }}
                @endif
            </div>
            <div class="meta-right">
                <strong>Solicitor Reference:</strong> {{ $case->ip_reference_no ?? 'N/A' }}<br>
                <strong>Our Reference:</strong> {{ $case->our_ref }}
            </div>
        </div>

        <div class="greeting">Dear {{ $case->client?->full_name }}</div>
        <div class="subject">Re: Medical Appointment</div>

        <div class="para">
            <p>We are acting on behalf of <strong>{{ $case->instructingParty?->name ?? 'your instructing solicitors' }}</strong> regarding your accident on <strong>{{ $case->accident_date ? $case->accident_date->format('jS F Y') : 'the recorded date' }}</strong>.</p>
        </div>

        <div class="para">
            <p>We would like to inform you that a medical examination has been arranged with our expert in relation to the injuries sustained in the index accident.</p>
        </div>

        <table class="appt-table">
            <tr>
                <td class="label">Expert</td>
                <td><strong>{{ trim(($appointment?->medicalExpert?->title ? $appointment->medicalExpert->title.' ' : '').($appointment?->medicalExpert?->name ?? '')) ?: 'Appointed Expert' }}</strong></td>
            </tr>
            <tr>
                <td class="label">Appointment Date &amp; Time</td>
                <td>
                    <strong>
                        {{ $appointment?->appointment_date ? $appointment->appointment_date->format('jS F Y, l') : 'Date TBC' }}
                        @if($appointment?->appointment_time)
                            at {{ date('g:i A', strtotime($appointment->appointment_time)) }}
                        @endif
                    </strong>
                </td>
            </tr>
            <tr>
                <td class="label">Appointment Address</td>
                <td>
                    <strong>
                        @if($appointment?->venue_name)
                            {{ $appointment->venue_name }},
                        @endif
                        {{ $appointment?->venue_address ?? $appointment?->medicalExpert?->address ?? 'Clinic address provided upon booking' }}
                    </strong>
                </td>
            </tr>
        </table>

        <div class="para">
            <p>If you are unable to attend or wish to rearrange your appointment, please call us on <strong>{{ $company->company_phone ?? '0161 839 3703' }}</strong>.</p>
        </div>

        <div class="para">
            <p>If possible, please arrive 15 minutes before your scheduled appointment time.</p>
        </div>

        <div class="para">
            <p><strong>Important Notice: A cancellation fee of £150.00 will apply</strong> if you cancel your appointment at short notice or fail to attend.</p>
        </div>

        <div class="para">
            <p>Please bring two forms of ID: one photo ID (passport, driving licence, or BRP) and one recent utility bill.</p>
        </div>

        <div class="para">
            <p>We trust you will make every effort to attend and look forward to receiving your confirmation.</p>
        </div>

        <div class="closing">
            <p>Yours Sincerely,</p>
            <div class="company-name">ML Doctors</div>
        </div>

    </div>

</body>

</html>