@extends('layout')

@section('content')
@if($module === 'cases' && $record->exists)
<div class="crumb">Case Management / Overview</div>
<div class="titlebar">
    <div>
        <h1 class="title">CASE OVERVIEW</h1>
        <div class="subtitle">Live case activity and workflow</div>
    </div>

    <div class="case-header-right">
        <div class="ref">
            <span>Case reference</span>
            <b>{{ $record->reference ?? '#' . $record->id }}</b>
            <span class="status-pill" data-status="{{ $record->status }}">{{ $record->status ?? 'New' }}</span>
        </div>

        @include('records.partials.case-timer')
    </div>
</div>

<div
    style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:14px; flex-wrap:wrap;">
    <div style="display:flex; gap:8px;">
        <a class="btn" href="/records/cases">← Back to Cases</a>
        <a class="btn primary" href="/records/cases/{{ $record->id }}{{ request('tab') ? '?tab='.urlencode(request('tab')) : '' }}" data-view-case-link>View Case</a>
    </div>
    @unless($readOnly)
    <button type="submit" form="caseOverviewEditForm" class="btn primary">Save Case Changes</button>
    @endunless
</div>

<div class="tabs" role="tablist" aria-label="Case overview edit tabs">
    @foreach([
            'timeline' => 'Timeline',
            'client' => 'Client Information',
            'details' => 'Case Details',
            'expert' => 'Expert Assignment',
            'reports' => 'Report Tracking',
            'diagnostics' => 'Diagnostics',
            'rehab' => 'Rehab',
            'financials' => 'Financial Details',
            'documents' => 'Documents',
        ] as $tabKey => $tabLabel)
        <button type="button" @class(['tab', 'on' => $tabKey === 'timeline']) role="tab"
            aria-selected="{{ $tabKey === 'timeline' ? 'true' : 'false' }}"
            data-overview-tab="{{ $tabKey }}">{{ $tabLabel }}</button>
    @endforeach
</div>

