{{-- Copied from the old system's PDF letters (wording unchanged); filled by App\Support\CaseLetter. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Appointment Notification to Instructing Party</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: Arial, sans-serif;
            font-size: 10pt;
            color: #333;
            line-height: 1.4;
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
        .date-row { font-weight: bold; margin-bottom: 8pt; }
        .meta-row { display: table; width: 100%; margin-bottom: 8pt; }
        .meta-left { display: table-cell; width: 55%; vertical-align: top; line-height: 1.4; }
        .meta-right { display: table-cell; width: 45%; vertical-align: top; line-height: 1.4; text-align: right; }
        .greeting { margin-bottom: 6pt; font-weight: normal; }
        .subject { margin-bottom: 8pt; text-decoration: underline; font-weight: bold; }
        .para { margin-bottom: 7pt; }
        .section-title { font-weight: bold; margin-bottom: 4pt; color: #000; border-bottom: 1pt solid #cbd5e1; padding-bottom: 2pt; }
        .details-block { margin-bottom: 8pt; }
        .detail-row { display: table; width: 100%; margin-bottom: 3pt; }
        .detail-label { display: table-cell; width: 130pt; font-weight: bold; vertical-align: top; }
        .detail-value { display: table-cell; vertical-align: top; }
        .closing { margin-top: 10pt; }
        .company-name { font-weight: bold; margin-top: 6pt; }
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
                <strong>{{ $case->instructingParty?->name ?? 'Instructing Party' }}</strong><br>
                @if($case->instructingParty?->address)
                    {!! nl2br(e($case->instructingParty->address)) !!}<br>
                @endif
            </div>
            <div class="meta-right">
                <strong>Solicitor Reference:</strong> {{ $case->ip_reference_no ?? 'N/A' }}<br>
                <strong>Our Reference:</strong> {{ $case->our_ref }}
            </div>
        </div>

        <div class="greeting">Dear Sirs</div>
        <div class="subject">Re: {{ trim(($case->client?->first_name ?? '').' '.($case->client?->last_name ?? '')) ?: ($case->client?->full_name ?? 'Client') }}</div>

        <div class="para">
            <p>We are writing to inform you that an appointment has been scheduled for your client, <strong>{{ $case->client?->full_name }}</strong>.</p>
        </div>

        <div class="para">
            <p>The details are as follows:</p>
        </div>

        <div class="details-block">
            <div class="section-title">Client Details</div>
            <div class="detail-row">
                <span class="detail-label">Client Name:</span>
                <span class="detail-value">{{ $case->client?->full_name }}</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Address:</span>
                <span class="detail-value">{{ $case->client?->full_address ?? 'Not specified' }}</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Date of Accident:</span>
                <span class="detail-value">{{ $case->accident_date ? $case->accident_date->format('jS F Y') : 'N/A' }}</span>
            </div>
        </div>

        <div class="details-block">
            <div class="section-title">Appointment Details</div>
            <div class="detail-row">
                <span class="detail-label">Expert:</span>
                <span class="detail-value">{{ trim(($appointment?->medicalExpert?->title ? $appointment->medicalExpert->title.' ' : '').($appointment?->medicalExpert?->name ?? '')) ?: 'Appointed Expert' }}</span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Appointment Date:</span>
                <span class="detail-value">
                    {{ $appointment?->appointment_date ? $appointment->appointment_date->format('jS F Y, l') : 'TBC' }}
                    @if($appointment?->appointment_time)
                        at {{ date('g:i A', strtotime($appointment->appointment_time)) }}
                    @endif
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Appointment Address:</span>
                <span class="detail-value">
                    @if($appointment?->venue_name)
                        {{ $appointment->venue_name }},
                    @endif
                    {{ $appointment?->venue_address ?? $appointment?->medicalExpert?->address ?? '' }}
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Venue Type:</span>
                <span class="detail-value">{{ ucwords(str_replace('_', ' ', $appointment?->venue_type ?? 'expert_clinic')) }}</span>
            </div>
        </div>

        <div class="para">
            <p>Your client will be <strong>liable for a cancellation fee of £150.00</strong> if the appointment is cancelled at short notice or not attended.</p>
        </div>

        <div class="para">
            <p>We trust this is satisfactory for your records.</p>
            <p>If you have any queries, please do not hesitate to contact us.</p>
        </div>

        <div class="closing">
            <p>Yours Sincerely,</p>
            <div class="company-name">ML Doctors</div>
        </div>

    </div>

</body>
</html>
