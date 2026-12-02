<?php

use App\Http\Controllers\Api\SimuladoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::apiResource('simulados', SimuladoController::class)->names('api.simulados');
});
