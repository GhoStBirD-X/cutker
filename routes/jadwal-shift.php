<?php

use App\Http\Controllers\JadwalShift\IzinLemburController;
use App\Http\Controllers\JadwalShift\JadwalShiftController;
use App\Http\Controllers\JadwalShift\LemburController;
use App\Http\Controllers\JadwalShift\PesertaOjtController;
use App\Http\Controllers\JadwalShift\TemplateJadwalShiftController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('jadwal-shift')->name('jadwal-shift.')->group(function () {
    Route::get('/', [JadwalShiftController::class, 'index'])->name('index');

    Route::middleware('role:hrd|admin|koordinator_shift')->group(function () {
        Route::post('/', [JadwalShiftController::class, 'store'])->name('store');
        Route::post('/hapus-massal', [JadwalShiftController::class, 'destroyMassal'])->name('hapus-massal');
        Route::post('/pos-kerja-massal', [JadwalShiftController::class, 'updatePosKerjaMassal'])->name('pos-kerja-massal');
        Route::post('/template', [TemplateJadwalShiftController::class, 'store'])->name('template.store');
        Route::post('/template/{templateJadwalShift}/terapkan', [TemplateJadwalShiftController::class, 'terapkan'])->name('template.terapkan');
        Route::delete('/template/{templateJadwalShift}', [TemplateJadwalShiftController::class, 'destroy'])->name('template.destroy');
        Route::post('/ojt', [PesertaOjtController::class, 'store'])->name('ojt.store');
        Route::patch('/ojt/{pesertaOjt}', [PesertaOjtController::class, 'update'])->name('ojt.update');
        Route::delete('/ojt/{pesertaOjt}', [PesertaOjtController::class, 'destroy'])->name('ojt.destroy');
        Route::post('/lembur', [LemburController::class, 'store'])->name('lembur.store');
        Route::post('/lembur/hapus-massal', [LemburController::class, 'destroyMassal'])->name('lembur.hapus-massal');
        Route::patch('/lembur/{lembur}', [LemburController::class, 'update'])->name('lembur.update');
        Route::delete('/lembur/{lembur}', [LemburController::class, 'destroy'])->name('lembur.destroy');
        Route::patch('/{jadwalShift}', [JadwalShiftController::class, 'update'])->name('update');
        Route::patch('/{jadwalShift}/lembur', [JadwalShiftController::class, 'updateLembur'])->name('update-lembur');
        Route::patch('/{jadwalShift}/pos-kerja', [JadwalShiftController::class, 'updatePosKerja'])->name('update-pos-kerja');
        Route::delete('/{jadwalShift}', [JadwalShiftController::class, 'destroy'])->name('destroy');
    });
});

Route::middleware(['auth', 'verified'])->prefix('izin-lembur')->name('izin-lembur.')->group(function () {
    Route::get('/', [IzinLemburController::class, 'index'])->name('index');
    Route::post('/', [IzinLemburController::class, 'store'])->name('store');

    Route::middleware('role:hrd|admin|koordinator_shift')->group(function () {
        Route::post('/{izinLembur}/approve', [IzinLemburController::class, 'approve'])->name('approve');
        Route::post('/{izinLembur}/reject', [IzinLemburController::class, 'reject'])->name('reject');
    });
});
