<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('crm:create-admin', function () {
    $name = $this->ask('Administrator name');
    $email = $this->ask('Email');
    $password = $this->secret('Password (at least 12 characters)');
    $validator = validator(compact('name', 'email', 'password'), ['name' => 'required|string|max:255', 'email' => 'required|email|unique:users', 'password' => 'required|string|min:12']);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

return 1;
    }
    User::create(compact('name', 'email', 'password') + ['role' => 'admin', 'active' => true]);
    $this->info('Administrator created.');
})->purpose('Create an active administrator without default credentials');

Artisan::command('crm:reset-password {email}', function () {
    $user = User::where('email', $this->argument('email'))->first();
    if (! $user) {
        $this->error('Account not found.');

        return 1;
    }
    $password = $this->secret('New password (at least 12 characters)');
    if (strlen($password ?? '') < 12) {
        $this->error('Password must have at least 12 characters.');

        return 1;
    }
    $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
    DB::table('sessions')->where('user_id', $user->id)->delete();
    $this->info('Password reset; database sessions revoked.');
})->purpose('Reset a user password using trusted server access');

Artisan::command('xero:sync {--push : Also create new invoices and void cancelled ones in Xero}', function (\App\Services\XeroService $xero) {
    $conn = $xero->validConnection();
    if (! $conn) {
        $this->warn('Xero is not connected; nothing to sync.');

        return 0;
    }
    $result = $xero->syncInvoices($conn, (bool) $this->option('push'));
    $this->info("Xero sync: {$result['synced']} pushed, {$result['updated']} updated, {$result['errors']} error(s).");

    return $result['errors'] > 0 ? 1 : 0;
})->purpose('Pull invoice statuses and payments from Xero into the CRM');

// Safety net for anything the Xero webhook misses. Needs the server cron: * * * * * php artisan schedule:run
Schedule::command('xero:sync')->hourly()->withoutOverlapping();
