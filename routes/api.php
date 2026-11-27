<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PhotoController;

Route::get('/photos', [PhotoController::class, 'index']);
Route::get('/file/{id}', [PhotoController::class, 'file']);
Route::post('/permissions/{id}', [PhotoController::class, 'permission']);
Route::post('/download', [PhotoController::class, 'download']);
Route::post('/download/{id}', [PhotoController::class, 'downloadOne']);
Route::get('/downloads', [PhotoController::class, 'downloads']);

Route::post('/visits', [PhotoController::class, 'recordVisit']);
Route::get('/visits', [PhotoController::class, 'visits']);

Route::post('/uploads', [\App\Http\Controllers\UploadController::class, 'start']);
Route::post('/uploads/{id}/chunk', [\App\Http\Controllers\UploadController::class, 'chunk']);
Route::post('/uploads/{id}/finish', [\App\Http\Controllers\UploadController::class, 'finish']);
Route::get('/uploads', [\App\Http\Controllers\UploadController::class, 'index']);
Route::get('/uploads/{id}/file', [\App\Http\Controllers\UploadController::class, 'file']);
Route::get('/upload-session', [\App\Http\Controllers\UploadController::class, 'session']);
