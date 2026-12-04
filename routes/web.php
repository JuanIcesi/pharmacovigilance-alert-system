<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'app');

Route::view(
    '/pharmacovigilance/login',
    'app'
)->name('login');

Route::view(
    '/pharmacovigilance/orders',
    'app'
);