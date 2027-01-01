<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CrmController;
use App\Http\Controllers\OnlineInstructionsController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\WorkflowController;
use App\Http\Controllers\XeroController;
use App\Http\Middleware\ActiveAccount;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::view('/login', 'login')->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::get('/invitation/{token}', [\App\Http\Controllers\InvitationController::class, 'show']);
    Route::post('/invitation', [\App\Http\Controllers\InvitationController::class, 'store'])->middleware('throttle:10,1');
});
Route::post('/xero/webhook', [XeroController::class, 'webhook'])->middleware('throttle:120,1');
Route::middleware(['auth', ActiveAccount::class])->group(function () {
    Route::get('/online-instructions', [OnlineInstructionsController::class, 'show'])->name('online-instructions.show');
    Route::post('/online-instructions', [OnlineInstructionsController::class, 'store'])
        ->middleware('throttle:5,1')->name('online-instructions.store');
    Route::get('/user-guide', function () {
        abort_unless(auth()->user()->role !== 'client', 403);
        return view('user-guide');
    })->name('user-guide');
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/calendar', [WorkflowController::class, 'calendar']);
    Route::get('/mi-reports', [WorkflowController::class, 'reports']);
    Route::get('/financials', [WorkflowController::class, 'financials']);
    Route::get('/records/invoices', [WorkflowController::class, 'financials']);
    Route::get('/xero/connect', [XeroController::class, 'connect']);
    Route::get('/xero/callback', [XeroController::class, 'callback']);
    Route::post('/xero/sync', [XeroController::class, 'sync']);
    Route::post('/xero/disconnect', [XeroController::class, 'disconnect']);
    Route::post('/xero/invoices/{id}/send', [XeroController::class, 'sendInvoice'])->whereNumber('id')->middleware('throttle:10,1');
    Route::post('/xero/invoices/{id}/payment', [XeroController::class, 'recordPayment'])->whereNumber('id')->middleware('throttle:20,1');
    Route::get('/portal/team', [WorkflowController::class, 'team']);
    Route::post('/portal/team/{user}', [WorkflowController::class, 'teamAction'])->whereNumber('user');
    Route::get('/portal/{id?}', [WorkflowController::class, 'portal'])->whereNumber('id');
    Route::post('/cases/{id}/time', [WorkflowController::class, 'time'])->whereNumber('id');
    Route::get('/', [CrmController::class, 'dashboard']);
    Route::get('/unallocated-cases', [CrmController::class, 'index'])
        ->defaults('module', 'cases')->name('cases.unallocated');
    Route::get('/records/{module}', [CrmController::class, 'index']);
    Route::get('/records/{module}/create', [CrmController::class, 'form']);
    Route::get('/records/{module}/export', [CrmController::class, 'export'])->middleware('throttle:10,1');
    Route::post('/records/{module}', [CrmController::class, 'save']);
    Route::post('/contacts/quick', [CrmController::class, 'quickContact']);
    Route::post('/intake/read', [\App\Http\Controllers\IntakeController::class, 'read'])->middleware('throttle:20,1');
    Route::get('/contacts/{id}/documents/{index}', [CrmController::class, 'contactDocument'])->whereNumber(['id', 'index']);
    Route::get('/records/{module}/{id}', [CrmController::class, 'show'])->whereNumber('id');
    Route::get('/records/{module}/{id}/edit', [CrmController::class, 'form'])->whereNumber('id');
    Route::put('/records/{module}/{id}', [CrmController::class, 'save'])->whereNumber('id');
    Route::post('/records/{module}/{id}/archive', [CrmController::class, 'archive'])->whereNumber('id');
    Route::post('/records/{module}/{id}/restore', [CrmController::class, 'restore'])->whereNumber('id');
    Route::post('/records/cases/{id}/delete-permanently', [CrmController::class, 'deletePermanently'])->whereNumber('id')->middleware('throttle:10,1');
    Route::post('/cases/{id}/notes', [CrmController::class, 'note'])->whereNumber('id');
    Route::post('/cases/{id}/appointments/{kind}', [CrmController::class, 'bookAppointment'])->whereNumber('id')->whereIn('kind', ['reschedule', 're-examination']);
    Route::post('/cases/{id}/documents', [CrmController::class, 'upload'])->whereNumber('id');
    Route::get('/cases/{id}/documents/preview/{template}', [CrmController::class, 'documentPreview'])->whereNumber('id');
    Route::get('/documents/{id}', [CrmController::class, 'download'])->whereNumber('id');
    Route::get('/documents/{id}/view', [CrmController::class, 'viewDocument'])->whereNumber('id');
    Route::patch('/documents/{id}', [CrmController::class, 'updateDocument'])->whereNumber('id');
    Route::delete('/documents/{id}', [CrmController::class, 'deleteDocument'])->whereNumber('id');
    Route::get('/settings', [SettingsController::class, 'index']);
    Route::get('/settings/access', [SettingsController::class, 'accessPage']);
    Route::post('/settings/users/{user}/status', [SettingsController::class, 'status']);
    Route::post('/settings/users/{user}/invite', [SettingsController::class, 'resendInvite'])->middleware('throttle:10,1');
    Route::post('/settings/users/{user}/edit', [SettingsController::class, 'updateUser'])->middleware('throttle:10,1');
    Route::post('/settings/users', [SettingsController::class, 'user']);
    Route::put('/settings/users/{user}', [SettingsController::class, 'access']);
    Route::post('/settings/company', [SettingsController::class, 'company']);
    Route::view('/profile', 'profile');
    Route::post('/profile',[SettingsController::class, 'profile']);
});
