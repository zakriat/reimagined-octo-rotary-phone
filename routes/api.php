<?php

use App\Http\Controllers\WebsiteInstructionsController;
use Illuminate\Support\Facades\Route;

Route::prefix('website-instructions')->group(function () {
    Route::post('/sign-in', [WebsiteInstructionsController::class, 'signIn'])->middleware('throttle:5,1');
    Route::post('/', [WebsiteInstructionsController::class, 'submit'])->middleware('throttle:10,1');
});
