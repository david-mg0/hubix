<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/salud', function () {
    return response()->json(['estado' => 'ok']);
});
