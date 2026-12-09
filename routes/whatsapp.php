<?php

use App\Http\Controllers\WhatsApp\AntrianWhatsappController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role:hrd|admin'])
    ->prefix('antrian-whatsapp')
    ->name('antrian-whatsapp.')
    ->group(function () {
        Route::get('/', [AntrianWhatsappController::class, 'index'])->name('index');
        Route::post('/antrekan-ulang-gagal', [AntrianWhatsappController::class, 'antrekanUlangGagal'])->name('antrekan-ulang-gagal');
        Route::patch('/{antrianWhatsapp}', [AntrianWhatsappController::class, 'update'])->name('update');
        Route::post('/{antrianWhatsapp}/kirim-ulang', [AntrianWhatsappController::class, 'kirimUlang'])->name('kirim-ulang');
        Route::delete('/{antrianWhatsapp}', [AntrianWhatsappController::class, 'destroy'])->name('destroy');
    });
