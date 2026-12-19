<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BerandaController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\CatExamController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PengajarController;
use App\Services\ActivityLogger;

// Halaman Landing Page (Beranda)
Route::get('/', [BerandaController::class, 'index'])->name('beranda');

// Rute Autentikasi (Email/Password & Google OAuth)
Route::get('/login', [GoogleAuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [GoogleAuthController::class, 'loginWithPassword'])->name('login.post');
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('login.google');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('login.google.callback');
Route::post('/logout', [GoogleAuthController::class, 'logout'])->name('logout');

// Endpoint pelaporan error AJAX / Frontend (bisa dipanggil dari CAT, Materi, Payment, maupun tamu)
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

// Rute Terproteksi Login (Google / Email)
Route::middleware(['auth'])->group(function () {

    // =========================================================================
    // ROUTE PANEL ADMIN MODULAR (/control-admin) - KHUSUS ROLE ADMIN
    // =========================================================================
    Route::prefix('control-admin')->name('admin.')->group(function () {
        Route::get('/', [AdminController::class, 'overview'])->name('dashboard');
        Route::get('/tryouts', [AdminController::class, 'tryouts'])->name('tryouts.index');
        Route::get('/questions', [AdminController::class, 'questions'])->name('questions.index');
        Route::get('/materials', [AdminController::class, 'materials'])->name('materials.index');
        Route::get('/packages', [AdminController::class, 'packages'])->name('packages.index');
        Route::get('/curriculum', [AdminController::class, 'curriculum'])->name('curriculum.index');
        Route::get('/cms', [AdminController::class, 'cms'])->name('cms.index');
        Route::get('/users', [AdminController::class, 'users'])->name('users.index');
        Route::get('/transactions', [AdminController::class, 'transactions'])->name('transactions.index');
        Route::get('/results', [AdminController::class, 'results'])->name('results.index');

        // HALAMAN MONITORING LOG AKTIVITAS USER & ERROR AKSES
        Route::get('/logs', [AdminController::class, 'activityLogs'])->name('logs.index');
        Route::post('/logs/error/{id}/resolve', [AdminController::class, 'toggleResolveError'])->name('logs.resolve');
        Route::get('/logs/export/{type}', [AdminController::class, 'exportLogs'])->name('logs.export');
        Route::post('/logs/prune', [AdminController::class, 'pruneLogs'])->name('logs.prune');

        // HALAMAN VERIFIKASI PEMBAYARAN QRIS (KHUSUS ADMIN LOGIN GOOGLE)
        Route::get('/verify-payment', [PaymentController::class, 'verifyIndex'])->name('payment.verify.index');
        Route::post('/verify-payment/approve/{id}', [PaymentController::class, 'approveTransaction'])->name('payment.verify.approve');
        Route::post('/verify-payment/reject/{id}', [PaymentController::class, 'rejectTransaction'])->name('payment.verify.reject');
        Route::post('/verify-payment/revert/{id}', [PaymentController::class, 'revertTransaction'])->name('payment.verify.revert');
        Route::post('/verify-payment/manual-activate', [PaymentController::class, 'manualActivate'])->name('payment.verify.manual');

        // Aksi Simpan / Update (CRUD Pop-Up Modal)
        Route::post('/tryouts/save', [AdminController::class, 'saveTryout'])->name('tryouts.save');
        Route::post('/questions/save', [AdminController::class, 'saveQuestion'])->name('questions.save');
        Route::post('/materials/save', [AdminController::class, 'saveMaterial'])->name('materials.save');
        Route::post('/packages/save', [AdminController::class, 'savePackage'])->name('packages.save');
        Route::post('/programs/save', [AdminController::class, 'saveProgram'])->name('programs.save');
        Route::post('/subjects/save', [AdminController::class, 'saveSubject'])->name('subjects.save');
        Route::post('/topics/save', [AdminController::class, 'saveTopic'])->name('topics.save');
        Route::post('/settings/save', [AdminController::class, 'saveSetting'])->name('settings.store');
        Route::post('/menus/save', [AdminController::class, 'saveMenu'])->name('menus.save');
        Route::post('/features/save', [AdminController::class, 'saveFeature'])->name('features.save');
        Route::post('/users/save', [AdminController::class, 'saveUser'])->name('users.save');
        Route::post('/transactions/save', [AdminController::class, 'saveTransaction'])->name('transactions.save');
        Route::post('/accesses/save', [AdminController::class, 'saveAccess'])->name('accesses.save');
        Route::post('/diagnostics/save', [AdminController::class, 'saveDiagnostic'])->name('diagnostics.save');

        // Universal Toggle On/Off & Hapus
        Route::post('/toggle/{table}/{id}/{column}', [AdminController::class, 'toggleStatus'])->name('toggle');
        Route::delete('/delete/{table}/{id}', [AdminController::class, 'deleteRecord'])->name('delete');
    });

    // =========================================================================
    // ROUTE DASHBOARD PESERTA (/dashboard)
    // =========================================================================
    Route::prefix('dashboard')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/diagnostik', [DashboardController::class, 'diagnostic'])->name('dashboard.diagnostic');
        Route::get('/tryout', [DashboardController::class, 'tryouts'])->name('dashboard.tryouts');
        Route::get('/materi', [DashboardController::class, 'materials'])->name('dashboard.materials');
        Route::get('/psikotes', [DashboardController::class, 'psikotes'])->name('dashboard.psikotes');
        Route::get('/paket', [DashboardController::class, 'packages'])->name('dashboard.packages');
        Route::get('/pengaturan', [DashboardController::class, 'settings'])->name('dashboard.settings');

        // Pembayaran QRIS Peserta
        Route::get('/pembayaran/{package}', [PaymentController::class, 'checkout'])->name('dashboard.payment.checkout');
        Route::get('/pembayaran/invoice/{invoiceCode}', [PaymentController::class, 'showInvoice'])->name('dashboard.payment.invoice');

        // Detail Analisis & Update Password
        Route::get('/tryout-analysis/{attempt}', [DashboardController::class, 'analysis'])->name('dashboard.analysis');
        Route::post('/password', [DashboardController::class, 'updatePassword'])->name('dashboard.password.update');
    });

    // =========================================================================
    // ROUTE MESIN UJIAN CAT (COMPUTER ASSISTED TEST) PESERTA
    // =========================================================================
    Route::prefix('dashboard/tryout')->name('cat.')->group(function () {
        Route::get('/{id}/exam', [CatExamController::class, 'show'])->name('show');
        Route::post('/{id}/start', [CatExamController::class, 'startExam'])->name('start');
        Route::post('/attempt/{attemptId}/answer', [CatExamController::class, 'saveAnswer'])->name('answer');
        Route::post('/attempt/{attemptId}/finish', [CatExamController::class, 'finishExam'])->name('finish');
    });

    // =========================================================================
    // PANEL KHUSUS INSTRUKTUR / PENGAJAR (/pengajar)
    // =========================================================================
    Route::prefix('pengajar')->name('pengajar.')->group(function () {
        Route::get('/', [PengajarController::class, 'index'])->name('dashboard');

        // Monitoring & Cek Hasil Semua Siswa
        Route::get('/hasil-siswa', [PengajarController::class, 'hasilSiswa'])->name('hasil-siswa');
        Route::get('/hasil-siswa/{attemptId}', [PengajarController::class, 'detailHasil'])->name('hasil-siswa.detail');
        Route::get('/api/hasil-siswa/{attemptId}', [PengajarController::class, 'detailHasilJson'])->name('api.hasil.detail');

        // Bank Soal & Edit Soal Tryout
        Route::get('/bank-soal', [PengajarController::class, 'bankSoal'])->name('bank-soal');
        Route::get('/api/soal/{id}', [PengajarController::class, 'getQuestionJson'])->name('api.soal.detail');
        Route::post('/soal/save', [PengajarController::class, 'saveQuestion'])->name('soal.save');
        Route::delete('/soal/{id}', [PengajarController::class, 'deleteQuestion'])->name('soal.delete');
    });
});