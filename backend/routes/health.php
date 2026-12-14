<?php

use Illuminate\Support\Facades\Route;

// Stateless liveness probe. Registered outside the `web` middleware group so
// it never starts a session, writes cookies, or touches the database. It must
// not expose version numbers, environment details, or tenant data.
Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
})->name('health');
