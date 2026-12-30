<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->view('publishing', [], 503)->header('Retry-After','15'));
Route::get('/setup', [\App\Http\Controllers\SetupController::class,'show']);
Route::post('/setup', [\App\Http\Controllers\SetupController::class,'store'])->middleware('throttle:5,1');
Route::get('/api/v1/guestbook', [\App\Http\Controllers\GuestbookController::class,'index'])->middleware('throttle:60,1');
Route::post('/api/v1/guestbook', [\App\Http\Controllers\GuestbookController::class,'store'])->middleware('throttle:5,1');
Route::get('/api/v1/csrf', fn () => response()->json(['token'=>csrf_token()]))->middleware('throttle:30,1');
Route::get('/private-media/{path}', [\App\Http\Controllers\MediaController::class,'show'])->where('path','.*');
