<?php

use App\Http\Controllers\DocsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DocsController::class, 'home'])->name('home');

Route::get('/recherche', [DocsController::class, 'search'])->name('search');

Route::get('/{doc}', [DocsController::class, 'show'])
    ->where('doc', '[0-9]{2}-[a-z0-9-]+')
    ->name('docs.show');
