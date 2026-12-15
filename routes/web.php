<?php

use App\Http\Controllers\InvitationController;
use App\Http\Controllers\SwitchWorkspaceController;
use App\Livewire\ActivityList;
use App\Livewire\PageTypes\Editor as PageTypeEditor;
use App\Livewire\PageTypes\Index as PageTypeIndex;
use App\Livewire\Team\Members;
use App\Livewire\Workspace\Create as CreateWorkspace;
use App\Livewire\Workspace\Settings as WorkspaceSettings;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'))->name('home');

// Invite links work for guests and signed-in users.
Route::get('/invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/workspaces/create', CreateWorkspace::class)->name('workspaces.create');

    Route::middleware('workspace')->group(function () {
        Route::get('/dashboard', \App\Http\Controllers\DashboardController::class)->name('dashboard');
        Route::get('/page-types', PageTypeIndex::class)->name('page-types');
        Route::get('/page-types/{pageType}', PageTypeEditor::class)->name('page-types.edit');
        Route::get('/team', Members::class)->name('team');
        Route::get('/settings/workspace', WorkspaceSettings::class)->name('settings.workspace');
        Route::get('/activity', ActivityList::class)->name('activity');
        Route::view('/profile', 'profile')->name('profile');
        Route::post('/workspaces/{workspace}/switch', SwitchWorkspaceController::class)->name('workspaces.switch');
    });
});
