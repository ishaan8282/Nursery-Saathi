<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'app')->name('home');
Route::view('/login', 'app')->name('login');
Route::view('/app', 'app')->name('app');
Route::view('/app/admin/{path?}', 'app')->where('path', '.*')->name('admin.app');
Route::view('/app/manager/{path?}', 'app')->where('path', '.*')->name('manager.app');
Route::view('/n/{slug}', 'app')->name('nurseries.public');
