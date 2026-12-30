{{-- When this page was opened, so a save can tell if someone else saved the record since (CrmController::refuseIfChanged). --}}
@if($record->exists)
<input type="hidden" name="_opened_at" value="{{ $record->updated_at?->timestamp }}">
@endif
