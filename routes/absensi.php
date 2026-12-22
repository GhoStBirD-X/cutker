<?php

use App\Http\Controllers\Absensi\AbsensiController;
use App\Http\Controllers\Absensi\ImportAbsensiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role:hrd|admin|manager|kepala_bagian'])
    ->prefix('absensi')
    ->name('absensi.')
    ->group(function () {
        Route::get('/', [AbsensiController::class, 'index'])->name('index');
        Route::get('/export/excel', [AbsensiController::class, 'exportExcel'])->name('export.excel');
    });

Route::middleware(['auth', 'verified', 'role:hrd|admin'])
    ->prefix('absensi')
    ->name('absensi.')
    ->group(function () {
        Route::post('/import/pratinjau', [ImportAbsensiController::class, 'pratinjau'])->name('import.pratinjau');
        Route::post('/import/ulang-pratinjau', [ImportAbsensiController::class, 'ulangPratinjau'])->name('import.ulang-pratinjau');
        Route::post('/import/simpan', [ImportAbsensiController::class, 'simpan'])->name('import.simpan');
        Route::delete('/import/{importAbsensi}', [ImportAbsensiController::class, 'destroy'])->name('import.destroy');
        Route::delete('/pemetaan/{pemetaanAbsensiKaryawan}', [ImportAbsensiController::class, 'hapusPemetaan'])->name('pemetaan.destroy');
        Route::post('/sinkronkan', [AbsensiController::class, 'sinkronkan'])->name('sinkronkan');
        Route::post('/pindah-keping', [AbsensiController::class, 'pindahKeping'])->name('pindah-keping');
        Route::post('/tempel-sel', [AbsensiController::class, 'tempelSel'])->name('tempel-sel');
        Route::post('/', [AbsensiController::class, 'store'])->name('store');
        Route::post('/{absensi}/aksi-puzzle', [AbsensiController::class, 'aksiPuzzle'])->name('aksi-puzzle');
        Route::patch('/{absensi}', [AbsensiController::class, 'update'])->name('update');
        Route::delete('/{absensi}', [AbsensiController::class, 'destroy'])->name('destroy');
        Route::get('/template/{merek}', [ImportAbsensiController::class, 'contohTemplate'])->name('template');
    });
