<?php

use App\Http\Middleware\AdminDashboardAccess;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('landing');
})->name('home');

Route::view('/dashboard', 'dashboard')->middleware(AdminDashboardAccess::class)->name('dashboard');
Route::view('/user-dashboard', 'user-dashboard')->name('user-dashboard');
Route::view('/about', 'about')->name('about');
Route::view('/signin', 'auth', ['signup' => false])->name('login');
Route::view('/signup', 'auth', ['signup' => true])->name('register');
