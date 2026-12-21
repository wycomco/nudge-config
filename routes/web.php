<?php

use App\Http\Controllers\JsonConfigController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');
Route::redirect('/dashboard', '/admin');
Route::redirect('/login', '/admin/login')->name('login');

Route::get('/macos/config/{config:slug}/model/{model}', [JsonConfigController::class, 'show'])
    ->middleware('throttle:nudge-config')
    ->name('config');
