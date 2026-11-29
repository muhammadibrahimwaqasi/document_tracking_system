<?php

use App\Http\Controllers\Admin\OfficeController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\CloseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\WorkflowController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

Route::get('/track', [TrackController::class, 'index'])->middleware('throttle:30,1')->name('track.index');
Route::get('/track/{barcode}', [TrackController::class, 'show'])->middleware('throttle:30,1')->name('track.show');

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'role:ri_operator,admin'])->group(function () {
    Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::get('/documents/create', [DocumentController::class, 'create'])->name('documents.create');
    Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store');
    Route::post('/documents/uploads', [UploadController::class, 'start'])->name('uploads.start');
    Route::post('/documents/uploads/{upload}', [UploadController::class, 'chunk'])->name('uploads.chunk');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/dashboard/list/{filter}', [DashboardController::class, 'list'])->name('dashboard.list');
    Route::get('/scan', [ScanController::class, 'index'])->name('scan.index');
    Route::post('/scan', [ScanController::class, 'lookup'])->name('scan.lookup');

    Route::post('/documents/{document}/workflow/receive', [WorkflowController::class, 'receive'])->name('workflow.receive');
    Route::post('/documents/{document}/workflow/forward', [WorkflowController::class, 'forward'])->name('workflow.forward');
    Route::post('/documents/{document}/workflow/report-request', [ReportController::class, 'askReport'])->name('reports.ask');
    Route::post('/documents/{document}/workflow/report-submit', [ReportController::class, 'submitReport'])->name('reports.submit');
    Route::post('/documents/{document}/workflow/report-accept', [ReportController::class, 'acceptReport'])->name('reports.accept');
    Route::post('/documents/{document}/workflow/report-return', [ReportController::class, 'returnReport'])->name('reports.return');
    Route::post('/documents/{document}/workflow/report-cancel', [ReportController::class, 'cancelReport'])->name('reports.cancel');
    Route::post('/documents/{document}/workflow/report-receive', [ReportController::class, 'receiveReport'])->name('reports.receive');
    Route::get('/reports/{report}/download', [ReportController::class, 'download'])->name('reports.download');
    Route::post('/documents/{document}/workflow/close', CloseController::class)->name('workflow.close');

    Route::get('/documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('/documents/{document}/scan', [DocumentController::class, 'scan'])->name('documents.scan');
    Route::get('/documents/{document}/preview', [DocumentController::class, 'preview'])->name('documents.preview');
    Route::post('/documents/{document}/qr-copy', [DocumentController::class, 'restamp'])->name('documents.restamp');
    Route::get('/documents/{document}/qr', [DocumentController::class, 'qr'])->name('documents.qr');
    Route::get('/documents/{document}/label', [DocumentController::class, 'label'])->name('documents.label');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('offices', OfficeController::class)->except(['show']);
    Route::resource('users', UserController::class)->except(['show']);
});

require __DIR__.'/auth.php';
