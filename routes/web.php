<?php

use App\Http\Controllers\KitController;
use App\Livewire\KitGenerator;
use Illuminate\Support\Facades\Route;

Route::get('/', KitGenerator::class)->name('home');

Route::get('/download/{generation}', [KitController::class, 'download'])->name('kit.download');
Route::get('/p/{generation}/{category}/{file}', [KitController::class, 'preview'])
    ->where('file', '[A-Za-z0-9._-]+')
    ->name('kit.preview');
