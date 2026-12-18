<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'app')->name('home');
Route::view('/login', 'app')->name('login');
Route::view('/app', 'app')->name('app');
Route::view('/app/admin/{path?}', 'app')
    ->where('path', '.*')
    ->middleware(['auth', 'role:super_admin'])
    ->name('admin.app');
Route::view('/app/manager/{path?}', 'app')
    ->where('path', '.*')
    ->middleware(['auth', 'role:manager'])
    ->name('manager.app');
Route::view('/n/{slug}', 'app')->name('nurseries.public');
Route::view('/account/{path?}', 'app')
    ->where('path', '.*')
    ->name('customer.account');
