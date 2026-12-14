<?php

use Illuminate\Support\Facades\Route;
use Mizbanha\FilamentMediaLibrary\Http\Controllers\ChunkController;
use Mizbanha\FilamentMediaLibrary\Http\Controllers\FileController;
use Mizbanha\FilamentMediaLibrary\Http\Controllers\RenderController;

$prefix = trim((string) config('media-library.routes.prefix', 'media-library'), '/');

// Signed links: the signature is the permission, so these work for site
// visitors too (private files, on-the-fly renditions).
Route::middleware(['signed'])->prefix($prefix)->group(function (): void {
    Route::get('file/{media}/{conversion?}', FileController::class)->name('media-library.file');
    Route::get('render/{media}/{params}', RenderController::class)->name('media-library.render');
});

// The panel's own uploads: the panel's session and login.
Route::middleware((array) config('media-library.routes.middleware', ['web', 'auth']))->prefix($prefix)->group(function (): void {
    Route::post('uploads', [ChunkController::class, 'start'])->name('media-library.uploads.start');
    Route::post('uploads/{upload}', [ChunkController::class, 'append'])->name('media-library.uploads.append');
    Route::delete('uploads/{upload}', [ChunkController::class, 'cancel'])->name('media-library.uploads.cancel');
});
