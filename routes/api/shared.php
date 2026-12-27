<?php

use App\Http\Controllers\WithdrawController;
use Illuminate\Support\Facades\Route;

Route::post('/wallet/withdraw', [WithdrawController::class, 'requestWithdraw']);
