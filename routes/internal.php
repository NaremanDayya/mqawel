<?php

use App\Http\Controllers\Internal\WhatsappIntegrationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Internal Service API
|--------------------------------------------------------------------------
|
| Service-to-service routes for the WhatsApp FastAPI microservice. Not
| exposed to end users — authenticated via the internal.token middleware
| (shared secret, WHATSAPP_INTERNAL_TOKEN), never Sanctum user tokens.
|
*/

Route::prefix('whatsapp')->group(function () {
    Route::post('resolve-contact', [WhatsappIntegrationController::class, 'resolveContact']);
    Route::post('messages', [WhatsappIntegrationController::class, 'storeMessage']);
    Route::post('media', [WhatsappIntegrationController::class, 'uploadMedia']);
    Route::patch('messages/{message}', [WhatsappIntegrationController::class, 'updateMessage']);
    Route::post('process-message', [WhatsappIntegrationController::class, 'processMessage']);
});
