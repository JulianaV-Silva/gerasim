<?php

use App\Http\Controllers\Api\SimuladoController;
use Illuminate\Support\Facades\Route;

Route::apiResource('simulados', SimuladoController::class)->names('api.simulados');
