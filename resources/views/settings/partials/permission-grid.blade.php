{{-- View / Edit / Delete boxes per menu section (config/crm_access.php). Needs $granted (list of permission values). --}}
<div class="table-scroll">
    <table class="sample-table permission-table">
        <thead>
            <tr><th>Menu section</th><th>View</th><th>Edit</th><th>Delete</th></tr>
        </thead>
        <tbody>
            <tr class="permission-fixed"><td><strong>Dashboard</strong></td><td colspan="3">Always shown</td></tr>
            @foreach(config('crm_access.sections') as $key => $row)
                <tr>
                    <td><strong>{{ $row['label'] }}</strong>@if($row['covers'])<small>{{ $row['covers'] }}</small>@endif</td>
                    @foreach(['view', 'edit', 'delete'] as $level)
                        @php($value = $level === 'view' ? $key : $key.':'.$level)
                        <td>
                            @if(in_array($level, $row['levels'], true))
                                <label class="permission-check"><input type="checkbox" name="permissions[]" value="{{ $value }}" @checked(in_array($value, $granted, true)) data-level="{{ $level }}" aria-label="{{ ucfirst($level) }} {{ $row['label'] }}"></label>
                            @else
                                <span class="permission-na" aria-hidden="true">—</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
            <tr class="permission-fixed"><td><strong>System Settings</strong></td><td colspan="3">Super Admins only</td></tr>
        </tbody>
    </table>
</div>
<p class="permission-help"><b>View</b> open and search · <b>Edit</b> create and change records, add notes, upload documents · <b>Delete</b> archive / restore records and delete documents. Ticking Edit or Delete also gives View.</p>