<div class="panel">
    <form id="caseOverviewEditForm" method="post" enctype="multipart/form-data"
        action="/records/cases/{{ $record->id }}">
        @csrf
        @method('PUT')
        {{-- The tab open when saving; the page comes back to it after the save. --}}
        <input type="hidden" name="_return_tab" value="{{ request('tab', 'timeline') }}" data-return-tab>

        <div class="tab-pane" data-overview-pane="client" hidden>
            <section class="card">
                <div class="headrow">
                    <h2>Client Information</h2><span class="tag">Editable</span>
                </div>
                <div class="fieldgrid">
                    <label>Instructing Party
                        <span class="case-ip-picker">
                            <input id="caseInstructingParty" name="instructing_party" list="ipEditOptions"
                                value="{{ old('instructing_party', $record->data['instructing_party'] ?? '') }}"
                                placeholder="Search existing IPs" autocomplete="off">
                            <button type="button" class="btn directory-add-btn" data-open-directory-form="ip"
                                data-directory-target="#caseInstructingParty">＋ Add New IP</button>
                        </span>
                        <datalist id="ipEditOptions">@foreach($ips as $ipItem)
                        <option value="{{ $ipItem->title }}"></option>@endforeach
                        </datalist>
                    </label>
                    <label>IP Reference Number<input name="ip_reference" maxlength="100"
                            value="{{ old('ip_reference', $record->data['ip_reference'] ?? '') }}"
                            placeholder="Enter IP reference"></label>
                    <label>Previous Reference<input name="previous_reference"
                            value="{{ old('previous_reference', $record->data['previous_reference'] ?? '') }}"
                            placeholder="Enter previous reference"></label>

                    @php($curTitle = old('client_title', $record->data['client_title'] ?? ''))
                    <label>Title
                        <select name="client_title" data-searchable>
                            <option value="">Select title</option>
                            @foreach(config('crm_lists.titles') as $opt)
                                <option value="{{ $opt }}" @selected($curTitle === $opt)>{{ $opt }}</option>
                            @endforeach
                            @if($curTitle !== '' && ! in_array($curTitle, config('crm_lists.titles'), true))
                                <option value="{{ $curTitle }}" selected>{{ $curTitle }} (previously recorded)</option>
                            @endif
                        </select>
                    </label>
                    <label>Client Name <em>*</em><input name="client_name" required
                            value="{{ old('client_name', $record->data['client_name'] ?? $record->title) }}"
                            placeholder="Full name"></label>
                    @php($dobValue = old('date_of_birth', $record->data['date_of_birth'] ?? ''))
                    @php($dobAge = filled($dobValue) ? rescue(fn() => \Illuminate\Support\Carbon::parse($dobValue)->age, null, false) : null)
                    <label>Date of Birth<input name="date_of_birth" type="date" value="{{ $dobValue }}">
                        @if($dobAge !== null)<small>Age: {{ $dobAge }}
                        {{ $dobAge === 1 ? 'year' : 'years' }}</small>@endif
                    </label>

                    <label>Client Profession<input name="client_profession"
                            value="{{ old('client_profession', $record->data['client_profession'] ?? '') }}"
                            placeholder="Enter client profession"></label>
                    <label>File Handler<input name="file_handler"
                            value="{{ old('file_handler', $record->data['file_handler'] ?? '') }}"
                            placeholder="Enter file handler name"></label>
                    <label>File Handler Email<input name="file_handler_email" type="email"
                            value="{{ old('file_handler_email', $record->data['file_handler_email'] ?? '') }}"
                            placeholder="Enter file handler email"></label>
                </div>

                {{-- Address Line 1 keeps the "address" key, so imported full addresses and letters still use it. --}}
                <div class="fieldgrid two-col">
                    <label>Address Line 1<input name="address"
                            value="{{ old('address', $record->data['address'] ?? '') }}"
                            placeholder="Enter address line 1"></label>
                    <label>Address Line 2<input name="address_line_2"
                            value="{{ old('address_line_2', $record->data['address_line_2'] ?? '') }}"
                            placeholder="Enter address line 2"></label>
                </div>
                <div class="fieldgrid">
                    <label>City<input name="city" value="{{ old('city', $record->data['city'] ?? '') }}"
                            placeholder="Enter city"></label>
                    <label>County<input name="county" value="{{ old('county', $record->data['county'] ?? '') }}"
                            placeholder="Enter county"></label>
                    <label>Postcode<input name="postcode" value="{{ old('postcode', $record->data['postcode'] ?? '') }}"
                            placeholder="Enter postcode" pattern="[A-Za-z]{1,2}[0-9][A-Za-z0-9]?\s?[0-9][A-Za-z]{2}"
                            title="Enter a UK postcode, e.g. WR2 6QG"></label>

                    {{-- Mobile Phone keeps the "phone" key used across the CRM. --}}
                    <label>Landline Phone<input name="landline" type="tel"
                            value="{{ old('landline', $record->data['landline'] ?? '') }}"
                            placeholder="Enter landline"></label>
                    <label>Mobile Phone<input name="phone" type="tel"
                            value="{{ old('phone', $record->data['phone'] ?? '') }}" placeholder="Enter mobile"></label>
                    <label>Email Address<input name="client_email" type="email"
                            value="{{ old('client_email', $record->data['client_email'] ?? '') }}"
                            placeholder="name@example.co.uk"></label>
                </div>

                <div class="subpanel-head">Generate Documents</div>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <a class="btn" target="_blank" rel="noopener"
                        href="/cases/{{ $record->id }}/documents/preview/appointment_letter_client">Appointment Letter
                        to Client</a>
                </div>
            </section>
        </div>

        <div class="tab-pane" data-overview-pane="details" hidden>
            <section class="card">
                <div class="headrow">
                    <h2>Case Details</h2><span class="tag">Editable</span>
                </div>
                @php($accidentTypes = config('crm_lists.accident_types'))
                @php($reportTypes = config('crm_lists.report_types'))
                @php($curAccidentType = old('accident_type', $record->data['accident_type'] ?? ''))
                @php($curReportType = old('report_type', $record->data['report_type'] ?? ''))
                <div class="fieldgrid">
                    <label>Accident Date<input name="accident_date" type="date"
                            value="{{ old('accident_date', $record->data['accident_date'] ?? '') }}"></label>
                    <label>Accident Type
                        <select name="accident_type" data-other-toggle="#accidentTypeOther">
                            <option value="">Select Accident Type</option>
                            @foreach($accidentTypes as $opt)
                                <option value="{{ $opt }}" @selected($curAccidentType === $opt)>{{ $opt }}</option>
                            @endforeach
                            {{-- Keep a value typed before this was a dropdown, so saving doesn't clear it. --}}
                            @if($curAccidentType !== '' && !in_array($curAccidentType, $accidentTypes, true))
                                <option value="{{ $curAccidentType }}" selected>{{ $curAccidentType }} (previously recorded)
                                </option>
                            @endif
                        </select>
                    </label>
                    <label>Status <em>*</em>
                        @php($curStatus = old('status', $record->data['status'] ?? $record->status ?? 'New'))
                        <select name="status" required>
                            @foreach(['New', 'Active', 'Awaiting report', 'Completed', 'Archived'] as $st)
                                <option value="{{ $st }}" @selected($curStatus === $st)>{{ $st }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label id="accidentTypeOther" @if($curAccidentType !== 'Other') hidden @endif>Please Specify Accident
                        Type<input name="accident_type_other"
                            value="{{ old('accident_type_other', $record->data['accident_type_other'] ?? '') }}"
                            placeholder="Enter custom accident type"></label>
                </div>
                <div class="fieldgrid">
                    <label>Report Type
                        <select name="report_type" data-other-toggle="#reportTypeOther">
                            <option value="">Select Report Type</option>
                            @foreach($reportTypes as $opt)
                                <option value="{{ $opt }}" @selected($curReportType === $opt)>{{ $opt }}</option>
                            @endforeach
                            @if($curReportType !== '' && !in_array($curReportType, $reportTypes, true))
                                <option value="{{ $curReportType }}" selected>{{ $curReportType }} (previously recorded)
                                </option>
                            @endif
                        </select>
                    </label>
                    <label id="reportTypeOther" @if($curReportType !== 'Other') hidden @endif>Please Specify Report
                        Type<input name="report_type_other"
                            value="{{ old('report_type_other', $record->data['report_type_other'] ?? '') }}"
                            placeholder="Enter custom report type"></label>
                </div>
                @if($priorCases->isNotEmpty())
                @php($priorMatches = $priorCases->where('kind', 'match'))
                @php($priorPossible = $priorCases->where('kind', 'possible'))
                <section class="prior-cases" data-prior-cases data-collapsible>
                    <div class="prior-cases-head">
                        <strong>Prior Case Records Detected</strong>
                        <button type="button" class="info-tip" aria-label="About prior case records"
                            data-tip="Cases for the same client: the same or nearly the same name, checked against date of birth, phone, claim (IP ref or accident), postcode and email. Likely matches need checking before you copy anything.">i</button>
                        @if($priorMatches->isNotEmpty())<span class="prior-count">{{ $priorMatches->count() }}
                        found</span>@endif
                        @if($priorPossible->isNotEmpty())<span
                        class="prior-count possible">{{ $priorPossible->count() }} likely</span>@endif
                        <span
                            class="prior-client">{{ $record->data['client_name'] ?? $record->title }}{{ !empty($record->data['date_of_birth']) ? ' · DOB ' . \Carbon\Carbon::parse($record->data['date_of_birth'])->format('d/m/Y') : ' · no DOB' }}</span>
                        <button type="button" class="btn more-details-toggle prior-toggle" data-collapse-toggle aria-expanded="false"
                            aria-controls="priorCasesBody">Expand <span aria-hidden="true">⌄</span></button>
                    </div>
                    <div id="priorCasesBody" data-prior-body data-collapse-body hidden>
                        @foreach(['match' => $priorMatches, 'possible' => $priorPossible] as $kind => $group)
                        @continue($group->isEmpty())
                        @if($kind === 'possible')
                            <div class="prior-group-label">Likely matches – please check <button type="button" class="info-tip"
                                    aria-label="About likely matches"
                                    data-tip="Not confirmed: a date of birth is missing or differs, or the name is spelt differently. The reasons on each card say what matched.">i</button></div>
                        @endif
                        <div class="prior-grid">
                            @foreach($group as $prior)
                            @php($p = $prior['case'])
                            @php($pd = $p->data ?? [])
                            <article class="prior-card {{ $kind === 'possible' ? 'is-possible' : '' }}">
                                <div class="prior-card-top">
                                    <span class="prior-ref">#{{ $p->reference ?? $p->id }}</span>
                                    <a class="prior-open" href="/records/{{ $p->module }}/{{ $p->id }}{{ $p->module === 'cases' ? '' : '/edit' }}" target="_blank"
                                        rel="noopener">Open Case ↗</a>
                                </div>
                                @php($priorDob = !empty($pd['date_of_birth']) ? \Carbon\Carbon::parse($pd['date_of_birth'])->format('d/m/Y') : null)
                                @php($thisDob = !empty($record->data['date_of_birth']) ? \Carbon\Carbon::parse($record->data['date_of_birth'])->format('d/m/Y') : null)
                                <div class="prior-who">
                                    <span><b>{{ $pd['client_name'] ?? $p->title }}</b>@if($prior['name'] === 'similar') <span class="prior-spelling">· spelt differently</span>@endif</span>
                                    @if($prior['dob'] === 'same')
                                        <span class="prior-dob is-same">DOB {{ $priorDob }} ✓</span>
                                    @elseif($prior['dob'] === 'differs')
                                        <span class="prior-dob is-differs">DOB {{ $priorDob }} ≠ {{ $thisDob }} (this case)</span>
                                    @else
                                        <span class="prior-dob is-missing">DOB {{ $priorDob ?? 'not recorded' }}{{ $priorDob ? ' · not recorded on this case' : '' }}</span>
                                    @endif
                                </div>
                                <div class="prior-meta">
                                    Accident:
                                    {{ !empty($pd['accident_date']) ? \Carbon\Carbon::parse($pd['accident_date'])->format('d/m/Y') : 'not recorded' }}
                                    · <b>{{ $p->status ?? 'New' }}</b>@if($p->archived_at) · Archived @endif
                                    @if(!empty($pd['client_email'])) · {{ $pd['client_email'] }} @endif
                                </div>
                                <div class="prior-matched">✓ Matched on: {{ $prior['matched'] ? implode(' · ', $prior['matched']) : 'name only' }}</div>
                                @if(!empty($pd['notes']))
                                    <p class="prior-text" data-prior-text-body>{{ $pd['notes'] }}</p>
                                    @if(mb_strlen($pd['notes']) > 220 || substr_count($pd['notes'], "\n") >= 3)
                                        <button type="button" class="prior-more" data-prior-more aria-expanded="false">Show more</button>
                                    @endif
                                @else
                                    <p class="prior-text prior-empty">No case history recorded.</p>
                                @endif
                                @if(!empty($pd['past_medical_history']))
                                    <p class="prior-pmh"><b>Past Medical History:</b> {{ $pd['past_medical_history'] }}</p>
                                @endif
                                <div class="prior-actions">
                                    @if(!empty($pd['notes']))
                                        <button type="button" class="btn {{ $kind === 'match' ? 'primary' : '' }}"
                                            data-prior-append="notes" data-prior-text="{{ $pd['notes'] }}">+ Append to
                                            Current Case History</button>
                                    @endif
                                    @if(!empty($pd['past_medical_history']))
                                        <button type="button" class="btn" data-prior-append="past_medical_history"
                                            data-prior-text="{{ $pd['past_medical_history'] }}">+ Copy Past Medical
                                            History</button>
                                    @endif
                                </div>
                            </article>
                            @endforeach
                        </div>
                        @endforeach
                    </div>
                </section>
                @endif

                <div class="fieldgrid two-col">
                    <label>Case History
                        <textarea name="notes" rows="5"
                            placeholder="Enter detailed case history, medical background, and relevant information">{{ old('notes', $record->data['notes'] ?? '') }}</textarea>
                        <small>Provide comprehensive case history including medical background, symptoms, treatments,
                            and relevant details</small>
                    </label>
                    <label>Relevant Past Medical History
                        <textarea name="past_medical_history" rows="5"
                            placeholder="Enter any previous accidents or injuries">{{ old('past_medical_history', $record->data['past_medical_history'] ?? '') }}</textarea>
                        <small>List any previous accidents, injuries, or medical conditions</small>
                    </label>
                </div>
            </section>

            <section class="card more-details" data-collapsible>
                <div class="headrow">
                    <h2>More Details</h2>
                    <button type="button" class="btn more-details-toggle" data-collapse-toggle aria-expanded="false"
                        aria-controls="moreDetailsBody">Expand <span aria-hidden="true">⌄</span></button>
                </div>
                <div id="moreDetailsBody" data-collapse-body hidden>
                    <div class="fieldgrid">
                        <label>Instructing Party Type
                            @php($curPartyType = old('party_type', $record->data['party_type'] ?? ''))
                            <select name="party_type">
                                <option value="">Select type</option>
                                @foreach(['Solicitor', 'Insurer', 'Local authority', 'Individual / litigant in person', 'Other organisation'] as $opt)
                                    <option value="{{ $opt }}" @selected($curPartyType === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Sector<input name="case_type"
                                value="{{ old('case_type', $record->data['case_type'] ?? '') }}"></label>
                        <label>Service Area
                            @php($curService = old('service_area', $record->data['service_area'] ?? ''))
                            <select name="service_area" data-other-toggle="#serviceAreaOther" data-other-value="Other expert service">
                                <option value="">Select service</option>
                                @foreach(['Medical report', 'Psychology / psychiatry', 'Diagnostics', 'Rehabilitation', 'Other expert service'] as $opt)
                                    <option value="{{ $opt }}" @selected($curService === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label id="serviceAreaOther" @if($curService !== 'Other expert service') hidden @endif>Please Specify Service<input
                                name="service_area_other" maxlength="255"
                                value="{{ old('service_area_other', $record->data['service_area_other'] ?? '') }}"
                                placeholder="Enter the service needed"></label>
                        <label>Report / Expertise Required<input name="expertise_required" maxlength="255"
                                value="{{ old('expertise_required', $record->data['expertise_required'] ?? '') }}"
                                placeholder="Describe the report or expert discipline"></label>
                        <label>Claim / Case Number<input name="claim_number"
                                value="{{ old('claim_number', $record->data['claim_number'] ?? '') }}"></label>
                        <label>Court / Venue<input name="venue"
                                value="{{ old('venue', $record->data['venue'] ?? '') }}"></label>
                        <label>Medical Reference<input name="medical_ref_no"
                                value="{{ old('medical_ref_no', $record->data['medical_ref_no'] ?? '') }}"></label>
                        <label>Instructions Received<input name="instructions_received" type="date"
                                value="{{ old('instructions_received', $record->data['instructions_received'] ?? '') }}"></label>
                        <label>Due Date<input name="due_date" type="date"
                                value="{{ old('due_date', $record->data['due_date'] ?? ($record->due_date ? $record->due_date->toDateString() : '')) }}"></label>
                    </div>
                    <div class="fieldgrid two-col">
                        <label>Questions or Scope for the Expert<textarea name="expert_scope"
                                rows="4">{{ old('expert_scope', $record->data['expert_scope'] ?? '') }}</textarea></label>
                        <label>Brief Matter Summary<textarea name="matter_summary"
                                rows="4">{{ old('matter_summary', $record->data['matter_summary'] ?? '') }}</textarea></label>
                    </div>
                </div>
            </section>
        </div>

        <div class="tab-pane" data-overview-pane="expert" hidden>
            <section class="card">
                <div class="headrow">
                    <h2>Expert Assignment &amp; Appointments</h2>
                    <button type="button" class="btn" data-open-directory-form="expert"
                        data-directory-target="#exp_name">+ Add New ME</button>
                </div>

                <div class="fieldgrid">
                    @php($currentExpert = old('expert', $record->data['expert'] ?? $record->data['medical_expert'] ?? ''))
                    <div class="field span-2">
                        <label class="label" for="exp_name">Expert Name</label>
                        <select id="exp_name" name="expert" data-expert-select>
                            <option value="">Select Expert</option>
                            @foreach($experts as $ex)
                                <option value="{{ $ex->title }}" @selected($currentExpert === $ex->title)
                                    data-speciality="{{ $ex->data['speciality'] ?? '' }}"
                                    data-gmc="{{ $ex->data['gmc_number'] ?? '' }}"
                                    data-standard-rate="{{ $ex->data['standard_rate'] ?? '' }}"
                                    data-urgent-rate="{{ $ex->data['urgent_rate'] ?? '' }}"
                                    data-phone="{{ ($ex->data['phone'] ?? '') ?: ($ex->data['mobile'] ?? '') }}"
                                    data-email="{{ $ex->data['email'] ?? '' }}">{{ $ex->title }}</option>
                            @endforeach
                            {{-- Keep an expert saved on the case even if they are not (or no longer) in the directory,
                            so saving doesn't clear it. --}}
                            @if($currentExpert !== '' && !$experts->contains('title', $currentExpert))
                                <option value="{{ $currentExpert }}" selected>{{ $currentExpert }} (not in directory)
                                </option>
                            @endif
                        </select>
                    </div>

                    <div class="field">
                        <label class="label" for="exp_instructions_sent">Date Instructions Sent to ME</label>
                        <input id="exp_instructions_sent" name="expert_instructions_sent" type="date"
                            value="{{ old('expert_instructions_sent', $record->data['expert_instructions_sent'] ?? '') }}">
                        <small style="color:#687787;font-size:10.5px;">Date when instructions were sent to Medical
                            Expert</small>
                    </div>
                    <section class="expert-card" data-expert-card hidden aria-live="polite">
                        <div class="expert-card-head">
                            <span class="expert-avatar" data-expert-initials></span>
                            <div class="expert-card-title">
                                <span class="expert-card-kicker">Medical Expert</span>
                                <strong><span data-expert-name></span><span class="expert-speciality"
                                        data-expert-speciality></span></strong>
                            </div>
                            <span class="expert-gmc" data-expert-gmc></span>
                        </div>
                        <div class="expert-card-stats">
                            <div class="expert-stat standard"><span>Standard rate</span><b data-expert-standard>—</b>
                            </div>
                            <div class="expert-stat urgent"><span>Urgent rate</span><b data-expert-urgent>—</b></div>
                            <div class="expert-stat"><span>Phone</span><b data-expert-phone>—</b></div>
                            <div class="expert-stat"><span>Email</span><b data-expert-email>—</b></div>
                        </div>
                    </section>
                </div>

                <div class="fieldgrid cols-4">
                    <div class="field">
                        <label class="label" for="exp_appt_date">Date of Appointment</label>
                        <input id="exp_appt_date" name="appointment_date" type="date"
                            value="{{ old('appointment_date', $record->data['appointment_date'] ?? '') }}">
                        <small style="color:#687787;font-size:10.5px;">Select the appointment date with the medical
                            expert</small>
                    </div>
                    <div class="field">
                        <label class="label" for="exp_appt_time">Appointment Time</label>
                        <select id="exp_appt_time" name="appointment_time">
                            <option value="">Select Time Slot</option>
                            @php($timeSlots = ['08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00', '17:30', '18:00', '18:30', '19:00'])
                            {{-- Imported times carry seconds ("11:30:00"): match on hours and minutes. A time that isn't a slot
                            stays as its own option, so saving the case never wipes it. --}}
                            @php($curApptTime = (string) old('appointment_time', $record->data['appointment_time'] ?? ''))
                            @php($curApptTime = preg_match('/^(\d{1,2}):(\d{2})/', $curApptTime, $hm) ? sprintf('%02d:%s', $hm[1], $hm[2]) : $curApptTime)
                            @foreach($timeSlots as $slot)
                                <option value="{{ $slot }}" @selected($curApptTime === $slot)>{{ $slot }}</option>
                            @endforeach
                            @if($curApptTime !== '' && !in_array($curApptTime, $timeSlots, true))
                                <option value="{{ $curApptTime }}" selected>{{ $curApptTime }} (previously recorded)</option>
                            @endif
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="exp_appt_status">Appointment Status</label>
                        <select id="exp_appt_status" name="appointment_status">
                            <option value="">Select Status</option>
                            @php($curApptStatus = old('appointment_status', $record->data['appointment_status'] ?? ''))
                            @foreach(['Attended', 'DNA', 'Reschedule', 'Re-examination'] as $st)
                                <option value="{{ $st }}" @selected($curApptStatus === $st)>{{ $st }}</option>
                            @endforeach
                            @if($curApptStatus !== '' && !in_array($curApptStatus, ['Attended', 'DNA', 'Reschedule', 'Re-examination'], true))
                                <option value="{{ $curApptStatus }}" selected>{{ $curApptStatus }} (previously recorded)
                                </option>
                            @endif
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="exp_appt_duration">Appointment Duration</label>
                        <select id="exp_appt_duration" name="appointment_duration">
                            <option value="">Select Duration</option>
                            @php($durations = ['0.5 hour', '1 hour', '1.5 hours', '2 hours', '3 hours'])
                            @php($curApptDuration = (string) old('appointment_duration', $record->data['appointment_duration'] ?? ''))
                            @foreach($durations as $dur)
                                <option value="{{ $dur }}" @selected($curApptDuration === $dur)>{{ $dur }}</option>
                            @endforeach
                            @if($curApptDuration !== '' && !in_array($curApptDuration, $durations, true))
                                <option value="{{ $curApptDuration }}" selected>{{ $curApptDuration }} (previously recorded)</option>
                            @endif
                        </select>
                    </div>
                </div>

                <div class="subpanel-head venue-head">Venue Information</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="exp_venue_type">Venue Type</label>
                        <select id="exp_venue_type" name="venue_type">
                            <option value="">Select Venue Type</option>
                            @php($curVenueType = old('venue_type', $record->data['venue_type'] ?? ''))
                            @foreach(['Expert Clinic', 'Hospital', 'Client Home', 'Neutral Venue', 'Video Call'] as $vt)
                                <option value="{{ $vt }}" @selected($curVenueType === $vt)>{{ $vt }}</option>
                            @endforeach
                            @if($curVenueType !== '' && !in_array($curVenueType, ['Expert Clinic', 'Hospital', 'Client Home', 'Neutral Venue', 'Video Call'], true))
                                <option value="{{ $curVenueType }}" selected>{{ $curVenueType }} (previously recorded)
                                </option>
                            @endif
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="exp_venue_name">Venue Name</label>
                        <input id="exp_venue_name" name="venue_name" type="text"
                            value="{{ old('venue_name', $record->data['venue_name'] ?? '') }}"
                            placeholder="Enter venue name">
                    </div>
                    <div class="field">
                        <label class="label" for="exp_venue_phone">Venue Phone Contact</label>
                        <input id="exp_venue_phone" name="venue_phone" type="text"
                            value="{{ old('venue_phone', $record->data['venue_phone'] ?? '') }}"
                            placeholder="Enter venue phone">
                    </div>
                    <div class="field" style="grid-column:1/-1;">
                        <label class="label" for="exp_venue_address">Venue Address</label>
                        <span class="venue-address-row">
                            <textarea id="exp_venue_address" name="venue_address" rows="2"
                                placeholder="Enter full venue address">{{ old('venue_address', $record->data['venue_address'] ?? '') }}</textarea>
                            {{-- <button type="button" class="btn venue-map-btn" data-map-for="#exp_venue_address"
                                title="Open this address in Google Maps"
                                aria-label="Open venue address in Google Maps">Open map ↗</button> --}}
                        </span>
                    </div>
                    <div class="field" style="grid-column:1/-1;">
                        <label class="label" for="exp_special_instructions">Special Instructions</label>
                        <textarea id="exp_special_instructions" name="expert_special_instructions" rows="2"
                            placeholder="Enter any special instructions for the medical expert">{{ old('expert_special_instructions', $record->data['expert_special_instructions'] ?? '') }}</textarea>
                    </div>
                </div>

                {{-- Reschedule / re-examination (records in the Appointments section, linked to this case). --}}
                <div class="appointment-actions">
                    <button type="button" class="btn appt-action reschedule" data-appointment-open="reschedule">↻ Reschedule appointment</button>
                    <button type="button" class="btn appt-action reexam" data-appointment-open="re-examination">＋ Add re-examination</button>
                </div>

                <div class="subpanel-head">Expert Documents</div>
                <div class="fieldgrid expert-docs-grid">
                    <div class="field">
                        <label class="label" for="exp_doc_type">Document Type</label>
                        <select id="exp_doc_type" name="expert_document_type">
                            <option value="">Select document type...</option>
                            @foreach(config('crm_lists.expert_document_types') as $dt)
                                <option value="{{ $dt }}" @selected(old('expert_document_type', $record->data['expert_document_type'] ?? '') === $dt)>{{ $dt }}</option>
                            @endforeach
                        </select>
                    </div>
                    @include('records.partials.dropzone', ['name' => 'expert_document_file', 'id' => 'exp_doc_file', 'label' => 'Expert document', 'hint' => 'PDF, Word, JPEG or PNG · 10 MB maximum', 'accept' => '.pdf,.doc,.docx,.jpg,.jpeg,.png', 'drop' => 'Drop the expert document here', 'wrapClass' => 'span-2', 'compact' => true])
                </div>
                @php($expertDocs = $documents->where('source', 'expert'))
                @if($record->exists)
                    <div class="expert-doc-list" id="expertDocuments" aria-label="Uploaded expert documents" data-collapsible>
                        <div class="expert-doc-list-head">
                            <strong>Uploaded expert documents</strong>
                            <span class="tag">{{ $expertDocs->count() }} {{ $expertDocs->count() === 1 ? 'file' : 'files' }}</span>
                            @if($expertDocs->isNotEmpty())
                                <button type="button" class="btn more-details-toggle expert-doc-toggle" data-collapse-toggle aria-expanded="true"
                                    aria-controls="expertDocsBody">Collapse <span aria-hidden="true">⌃</span></button>
                            @endif
                        </div>
                        <div id="expertDocsBody" data-collapse-body>
                        @forelse($expertDocs as $doc)
                            <div class="expert-doc-row">
                                <span class="expert-doc-icon" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M7 3h13l6 6v20H7z" fill="#e8f5f8" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/><path d="M20 3v7h6" fill="#ffc72c" stroke="#111" stroke-width="2" stroke-linejoin="round"/><path d="M11 15h11M11 19h11M11 23h7" stroke="#111" stroke-width="2" stroke-linecap="round"/></svg></span>
                                <div class="expert-doc-copy">
                                    <strong title="{{ $doc->name }}">{{ $doc->name }}</strong>
                                    <small>{{ \Carbon\Carbon::parse($doc->created_at)->format('d M Y, H:i') . ($doc->uploaded_by ? ' · '.$doc->uploaded_by : '') }}</small>
                                </div>
                                <span class="status-pill expert-doc-type">{{ $doc->category ?: 'Expert document' }}</span>
                                @include('records.partials.document-actions', ['doc' => $doc])
                            </div>
                        @empty
                            <p class="expert-doc-empty">No expert documents uploaded yet. Choose a type, add the file and save.</p>
                        @endforelse
                        </div>
                    </div>
                @endif

                <div class="subpanel-head">Generate Documents</div>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <a class="btn" target="_blank" rel="noopener"
                        href="/cases/{{ $record->id }}/documents/preview/instructions_letter_me">Instructions Letter to
                        ME</a>
                    <a class="btn" target="_blank" rel="noopener"
                        href="/cases/{{ $record->id }}/documents/preview/appointment_letter_client">Appointment Letter
                        to Client</a>
                    <a class="btn" target="_blank" rel="noopener"
                        href="/cases/{{ $record->id }}/documents/preview/appointment_letter_ip"
                        style="border-color:#0891b2; color:#0e7490;">Appointment Letter to IP</a>
                </div>

                <div style="display:flex; justify-content:flex-end; margin-top:16px;">
                    <button type="submit" form="caseOverviewEditForm" class="btn primary">Save Expert
                        Assignment</button>
                </div>
            </section>

            @if($appointmentHistory->isNotEmpty())
                @php($apptRows = $appointmentHistory->map(fn ($a) => \App\Support\CaseAppointments::row($a)))
                @php($reschedCount = $apptRows->where('kind', 'Reschedule')->count())
                @php($reexamCount = $apptRows->where('kind', 'Re-examination')->count())
                <section class="appt-history" data-collapsible style="margin-top:14px;">
                    <div class="appt-history-head">
                        <strong>Appointment history</strong>
                        <span class="appt-count">{{ $apptRows->count() }} {{ $apptRows->count() === 1 ? 'record' : 'records' }}</span>
                        @if($reschedCount)<span class="appt-chip reschedule">{{ $reschedCount }} {{ $reschedCount === 1 ? 'reschedule' : 'reschedules' }}</span>@endif
                        @if($reexamCount)<span class="appt-chip reexam">{{ $reexamCount }} re-exam{{ $reexamCount === 1 ? '' : 's' }}</span>@endif
                        <button type="button" class="btn more-details-toggle appt-toggle" data-collapse-toggle aria-expanded="false"
                            aria-controls="apptHistoryBody">Expand <span aria-hidden="true">⌄</span></button>
                    </div>
                    <div id="apptHistoryBody" data-collapse-body hidden>
                        @foreach($apptRows as $row)
                            @php($isCurrent = $currentAppointment && $row['id'] === $currentAppointment->id)
                            <div class="appt-row {{ $isCurrent ? 'is-current' : '' }}">
                                <div class="appt-when">
                                    <b>{{ $row['date'] }}</b>
                                    <span>{{ $row['time'] ?? '—' }}{{ $row['duration'] ? ' · '.$row['duration'] : '' }}</span>
                                </div>
                                <div class="appt-where">
                                    <b>{{ $row['expert'] ?? 'Expert not set' }}</b>
                                    <span>{{ $row['venue'] ?? 'Venue not set' }}</span>
                                </div>
                                <div class="appt-tags">
                                    @if($isCurrent)<span class="appt-tag current">Current</span>@endif
                                    <span class="appt-tag kind-{{ \Illuminate\Support\Str::slug($row['kind']) }}">{{ $row['kind'] }}</span>
                                    <span class="appt-tag status">{{ $row['status'] }}</span>
                                </div>
                                @if($row['reason'])
                                    <p class="appt-reason">{{ $row['kind'] === 'Re-examination' ? 'Justification' : 'Reason' }}: {{ $row['reason'] }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </form>

    <div class="tab-pane" data-overview-pane="timeline">
        <div class="grid">
            @php($workflowSteps = \App\Support\CaseWorkflow::completed($record, $related))
            <section class="card timeline">
                <div class="headrow">
                    <h2>Case Timeline</h2>
                    <span class="tag">{{ count($workflowSteps) }} of {{ count(\App\Support\CaseWorkflow::STEPS) }}
                        steps</span>
                </div>
                @foreach($workflowSteps as $step)
                    <div class="row workflow-step">
                        <span class="dot step-{{ $step['color'] }}" aria-hidden="true"></span>
                        <p>
                            {{ $step['title'] }}
                            <small class="step-description">{{ $step['description'] }}</small>
                            <small>{{ $step['when'] }}</small>
                        </p>
                    </div>
                @endforeach
            </section>

            <section class="card notes">
                <div class="headrow">
                    <h2>Recent Case Notes <span class="tag notes-count">{{ $notes->count() }}
                            {{ $notes->count() === 1 ? 'note' : 'notes' }}</span></h2>
                    <button type="button" class="btn" id="toggleOverviewNoteBtn" aria-expanded="false">+ Add
                        note</button>
                </div>
                <form id="overviewNoteForm" method="post" action="/cases/{{ $record->id }}/notes" hidden
                    style="margin-bottom:14px; padding-bottom:12px; border-bottom:1px solid #edf0f4;">
                    @csrf
                    <label for="overviewNoteBody">Add note</label>
                    <textarea id="overviewNoteBody" name="body" required maxlength="10000"
                        placeholder="Write a case note...">{{ old('body') }}</textarea>
                    <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:8px;">
                        <button type="button" class="btn" id="cancelOverviewNoteBtn">Cancel</button>
                        <button type="submit" class="btn primary">Save Note</button>
                    </div>
                </form>
                @forelse($notes as $note)
                    <div class="note" @if($loop->index >= 3) data-note-extra hidden @endif>
                        <div class="note-body" data-note-body>{{ $note->body }}</div>
                        <button type="button" class="note-more" data-note-more hidden>Show more</button>
                        <small>{{ $note->name }} ·
                            {{ \Carbon\Carbon::parse($note->created_at)->format('d M Y H:i') }}</small>
                    </div>
                @empty
                    <p style="color:#687787;font-size:12px;">No notes added yet.</p>
                @endforelse
                @if($notes->count() > 3)
                    <button type="button" class="btn notes-toggle" id="notesToggle" aria-expanded="false"
                        data-more="Show all {{ $notes->count() }} notes" data-less="Show fewer notes">Show all
                        {{ $notes->count() }} notes</button>
                @endif
            </section>
        </div>
    </div>


    <div class="tab-pane" data-overview-pane="reports" hidden>
        @php($caseReports = $related->where('module', 'reports'))
        @php($latestReport = $caseReports->first())
        {{-- Only what the case itself holds goes in the fields. A date the report or the case could give is offered
        under the field, so saving the case doesn't copy it in unasked. --}}
        @php($instructionsSent = old('instructions_sent', $record->data['instructions_sent'] ?? $record->data['instruction_date'] ?? ''))
        @php($reportDue = old('report_due', $record->data['report_due'] ?? ''))
        @php($reportReceived = old('report_received', $record->data['report_received'] ?? ''))
        @php($reportSentToIp = old('report_sent_to_ip', $record->data['report_sent_to_ip'] ?? ''))
        @php($reportHints = [
            'instructions_sent' => filled($latestReport?->data['instructions_sent'] ?? null) ? [$latestReport->data['instructions_sent'], 'the report'] : ($record->created_at ? [$record->created_at, 'the date the case was opened'] : null),
            'report_due' => $latestReport?->due_date ? [$latestReport->due_date, 'the report'] : ($record->due_date ? [$record->due_date, 'the case deadline'] : null),
            'report_received' => filled($latestReport?->data['report_received'] ?? null) ? [$latestReport->data['report_received'], 'the report']
                : ($latestReport && in_array($latestReport->status, ['Received', 'Approved', 'Sent'], true) && $latestReport->updated_at ? [$latestReport->updated_at, 'the report'] : null),
            'report_sent_to_ip' => filled($latestReport?->data['report_sent_to_ip'] ?? null) ? [$latestReport->data['report_sent_to_ip'], 'the report']
                : ($latestReport?->status === 'Sent' && $latestReport->updated_at ? [$latestReport->updated_at, 'the report'] : null),
        ])
        {{-- Older values were typed as free text (e.g. "11 Dec 2026"); date inputs need Y-m-d. --}}
        @php($toIsoDate = fn($value) => blank($value) ? '' : rescue(fn() => \Illuminate\Support\Carbon::parse($value)->toDateString(), '', false))
        @php($reportHint = fn(string $key) => ['for' => $key, 'value' => $toIsoDate($reportHints[$key][0] ?? null), 'shown' => filled($reportHints[$key][0] ?? null) ? rescue(fn() => \Illuminate\Support\Carbon::parse($reportHints[$key][0])->format('d M Y'), '', false) : '', 'from' => $reportHints[$key][1] ?? ''])
        <section class="card">
            <div class="headrow">
                <h2>Report Progress</h2>
                <span
                    class="tag">{{ $latestReport?->status ?? ($record->status === 'Awaiting report' ? 'In progress' : ($record->status ?? 'In progress')) }}</span>
            </div>
            <div class="fieldgrid">
                <div class="field">
                    <label class="label" for="instructions_sent">Instructions Sent</label>
                    <input form="caseOverviewEditForm" id="instructions_sent" name="instructions_sent" type="date"
                        value="{{ $toIsoDate($instructionsSent) }}">
                    @if(filled($instructionsSent) && $toIsoDate($instructionsSent) === '')<small>Previously recorded:
                    {{ $instructionsSent }}</small>@endif
                    @if(blank($instructionsSent))@include('records.partials.derived-hint', $reportHint('instructions_sent'))@endif
                </div>
                <div class="field">
                    <label class="label" for="report_due">Report Due</label>
                    <input form="caseOverviewEditForm" id="report_due" name="report_due" type="date"
                        value="{{ $toIsoDate($reportDue) }}">
                    @if(filled($reportDue) && $toIsoDate($reportDue) === '')<small>Previously recorded:
                    {{ $reportDue }}</small>@endif
                    @if(blank($reportDue))@include('records.partials.derived-hint', $reportHint('report_due'))@endif
                </div>
                <div class="field">
                    <label class="label" for="report_received">Report Received</label>
                    <input form="caseOverviewEditForm" id="report_received" name="report_received" type="date"
                        value="{{ $toIsoDate($reportReceived) }}">
                    @if(filled($reportReceived) && $toIsoDate($reportReceived) === '')<small>Previously recorded:
                    {{ $reportReceived }}</small>@endif
                    @if(blank($reportReceived))@include('records.partials.derived-hint', $reportHint('report_received'))@endif
                </div>
                <div class="field">
                    <label class="label" for="report_sent_to_ip">Report Sent to Instructing Party</label>
                    <input form="caseOverviewEditForm" id="report_sent_to_ip" name="report_sent_to_ip" type="date"
                        value="{{ $toIsoDate($reportSentToIp) }}">
                    @if(filled($reportSentToIp) && $toIsoDate($reportSentToIp) === '')<small>Previously recorded:
                    {{ $reportSentToIp }}</small>@endif
                    @if(blank($reportSentToIp))@include('records.partials.derived-hint', $reportHint('report_sent_to_ip'))@endif
                </div>
                <div class="field">
                    <label class="label" for="amendment_requested">Amended Addendum Part 35 Requested</label>
                    <input form="caseOverviewEditForm" id="amendment_requested" name="amendment_requested" type="date"
                        value="{{ old('amendment_requested', $record->data['amendment_requested'] ?? '') }}">
                </div>
                <div class="field">
                    <label class="label" for="report_sent_to_expert">Report Sent to Medical Expert</label>
                    <input form="caseOverviewEditForm" id="report_sent_to_expert" name="report_sent_to_expert"
                        type="date"
                        value="{{ old('report_sent_to_expert', $record->data['report_sent_to_expert'] ?? '') }}">
                </div>
                <div class="field">
                    <label class="label" for="amendment_sent_to_me">Amendment Sent to ME</label>
                    <input form="caseOverviewEditForm" id="amendment_sent_to_me" name="amendment_sent_to_me" type="date"
                        value="{{ old('amendment_sent_to_me', $record->data['amendment_sent_to_me'] ?? '') }}">
                </div>
                <div class="field">
                    <label class="label" for="amended_report_sent_to_ip">Amended Report Sent</label>
                    <input form="caseOverviewEditForm" id="amended_report_sent_to_ip" name="amended_report_sent_to_ip"
                        type="date"
                        value="{{ old('amended_report_sent_to_ip', $record->data['amended_report_sent_to_ip'] ?? '') }}">
                </div>
                <div class="field">
                    <label class="label" for="addendum_received">Addendum Received</label>
                    <input form="caseOverviewEditForm" id="addendum_received" name="addendum_received" type="date"
                        value="{{ old('addendum_received', $record->data['addendum_received'] ?? '') }}">
                </div>
                <div class="field">
                    <label class="label" for="addendum_sent_to_me">Addendum Sent to ME</label>
                    <input form="caseOverviewEditForm" id="addendum_sent_to_me" name="addendum_sent_to_me" type="date"
                        value="{{ old('addendum_sent_to_me', $record->data['addendum_sent_to_me'] ?? '') }}">
                </div>
                <div class="field">
                    <label class="label" for="addendum_response_received">Addendum Response Received</label>
                    <input form="caseOverviewEditForm" id="addendum_response_received" name="addendum_response_received"
                        type="date"
                        value="{{ old('addendum_response_received', $record->data['addendum_response_received'] ?? '') }}">
                </div>
                <div class="field">
                    <label class="label" for="addendum_response_sent_to_ip">Addendum Response Sent</label>
                    <input form="caseOverviewEditForm" id="addendum_response_sent_to_ip"
                        name="addendum_response_sent_to_ip" type="date"
                        value="{{ old('addendum_response_sent_to_ip', $record->data['addendum_response_sent_to_ip'] ?? '') }}">
                </div>
                <div class="field" style="grid-column:1/-1;">
                    <label class="label" for="report_return_reason">Reason for Report Return Issues</label>
                    <textarea form="caseOverviewEditForm" id="report_return_reason" name="report_return_reason" rows="3"
                        placeholder="Reason for Report Return Issues">{{ old('report_return_reason', $record->data['report_return_reason'] ?? '') }}</textarea>
                </div>
                @php($curPostType = old('post_report_type', $record->data['post_report_type'] ?? ''))
                <div class="field">
                    <label class="label" for="post_report_type">Post Report Type</label>
                    <select form="caseOverviewEditForm" id="post_report_type" name="post_report_type">
                        <option value="">Select Post Report Type</option>
                        @foreach(['Amended', 'Addendum', 'Part 35', 'Joint Report'] as $opt)
                            <option value="{{ $opt }}" @selected($curPostType === $opt)>{{ $opt }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label class="label" for="post_report_type_date">Post Report Type Date</label>
                    <input form="caseOverviewEditForm" id="post_report_type_date" name="post_report_type_date"
                        type="date"
                        value="{{ old('post_report_type_date', $record->data['post_report_type_date'] ?? '') }}">
                </div>
            </div>
            <div style="display:flex; justify-content:flex-end; margin-top:16px;">
                <button type="submit" form="caseOverviewEditForm" class="btn primary">Save Report Progress</button>
            </div>
        </section>
    </div>

    <div class="tab-pane" data-overview-pane="diagnostics" hidden>
        {{-- ML is shown until someone picks; only a pick is saved. --}}
        @php($diagSourceSaved = old('diag_source_type', $record->data['diag_source_type'] ?? ''))
        @php($diagSource = $diagSourceSaved ?: 'ml')
        <section class="card">
            <div class="headrow">
                <h2>Diagnostics Information</h2>
                <span class="tag">{{ strtoupper($diagSource) }}</span>
            </div>
            <input form="caseOverviewEditForm" type="hidden" name="diag_source_type" id="diagSourceTypeInput"
                value="{{ $diagSourceSaved }}">
            <div class="field" style="margin-bottom:6px;">
                <div class="label">Diagnostics Type <em style="color:#CE524E;">*</em></div>
            </div>
            <div class="source-type-grid" role="group" aria-label="Diagnostics Type">
                <button type="button" class="source-type-card ml {{ $diagSource === 'ml' ? 'active' : '' }}"
                    data-source-toggle="diag" data-source-value="ml">
                    <span class="source-icon" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M5 28V9l11-5 11 5v19" fill="#72bed0" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/><path d="M3 28h26" stroke="#111" stroke-width="2.2" stroke-linecap="round"/><rect x="13" y="20" width="6" height="8" rx="1" fill="#ffc72c" stroke="#111" stroke-width="1.8"/><path d="M16 9v6M13 12h6" stroke="#ef5269" stroke-width="2.6" stroke-linecap="round"/><path d="M8.5 17h2M21.5 17h2M8.5 22h2M21.5 22h2" stroke="#111" stroke-width="2" stroke-linecap="round"/></svg></span>
                    <strong>Diagnostics from ML</strong>
                    <small>Medical Legal Provider</small>
                </button>
                <button type="button" class="source-type-card ip {{ $diagSource === 'ip' ? 'active' : '' }}"
                    data-source-toggle="diag" data-source-value="ip">
                    <span class="source-icon" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M7 3h13l6 6v20H7z" fill="#e8f5f8" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/><path d="M20 3v7h6" fill="#ffc72c" stroke="#111" stroke-width="2" stroke-linejoin="round"/><path d="M11 15h11M11 19h11M11 23h7" stroke="#111" stroke-width="2" stroke-linecap="round"/><path d="M10 11h5" stroke="#65a483" stroke-width="2.5" stroke-linecap="round"/></svg></span>
                    <strong>Diagnostics from IP</strong>
                    <small>Instructing Party Report</small>
                </button>
            </div>

            <div id="diagMlSection" {{ $diagSource === 'ml' ? '' : 'hidden' }}>
                <div class="subpanel-head">ML Diagnostics Provider Details</div>
                <div class="fieldgrid">
                    <div class="field" style="grid-column:1/-1;">
                        <label class="label" for="diag_company">Select Diagnostic Company</label>
                        <select form="caseOverviewEditForm" id="diag_company" data-searchable name="diag_company"
                            data-provider-autofill="diag">
                            <option value="">Select Diagnostic Company</option>
                            @foreach($diagCompanies as $c)
                                <option value="{{ $c->title }}" data-email="{{ $c->data['email'] ?? '' }}"
                                    data-phone="{{ $c->data['phone'] ?? '' }}"
                                    data-address="{{ $c->data['address'] ?? '' }}" data-contact="{{ $c->data['contact_person'] ?? '' }}" data-postcode="{{ $c->data['postcode'] ?? '' }}" @selected(old('diag_company', $record->data['diag_company'] ?? '') === $c->title)>
                                    {{ $c->title }}
                                </option>
                            @endforeach
                            @php($savedCompany = old('diag_company', $record->data['diag_company'] ?? ''))
                            @if($savedCompany !== '' && ! $diagCompanies->contains('title', $savedCompany))
                                <option value="{{ $savedCompany }}" selected>{{ $savedCompany }} (previously recorded)</option>
                            @endif
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="diag_party_name">Party Name</label>
                        <input form="caseOverviewEditForm" id="diag_party_name" name="diag_party_name" type="text"
                            value="{{ old('diag_party_name', $record->data['diag_party_name'] ?? '') }}"
                            placeholder="Enter party name">
                    </div>
                    <div class="field">
                        <label class="label" for="diag_contact_person">Contact Person</label>
                        <input form="caseOverviewEditForm" id="diag_contact_person" name="diag_contact_person"
                            type="text"
                            value="{{ old('diag_contact_person', $record->data['diag_contact_person'] ?? '') }}"
                            placeholder="Enter contact person name">
                    </div>
                    <div class="field">
                        <label class="label" for="diag_email">Email Address</label>
                        <input form="caseOverviewEditForm" id="diag_email" name="diag_email" type="email"
                            value="{{ old('diag_email', $record->data['diag_email'] ?? '') }}"
                            placeholder="Enter email address">
                    </div>
                    <div class="field">
                        <label class="label" for="diag_phone">Phone Number</label>
                        <input form="caseOverviewEditForm" id="diag_phone" name="diag_phone" type="text"
                            value="{{ old('diag_phone', $record->data['diag_phone'] ?? '') }}"
                            placeholder="Enter phone number">
                    </div>
                    <div class="field">
                        <label class="label" for="diag_initial_assessment">Date of Initial Assessment</label>
                        <input form="caseOverviewEditForm" id="diag_initial_assessment" name="diag_initial_assessment"
                            type="date"
                            value="{{ old('diag_initial_assessment', $record->data['diag_initial_assessment'] ?? '') }}">
                    </div>
                    <div class="field">
                        <label class="label" for="diag_final_assessment">Date of Final Assessment</label>
                        <input form="caseOverviewEditForm" id="diag_final_assessment" name="diag_final_assessment"
                            type="date"
                            value="{{ old('diag_final_assessment', $record->data['diag_final_assessment'] ?? '') }}">
                    </div>
                    <div class="field" style="grid-column: span 2;">
                        <label class="label" for="diag_address">Address</label>
                        <textarea form="caseOverviewEditForm" id="diag_address" name="diag_address" rows="2"
                            placeholder="Enter full address">{{ old('diag_address', $record->data['diag_address'] ?? '') }}</textarea>
                    </div>
                    <div class="field">
                        <label class="label" for="diag_postcode">Postcode</label>
                        <input form="caseOverviewEditForm" id="diag_postcode" name="diag_postcode" type="text"
                            value="{{ old('diag_postcode', $record->data['diag_postcode'] ?? '') }}"
                            placeholder="Enter postcode">
                    </div>
                </div>

                <div class="subpanel-head">ML Diagnostics Report Details</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="diag_report_received">Report Received</label>
                        <input form="caseOverviewEditForm" id="diag_report_received" name="diag_report_received"
                            type="date"
                            value="{{ old('diag_report_received', $record->data['diag_report_received'] ?? '') }}">
                    </div>
                    <div class="field">
                        <label class="label" for="diag_report_sent">Report Sent</label>
                        <input form="caseOverviewEditForm" id="diag_report_sent" name="diag_report_sent" type="date"
                            value="{{ old('diag_report_sent', $record->data['diag_report_sent'] ?? '') }}">
                    </div>
                </div>

                <div class="subpanel-head">Diagnostics Requested (ML)</div>
                <div class="fieldgrid">
                    @include('records.partials.select-other', ['name' => 'diag_list', 'id' => 'diag_list', 'label' => 'List of Diagnostics',
                        'options' => config('crm.diagnostics.options'), 'value' => $record->data['diag_list'] ?? '', 'placeholder' => 'Select Diagnostic',
                        'otherName' => 'diag_list_other', 'otherValue' => $record->data['diag_list_other'] ?? '', 'otherLabel' => 'Please specify diagnostic',
                        'otherNoun' => 'diagnostic', 'form' => 'caseOverviewEditForm'])
                    <div class="field diag-letter-field">
                        <div class="label">Generate Document</div>
                        <a class="btn diag-letter-btn" target="_blank" rel="noopener"
                            href="/cases/{{ $record->id }}/documents/preview/instructions_letter_diagnostic">Diagnostic Instructions Letter ↗</a>
                    </div>
                </div>
            </div>

            <div id="diagIpSection" {{ $diagSource === 'ip' ? '' : 'hidden' }}>
                <div class="subpanel-head">IP Diagnostics Report Details</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="diag_ip_report_received">Report Received</label>
                        <input form="caseOverviewEditForm" id="diag_ip_report_received" name="diag_ip_report_received"
                            type="date"
                            value="{{ old('diag_ip_report_received', $record->data['diag_ip_report_received'] ?? '') }}">
                    </div>
                    <div class="field">
                        <label class="label" for="diag_ip_report_sent">Report Sent</label>
                        <input form="caseOverviewEditForm" id="diag_ip_report_sent" name="diag_ip_report_sent"
                            type="date"
                            value="{{ old('diag_ip_report_sent', $record->data['diag_ip_report_sent'] ?? '') }}">
                    </div>
                    @include('records.partials.dropzone', ['name' => 'diag_ip_report_file', 'id' => 'diag_ip_report_file', 'label' => 'IP report file', 'hint' => 'PDF, Word, JPEG or PNG · 10 MB maximum', 'accept' => '.pdf,.doc,.docx,.jpg,.jpeg,.png', 'drop' => 'Drop the IP diagnostics report here', 'form' => 'caseOverviewEditForm'])
                </div>
            </div>

            <div
                style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-top:16px; flex-wrap:wrap;">
                <a class="btn" href="/records/diagnostics/create?case_id={{ $record->id }}">+ New Standalone
                    Diagnostic</a>
                <button type="submit" form="caseOverviewEditForm" class="btn primary">Save Diagnostics</button>
            </div>
        </section>
    </div>

    <div class="tab-pane" data-overview-pane="rehab" hidden>
        {{-- ML is shown until someone picks; only a pick is saved. --}}
        @php($rehabSourceSaved = old('rehab_source_type', $record->data['rehab_source_type'] ?? ''))
        @php($rehabSource = $rehabSourceSaved ?: 'ml')
        <section class="card">
            <div class="headrow">
                <h2>Rehabilitation Information</h2>
                <span class="tag">{{ strtoupper($rehabSource) }}</span>
            </div>
            <input form="caseOverviewEditForm" type="hidden" name="rehab_source_type" id="rehabSourceTypeInput"
                value="{{ $rehabSourceSaved }}">
            <div class="field" style="margin-bottom:6px;">
                <div class="label">Rehab Type <em style="color:#CE524E;">*</em></div>
            </div>
            <div class="source-type-grid" role="group" aria-label="Rehab Type">
                <button type="button" class="source-type-card ml {{ $rehabSource === 'ml' ? 'active' : '' }}"
                    data-source-toggle="rehab" data-source-value="ml">
                    <span class="source-icon" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M5 28V9l11-5 11 5v19" fill="#72bed0" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/><path d="M3 28h26" stroke="#111" stroke-width="2.2" stroke-linecap="round"/><rect x="13" y="20" width="6" height="8" rx="1" fill="#ffc72c" stroke="#111" stroke-width="1.8"/><path d="M16 9v6M13 12h6" stroke="#ef5269" stroke-width="2.6" stroke-linecap="round"/><path d="M8.5 17h2M21.5 17h2M8.5 22h2M21.5 22h2" stroke="#111" stroke-width="2" stroke-linecap="round"/></svg></span>
                    <strong>Rehab from ML</strong>
                    <small>Medical Legal Provider</small>
                </button>
                <button type="button" class="source-type-card ip {{ $rehabSource === 'ip' ? 'active' : '' }}"
                    data-source-toggle="rehab" data-source-value="ip">
                    <span class="source-icon" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M7 3h13l6 6v20H7z" fill="#e8f5f8" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/><path d="M20 3v7h6" fill="#ffc72c" stroke="#111" stroke-width="2" stroke-linejoin="round"/><path d="M11 15h11M11 19h11M11 23h7" stroke="#111" stroke-width="2" stroke-linecap="round"/><path d="M10 11h5" stroke="#65a483" stroke-width="2.5" stroke-linecap="round"/></svg></span>
                    <strong>Rehab from IP</strong>
                    <small>Instructing Party Report</small>
                </button>
            </div>

            <div id="rehabMlSection" {{ $rehabSource === 'ml' ? '' : 'hidden' }}>
                <div class="subpanel-head">ML Rehab Provider Details</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="rehab_initial_assessment">Date of Initial Assessment</label>
                        <input form="caseOverviewEditForm" id="rehab_initial_assessment" name="rehab_initial_assessment"
                            type="date"
                            value="{{ old('rehab_initial_assessment', $record->data['rehab_initial_assessment'] ?? '') }}">
                    </div>
                    <div class="field">
                        <label class="label" for="rehab_final_assessment">Date of Final Assessment</label>
                        <input form="caseOverviewEditForm" id="rehab_final_assessment" name="rehab_final_assessment"
                            type="date"
                            value="{{ old('rehab_final_assessment', $record->data['rehab_final_assessment'] ?? '') }}">
                    </div>
                    <div class="field">
                        <label class="label" for="rehab_company">Select Rehab Company</label>
                        <select form="caseOverviewEditForm" id="rehab_company" data-searchable name="rehab_company"
                            data-provider-autofill="rehab">
                            <option value="">Select Rehab Company</option>
                            @foreach($rehabCompanies as $c)
                                <option value="{{ $c->title }}" data-email="{{ $c->data['email'] ?? '' }}"
                                    data-phone="{{ $c->data['phone'] ?? '' }}"
                                    data-address="{{ $c->data['address'] ?? '' }}" data-contact="{{ $c->data['contact_person'] ?? '' }}" data-postcode="{{ $c->data['postcode'] ?? '' }}" @selected(old('rehab_company', $record->data['rehab_company'] ?? '') === $c->title)>
                                    {{ $c->title }}
                                </option>
                            @endforeach
                            @php($savedCompany = old('rehab_company', $record->data['rehab_company'] ?? ''))
                            @if($savedCompany !== '' && ! $rehabCompanies->contains('title', $savedCompany))
                                <option value="{{ $savedCompany }}" selected>{{ $savedCompany }} (previously recorded)</option>
                            @endif
                        </select>
                    </div>
                    @include('records.partials.select-other', ['name' => 'rehab_treatment_type', 'id' => 'rehab_treatment_type', 'label' => 'Rehab Type',
                        'options' => config('crm.rehab.options'), 'value' => $record->data['rehab_treatment_type'] ?? '', 'placeholder' => 'Select Rehab Type',
                        'otherName' => 'rehab_treatment_other', 'otherValue' => $record->data['rehab_treatment_other'] ?? '', 'otherLabel' => 'Please specify rehab type',
                        'otherNoun' => 'rehab type', 'form' => 'caseOverviewEditForm'])
                    <div class="field">
                        <label class="label" for="rehab_sessions">Number of Sessions</label>
                        <input form="caseOverviewEditForm" id="rehab_sessions" name="rehab_sessions" type="number"
                            min="0" value="{{ old('rehab_sessions', $record->data['rehab_sessions'] ?? '') }}"
                            placeholder="e.g. 6">
                    </div>
                    <div class="field">
                        <label class="label" for="rehab_instruction_date">Date of Instruction to Rehab</label>
                        <input form="caseOverviewEditForm" id="rehab_instruction_date" name="rehab_instruction_date"
                            type="date"
                            value="{{ old('rehab_instruction_date', $record->data['rehab_instruction_date'] ?? '') }}">
                    </div>
                    <div class="field">
                        <label class="label" for="rehab_party_name">Party Name</label>
                        <input form="caseOverviewEditForm" id="rehab_party_name" name="rehab_party_name" type="text"
                            value="{{ old('rehab_party_name', $record->data['rehab_party_name'] ?? '') }}"
                            placeholder="Enter party name">
                    </div>
                    <div class="field">
                        <label class="label" for="rehab_contact_person">Contact Person</label>
                        <input form="caseOverviewEditForm" id="rehab_contact_person" name="rehab_contact_person"
                            type="text"
                            value="{{ old('rehab_contact_person', $record->data['rehab_contact_person'] ?? '') }}"
                            placeholder="Enter contact person name">
                    </div>
                    <div class="field">
                        <label class="label" for="rehab_email">Email Address</label>
                        <input form="caseOverviewEditForm" id="rehab_email" name="rehab_email" type="email"
                            value="{{ old('rehab_email', $record->data['rehab_email'] ?? '') }}"
                            placeholder="Enter email address">
                    </div>
                    <div class="field">
                        <label class="label" for="rehab_phone">Phone Number</label>
                        <input form="caseOverviewEditForm" id="rehab_phone" name="rehab_phone" type="text"
                            value="{{ old('rehab_phone', $record->data['rehab_phone'] ?? '') }}"
                            placeholder="Enter phone number">
                    </div>
                    <div class="field" style="grid-column: span 2;">
                        <label class="label" for="rehab_address">Address</label>
                        <textarea form="caseOverviewEditForm" id="rehab_address" name="rehab_address" rows="2"
                            placeholder="Enter full address">{{ old('rehab_address', $record->data['rehab_address'] ?? '') }}</textarea>
                    </div>
                    <div class="field">
                        <label class="label" for="rehab_postcode">Postcode</label>
                        <input form="caseOverviewEditForm" id="rehab_postcode" name="rehab_postcode" type="text"
                            value="{{ old('rehab_postcode', $record->data['rehab_postcode'] ?? '') }}"
                            placeholder="Enter postcode">
                    </div>
                </div>

                <div class="subpanel-head">ML Rehab Report Details</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="rehab_report_received">Report Received</label>
                        <input form="caseOverviewEditForm" id="rehab_report_received" name="rehab_report_received"
                            type="date"
                            value="{{ old('rehab_report_received', $record->data['rehab_report_received'] ?? '') }}">
                    </div>
                    <div class="field">
                        <label class="label" for="rehab_report_sent">Report Sent</label>
                        <input form="caseOverviewEditForm" id="rehab_report_sent" name="rehab_report_sent" type="date"
                            value="{{ old('rehab_report_sent', $record->data['rehab_report_sent'] ?? '') }}">
                    </div>
                </div>
            </div>

            <div id="rehabIpSection" {{ $rehabSource === 'ip' ? '' : 'hidden' }}>
                <div class="subpanel-head">IP Rehab Report Details</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="rehab_ip_report_received">Report Received</label>
                        <input form="caseOverviewEditForm" id="rehab_ip_report_received" name="rehab_ip_report_received"
                            type="date"
                            value="{{ old('rehab_ip_report_received', $record->data['rehab_ip_report_received'] ?? '') }}">
                    </div>
                    <div class="field">
                        <label class="label" for="rehab_ip_report_sent">Report Sent</label>
                        <input form="caseOverviewEditForm" id="rehab_ip_report_sent" name="rehab_ip_report_sent"
                            type="date"
                            value="{{ old('rehab_ip_report_sent', $record->data['rehab_ip_report_sent'] ?? '') }}">
                    </div>
                    @include('records.partials.dropzone', ['name' => 'rehab_ip_report_file', 'id' => 'rehab_ip_report_file', 'label' => 'IP report file', 'hint' => 'PDF, Word, JPEG or PNG · 10 MB maximum', 'accept' => '.pdf,.doc,.docx,.jpg,.jpeg,.png', 'drop' => 'Drop the IP rehab report here', 'form' => 'caseOverviewEditForm'])
                </div>
            </div>

            <div
                style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-top:16px; flex-wrap:wrap;">
                <a class="btn" href="/records/rehab/create?case_id={{ $record->id }}">+ New Standalone Rehab</a>
                <button type="submit" form="caseOverviewEditForm" class="btn primary">Save Rehab</button>
            </div>
        </section>
    </div>

    <div class="tab-pane" data-overview-pane="financials" hidden>
        @php($caseInvoices = $related->where('module', 'invoices'))
        @php($primaryInvoice = $caseInvoices->first())
        @php($totalInvoicedMinor = $caseInvoices->sum('amount_minor'))
        @php($paidMinor = $caseInvoices->where('status', 'Paid')->sum('amount_minor'))
        @php($outstandingMinor = max(0, $totalInvoicedMinor - $paidMinor))
        @php($defaultFeeExVat = $primaryInvoice?->data['fee_ex_vat'] ?? ($totalInvoicedMinor > 0 ? number_format(($totalInvoicedMinor / 100) / 1.2, 2) : ''))
        @php($defaultVat = $primaryInvoice?->data['vat_rate_amount'] ?? ($totalInvoicedMinor > 0 ? '20% · £' . number_format(($totalInvoicedMinor / 100) - (($totalInvoicedMinor / 100) / 1.2), 2) : ''))
        @php($defaultInvTotal = $totalInvoicedMinor > 0 ? '£ ' . number_format($totalInvoicedMinor / 100, 2) : '')
        @php($defaultInvNumber = $primaryInvoice?->reference ?? '')
        @php($defaultInvDateDue = $primaryInvoice ? ($primaryInvoice->created_at?->format('d M Y') ?? '—') . ' / ' . ($primaryInvoice->due_date?->format('d M Y') ?? '—') : '')
        @php($defaultInvStatus = $primaryInvoice?->status ?? '')
        @php($defaultPaymentsRec = $paidMinor > 0 ? '£ ' . number_format($paidMinor / 100, 2) : '')
        @php($defaultOutstanding = $totalInvoicedMinor > 0 ? '£ ' . number_format($outstandingMinor / 100, 2) : '')
        @php($defaultLastPayment = $primaryInvoice?->data['last_payment'] ?? ($paidMinor > 0 ? ($primaryInvoice?->updated_at?->format('d M Y') . ' · BACS') : ''))
        @php($expertFeeVal = old('expert_fee', $record->data['expert_fee'] ?? ''))
        @php($diagRehabVal = old('diag_rehab_cost', $record->data['diag_rehab_cost'] ?? ''))
        @php($disbursementsVal = old('disbursements', $record->data['disbursements'] ?? ''))
        @php($computedCosts = collect(['expert_fee', 'diag_rehab_cost', 'disbursements'])
            ->sum(fn($key) => (float) preg_replace('/[^0-9.]/', '', (string) old($key, $record->data[$key] ?? $primaryInvoice?->data[$key] ?? ''))))
        <section class="card case-finance-card">
            <div class="headrow">
                <div>
                    <h2>Case Financial Summary</h2>
                    <p class="label" style="margin:4px 0 0;">Track report fees, client billing, expert costs and case
                        contribution.</p>
                </div>
                <span class="tag">CASE LEDGER</span>
            </div>

            {{-- Older values were free text ("£ 89.00", "11 dec 2026", "10 dec 2026 · BACS"): read them into the typed
            fields below. --}}
            @php($finDate = fn($value) => (blank($value) || !preg_match('/\d{4}/', (string) $value)) ? '' : rescue(fn() => \Illuminate\Support\Carbon::parse($value)->toDateString(), '', false))
            @php($finMoney = fn($value) => blank($value) || !is_numeric($n = preg_replace('/[^0-9.\-]/', '', (string) $value)) ? '' : number_format((float) $n, 2, '.', ''))
            {{-- The fields hold only what the case has. A figure from the invoice, or a sum, is offered under the field
            (see derived-hint), so saving the case doesn't copy it in unasked. --}}
            @php($finVal = fn(string $key, $default = '') => old($key, $record->data[$key] ?? $default))
            @php($finHint = fn(string $key, $suggested, string $kind = 'text', string $from = 'the invoice') => blank($finVal($key)) ? match ($kind) {
                'money' => ['for' => $key, 'value' => $v = $finMoney($suggested), 'shown' => $v === '' ? '' : '£'.number_format((float) $v, 2), 'from' => $from],
                'date' => ['for' => $key, 'value' => $v = $finDate($suggested), 'shown' => $v === '' ? '' : \Illuminate\Support\Carbon::parse($v)->format('d M Y'), 'from' => $from],
                default => ['for' => $key, 'value' => (string) $suggested, 'shown' => (string) $suggested, 'from' => $from],
            } : ['for' => $key, 'value' => ''])
            @php([$legacyInvDate, $legacyDueDate] = array_pad(array_map('trim', explode('/', (string) ($record->data['invoice_date_due'] ?? ''), 2)), 2, ''))
            @php([$legacyPayDate, $legacyPayMethod] = array_pad(array_map('trim', preg_split('/[·,]/u', (string) ($record->data['last_payment'] ?? ''), 2)), 2, ''))
            @php($legacyExpertInvoice = (string) ($record->data['expert_invoice'] ?? ''))
            @php($legacyExpertInvoiceIsDate = $finDate($legacyExpertInvoice) !== '')
            @php($curInvStatus = $finVal('invoice_status'))
            @php($curPayMethod = $finVal('last_payment_method', $legacyPayMethod))
            @php($paymentMethods = ['BACS', 'Card', 'Cheque', 'Cash', 'Other'])
                            <div class="finance-fields">
                                <h3>CLIENT / INSTRUCTING PARTY</h3>
                                <div class="fieldgrid">
                                    <div class="field">
                                        <label class="label" for="fee_ex_vat">Report fee (ex VAT)</label>
                                        <span class="money-input"><span aria-hidden="true">£</span><input form="caseOverviewEditForm"
                                                id="fee_ex_vat" name="fee_ex_vat" type="number" step="0.01" min="0"
                                                value="{{ $finMoney($finVal('fee_ex_vat')) }}" placeholder="—"></span>
                                        @include('records.partials.derived-hint', $finHint('fee_ex_vat', $defaultFeeExVat, 'money'))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="vat_rate_amount">VAT rate and amount</label>
                                        <input form="caseOverviewEditForm" id="vat_rate_amount" name="vat_rate_amount" type="text"
                                            value="{{ $finVal('vat_rate_amount') }}" placeholder="—">
                                        @include('records.partials.derived-hint', $finHint('vat_rate_amount', $defaultVat))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="invoice_total_inc_vat">Invoice total (inc VAT)</label>
                                        <span class="money-input"><span aria-hidden="true">£</span><input form="caseOverviewEditForm"
                                                id="invoice_total_inc_vat" name="invoice_total_inc_vat" type="number" step="0.01"
                                                min="0" value="{{ $finMoney($finVal('invoice_total_inc_vat')) }}"
                                                placeholder="—"></span>
                                        @include('records.partials.derived-hint', $finHint('invoice_total_inc_vat', $defaultInvTotal, 'money'))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="invoice_number">Invoice number</label>
                                        <input form="caseOverviewEditForm" id="invoice_number" name="invoice_number" type="text"
                                            value="{{ $finVal('invoice_number') }}" placeholder="Not issued">
                                        @include('records.partials.derived-hint', $finHint('invoice_number', $defaultInvNumber))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="invoice_date">Invoice date / due date</label>
                                        <span class="field-pair">
                                            <input form="caseOverviewEditForm" id="invoice_date" name="invoice_date" type="date"
                                                aria-label="Invoice date"
                                                value="{{ $finDate($finVal('invoice_date', $legacyInvDate)) }}">
                                            <input form="caseOverviewEditForm" id="invoice_due_date" name="invoice_due_date" type="date"
                                                aria-label="Invoice due date"
                                                value="{{ $finDate($finVal('invoice_due_date', $legacyDueDate)) }}">
                                        </span>
                                        @include('records.partials.derived-hint', $finHint('invoice_date', blank($legacyInvDate) ? ($primaryInvoice?->data['invoice_date'] ?? $primaryInvoice?->created_at) : null, 'date', 'the invoice (date)'))
                                        @include('records.partials.derived-hint', $finHint('invoice_due_date', blank($legacyDueDate) ? $primaryInvoice?->due_date : null, 'date', 'the invoice (due)'))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="invoice_status">Invoice status</label>
                                        <select form="caseOverviewEditForm" id="invoice_status" name="invoice_status">
                                            <option value="">—</option>
                                            @foreach(['Draft', 'Issued', 'Paid', 'Void'] as $opt)
                                                <option value="{{ $opt }}" @selected(strcasecmp((string) $curInvStatus, $opt) === 0)>
                                                    {{ $opt }}</option>
                                            @endforeach
                                        </select>
                                        @include('records.partials.derived-hint', $finHint('invoice_status', $defaultInvStatus))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="payments_received">Payments received</label>
                                        <span class="money-input"><span aria-hidden="true">£</span><input form="caseOverviewEditForm"
                                                id="payments_received" name="payments_received" type="number" step="0.01" min="0"
                                                value="{{ $finMoney($finVal('payments_received')) }}"
                                                placeholder="—"></span>
                                        @include('records.partials.derived-hint', $finHint('payments_received', $defaultPaymentsRec, 'money'))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="outstanding_balance">Outstanding balance</label>
                                        <span class="money-input"><span aria-hidden="true">£</span><input form="caseOverviewEditForm"
                                                id="outstanding_balance" name="outstanding_balance" type="number" step="0.01" min="0"
                                                value="{{ $finMoney($finVal('outstanding_balance')) }}"
                                                placeholder="—"></span>
                                        @include('records.partials.derived-hint', $finHint('outstanding_balance', $defaultOutstanding, 'money'))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="last_payment_date">Last payment date / method</label>
                                        <span class="field-pair">
                                            <input form="caseOverviewEditForm" id="last_payment_date" name="last_payment_date"
                                                type="date" aria-label="Last payment date"
                                                value="{{ $finDate($finVal('last_payment_date', $legacyPayDate)) }}">
                                            <select form="caseOverviewEditForm" id="last_payment_method" name="last_payment_method"
                                                aria-label="Last payment method">
                                                <option value="">—</option>
                                                @foreach($paymentMethods as $opt)
                                                    <option value="{{ $opt }}" @selected(strcasecmp((string) $curPayMethod, $opt) === 0)>
                                                        {{ $opt }}</option>
                                                @endforeach
                                            </select>
                                        </span>
                                        @include('records.partials.derived-hint', $finHint('last_payment_date', blank($legacyPayDate) ? trim(preg_split('/[·,]/u', (string) $defaultLastPayment)[0]) : null, 'date'))
                                    </div>
                                </div>
                            </div>

                            <div class="finance-fields">
                                <h3>EXPERT AND CASE COSTS</h3>
                                <div class="fieldgrid">
                                    <div class="field">
                                        <label class="label" for="expert_fee">Expert fee agreed</label>
                                        <span class="money-input"><span aria-hidden="true">£</span><input form="caseOverviewEditForm"
                                                id="expert_fee" name="expert_fee" type="number" step="0.01" min="0"
                                                value="{{ $finMoney($expertFeeVal) }}" placeholder="—"></span>
                                        @include('records.partials.derived-hint', $finHint('expert_fee', $primaryInvoice?->data['expert_fee'] ?? '', 'money'))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="expert_invoice">Expert invoice number / date</label>
                                        <span class="field-pair">
                                            <input form="caseOverviewEditForm" id="expert_invoice" name="expert_invoice" type="text"
                                                aria-label="Expert invoice number"
                                                value="{{ old('expert_invoice', $legacyExpertInvoiceIsDate ? '' : $legacyExpertInvoice) }}"
                                                placeholder="—">
                                            <input form="caseOverviewEditForm" id="expert_invoice_date" name="expert_invoice_date"
                                                type="date" aria-label="Expert invoice date"
                                                value="{{ $finDate($finVal('expert_invoice_date', $legacyExpertInvoiceIsDate ? $legacyExpertInvoice : '')) }}">
                                        </span>
                                    </div>
                                    <div class="field">
                                        <label class="label" for="expert_payment_due">Expert payment due / paid</label>
                                        <span class="field-pair">
                                            <input form="caseOverviewEditForm" id="expert_payment_due" name="expert_payment_due"
                                                type="date" aria-label="Expert payment due"
                                                value="{{ $finDate($finVal('expert_payment_due')) }}">
                                            <input form="caseOverviewEditForm" id="expert_paid_date" name="expert_paid_date" type="date"
                                                aria-label="Expert paid on" value="{{ $finDate($finVal('expert_paid_date')) }}">
                                        </span>
                                        @if(blank($record->data['expert_paid_date'] ?? null) && filled($record->data['expert_payment_status'] ?? null))<small>Previously
                                        recorded: {{ $record->data['expert_payment_status'] }}</small>@endif
                                    </div>
                                    <div class="field">
                                        <label class="label" for="diag_rehab_cost">Diagnostic / rehabilitation costs</label>
                                        <span class="money-input"><span aria-hidden="true">£</span><input form="caseOverviewEditForm"
                                                id="diag_rehab_cost" name="diag_rehab_cost" type="number" step="0.01" min="0"
                                                value="{{ $finMoney($diagRehabVal) }}" placeholder="—"></span>
                                        @include('records.partials.derived-hint', $finHint('diag_rehab_cost', $primaryInvoice?->data['diag_rehab_cost'] ?? '', 'money'))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="disbursements">Travel and other disbursements</label>
                                        <span class="money-input"><span aria-hidden="true">£</span><input form="caseOverviewEditForm"
                                                id="disbursements" name="disbursements" type="number" step="0.01" min="0"
                                                value="{{ $finMoney($disbursementsVal) }}" placeholder="—"></span>
                                        @include('records.partials.derived-hint', $finHint('disbursements', $primaryInvoice?->data['disbursements'] ?? '', 'money'))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="total_case_costs">Total case costs</label>
                                        <span class="money-input"><span aria-hidden="true">£</span><input form="caseOverviewEditForm"
                                                id="total_case_costs" name="total_case_costs" type="number" step="0.01" min="0"
                                                value="{{ $finMoney($finVal('total_case_costs')) }}"
                                                placeholder="—"></span>
                                        @include('records.partials.derived-hint', $finHint('total_case_costs', $computedCosts > 0 ? $computedCosts : '', 'money', 'the costs above'))
                                    </div>
                                </div>
                            </div>

                            <div class="finance-fields">
                                <h3>CASE RECONCILIATION</h3>
                                <div class="fieldgrid">
                                    <div class="field">
                                        <label class="label" for="case_contribution">Case contribution before overhead</label>
                                        <span class="money-input"><span aria-hidden="true">£</span><input form="caseOverviewEditForm"
                                                id="case_contribution" name="case_contribution" type="number" step="0.01"
                                                value="{{ $finMoney($finVal('case_contribution')) }}"
                                                placeholder="—"></span>
                                        @include('records.partials.derived-hint', $finHint('case_contribution', $totalInvoicedMinor > 0 ? ($totalInvoicedMinor / 100) - $computedCosts : '', 'money', 'invoiced less costs'))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="xero_ref">Xero contact / invoice reference</label>
                                        <input form="caseOverviewEditForm" id="xero_ref" name="xero_ref" type="text"
                                            value="{{ $finVal('xero_ref') }}"
                                            placeholder="Not linked">
                                        @include('records.partials.derived-hint', $finHint('xero_ref', $primaryInvoice?->data['xero_ref'] ?? ''))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="last_reconciliation">Last reconciliation</label>
                                        <input form="caseOverviewEditForm" id="last_reconciliation" name="last_reconciliation"
                                            type="date"
                                            value="{{ $finDate($finVal('last_reconciliation')) }}">
                                        @include('records.partials.derived-hint', $finHint('last_reconciliation', $primaryInvoice?->data['last_reconciliation'] ?? '', 'date'))
                                    </div>
                                    <div class="field">
                                        <label class="label" for="finance_notes">Finance notes</label>
                                        <input form="caseOverviewEditForm" id="finance_notes" name="finance_notes" type="text"
                                            value="{{ $finVal('finance_notes') }}"
                                            placeholder="—">
                                        @include('records.partials.derived-hint', $finHint('finance_notes', $primaryInvoice?->data['notes'] ?? ''))
                                    </div>
                                </div>
                            </div>

                            <div
                                style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-top:16px; flex-wrap:wrap;">
                                <p class="finance-note" style="margin:0;">Company overheads and tax are managed in the separate Company
                                    Financials workspace.</p>
                                <button type="submit" form="caseOverviewEditForm" class="btn primary">Save Financial Details</button>
                            </div>
                        </section>
                    </div>

                    <div class="tab-pane" data-overview-pane="documents" hidden>
                        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap:14px;">
                            <section class="card">
                                <div class="headrow">
                                    <h2>Uploaded Case Documents</h2><span class="tag">{{ $documents->count() }} files</span>
                                </div>
                                <form method="post" enctype="multipart/form-data" action="/cases/{{ $record->id }}/documents"
                                    style="margin-bottom:14px;">
                                    @csrf
                                    @include('records.partials.dropzone', ['name' => 'document', 'id' => 'overviewDocUpload', 'label' => 'Upload a case document', 'hint' => 'PDF, Word, JPEG or PNG · 10 MB maximum', 'accept' => '.pdf,.doc,.docx,.jpg,.jpeg,.png', 'drop' => 'Drop the case document here', 'required' => true])
                                    <div class="fieldgrid doc-type-grid">
                                        @include('records.partials.select-other', ['name' => 'document_type', 'id' => 'overviewDocType', 'label' => 'Document type',
                                            'options' => config('crm_lists.case_document_types'), 'value' => '', 'placeholder' => 'Select document type...',
                                            'otherName' => 'document_type_other', 'otherValue' => '', 'otherLabel' => 'Please specify document type', 'otherNoun' => 'document type'])
                                    </div>
                                    <div style="display:flex; justify-content:flex-end; margin-top:4px;">
                                        <button type="submit" class="btn primary">Upload</button>
                                    </div>
                                </form>
                                {{-- Used by every document's Delete icon (buttons point here with form= / formaction=). --}}
                                <form id="documentDeleteForm" method="post" action="" hidden data-keep-enabled>
                                    @csrf
                                    @method('DELETE')
                                </form>
                                @forelse($documents as $doc)
                                    <div class="document-row">
                                        <span class="document-symbol" aria-hidden="true">▤</span>
                                        <div class="document-copy">
                                            @php($docType = \App\Models\CrmRecord::documentType($doc))
                                            <strong>{{ $doc->name }}</strong><small>{{ \Carbon\Carbon::parse($doc->created_at)->format('d M Y H:i') . ($docType ? ' · '.$docType : ((($doc->source ?? null) === 'expert') ? ' · Expert document' : '')) }}</small>
                                            @if(($doc->source ?? null) !== 'expert')
                                                <details class="doc-type-edit">
                                                    <summary>{{ $docType ? 'Change type' : 'Set type' }}</summary>
                                                    <form method="post" action="/documents/{{ $doc->id }}" class="fieldgrid doc-type-grid">
                                                        @csrf
                                                        @method('PATCH')
                                                        @include('records.partials.select-other', ['name' => 'document_type', 'id' => 'docType'.$doc->id, 'label' => 'Document type',
                                                            'options' => config('crm_lists.case_document_types'), 'value' => $doc->category ?? '', 'placeholder' => 'Select document type...',
                                                            'otherName' => 'document_type_other', 'otherValue' => $doc->category_other ?? '', 'otherLabel' => 'Please specify document type', 'otherNoun' => 'document type'])
                                                        <div class="doc-type-save"><button type="submit" class="btn primary">Save type</button></div>
                                                    </form>
                                                </details>
                                            @endif
                                        </div>
                                        @include('records.partials.document-actions', ['doc' => $doc])
                                    </div>
                                @empty
                                    <p style="color:#687787;font-size:12px;">No documents uploaded yet.</p>
                                @endforelse
                            </section>

                            <section class="card">
                                <div class="headrow">
                                    <h2>Generate Case Documents</h2><span class="tag">7 templates</span>
                                </div>
                                <div class="document-list">
                                    @foreach([
                                            ['instructions_letter_me', 'Instruction letter to medical expert', 'Correspondence'],
                                            ['appointment_letter_client', 'Appointment letter to client', 'Correspondence'],
                                            ['appointment_letter_ip', 'Appointment letter to instructing party', 'Correspondence'],
                                            ['instructions_letter_diagnostic', 'Diagnostic instruction letter', 'Referrals'],
                                            ['instructions_letter_rehab', 'Rehabilitation instruction letter', 'Referrals'],
                                            ['invoice_ip', 'Invoice to instructing party', 'Invoices'],
                                            ['invoice_me', 'Expert fee remittance advice', 'Invoices'],
                                        ] as [$code, $name, $group])
                                        <div class="document-row">
                                            <span class="document-symbol" aria-hidden="true">{{ $group === 'Invoices' ? '£' : '▤' }}</span>
                                            <div class="document-copy"><strong>{{ $name }}</strong><small>{{ $group }} · Case
                                                    {{ $record->reference ?? '#' . $record->id }}</small></div>
                                            @if(isset(\App\Support\CaseLetter::VIEWS[$code]))
                                                <a class="btn" href="/cases/{{ $record->id }}/documents/preview/{{ $code }}" target="_blank"
                                                    rel="noopener">Preview / Print</a>
                                            @else
                                                <span class="btn is-unavailable" aria-disabled="true" title="This document isn't ready yet">Not available yet</span>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        </div>
                    </div>
                </div>

                <script>
                    (() => {

                        const tabMemoryKey = 'caseTab:' + location.pathname.replace(/\/edit$/, '');
                        const tabButtons = document.querySelectorAll('[data-overview-tab]');
                        const panes = document.querySelectorAll('[data-overview-pane]');
                        // The left menu highlights the section that matches the open tab.
                        const tabMenus = {
                            timeline: ['overview'], details: ['overview'], documents: ['overview'], client: ['clients'],
                            expert: ['appointments', 'experts'], reports: ['reports'], diagnostics: ['diagnostics'],
                            rehab: ['rehab'], financials: ['financials'],
                        };
                        const highlightMenu = (tab) => {
                            const keys = tabMenus[tab] || ['overview'];
                            document.querySelectorAll('aside [data-menu]').forEach((a) => a.classList.toggle('sel', keys.includes(a.dataset.menu)));
                        };
                        tabButtons.forEach((btn) => {
                            btn.addEventListener('click', () => {
                                const target = btn.dataset.overviewTab;
                                tabButtons.forEach((b) => {
                                    const active = b === btn;
                                    b.classList.toggle('on', active);
                                    b.setAttribute('aria-selected', String(active));
                                });
                                panes.forEach((p) => {
                                    p.hidden = p.dataset.overviewPane !== target;
                                });
                                highlightMenu(target);
                                const returnTab = document.querySelector('[data-return-tab]');
                                if (returnTab) returnTab.value = target;
                                // Keep the tab in the address so a reload stays on it, and remember it for this case
                                // so going to View Case (or anywhere else) and back to edit opens the same tab.
                                const url = new URL(location.href);
                                url.searchParams.set('tab', target);
                                history.replaceState(null, '', url.pathname + url.search + url.hash);
                                try { sessionStorage.setItem(tabMemoryKey, target); } catch (e) {}
                                document.querySelectorAll('[data-view-case-link]').forEach((a) => {
                                    const link = new URL(a.href, location.href);
                                    link.searchParams.set('tab', target);
                                    a.href = link.pathname + link.search;
                                });
                            });
                        });
                        // Open a tab from the link, e.g. ?tab=expert after booking an appointment or saving.
                        let rememberedTab = null;
                        try { rememberedTab = sessionStorage.getItem(tabMemoryKey); } catch (e) {}
                        const startTab = new URLSearchParams(location.search).get('tab') || rememberedTab;
                        if (startTab) document.querySelector(`[data-overview-tab="${CSS.escape(startTab)}"]`)?.click();
                        if (location.hash) requestAnimationFrame(() => document.getElementById(decodeURIComponent(location.hash.slice(1)))?.scrollIntoView({ block: 'center' }));

                        // Medical expert card: details of the expert picked in the Expert Assignment tab.
                        const expertSelect = document.querySelector('[data-expert-select]');
                        const expertCard = document.querySelector('[data-expert-card]');
                        const money = (v) => { const n = parseFloat(String(v).replace(/[^0-9.]/g, '')); return Number.isFinite(n) ? '£' + n.toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '—'; };
                        const showExpert = () => {
                            if (!expertSelect || !expertCard) return;
                            const opt = expertSelect.selectedOptions[0];
                            if (!opt || !opt.value) { expertCard.hidden = true; return; }
                            const d = opt.dataset;
                            const name = opt.value;
                            const set = (k, v) => { expertCard.querySelector(`[data-expert-${k}]`).textContent = v; };
                            set('name', name);
                            set('initials', name.replace(/^(Dr|Mr|Mrs|Ms|Miss|Prof(essor)?)\.?\s+/i, '').split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join(''));
                            set('speciality', d.speciality ? ` — ${d.speciality}` : '');
                            const gmc = expertCard.querySelector('[data-expert-gmc]');
                            gmc.textContent = d.gmc ? `GMC No: ${d.gmc}` : '';
                            gmc.hidden = !d.gmc;
                            set('standard', d.standardRate ? money(d.standardRate) : '—');
                            set('urgent', d.urgentRate ? money(d.urgentRate) : '—');
                            set('phone', d.phone || '—');
                            const email = expertCard.querySelector('[data-expert-email]');
                            email.textContent = d.email || '—';
                            expertCard.hidden = false;
                        };
                        expertSelect?.addEventListener('change', showExpert);
                        showExpert();

                        // Prior case records: collapse, and copy history into this case's boxes (saved with "Save Case Changes").
                        document.querySelectorAll('[data-collapse-toggle]').forEach((btn) => {
                            btn.addEventListener('click', () => {
                                const body = btn.closest('[data-collapsible]')?.querySelector('[data-collapse-body]');
                                if (!body) return;
                                const open = btn.getAttribute('aria-expanded') !== 'true';
                                body.hidden = !open;
                                btn.setAttribute('aria-expanded', String(open));
                                btn.firstChild.textContent = open ? 'Collapse ' : 'Expand ';
                                btn.querySelector('span').textContent = open ? '⌃' : '⌄';
                            });
                        });
                        document.querySelectorAll('[data-map-for]').forEach((btn) => {
                            btn.addEventListener('click', () => {
                                const address = document.querySelector(btn.dataset.mapFor)?.value.trim();
                                if (address) window.open('https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(address), '_blank', 'noopener');
                            });
                        });
                        // Prior case cards: long case history is cut to 3 lines until "Show more".
                        document.querySelectorAll('[data-prior-more]').forEach((btn) => {
                            btn.addEventListener('click', () => {
                                const body = btn.previousElementSibling;
                                const open = btn.getAttribute('aria-expanded') !== 'true';
                                body.classList.toggle('is-open', open);
                                btn.setAttribute('aria-expanded', String(open));
                                btn.textContent = open ? 'Show less' : 'Show more';
                            });
                        });
                        document.querySelectorAll('[data-prior-append]').forEach((btn) => {
                            btn.addEventListener('click', () => {
                                const box = document.querySelector(`[data-overview-pane="details"] textarea[name="${btn.dataset.priorAppend}"]`);
                                if (!box) return;
                                const text = btn.dataset.priorText.trim();
                                const label = btn.textContent;
                                if (box.value.includes(text)) {
                                    btn.textContent = 'Already added';
                                } else {
                                    box.value = box.value.trim() ? `${box.value.trim()}\n\n${text}` : text;
                                    box.dispatchEvent(new Event('input', { bubbles: true }));
                                    btn.textContent = 'Added ✓ — save to keep';
                                }
                                box.focus();
                                setTimeout(() => { btn.textContent = label; }, 2500);
                            });
                        });

                        // Case notes: newest 3 shown, the rest behind "Show all"; long notes cut to 3 lines.
                        const notesToggle = document.getElementById('notesToggle');
                        notesToggle?.addEventListener('click', () => {
                            const open = notesToggle.getAttribute('aria-expanded') !== 'true';
                            document.querySelectorAll('[data-note-extra]').forEach((n) => { n.hidden = !open; });
                            notesToggle.setAttribute('aria-expanded', String(open));
                            notesToggle.textContent = open ? notesToggle.dataset.less : notesToggle.dataset.more;
                            markLongNotes();
                        });
                        const markLongNotes = () => document.querySelectorAll('[data-note-body]').forEach((body) => {
                            const more = body.parentElement.querySelector('[data-note-more]');
                            if (!more || body.classList.contains('expanded') || !body.offsetParent) return;
                            more.hidden = body.scrollHeight <= body.clientHeight + 1;
                        });
                        document.addEventListener('click', (e) => {
                            const more = e.target.closest('[data-note-more]');
                            if (!more) return;
                            const body = more.parentElement.querySelector('[data-note-body]');
                            const expanded = body.classList.toggle('expanded');
                            more.textContent = expanded ? 'Show less' : 'Show more';
                        });
                        tabButtons.forEach((b) => b.addEventListener('click', () => requestAnimationFrame(markLongNotes)));
                        requestAnimationFrame(markLongNotes);

                        const noteToggle = document.getElementById('toggleOverviewNoteBtn');
                        const noteCancel = document.getElementById('cancelOverviewNoteBtn');
                        const noteForm = document.getElementById('overviewNoteForm');
                        const noteInput = document.getElementById('overviewNoteBody');
                        noteToggle?.addEventListener('click', () => {
                            if (!noteForm) return;
                            const willOpen = noteForm.hidden;
                            noteForm.hidden = !willOpen;
                            noteToggle.setAttribute('aria-expanded', String(willOpen));
                            if (willOpen) noteInput?.focus();
                        });
                        noteCancel?.addEventListener('click', () => {
                            if (!noteForm) return;
                            noteForm.hidden = true;
                            noteToggle?.setAttribute('aria-expanded', 'false');
                        });

                        // "Use" under a field puts the offered value in it; it is saved with the case from then on.
                        document.addEventListener('click', (e) => {
                            const btn = e.target.closest('[data-derived-fill]');
                            const field = btn && document.getElementById(btn.dataset.derivedFill);
                            if (!field) return;
                            const value = btn.dataset.derivedValue;
                            if (field.tagName === 'SELECT' && ![...field.options].some((o) => o.value === value)) field.add(new Option(value, value));
                            field.value = value;
                            field.dispatchEvent(new Event('input', { bubbles: true }));
                            field.dispatchEvent(new Event('change', { bubbles: true }));
                            btn.closest('.derived-hint')?.remove();
                            field.focus();
                        });

                        document.querySelectorAll('[data-source-toggle]').forEach((btn) => {
                            btn.addEventListener('click', () => {
                                const group = btn.dataset.sourceToggle;
                                const val = btn.dataset.sourceValue;
                                document.querySelectorAll(`[data-source-toggle="${group}"]`).forEach((b) => {
                                    b.classList.toggle('active', b === btn);
                                });
                                const input = document.getElementById(group === 'diag' ? 'diagSourceTypeInput' : 'rehabSourceTypeInput');
                                if (input) input.value = val;
                                const mlSec = document.getElementById(group === 'diag' ? 'diagMlSection' : 'rehabMlSection');
                                const ipSec = document.getElementById(group === 'diag' ? 'diagIpSection' : 'rehabIpSection');
                                if (mlSec) mlSec.hidden = val !== 'ml';
                                if (ipSec) ipSec.hidden = val !== 'ip';
                            });
                        });

                        document.querySelectorAll('[data-provider-autofill]').forEach((sel) => {
                            sel.addEventListener('change', () => {
                                const opt = sel.selectedOptions[0];
                                if (!opt || !opt.value) return;
                                const prefix = sel.dataset.providerAutofill;
                                const party = document.getElementById(`${prefix}_party_name`);
                                const email = document.getElementById(`${prefix}_email`);
                                const phone = document.getElementById(`${prefix}_phone`);
                                const addr = document.getElementById(`${prefix}_address`);
                                if (party && !party.value) party.value = opt.value;
                                if (email && opt.dataset.email) email.value = opt.dataset.email;
                                if (phone && opt.dataset.phone) phone.value = opt.dataset.phone;
                                if (addr && opt.dataset.address) addr.value = opt.dataset.address;
                                const contact = document.getElementById(`${prefix}_contact_person`);
                                const postcode = document.getElementById(`${prefix}_postcode`);
                                if (contact && opt.dataset.contact) contact.value = opt.dataset.contact;
                                if (postcode && opt.dataset.postcode) postcode.value = opt.dataset.postcode;
                            });
                        });
                    })();
                </script>
                @include('records.partials.directory-modal')
                @include('records.partials.appointment-modal')
            @elseif($module === 'cases')
    <div class="section-kicker">Instruction Intake</div>
    <div class="titlebar">
        <div>
            <h1 class="title">New Instructions</h1>
            <div class="subtitle">Record an instruction and open a case file after staff review.</div>
        </div>
    </div>
    <div class="route-page intake-page">
        <section class="route-card intake-card">
            <div class="intake-heading">
                <div>
                    <h3>{{ $record->exists ? 'Edit case record · ' . ($record->reference ?? '#' . $record->id) : 'Create Case Record' }}
                    </h3>
                    <p>Select an existing IP and medical expert, or add them here.</p>
                </div>
                <div class="intake-heading-right">
                    @unless($record->exists)
                        <span class="intake-status" title="Given to this case when you click Create case reference">Next reference: {{ $suggestedRef }}</span>
                    @endunless
                    <span class="intake-status">STAFF REVIEW REQUIRED</span>
                </div>
            </div>

            <div class="intake-review-notice">
                <strong>Review before opening a case</strong>
                <span>Check all client, instructing party, and instruction details against the source document before
                    saving.</span>
            </div>

            <form method="post" enctype="multipart/form-data"
                action="/records/cases{{ $record->exists ? '/' . $record->id : '' }}">
                @csrf
                @if($record->exists)
                    @method('PUT')
                @endif

                @include('records.partials.dropzone', ['name' => 'document', 'id' => 'instructionFile', 'label' => 'Instruction letter or source document', 'hint' => 'Email from Outlook (.eml/.msg), PDF or scan, Word (.doc/.docx), RTF, ODT, Excel, text or picture · 25 MB maximum · read by AI, then checked by you', 'accept' => '.eml,.msg,.pdf,.doc,.docx,.dot,.dotx,.rtf,.odt,.xls,.xlsx,.txt,.csv,.htm,.html,.jpg,.jpeg,.png,.gif,.webp,.tif,.tiff,.bmp,.heic', 'drop' => 'Drop the instruction email or letter here', 'badge' => 'PRIVATE SOURCE FILE', 'empty' => 'No source document selected.'])
                @include('records.partials.intake-ai')

                <div class="intake-grid">
                    <label class="intake-wide">
                        Instructing party / organisation
                        <div class="directory-picker">
                            <input id="instructionIP" name="instructing_party" list="instructionIPOptions"
                                value="{{ old('instructing_party') }}" placeholder="Search existing IPs" autocomplete="off">
                            <datalist id="instructionIPOptions">
                                @foreach($ips as $ipItem)
                                    <option value="{{ $ipItem->title }}"></option>
                                @endforeach
                            </datalist>
                            <button type="button" class="btn directory-add-btn" data-open-directory-form="ip"
                                data-directory-target="#instructionIP">＋ Add IP</button>
                        </div>
                    </label>

                    <label>
                        Instructing party type
                        <select name="party_type">
                            <option value="">Select type</option>
                            @foreach(['Solicitor', 'Insurer', 'Local authority', 'Individual / litigant in person', 'Other organisation'] as $opt)
                                <option value="{{ $opt }}" @selected(old('party_type') === $opt)>{{ $opt }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label>
                        Instructing party reference
                        <input name="ip_reference" value="{{ old('ip_reference') }}">
                    </label>

                    <label>
                        Client name <em>*</em>
                        <input name="client_name" required value="{{ old('client_name') }}" placeholder="Full name">
                    </label>

                    <label>
                        Client email
                        <input name="client_email" type="email" value="{{ old('client_email') }}"
                            placeholder="name@example.co.uk">
                    </label>

                    <label>
                        Client telephone
                        <input name="phone" type="tel" value="{{ old('phone') }}" placeholder="Contact number">
                    </label>

                    <label>
                        Sector
                        <select name="case_type">
                            <option value="">Select sector</option>
                            @foreach(['Personal injury', 'Clinical negligence', 'Employment', 'Family', 'Criminal', 'Other'] as $opt)
                                <option value="{{ $opt }}" @selected(old('case_type') === $opt)>{{ $opt }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label>
                        Service area <em>*</em>
                        <select name="service_area" required data-other-toggle="#instructionServiceOther" data-other-value="Other expert service">
                            <option value="">Select service</option>
                            @foreach(['Medical report', 'Psychology / psychiatry', 'Diagnostics', 'Rehabilitation', 'Other expert service'] as $opt)
                                <option value="{{ $opt }}" @selected(old('service_area') === $opt)>{{ $opt }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label id="instructionServiceOther" @if(old('service_area') !== 'Other expert service') hidden @endif>
                        Please specify service
                        <input name="service_area_other" maxlength="255" value="{{ old('service_area_other') }}"
                            placeholder="Enter the service needed">
                    </label>

                    <label>
                        Report / expertise required <em>*</em>
                        <input name="expertise_required" required maxlength="255" value="{{ old('expertise_required') }}"
                            placeholder="Describe the report or expert discipline">
                    </label>

                    <label>
                        Claim or case number
                        <input name="claim_number" value="{{ old('claim_number') }}">
                    </label>

                    <label>
                        Court or venue
                        <input name="venue" value="{{ old('venue') }}">
                    </label>

                    <label>
                        Incident or relevant date
                        <input name="accident_date" type="date" value="{{ old('accident_date') }}">
                    </label>

                    <label>
                        Requested report deadline
                        <input name="due_date" type="date" value="{{ old('due_date') }}">
                    </label>

                    <label class="intake-wide">
                        Assign medical expert
                        <div class="directory-picker">
                            <input id="instructionME" name="expert" list="instructionMEOptions" value="{{ old('expert') }}"
                                placeholder="Search experts by name or specialty" autocomplete="off">
                            <datalist id="instructionMEOptions">
                                @foreach($experts as $ex)
                                    <option value="{{ $ex->title }}"></option>
                                @endforeach
                            </datalist>
                            <button type="button" class="btn directory-add-btn" data-open-directory-form="expert"
                                data-directory-target="#instructionME">＋ Add ME</button>
                        </div>
                    </label>

                    <label class="intake-wide">
                        Questions or scope for the expert
                        <textarea name="expert_scope" rows="4">{{ old('expert_scope') }}</textarea>
                    </label>

                    <label class="intake-wide">
                        Brief matter summary
                        <textarea name="matter_summary" rows="3">{{ old('matter_summary') }}</textarea>
                    </label>
                </div>

                @include('records.partials.intake-ai-extra')


                <div class="intake-footer">
                    <span>Required fields are marked <em>*</em>. A case reference is allocated only after staff
                        review{{ $record->exists ? '' : ': this case will be '.$suggestedRef.' unless someone else creates a case first' }}.</span>
                    <div style="display:flex; gap:8px;">
                        <button type="submit"
                            class="btn primary">{{ $record->exists ? 'Save Case Changes' : 'Create case reference' }}</button>
                    </div>
                </div>
            </form>
        </section>
    </div>

    @include('records.partials.directory-modal')

    <script>
        (() => {

        })();
    </script>
@elseif($module === 'diagnostics')
    <div class="route-page intake-page">
        <section class="route-card intake-card">
            <div class="intake-heading">
                <div>
                    <h3>{{ $record->exists ? 'Edit Diagnostic Case · ' . ($record->reference ?? '#' . $record->id) : 'Create Diagnostic Case' }}
                    </h3>
                    <p>Fill in the details below to {{ $record->exists ? 'update this' : 'create a new' }} diagnostic case.
                    </p>
                </div>
                <div class="intake-heading-right">
                    <span class="intake-status">Our Reference:
                        {{ old('reference', $record->reference ?: $suggestedRef) }}</span>
                    @if($record->exists)
                        @include('records.partials.case-timer')
                        <a class="btn primary" href="/records/diagnostics/{{ $record->id }}">View Case</a>
                    @endif
                </div>
            </div>

            <form method="post" enctype="multipart/form-data"
                action="/records/diagnostics{{ $record->exists ? '/' . $record->id : '' }}">
                @csrf
                @if($record->exists) @method('PUT') @endif
                <input type="hidden" name="reference" value="{{ old('reference', $record->reference ?: $suggestedRef) }}">

                <div class="subpanel-head">Basic Information</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="dx_case_id">Linked Medical Case (Optional)</label>
                        <select id="dx_case_id" name="case_id">
                            <option value="">Standalone Diagnostic Case</option>
                            @foreach($cases as $c)
                                <option value="{{ $c->id }}" @selected((string) old('case_id', $record->case_id ?? request('case_id')) === (string) $c->id)>{{ $c->reference }} · {{ $c->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="dx_med_ref">Medical Ref No</label>
                        <input id="dx_med_ref" name="medical_ref_no" type="text"
                            value="{{ old('medical_ref_no', $record->data['medical_ref_no'] ?? '') }}"
                            placeholder="Enter medical reference">
                    </div>
                    <div class="field">
                        <label class="label" for="dx_ip_ref">IP Reference No</label>
                        <input id="dx_ip_ref" name="ip_reference" type="text"
                            value="{{ old('ip_reference', $record->data['ip_reference'] ?? '') }}"
                            placeholder="Enter IP reference">
                    </div>
                    <div class="field">
                        <label class="label" for="dx_client_name">Client Name <em style="color:#CE524E;">*</em></label>
                        <input id="dx_client_name" name="client_name" type="text" required
                            value="{{ old('client_name', $record->data['client_name'] ?? $record->title) }}"
                            placeholder="Enter client name">
                    </div>
                    <div class="field">
                        <label class="label" for="dx_dob">Client Date of Birth</label>
                        <input id="dx_dob" name="date_of_birth" type="date"
                            value="{{ old('date_of_birth', $record->data['date_of_birth'] ?? '') }}">
                    </div>
                    <div class="field">
                        <label class="label" for="dx_accident_date">Accident Date</label>
                        <input id="dx_accident_date" name="accident_date" type="date"
                            value="{{ old('accident_date', $record->data['accident_date'] ?? '') }}">
                    </div>
                    @include('records.partials.select-other', ['name' => 'report_type', 'id' => 'dx_report_type', 'label' => 'Report Type (Diagnostic)',
                        'options' => config('crm_lists.report_types'), 'value' => $record->data['report_type'] ?? '', 'placeholder' => 'Select Report Type',
                        'otherName' => 'report_type_other', 'otherValue' => $record->data['report_type_other'] ?? '', 'otherLabel' => 'Please specify report type', 'otherNoun' => 'report type'])
                    @include('records.partials.select-other', ['name' => 'diagnostic_type', 'id' => 'dx_diag_type', 'label' => 'List of Diagnostics',
                        'options' => config('crm.diagnostics.options'), 'value' => $record->data['diagnostic_type'] ?? '', 'placeholder' => 'Select Diagnostic',
                        'otherName' => 'diagnostic_type_other', 'otherValue' => $record->data['diagnostic_type_other'] ?? '', 'otherLabel' => 'Please specify diagnostic', 'otherNoun' => 'diagnostic'])
                    <div class="field">
                        <label class="label" for="dx_status">Status</label>
                        <select id="dx_status" name="status">
                            @foreach(explode(',', substr(config('crm.diagnostics.fields.status'), 7)) as $st)
                                <option value="{{ $st }}" @selected(old('status', $record->status ?: 'Requested') === $st)>
                                    {{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="subpanel-head">Contact &amp; Address Information</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="dx_landline">Landline</label>
                        <input id="dx_landline" name="landline" type="text"
                            value="{{ old('landline', $record->data['landline'] ?? '') }}"
                            placeholder="Enter landline number">
                    </div>
                    <div class="field">
                        <label class="label" for="dx_mobile">Mobile</label>
                        <input id="dx_mobile" name="mobile" type="text"
                            value="{{ old('mobile', $record->data['mobile'] ?? '') }}" placeholder="Enter mobile number">
                    </div>
                    <div class="field">
                        <label class="label" for="dx_email">Email</label>
                        <input id="dx_email" name="client_email" type="email"
                            value="{{ old('client_email', $record->data['client_email'] ?? '') }}"
                            placeholder="Enter email address">
                    </div>
                    <div class="field" style="grid-column:1/-1;">
                        <label class="label" for="dx_address">Client Address</label>
                        <textarea id="dx_address" name="address" rows="2"
                            placeholder="Enter full client address">{{ old('address', $record->data['address'] ?? '') }}</textarea>
                    </div>
                </div>

                <div class="subpanel-head">Company &amp; Financial Information</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="dx_ip">Instructing Party</label>
                        <select id="dx_ip" name="instructing_party">
                            <option value="">Select Instructing Party</option>
                            @foreach($ips as $ip)
                                <option value="{{ $ip->title }}" @selected(old('instructing_party', $record->data['instructing_party'] ?? '') === $ip->title)>{{ $ip->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="dx_provider">Diagnostic Company</label>
                        <select id="dx_provider" data-searchable name="provider">
                            <option value="">Select Diagnostic Company</option>
                            @foreach($diagCompanies as $c)
                                <option value="{{ $c->title }}" @selected(old('provider', $record->data['provider'] ?? '') === $c->title)>{{ $c->title }}</option>
                            @endforeach
                            @php($savedCompany = old('provider', $record->data['provider'] ?? ''))
                            @if($savedCompany !== '' && ! $diagCompanies->contains('title', $savedCompany))
                                <option value="{{ $savedCompany }}" selected>{{ $savedCompany }} (previously recorded)</option>
                            @endif
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="dx_amount">Invoice Amount (£)</label>
                        <input id="dx_amount" name="amount" type="number" step="0.01" min="0"
                            value="{{ old('amount', $record->amount_minor ? number_format($record->amount_minor / 100, 2, '.', '') : '') }}"
                            placeholder="0.00">
                    </div>
                    <div class="field">
                        <label class="label" for="dx_due">Payment Due Date</label>
                        <input id="dx_due" name="due_date" type="date"
                            value="{{ old('due_date', $record->due_date ? $record->due_date->format('Y-m-d') : '') }}">
                    </div>
                    <div class="field" style="grid-column: span 2;">
                        <label class="label" for="dx_notes">Case Notes</label>
                        <textarea id="dx_notes" name="notes" rows="2"
                            placeholder="Enter any additional notes about this case">{{ old('notes', $record->data['notes'] ?? '') }}</textarea>
                    </div>
                    @unless($record->exists)
                    @include('records.partials.dropzone', ['name' => 'document', 'id' => 'dx_doc', 'label' => 'Diagnostic document', 'hint' => 'PDF, Word, Excel, email (.eml/.msg), text, JPEG or PNG · 25 MB maximum', 'accept' => '.pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.eml,.msg,.txt', 'drop' => 'Drop the diagnostic document here'])
                    @endunless
                </div>

                <div class="intake-footer">
                    <span>Required fields are marked <em>*</em>.</span>
                    <div style="display:flex; gap:8px;">
                        <a class="btn" href="/records/diagnostics">Cancel</a>
                        @unless($readOnly)
                        <button type="submit"
                            class="btn primary">{{ $record->exists ? 'Save Diagnostic Case' : 'Create Case' }}</button>
                        @endunless
                    </div>
                </div>
            </form>
            @if($record->exists)
                @include('records.partials.record-documents')
            @endif
        </section>
    </div>
@elseif($module === 'rehab')
    <div class="route-page intake-page">
        <section class="route-card intake-card">
            <div class="intake-heading">
                <div>
                    <h3>{{ $record->exists ? 'Edit Rehab/RX · ' . ($record->reference ?? '#' . $record->id) : 'Add New Rehab/RX' }}
                    </h3>
                    <p>Fill in the details below to {{ $record->exists ? 'update this' : 'create a new' }} Rehab/RX case.
                    </p>
                </div>
                <div class="intake-heading-right">
                    <span class="intake-status">Our Reference:
                        {{ old('reference', $record->reference ?: $suggestedRef) }}</span>
                    @if($record->exists)
                        @include('records.partials.case-timer')
                        <a class="btn primary" href="/records/rehab/{{ $record->id }}">View Case</a>
                    @endif
                </div>
            </div>

            <form method="post" enctype="multipart/form-data"
                action="/records/rehab{{ $record->exists ? '/' . $record->id : '' }}">
                @csrf
                @if($record->exists) @method('PUT') @endif
                <input type="hidden" name="reference" value="{{ old('reference', $record->reference ?: $suggestedRef) }}">

                <div class="subpanel-head">Rehab/RX Details</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="rx_case_id">Linked Medical Case (Optional)</label>
                        <select id="rx_case_id" name="case_id">
                            <option value="">Standalone Rehab/RX Case</option>
                            @foreach($cases as $c)
                                <option value="{{ $c->id }}" @selected((string) old('case_id', $record->case_id ?? request('case_id')) === (string) $c->id)>{{ $c->reference }} · {{ $c->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field" style="grid-column: span 2;">
                        <label class="label" for="rx_provider">Rehab Company</label>
                        <select id="rx_provider" data-searchable name="provider">
                            <option value="">Select Rehab Company</option>
                            @foreach($rehabCompanies as $c)
                                <option value="{{ $c->title }}" @selected(old('provider', $record->data['provider'] ?? '') === $c->title)>{{ $c->title }}</option>
                            @endforeach
                            @php($savedCompany = old('provider', $record->data['provider'] ?? ''))
                            @if($savedCompany !== '' && ! $rehabCompanies->contains('title', $savedCompany))
                                <option value="{{ $savedCompany }}" selected>{{ $savedCompany }} (previously recorded)</option>
                            @endif
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="rx_client_name">Client's Name <em style="color:#CE524E;">*</em></label>
                        <input id="rx_client_name" name="client_name" type="text" required
                            value="{{ old('client_name', $record->data['client_name'] ?? $record->title) }}"
                            placeholder="e.g. John Doe">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_dob">Date of Birth</label>
                        <input id="rx_dob" name="date_of_birth" type="date"
                            value="{{ old('date_of_birth', $record->data['date_of_birth'] ?? '') }}">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_med_ref">Medical Ref No</label>
                        <input id="rx_med_ref" name="medical_ref_no" type="text"
                            value="{{ old('medical_ref_no', $record->data['medical_ref_no'] ?? '') }}"
                            placeholder="Enter medical reference">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_ip_ref">IP Reference No</label>
                        <input id="rx_ip_ref" name="ip_reference" type="text"
                            value="{{ old('ip_reference', $record->data['ip_reference'] ?? '') }}"
                            placeholder="IP Reference">
                    </div>
                </div>

                <div class="subpanel-head">Address &amp; Contact Information</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="rx_addr1">Address Line 1</label>
                        <input id="rx_addr1" name="address_line_1" type="text"
                            value="{{ old('address_line_1', $record->data['address_line_1'] ?? '') }}"
                            placeholder="House number and street name">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_addr2">Address Line 2</label>
                        <input id="rx_addr2" name="address_line_2" type="text"
                            value="{{ old('address_line_2', $record->data['address_line_2'] ?? '') }}"
                            placeholder="Apartment, suite, etc. (optional)">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_city">City/Town</label>
                        <input id="rx_city" name="city" type="text" value="{{ old('city', $record->data['city'] ?? '') }}"
                            placeholder="Enter city or town">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_county">County</label>
                        <input id="rx_county" name="county" type="text"
                            value="{{ old('county', $record->data['county'] ?? '') }}" placeholder="Enter county">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_postcode">Postcode</label>
                        <input id="rx_postcode" name="postcode" type="text"
                            value="{{ old('postcode', $record->data['postcode'] ?? '') }}" placeholder="Enter postcode">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_landline">Landline Phone</label>
                        <input id="rx_landline" name="landline" type="text"
                            value="{{ old('landline', $record->data['landline'] ?? '') }}" placeholder="01234 567890">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_mobile">Mobile Phone</label>
                        <input id="rx_mobile" name="mobile" type="text"
                            value="{{ old('mobile', $record->data['mobile'] ?? '') }}" placeholder="07123 456789">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_email">Client Email</label>
                        <input id="rx_email" name="client_email" type="email"
                            value="{{ old('client_email', $record->data['client_email'] ?? '') }}"
                            placeholder="client@example.com">
                    </div>
                </div>

                <div class="subpanel-head">Case &amp; Financial Details</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="rx_accident_date">Accident Date</label>
                        <input id="rx_accident_date" name="accident_date" type="date"
                            value="{{ old('accident_date', $record->data['accident_date'] ?? '') }}">
                    </div>
                    @include('records.partials.select-other', ['name' => 'report_type', 'id' => 'rx_report_type', 'label' => 'Report Type',
                        'options' => config('crm_lists.report_types'), 'value' => $record->data['report_type'] ?? '', 'placeholder' => 'Select Report Type',
                        'otherName' => 'report_type_other', 'otherValue' => $record->data['report_type_other'] ?? '', 'otherLabel' => 'Please specify report type', 'otherNoun' => 'report type'])
                    @include('records.partials.select-other', ['name' => 'rehab_treatment', 'id' => 'rx_treatment', 'label' => 'Rehab Treatment',
                        'options' => config('crm.rehab.options'), 'value' => $record->data['rehab_treatment'] ?? '', 'placeholder' => 'Select Rehab Treatment',
                        'otherName' => 'rehab_treatment_other', 'otherValue' => $record->data['rehab_treatment_other'] ?? '', 'otherLabel' => 'Please specify rehab treatment', 'otherNoun' => 'rehab treatment'])
                    <div class="field">
                        <label class="label" for="rx_sessions">Number of Sessions</label>
                        <input id="rx_sessions" name="sessions" type="number" min="0"
                            value="{{ old('sessions', $record->data['sessions'] ?? '') }}" placeholder="e.g. 6">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_expert">Medical Expert</label>
                        <select id="rx_expert" name="expert">
                            <option value="">Select medical expert</option>
                            @foreach($experts as $ex)
                                <option value="{{ $ex->title }}" @selected(old('expert', $record->data['expert'] ?? '') === $ex->title)>{{ $ex->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="rx_status">Status</label>
                        <select id="rx_status" name="status">
                            @foreach(explode(',', substr(config('crm.rehab.fields.status'), 7)) as $st)
                                <option value="{{ $st }}" @selected(old('status', $record->status ?: 'Requested') === $st)>
                                    {{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="rx_amount">Invoice Amount (£)</label>
                        <input id="rx_amount" name="amount" type="number" step="0.01" min="0"
                            value="{{ old('amount', $record->amount_minor ? number_format($record->amount_minor / 100, 2, '.', '') : '') }}"
                            placeholder="0.00">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_due">Payment Due</label>
                        <input id="rx_due" name="due_date" type="date"
                            value="{{ old('due_date', $record->due_date ? $record->due_date->format('Y-m-d') : '') }}">
                    </div>
                    <div class="field">
                        <label class="label" for="rx_notes">Case Notes</label>
                        <textarea id="rx_notes" name="notes" rows="2"
                            placeholder="Case Notes">{{ old('notes', $record->data['notes'] ?? '') }}</textarea>
                    </div>
                    @unless($record->exists)
                    @include('records.partials.dropzone', ['name' => 'document', 'id' => 'rx_doc', 'label' => 'Rehab document', 'hint' => 'PDF, Word, Excel, email (.eml/.msg), text, JPEG or PNG · 25 MB maximum', 'accept' => '.pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.eml,.msg,.txt', 'drop' => 'Drop the rehab document here'])
                    @endunless
                </div>

                <div class="intake-footer">
                    <span>Required fields are marked <em>*</em>.</span>
                    <div style="display:flex; gap:8px;">
                        <a class="btn" href="/records/rehab">Cancel</a>
                        @unless($readOnly)
                        <button type="submit" class="btn primary">{{ $record->exists ? 'Save Rehab/RX' : 'Save' }}</button>
                        @endunless
                    </div>
                </div>
            </form>
            @if($record->exists)
                @include('records.partials.record-documents')
            @endif
        </section>
    </div>
@elseif($module === 'invoices')
    <div class="route-page intake-page">
        <section class="route-card intake-card">
            <div class="intake-heading">
                <div>
                    <h3>{{ $record->exists ? 'Edit Invoice · ' . ($record->reference ?? '#' . $record->id) : 'Create Invoice (Xero Ready)' }}
                    </h3>
                    <p>Generate a case invoice with Xero contact, line item, VAT, and cost reconciliation fields.</p>
                </div>
                <span class="intake-status">
                    {{ $xeroConnected ? 'XERO CONNECTED' : 'XERO READY' }}
                </span>
            </div>

            <form method="post" action="/records/invoices{{ $record->exists ? '/' . $record->id : '' }}">
                @csrf
                @if($record->exists) @method('PUT') @endif

                <div class="subpanel-head">1. Case &amp; Billing Contact (Xero Contact)</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="inv_case_id">Linked Medical Case <em style="color:#CE524E;">*</em></label>
                        <select id="inv_case_id" name="case_id" required>
                            <option value="">Select case</option>
                            @foreach($cases as $c)
                                <option value="{{ $c->id }}" data-ref="{{ $c->reference ?? '#' . $c->id }}"
                                    data-ip="{{ $c->data['instructing_party'] ?? $c->title }}"
                                    data-email="{{ $c->data['client_email'] ?? '' }}"
                                    data-expert-fee="{{ $c->data['expert_fee'] ?? '' }}"
                                    data-diag-rehab="{{ $c->data['diag_rehab_cost'] ?? '' }}"
                                    data-disbursements="{{ $c->data['disbursements'] ?? '' }}" @selected((string) old('case_id', $record->case_id ?? request('case_id')) === (string) $c->id)>
                                    {{ $c->reference }} · {{ $c->title }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="inv_party">Instructing Party / Contact Name</label>
                        <input id="inv_party" name="instructing_party" type="text" list="invPartyOptions" autocomplete="off"
                            value="{{ old('instructing_party', $record->data['instructing_party'] ?? '') }}"
                            placeholder="e.g. Northgate Legal">
                        <datalist id="invPartyOptions">
                            @foreach($ips as $ip)
                                <option value="{{ $ip->title }}"></option>
                            @endforeach
                        </datalist>
                        <small style="color:#687787;">Used to find the customer in Xero. Pick from Master directories so the
                            name matches.</small>
                    </div>
                    <div class="field">
                        <label class="label" for="inv_email">Contact Email</label>
                        <input id="inv_email" name="contact_email" type="email"
                            value="{{ old('contact_email', $record->data['contact_email'] ?? '') }}"
                            placeholder="accounts@solicitor.co.uk">
                    </div>
                </div>

                <div class="subpanel-head">2. Invoice Header (Xero Invoice)</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="inv_reference">Invoice Number <em style="color:#CE524E;">*</em></label>
                        <input id="inv_reference" name="reference" type="text" required
                            value="{{ old('reference', $record->reference ?: $suggestedRef) }}" placeholder="INV-MLD260001">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_xero_ref">Xero Reference</label>
                        <input id="inv_xero_ref" name="xero_ref" type="text"
                            value="{{ old('xero_ref', $record->data['xero_ref'] ?? '') }}" placeholder="Case / IP Ref">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_date">Issue Date</label>
                        <input id="inv_date" name="invoice_date" type="date"
                            value="{{ old('invoice_date', $record->data['invoice_date'] ?? now()->format('Y-m-d')) }}">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_due_date">Due Date</label>
                        <input id="inv_due_date" name="due_date" type="date"
                            value="{{ old('due_date', $record->due_date ? $record->due_date->format('Y-m-d') : now()->addDays(30)->format('Y-m-d')) }}">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_status">Invoice Status <em style="color:#CE524E;">*</em></label>
                        <select id="inv_status" name="status" required>
                            @foreach(['Draft', 'Issued', 'Paid', 'Void'] as $st)
                                <option value="{{ $st }}" @selected(old('status', $record->status ?: 'Draft') === $st)>{{ $st }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="inv_currency">Currency</label>
                        <select id="inv_currency" name="currency">
                            @foreach(['GBP', 'EUR', 'USD'] as $cur)
                                <option value="{{ $cur }}" @selected(old('currency', $record->data['currency'] ?? 'GBP') === $cur)>{{ $cur }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="subpanel-head">3. Fee, VAT &amp; Line Item (Xero LineItems)</div>
                <div class="fieldgrid">
                    <div class="field" style="grid-column: span 2;">
                        <label class="label" for="inv_description">Description</label>
                        <input id="inv_description" name="description" type="text"
                            value="{{ old('description', $record->data['description'] ?? '') }}"
                            placeholder="Medico-legal report &amp; consultation fee">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_account_code">Xero Account Code</label>
                        <select id="inv_account_code" name="account_code">
                            @foreach([
                                    '200' => '200 · Sales (Medico-Legal Fees)',
                                    '210' => '210 · Diagnostics Income',
                                    '220' => '220 · Rehabilitation Income',
                                    '260' => '260 · Other Revenue',
                                ] as $code => $label)
                                <option value="{{ $code }}" @selected(old('account_code', $record->data['account_code'] ?? '200') === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="inv_vat_rate">Tax / VAT Type</label>
                        <select id="inv_vat_rate" name="vat_rate">
                            @foreach([
                                    'OUTPUT2' => '20% (VAT on Income)',
                                    'ZERORATEDOUTPUT' => '0% (Zero Rated)',
                                    'EXEMPTOUTPUT' => 'Exempt Income',
                                ] as $tax => $label)
                                <option value="{{ $tax }}" @selected(old('vat_rate', $record->data['vat_rate'] ?? 'OUTPUT2') === $tax)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="inv_fee_ex_vat">Report Fee (ex VAT £)</label>
                        <input id="inv_fee_ex_vat" name="fee_ex_vat" type="number" step="0.01" min="0"
                            value="{{ old('fee_ex_vat', $record->data['fee_ex_vat'] ?? ($record->amount_minor ? number_format(($record->amount_minor / 100) / 1.2, 2, '.', '') : '')) }}"
                            placeholder="0.00">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_vat_amount">VAT Amount (£)</label>
                        <input id="inv_vat_amount" name="vat_amount" type="number" step="0.01" min="0"
                            value="{{ old('vat_amount', $record->data['vat_amount'] ?? ($record->amount_minor ? number_format(($record->amount_minor / 100) - (($record->amount_minor / 100) / 1.2), 2, '.', '') : '')) }}"
                            placeholder="0.00">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_amount">Invoice Total (inc VAT £) <em
                                style="color:#CE524E;">*</em></label>
                        <input id="inv_amount" name="amount" type="number" step="0.01" min="0" required
                            value="{{ old('amount', $record->amount_minor ? number_format($record->amount_minor / 100, 2, '.', '') : '') }}"
                            placeholder="0.00">
                    </div>
                </div>

                <div class="subpanel-head">4. Payments, Expert Costs &amp; Reconciliation</div>
                <div class="fieldgrid">
                    <div class="field">
                        <label class="label" for="inv_payments_rec">Payments Received (£)</label>
                        <input id="inv_payments_rec" name="payments_received" type="number" step="0.01" min="0"
                            value="{{ old('payments_received', $record->data['payments_received'] ?? '') }}"
                            placeholder="0.00">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_last_payment">Last Payment Date / Method</label>
                        <input id="inv_last_payment" name="last_payment" type="text"
                            value="{{ old('last_payment', $record->data['last_payment'] ?? '') }}"
                            placeholder="e.g. 10 Dec 2026 · BACS">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_expert_fee">Expert Fee Agreed (£)</label>
                        <input id="inv_expert_fee" name="expert_fee" type="number" step="0.01" min="0"
                            value="{{ old('expert_fee', $record->data['expert_fee'] ?? '') }}" placeholder="0.00">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_expert_inv">Expert Invoice No / Date</label>
                        <input id="inv_expert_inv" name="expert_invoice" type="text"
                            value="{{ old('expert_invoice', $record->data['expert_invoice'] ?? '') }}" placeholder="—">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_expert_status">Expert Payment Due / Paid</label>
                        <input id="inv_expert_status" name="expert_payment_status" type="text"
                            value="{{ old('expert_payment_status', $record->data['expert_payment_status'] ?? '') }}"
                            placeholder="— / —">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_diag_rehab">Diagnostic / Rehab Costs (£)</label>
                        <input id="inv_diag_rehab" name="diag_rehab_cost" type="number" step="0.01" min="0"
                            value="{{ old('diag_rehab_cost', $record->data['diag_rehab_cost'] ?? '') }}" placeholder="0.00">
                    </div>
                    <div class="field">
                        <label class="label" for="inv_disbursements">Travel &amp; Disbursements (£)</label>
                        <input id="inv_disbursements" name="disbursements" type="number" step="0.01" min="0"
                            value="{{ old('disbursements', $record->data['disbursements'] ?? '') }}" placeholder="0.00">
                    </div>
                    <div class="field" style="grid-column: span 2;">
                        <label class="label" for="inv_notes">Finance Notes</label>
                        <textarea id="inv_notes" name="notes" rows="2"
                            placeholder="Optional reconciliation or billing notes">{{ old('notes', $record->data['notes'] ?? '') }}</textarea>
                    </div>
                </div>

                @if($xeroConnected && !empty($record->data['xero_invoice_id']))
                    <p style="margin-top:14px; font-size:12.5px; color:#05014a; font-weight:600;">This invoice is in Xero:
                        saving updates it there too.</p>
                @elseif($xeroConnected)
                    <label
                        style="display:flex; align-items:center; gap:8px; margin-top:14px; font-size:12.5px; color:#05014a; font-weight:600;">
                        <input type="checkbox" name="push_to_xero" value="1" checked style="width:auto; min-height:auto;">
                        Push this invoice to Xero Accounting immediately on save
                    </label>
                @endif

                <div class="intake-footer">
                    <span>Required fields are marked <em>*</em>.</span>
                    <div style="display:flex; gap:8px;">
                        <a class="btn" href="/financials">Cancel</a>
                        <button type="submit"
                            class="btn primary">{{ $record->exists ? 'Save Invoice' : 'Create Invoice' }}</button>
                    </div>
                </div>
            </form>
        </section>
    </div>
    <script>
        (() => {
            const caseSel = document.getElementById('inv_case_id');
            const feeEl = document.getElementById('inv_fee_ex_vat');
            const vatRateEl = document.getElementById('inv_vat_rate');
            const vatAmtEl = document.getElementById('inv_vat_amount');
            const totalEl = document.getElementById('inv_amount');

            const recalc = () => {
                const fee = parseFloat(feeEl?.value || '');
                if (Number.isNaN(fee)) return;
                const rate = vatRateEl?.value === 'OUTPUT2' ? 0.2 : 0;
                const vat = +(fee * rate).toFixed(2);
                const total = +(fee + vat).toFixed(2);
                if (vatAmtEl) vatAmtEl.value = vat.toFixed(2);
                if (totalEl) totalEl.value = total.toFixed(2);
            };
            feeEl?.addEventListener('input', recalc);
            vatRateEl?.addEventListener('change', recalc);

            caseSel?.addEventListener('change', () => {
                const opt = caseSel.selectedOptions[0];
                if (!opt || !opt.value) return;
                const setIfEmpty = (id, val) => {
                    const el = document.getElementById(id);
                    if (el && !el.value && val) el.value = val;
                };
                setIfEmpty('inv_party', opt.dataset.ip);
                setIfEmpty('inv_email', opt.dataset.email);
                setIfEmpty('inv_xero_ref', opt.dataset.ref);
                setIfEmpty('inv_description', `Case fee for ${opt.dataset.ref}`);
                setIfEmpty('inv_expert_fee', opt.dataset.expertFee);
                setIfEmpty('inv_diag_rehab', opt.dataset.diagRehab);
                setIfEmpty('inv_disbursements', opt.dataset.disbursements);
            });
        })();
    </script>
@elseif($module === 'contacts' && in_array(old('type', $record->data['type'] ?? request('type')), config('crm_lists.company_types'), true))
@include('records.partials.company-form')
@elseif($module === 'contacts' && old('type', $record->data['type'] ?? request('type')) === 'Expert')
@include('records.partials.expert-form')
@elseif($module === 'contacts' && old('type', $record->data['type'] ?? request('type')) === 'Solicitor')
@include('records.partials.ip-form')
@else
<div class="route-page">
    <form class="route-card" method="post" action="/records/{{ $module }}{{ $record->exists ? '/' . $record->id : '' }}">
        @csrf
        @if($record->exists)
            @method('PUT')
        @endif

        <div class="fieldgrid">
            {{-- Long text boxes go after the normal fields so rows stay full. --}}
            @php($companyOnly = ['specializations', 'billing_address', 'payment_terms', 'payment_terms_other', 'payment_method', 'payment_method_other', 'invoice_contact', 'document_types', 'document_preferences', 'communication_preferences', 'treatment_types', 'service_areas', 'speciality_other', 'secretary_mobile', 'sra_id', 'compliance_checks'])
            @foreach(collect($def['fields'])->sortBy(fn($t) => $t === 'textarea')->except($module === 'contacts' ? $companyOnly : []) as $key => $type)
            @continue(str_starts_with($type, 'list:'))
            @php($value = old($key, $record->data[$key] ?? ($key === 'case_id' ? request('case_id') : ($key === 'type' ? request('type', '') : ''))))
            <div class="field" @if($type === 'textarea') style="grid-column: 1 / -1;" @endif>
                <label for="{{ $key }}">
                    {{ ucwords(str_replace('_', ' ', $key)) }}{{ $type === 'money' ? ' (£)' : '' }}
                </label>
                @if($type === 'textarea')
                    <textarea name="{{ $key }}" id="{{ $key }}">{{ $value }}</textarea>
                @elseif($type === 'case')
                    <select name="{{ $key }}" id="{{ $key }}" required>
                        <option value="">Select case</option>
                        @foreach($cases as $case)
                            <option value="{{ $case->id }}" @selected((string) $value === (string) $case->id)>
                                {{ $case->reference }} · {{ $case->title }}
                            </option>
                        @endforeach
                    </select>
                @elseif(str_starts_with($type, 'select:'))
                    <select name="{{ $key }}" id="{{ $key }}">
                        @unless(in_array($key, ['type', 'status'], true))
                            <option value="">—</option>
                        @endunless
                        @foreach(explode(',', substr($type, 7)) as $option)
                            <option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                @else
                    <input name="{{ $key }}" id="{{ $key }}" type="{{ $type === 'money' ? 'number' : $type }}"
                        value="{{ $value }}" @if($type === 'money') step="0.01" min="0" @endif>
                @endif
            </div>
            @endforeach
        </div>

        <div
            style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-top:18px; padding-top:14px; border-top:1px solid #e1e7ee;">
            <a class="btn" href="/records/{{ $module }}">Cancel</a>
            <button type="submit" class="btn primary">Save Record</button>
        </div>
    </form>
</div>
@endif
@endsection