<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminCurriculumController;
use App\Http\Controllers\AdminMaterialController;
use App\Http\Controllers\AdminQuestionController;
use App\Http\Controllers\AdminTryoutController;
use App\Http\Controllers\AdminTryoutMonitorController;
use App\Http\Controllers\BerandaController;
use App\Http\Controllers\CatExamController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\PaketkuController;
use App\Http\Controllers\PaymentController;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// =============================================================================
// 1. HALAMAN PUBLIK & AUTENTIKASI
// =============================================================================
Route::get('/', [BerandaController::class, 'index'])->name('beranda');

Route::get('/login', [GoogleAuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [GoogleAuthController::class, 'loginWithPassword'])->name('login.post');
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('login.google');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('login.google.callback');
Route::post('/logout', [GoogleAuthController::class, 'logout'])->name('logout');

// Endpoint pelaporan error AJAX / Frontend (CAT, Materi, Payment, maupun tamu)
Route::post('/api/client-error-log', function (Request $request) {
    ActivityLogger::logError(
        errorType: 'client_ajax_error',
        message: (string) $request->input('message', 'Client/AJAX Error tidak diketahui'),
        httpStatus: (int) $request->input('status', 500),
        featureModule: (string) $request->input('module', 'system'),
        errorCode: (string) $request->input('code', 'CLIENT_JS_ERROR'),
        extraPayload: [
            'endpoint'   => $request->input('endpoint'),
            'page_url'   => $request->input('page_url'),
            'extra_info' => $request->input('extra_info'),
        ]
    );

    return response()->json(['recorded' => true]);
})->name('client.error.log');

// =============================================================================
// 2. RUTE TERPROTEKSI LOGIN (GOOGLE OAUTH / EMAIL & PASSWORD)
// =============================================================================
Route::middleware(['auth'])->group(function () {

    // -------------------------------------------------------------------------
    // A. PANEL CONTROL CENTER (/control-admin)
    // -------------------------------------------------------------------------
    Route::prefix('control-admin')->name('admin.')->group(function () {

        // =====================================================================
        // A1. AKSES BERSAMA: ADMIN & INSTRUKTUR
        //     - MASTER TRYOUT -> AdminTryoutController
        //     - BANK SOAL -> AdminQuestionController
        //     - VIDEO & MODUL MATERI -> AdminMaterialController
        //     - KURIKULUM -> AdminCurriculumController
        //     - MONITORING HASIL & PERINGKAT TO -> AdminTryoutMonitorController
        //     - Universal Toggle & Delete -> AdminController (dibatasi per role)
        // =====================================================================
        Route::middleware(['role:admin,instructor'])->group(function () {
            // 1) Master Tryout, Aturan Kategori & Composer Kolam Soal
            Route::get('/tryouts', [AdminTryoutController::class, 'tryouts'])->name('tryouts.index');
            Route::post('/tryouts/save', [AdminTryoutController::class, 'saveTryout'])->name('tryouts.save');
            Route::post('/tryouts/{id}/sync-questions', [AdminTryoutController::class, 'syncTryoutQuestions'])
                ->whereNumber('id')
                ->name('tryouts.sync-questions');
            Route::post('/tryouts/{tryoutId}/detach-question/{questionId}', [AdminTryoutController::class, 'detachTryoutQuestion'])
                ->whereNumber(['tryoutId', 'questionId'])
                ->name('tryouts.detach-question');

            // 2) Bank Soal Terpusat & Import Massal Spreadsheet
            Route::get('/questions', [AdminQuestionController::class, 'questions'])->name('questions.index');
            Route::post('/questions/save', [AdminQuestionController::class, 'saveQuestion'])->name('questions.save');
            Route::post('/questions/bulk-import', [AdminQuestionController::class, 'bulkImportQuestions'])->name('questions.bulk-import');
            Route::post('/questions/bulk-delete', [AdminQuestionController::class, 'bulkDeleteQuestions'])->name('questions.bulk-delete');

            // 3) Video Materi & Modul PDF
            Route::get('/materials', [AdminMaterialController::class, 'materials'])->name('materials.index');
            Route::post('/materials/save', [AdminMaterialController::class, 'saveMaterial'])->name('materials.save');

            // 4) Kurikulum (Program, Mata Uji, Bab & Sub-Bab — AJAX, Multi-Row Bulk Insert & Safe Delete)
            Route::get('/curriculum', [AdminCurriculumController::class, 'curriculum'])->name('curriculum.index');
            Route::get('/curriculum/data', [AdminCurriculumController::class, 'curriculumData'])->name('curriculum.data');

            Route::post('/programs/save', [AdminCurriculumController::class, 'saveProgram'])->name('programs.save');
            Route::post('/programs/bulk-save', [AdminCurriculumController::class, 'bulkSavePrograms'])->name('programs.bulk-save');

            Route::post('/subjects/save', [AdminCurriculumController::class, 'saveSubject'])->name('subjects.save');
            Route::post('/subjects/bulk-save', [AdminCurriculumController::class, 'bulkSaveSubjects'])->name('subjects.bulk-save');

            Route::post('/topics/save', [AdminCurriculumController::class, 'saveTopic'])->name('topics.save');
            Route::post('/topics/bulk-save', [AdminCurriculumController::class, 'bulkSaveTopics'])->name('topics.bulk-save');

            Route::post('/curriculum/toggle/{table}/{id}/{column}', [AdminCurriculumController::class, 'toggleCurriculumStatus'])
                ->whereNumber('id')
                ->name('curriculum.toggle');
            Route::delete('/curriculum/delete/{table}/{id}', [AdminCurriculumController::class, 'deleteCurriculumRecord'])
                ->whereNumber('id')
                ->name('curriculum.delete');
            Route::post('/curriculum/bulk-delete', [AdminCurriculumController::class, 'bulkDeleteCurriculum'])
                ->name('curriculum.bulk-delete');

            // 5) Monitoring Hasil Tryout, Peringkat & Rapor Peserta
            //    (Admin: semua TO | Instruktur: hanya TO pada paket bimbingannya)
            Route::get('/tryout-monitoring', [AdminTryoutMonitorController::class, 'index'])
                ->name('tryout-monitoring.index');
            Route::get('/tryout-monitoring/attempt/{attemptId}', [AdminTryoutMonitorController::class, 'attemptDetail'])
                ->whereNumber('attemptId')
                ->name('tryout-monitoring.attempt-detail');
            Route::get('/tryout-monitoring/{tryoutId}/export', [AdminTryoutMonitorController::class, 'exportCsv'])
                ->whereNumber('tryoutId')
                ->name('tryout-monitoring.export');

            // 6) Universal Toggle On/Off & Hapus Data
            //    (AdminController membatasi tabel non-akademik agar hanya bisa diakses Admin)
            Route::post('/toggle/{table}/{id}/{column}', [AdminController::class, 'toggleStatus'])
                ->whereNumber('id')
                ->name('toggle');
            Route::delete('/delete/{table}/{id}', [AdminController::class, 'deleteRecord'])
                ->whereNumber('id')
                ->name('delete');
        });

        // =====================================================================
        // A2. AKSES KHUSUS: HANYA ADMIN
        //     - UTAMA, PRODUK & BERANDA, PENGGUNA, MONITORING -> AdminController
        //     - VERIFIKASI PEMBAYARAN QRIS -> PaymentController
        //     - HAPUS PERCOBAAN TRYOUT -> AdminTryoutMonitorController
        // =====================================================================
        Route::middleware(['role:admin'])->group(function () {
            // --- UTAMA ---
            Route::get('/', [AdminController::class, 'overview'])->name('dashboard');

            // --- PRODUK & BERANDA ---
            // Paket Belajar & Bundling
            Route::get('/packages', [AdminController::class, 'packages'])->name('packages.index');
            Route::post('/packages/save', [AdminController::class, 'savePackage'])->name('packages.save');

            // CMS Beranda
            Route::get('/cms', [AdminController::class, 'cms'])->name('cms.index');
            Route::post('/settings/save', [AdminController::class, 'saveSetting'])->name('settings.store');
            Route::post('/menus/save', [AdminController::class, 'saveMenu'])->name('menus.save');
            Route::post('/features/save', [AdminController::class, 'saveFeature'])->name('features.save');

            // --- PENGGUNA & PEMBAYARAN ---
            // Verifikasi Pembayaran QRIS
            Route::get('/verify-payment', [PaymentController::class, 'verifyIndex'])->name('payment.verify.index');
            Route::post('/verify-payment/approve/{id}', [PaymentController::class, 'approveTransaction'])
                ->whereNumber('id')
                ->name('payment.verify.approve');
            Route::post('/verify-payment/reject/{id}', [PaymentController::class, 'rejectTransaction'])
                ->whereNumber('id')
                ->name('payment.verify.reject');
            Route::post('/verify-payment/revert/{id}', [PaymentController::class, 'revertTransaction'])
                ->whereNumber('id')
                ->name('payment.verify.revert');
            Route::post('/verify-payment/manual-activate', [PaymentController::class, 'manualActivate'])
                ->name('payment.verify.manual');
            Route::delete('/verify-payment/delete/{id}', [PaymentController::class, 'deleteTransaction'])
                ->whereNumber('id')
                ->name('payment.verify.delete');
            Route::post('/verify-payment/bulk-delete', [PaymentController::class, 'bulkDeleteTransactions'])
                ->name('payment.verify.bulk-delete');

            // Transaksi & Hak Akses Paket
            Route::get('/transactions', [AdminController::class, 'transactions'])->name('transactions.index');
            Route::post('/transactions/save', [AdminController::class, 'saveTransaction'])->name('transactions.save');
            Route::post('/accesses/save', [AdminController::class, 'saveAccess'])->name('accesses.save');

            // Manajemen Pengguna
            Route::get('/users', [AdminController::class, 'users'])->name('users.index');
            Route::post('/users/save', [AdminController::class, 'saveUser'])->name('users.save');

            // Hasil & Rapor Competency Diagnostics
            Route::get('/results', [AdminController::class, 'results'])->name('results.index');
            Route::post('/diagnostics/save', [AdminController::class, 'saveDiagnostic'])->name('diagnostics.save');

            // Hapus Percobaan Tryout Peserta (Satuan & Massal - Khusus Admin)
            Route::delete('/tryout-monitoring/attempt/{attemptId}', [AdminTryoutMonitorController::class, 'deleteAttempt'])
                ->whereNumber('attemptId')
                ->name('tryout-monitoring.attempt.delete');
            Route::post('/tryout-monitoring/attempts/bulk-delete', [AdminTryoutMonitorController::class, 'bulkDeleteAttempts'])
                ->name('tryout-monitoring.attempt.bulk-delete');

            // --- MONITORING & AUDIT ---
            Route::get('/logs', [AdminController::class, 'activityLogs'])->name('logs.index');
            Route::post('/logs/error/{id}/resolve', [AdminController::class, 'toggleResolveError'])
                ->whereNumber('id')
                ->name('logs.resolve');
            Route::get('/logs/export/{type}', [AdminController::class, 'exportLogs'])->name('logs.export');
            Route::post('/logs/prune', [AdminController::class, 'pruneLogs'])->name('logs.prune');
        });
    });

    // -------------------------------------------------------------------------
    // B. DASHBOARD PESERTA (/dashboard)
    // -------------------------------------------------------------------------
    Route::prefix('dashboard')->group(function () {
        // Halaman Utama Fitur Peserta
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/paketku', [PaketkuController::class, 'index'])->name('dashboard.paketku');
        Route::get('/diagnostik', [DashboardController::class, 'diagnostic'])->name('dashboard.diagnostic');
        Route::get('/tryout', [DashboardController::class, 'tryouts'])->name('dashboard.tryouts');
        Route::get('/psikotes', [DashboardController::class, 'psikotes'])->name('dashboard.psikotes');
        Route::get('/paket', [DashboardController::class, 'packages'])->name('dashboard.packages');
        Route::delete('/transaksi/{id}', [DashboardController::class, 'deleteTransaction'])->name('dashboard.transactions.destroy');
        Route::get('/pengaturan', [DashboardController::class, 'settings'])->name('dashboard.settings');

        // Video Materi & Modul PDF Terproteksi (Paket Aktif & Free Preview)
        Route::prefix('materi')->name('dashboard.materials')->group(function () {
            Route::get('/', [DashboardController::class, 'materials']);
            Route::get('/{id}/access', [DashboardController::class, 'materialAccess'])
                ->whereNumber('id')
                ->name('.access');
            Route::get('/{id}/stream', [DashboardController::class, 'streamMaterial'])
                ->whereNumber('id')
                ->name('.stream');
            Route::post('/{id}/progress', [DashboardController::class, 'updateMaterialProgress'])
                ->whereNumber('id')
                ->name('.progress');
        });

        // Pembayaran QRIS Peserta
        Route::get('/pembayaran/invoice/{invoiceCode}', [PaymentController::class, 'showInvoice'])
            ->name('dashboard.payment.invoice');
        Route::get('/pembayaran/{package}', [PaymentController::class, 'checkout'])
            ->name('dashboard.payment.checkout');

        // Detail Analisis Tryout & Update Password
        Route::get('/tryout-analysis/{attempt}', [DashboardController::class, 'analysis'])
            ->whereNumber('attempt')
            ->name('dashboard.analysis');
        Route::post('/password', [DashboardController::class, 'updatePassword'])
            ->name('dashboard.password.update');
    });

    // -------------------------------------------------------------------------
    // C. MESIN UJIAN CAT (COMPUTER ASSISTED TEST) PESERTA
    // -------------------------------------------------------------------------
    Route::prefix('dashboard/tryout')->name('cat.')->group(function () {
        Route::get('/{id}/exam', [CatExamController::class, 'show'])
            ->whereNumber('id')
            ->name('show');
        Route::post('/{id}/start', [CatExamController::class, 'startExam'])
            ->whereNumber('id')
            ->name('start');
        Route::post('/attempt/{attemptId}/answer', [CatExamController::class, 'saveAnswer'])
            ->whereNumber('attemptId')
            ->name('answer');
        Route::post('/attempt/{attemptId}/finish', [CatExamController::class, 'finishExam'])
            ->whereNumber('attemptId')
            ->name('finish');
    });
});