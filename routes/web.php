<?php

use App\Livewire\User\Profile;
use Illuminate\Support\Facades\Route;
use App\Livewire\Users\Index;
use Livewire\Volt\Volt;



Route::view('/', 'auth.login')->name('welcome');
// Route::view('/', 'welcome')->name('welcome');

// Route::get('/', function () {
//     return view('login');
// })->middleware(['auth', 'verified'])->name('derby');

Route::middleware(['auth'])->group(function () {
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/users', Index::class)->name('users.index');
    Route::get('/user/profile', Profile::class)->name('user.profile');


    // Derby Routes
    Volt::route('/derby/derby-summary', 'derby.derby-summary')->name('derby-summary');
    Volt::route('/derby/derby-create', 'derby.derby-create')->name('derby-create');


    //Entries routes
    Volt::route('/entries/entries-tab', 'entries.entries-tab')->name('entries-tab');

    //Matchup routes
    Volt::route('/matchup/match-tab', 'match.match-tab')->name('match-tab');

    //Schedule routes
    Volt::route('/schedule/schedule-summary', 'schedule.schedule-summary')->name('schedule-summary');
    Volt::route('/schedule/schedule-entries/{id}', 'schedule.schedule-entries')->name('schedule-entries');
});

require __DIR__ . '/auth.php';
