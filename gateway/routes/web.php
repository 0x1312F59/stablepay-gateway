<?php

use Illuminate\Support\Facades\Route;

// The dashboard and the hosted payment page are one Vue app; it handles its own routes.
Route::view('/{path?}', 'app')->where('path', '^(?!api/|up$).*$');
