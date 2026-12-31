<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\TransferController;

Route::get('/', fn () => response()->view('publishing', [], 503)->header('Retry-After','15'));
Route::get('/setup', [\App\Http\Controllers\SetupController::class,'show']);
Route::post('/setup', [\App\Http\Controllers\SetupController::class,'store'])->middleware('throttle:5,1');
Route::get('/api/v1/guestbook', [\App\Http\Controllers\GuestbookController::class,'index'])->middleware('throttle:60,1');
Route::post('/api/v1/guestbook', [\App\Http\Controllers\GuestbookController::class,'store'])->middleware('throttle:5,1');
Route::get('/api/v1/csrf', fn () => response()->json(['token'=>csrf_token()]))->middleware('throttle:30,1');
Route::get('/private-media/{path}', [\App\Http\Controllers\MediaController::class,'show'])->where('path','.*');

Route::prefix('/api/admin/transfers')->middleware(['auth','throttle:12,1'])->group(function () {
    Route::post('/preview', [TransferController::class, 'preview'])->name('transfers.preview');
    Route::post('/confirm', [TransferController::class, 'confirm'])->name('transfers.confirm');
    Route::post('/export', [TransferController::class, 'export'])->name('transfers.export');
    Route::post('/undo', [TransferController::class, 'undo'])->name('transfers.undo');
});

Route::prefix('/api/admin/video-uploads')->middleware(['auth', 'throttle:120,1'])->group(function () {
    Route::post('/', [\App\Http\Controllers\VideoUploadController::class, 'start']);
    Route::get('/{id}', [\App\Http\Controllers\VideoUploadController::class, 'status'])->whereUuid('id');
    Route::put('/{id}/chunks/{index}', [\App\Http\Controllers\VideoUploadController::class, 'chunk'])->whereUuid('id')->whereNumber('index');
    Route::post('/{id}/complete', [\App\Http\Controllers\VideoUploadController::class, 'finish'])->whereUuid('id');
    Route::delete('/{id}', [\App\Http\Controllers\VideoUploadController::class, 'cancel'])->whereUuid('id');
});
