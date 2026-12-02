<?php

use Illuminate\Support\Facades\Route;

// The whole UI is the Filament panel (see App\Providers\Filament\AdminPanelProvider).
Route::redirect('/', '/admin');
