<?php

use App\Http\Controllers\AgentController;
use App\Http\Controllers\KmdbController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AgentController::class, 'index'])->name('agent.index');
Route::post('/agent/chat', [AgentController::class, 'sendMessage'])->name('agent.chat');
Route::post('/agent/confirm', [AgentController::class, 'confirmAction'])->name('agent.confirm');
Route::post('/agent/draft', [AgentController::class, 'generateDraft'])->name('agent.draft');

Route::get('/kmdb', [KmdbController::class, 'index'])->name('kmdb.index');
Route::post('/kmdb', [KmdbController::class, 'store'])->name('kmdb.store');