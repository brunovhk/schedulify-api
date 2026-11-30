<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// API-only application: the root points visitors to the interactive documentation.
Route::redirect('/', '/api/documentation')->name('home');
