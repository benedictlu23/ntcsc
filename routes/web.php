<?php

use App\Livewire\User\Profile;
use Illuminate\Support\Facades\Route;
use App\Livewire\Users\Index;
use Livewire\Volt\Volt;
use App\Services\Scoring\DerbyScoringService;

Route::get('/', function (DerbyScoringService $service) {
    $publishedDerbies = $service->getPublishedDerbies();
    $activeDerbyId = request()->query('derby_id') ? (int) request()->query('derby_id') : $publishedDerbies->first()?->id;
    $arenaData = $activeDerbyId ? $service->getPublicArenaData($activeDerbyId) : null;

    return view('welcome', [
        'publishedDerbies' => $publishedDerbies,
        'activeDerbyId' => $activeDerbyId,
        'arenaData' => $arenaData,
    ]);
})->name('welcome');

// Public Arena & Scoring Routes
Volt::route('/arena/{derbyId?}', 'arena.arena-display')->name('public.arena');
Volt::route('/public-standings/{derbyId}', 'arena.public-standings')->name('public.standings');
Volt::route('/gallera-monitor/{derbyId?}', 'arena.gallera-monitor')->name('gallera-monitor');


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

    // Scoring & Standings routes
    Volt::route('/scoring/scoring-dashboard', 'scoring.scoring-dashboard')->name('scoring-dashboard');
    Volt::route('/scoring/standings-tab', 'scoring.standings-tab')->name('standings-tab');
    Route::get('/scoring/export-standings-pdf/{derbyId}', [\App\Http\Controllers\Scoring\DerbyScoringPdfController::class, 'exportStandings'])->name('scoring.export-standings-pdf');
    Route::get('/scoring/export-results-pdf/{derbyId}', [\App\Http\Controllers\Scoring\DerbyScoringPdfController::class, 'exportResults'])->name('scoring.export-results-pdf');
});

require __DIR__ . '/auth.php';
