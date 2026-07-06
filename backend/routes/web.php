<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/api-docs', fn () => response()->file(public_path('api-docs.html')));
Route::get('/openapi.yaml', fn () => response()->file(public_path('openapi.yaml'), [
    'Content-Type' => 'application/yaml',
]));
