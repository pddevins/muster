<?php

use App\Http\Controllers\DocController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\GoogleController;
use App\Http\Controllers\SettingsController;
use App\Livewire\Overview;
use App\Livewire\ProjectPage;
use Illuminate\Support\Facades\Route;

Route::livewire('/', Overview::class)->name('home');
Route::livewire('/p/{slug}', ProjectPage::class)->name('project');
Route::get('/p/{slug}/doc', DocController::class)->name('doc');
Route::get('/p/{slug}/file', FileController::class)->name('file');

Route::get('/settings', [SettingsController::class, 'show'])->name('settings');
Route::post('/settings/refresh', [SettingsController::class, 'refresh'])->name('refresh');
Route::post('/settings/ntfy-test', [SettingsController::class, 'ntfyTest'])->name('ntfy.test');
Route::post('/settings/digest', [SettingsController::class, 'digest'])->name('ntfy.digest');

Route::get('/google/connect', [GoogleController::class, 'connect'])->name('google.connect');
Route::get('/google/callback', [GoogleController::class, 'callback'])->name('google.callback');
Route::post('/google/disconnect', [GoogleController::class, 'disconnect'])->name('google.disconnect');
