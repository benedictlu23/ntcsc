<?php

use App\Livewire\User\Profile;
use Illuminate\Support\Facades\Route;
use App\Livewire\Users\Index;
use Livewire\Volt\Volt;



Route::view('/', 'welcome')->name('welcome');

Route::middleware(['auth'])->group(function () {
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/users', Index::class)->name('users.index');
    Route::get('/user/profile', Profile::class)->name('user.profile');

    Volt::route('/derby/derby-summary', 'derby.derby-summary')->name('derby-summary');
    Volt::route('/derby/derby-create', 'derby.derby-create')->name('derby-create');
});

require __DIR__ . '/auth.php';
