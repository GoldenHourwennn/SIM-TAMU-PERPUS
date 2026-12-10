<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GoogleFormWebhookController;
use App\Http\Controllers\GuestLogController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Middleware\EnsureTeamMembership;
use Illuminate\Support\Facades\Route;

Route::get('/', [GuestLogController::class, 'index'])->name('home');
Route::get('/tamu', [GuestLogController::class, 'index'])->name('guest.portal');
Route::post('/guest-logs', [GuestLogController::class, 'store'])->name('guest-logs.store');
Route::post('/guest-logs/checkout-all', [GuestLogController::class, 'checkoutAll'])->name('guest-logs.checkout-all');
Route::post('/guest-logs/clear-all', [GuestLogController::class, 'clearAll'])->name('guest-logs.clear-all');
Route::post('/guest-logs/{guestLog}/checkout', [GuestLogController::class, 'checkout'])->name('guest-logs.checkout');
Route::get('/admin/guest-logs/export', [GuestLogController::class, 'export'])->name('guest-logs.export');

// Google Form Webhook & Synchronization Routes
Route::post('/api/webhooks/google-form', [GoogleFormWebhookController::class, 'receive'])->name('webhooks.google-form');
Route::post('/webhooks/google-form', [GoogleFormWebhookController::class, 'receive'])->name('webhooks.google-form.alias');
Route::post('/admin/google-form/test', [GoogleFormWebhookController::class, 'test'])->name('google-form.test');
Route::post('/admin/google-form/sync', [GoogleFormWebhookController::class, 'syncSheet'])->name('google-form.sync');
Route::match(['get', 'post'], '/admin/google-form/auto-sync', [GoogleFormWebhookController::class, 'autoSync'])->name('google-form.auto-sync');

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
    });

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});

require __DIR__.'/settings.php';
