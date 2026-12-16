<?php

use App\Mcp\Http\Controllers\AssistantFileController;
use App\Mcp\Http\Controllers\AssistantLoginController;
use App\Http\Controllers\BrandImageController;
use App\Http\Controllers\WebAuthController;
use App\Mcp\Http\Middleware\RequireAssistantPermission;
use App\Mcp\Http\Middleware\RequireS256;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/brand/{file}', BrandImageController::class)->where('file', 'logo-b|logo-kanri')->name('brand.image');

Route::get('/login', [WebAuthController::class, 'show'])->name('login');
Route::post('/login', [WebAuthController::class, 'login']);

Route::get('/assistant/login/{code}', [AssistantLoginController::class, 'show'])->name('assistant.login.show');
Route::post('/assistant/login/{code}', [AssistantLoginController::class, 'login'])->name('assistant.login.submit');

Route::get('/assistant/files/{token}', [AssistantFileController::class, 'show'])->middleware('signed')->name('assistant.file');

Mcp::oauthRoutes('oauth', registration: false);

Route::prefix('oauth')->as('passport.')->group(function () {
    Route::post('/token', [AccessTokenController::class, 'issueToken'])
        ->middleware('throttle')
        ->withoutMiddleware('web')
        ->name('token');

    Route::get('/authorize', [AuthorizationController::class, 'authorize'])
        ->middleware(['web', RequireS256::class, RequireAssistantPermission::class])
        ->name('authorizations.authorize');

    Route::middleware(['web', 'auth:web', RequireAssistantPermission::class])->group(function () {
        Route::post('/authorize', [ApproveAuthorizationController::class, 'approve'])
            ->name('authorizations.approve');

        Route::delete('/authorize', [DenyAuthorizationController::class, 'deny'])
            ->name('authorizations.deny');
    });
});
