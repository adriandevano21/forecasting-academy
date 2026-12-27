<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    /**
     * Proteksi khusus akun Administrator yang login (Google OAuth / Manual)
     */
    private function authorizeAdmin()
    {
        if (!Auth::check()) {
            ActivityLogger::logError(
                errorType: 'auth_error',
                message: 'Percobaan akses halaman verifikasi pembayaran tanpa login.',
                httpStatus: 401,
                featureModule: 'package_payment',
                errorCode: 'PAYMENT_ADMIN_UNAUTHENTICATED'
            );
            abort(redirect()->route('login')->withErrors(['Silakan login terlebih dahulu menggunakan akun Admin.']));
        }

        if (Auth::user()->role !== 'admin') {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: 'Percobaan akses verifikasi pembayaran (/control-admin/verify-payment) oleh akun non-admin.',
                httpStatus: 403,
                featureModule: 'package_payment',
                errorCode: 'PAYMENT_ADMIN_REQUIRED'
            );
            abort(403, 'Akses Ditolak. Halaman verifikasi pembayaran ini hanya untuk akun Administrator.');
        }

        return Auth::user();
    }

    /**
     * Data bersama untuk Master Template Peserta (resources/views/dashboard/layouts/frame-peserta.blade.php)
     */
    private function getFrameData($user): array
    {
        $settings = DB::table('site_settings')
            ->whereIn('key', ['brand_name', 'brand_subname', 'footer_whatsapp', 'qris_image_url'])
            ->pluck('value', 'key');

        $diagnostics = DB::table('competency_diagnostics')
            ->where('user_id', $user->id)
            ->get();

        $diagSummary = [
            'unggul'       => $diagnostics->where('status_label', 'Unggul')->count(),
            'cukup'        => $diagnostics->where('status_label', 'Cukup')->count(),
            'lemah'        => $diagnostics->where('status_label', 'Lemah')->count(),
            'avg_accuracy' => $diagnostics->count() > 0 ? round($diagnostics->avg('accuracy_percentage'), 1) : 0,
            'avg_speed'    => $diagnostics->count() > 0 ? round($diagnostics->avg('avg_time_seconds'), 0) : 0,
        ];

        $navCounts = [
            'tryouts'  => DB::table('tryouts')->count(),
            'attempts' => DB::table('tryout_attempts')->where('user_id', $user->id)->count(),
            'lemah'    => $diagSummary['lemah'],
        ];

        return compact('user', 'settings', 'diagnostics', 'diagSummary', 'navCounts');
    }

    /**
     * Ringkasan badge/counter bersama untuk Sidebar Template frame-admin.blade.php
     */
    private function getAdminNavCounts(): array
    {
        return [
            'tryouts'          => DB::table('tryouts')->count(),
            'questions'        => DB::table('questions')->count(),
            'materials'        => DB::table('materials')->count(),
            'packages'         => DB::table('packages')->count(),
            'users'            => DB::table('users')->count(),
            'pendingTrx'       => DB::table('transactions')->where('payment_status', 'pending')->count(),
            'unresolvedErrors' => DB::table('access_error_logs')->where('is_resolved', 0)->count(),
        ];
    }

    /**
     * Ambil nomor WhatsApp tujuan konfirmasi pembayaran (prioritas: .env -> site_settings)
     */
    private function getWhatsAppNumber($settings): string
    {
        $raw   = env('PAYMENT_WA_NUMBER') ?: ($settings['footer_whatsapp'] ?? '6281234567890');
        $clean = preg_replace('/[^0-9]/', '', (string) $raw);

        if (Str::startsWith($clean, '0')) {
            $clean = '62' . substr($clean, 1);
        }

        return $clean ?: '6281234567890';
    }

    /**
     * Resolve URL dan ketersediaan file QRIS (di public/assets-dashboard/img/qris.png atau URL di site_settings)
     */
    private function resolveQrisAsset($settings): array
    {
        $rawPath = trim((string) ($settings['qris_image_url'] ?? env('PAYMENT_QRIS_IMAGE', 'assets-dashboard/img/qris.png')));

        if ($rawPath === '') {
            $rawPath = 'assets-dashboard/img/qris.png';
        }

        $isExternal = Str::startsWith($rawPath, ['http://', 'https://']);
        $cleanPath  = ltrim($rawPath, '/');

        return [
            'qrisPath'   => $cleanPath,
            'qrisUrl'    => $isExternal ? $rawPath : asset($cleanPath),
            'qrisExists' => $isExternal || file_exists(public_path($cleanPath)),
        ];
    }

    /**
     * Sinkronisasi pemberian / perpanjangan hak akses paket di tabel `user_accesses`
     */
    private function grantOrExtendAccess(int $userId, int $packageId, int $activePeriodDays): void
    {
        $days = max(1, $activePeriodDays);

        $existingAccess = DB::table('user_accesses')
            ->where('user_id', $userId)
            ->where('package_id', $packageId)
            ->orderByDesc('expires_at')
            ->first();

        $payload = ['updated_at' => now()];
        if (Schema::hasColumn('user_accesses', 'is_active')) {
            $payload['is_active'] = 1;
        }

        if ($existingAccess) {
            $currentExp            = Carbon::parse($existingAccess->expires_at);
            $payload['expires_at'] = $currentExp->isFuture()
                ? $currentExp->copy()->addDays($days)
                : now()->addDays($days);

            DB::table('user_accesses')
                ->where('id', $existingAccess->id)
                ->update($payload);
        } else {
            $payload['user_id']    = $userId;
            $payload['package_id'] = $packageId;
            $payload['expires_at'] = now()->addDays($days);
            $payload['created_at'] = now();

            DB::table('user_accesses')->insert($payload);
        }
    }

    /**
     * Cabut hak akses paket jika tidak ada transaksi PAID lain untuk pasangan (user_id, package_id)
     */
    private function revokeAccessIfNoOtherPaid(int $userId, int $packageId, array $excludeTrxIds = []): void
    {
        $query = DB::table('transactions')
            ->where('user_id', $userId)
            ->where('package_id', $packageId)
            ->where('payment_status', 'paid');

        if (!empty($excludeTrxIds)) {
            $query->whereNotIn('id', $excludeTrxIds);
        }

        if (!$query->exists()) {
            DB::table('user_accesses')
                ->where('user_id', $userId)
                ->where('package_id', $packageId)
                ->delete();
        }
    }

    /**
     * =========================================================================
     * BAGIAN 1: PEMBAYARAN PESERTA (QRIS + KONFIRMASI WHATSAPP)
     * View: resources/views/dashboard/pages/payment.blade.php
     * =========================================================================
     */
    public function checkout($packageId)
    {
        $user    = Auth::user();
        $package = DB::table('packages')
            ->where('id', is_numeric($packageId) ? (int) $packageId : 0)
            ->orWhere('slug', $packageId)
            ->first();

        if (!$package) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Checkout gagal: paket belajar ({$packageId}) tidak ditemukan.",
                httpStatus: 404,
                featureModule: 'package_payment',
                errorCode: 'PACKAGE_NOT_FOUND'
            );
            return redirect()->route('dashboard.packages')
                ->withErrors(['Paket belajar tidak ditemukan.']);
        }

        // 1. Cek apakah paket sudah aktif di akun peserta
        $alreadyActive = DB::table('user_accesses')
            ->where('user_id', $user->id)
            ->where('package_id', $package->id)
            ->where('expires_at', '>', now())
            ->exists();

        if ($alreadyActive) {
            return redirect()->route('dashboard.packages')
                ->with('success', 'Paket "' . $package->name . '" sudah aktif di akun Anda.');
        }

        // 2. Gunakan invoice PENDING yang sudah ada untuk paket sama agar tidak menumpuk
        $existingPending = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('package_id', $package->id)
            ->where('payment_status', 'pending')
            ->orderByDesc('id')
            ->first();

        if ($existingPending) {
            ActivityLogger::log(
                module: 'package',
                action: 'checkout_reopen_pending',
                description: "Membuka kembali invoice pending {$existingPending->invoice_code} untuk paket {$package->name}.",
                subjectType: 'transactions',
                subjectId: (int) $existingPending->id,
                metadata: ['package_id' => $package->id, 'invoice_code' => $existingPending->invoice_code]
            );
            return redirect()->route('dashboard.payment.invoice', $existingPending->invoice_code);
        }

        // 3. Buat transaksi invoice baru berstatus PENDING
        $finalPrice  = (int) ($package->discount_price ?: $package->price);
        $invoiceCode = 'INV-FA-' . date('Ymd') . '-' . strtoupper(Str::random(5));

        $trxId = DB::table('transactions')->insertGetId([
            'user_id'        => $user->id,
            'package_id'     => $package->id,
            'invoice_code'   => $invoiceCode,
            'total_amount'   => $finalPrice,
            'payment_status' => 'pending',
            'payment_method' => 'QRIS',
            'paid_at'        => null,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        ActivityLogger::log(
            module: 'package',
            action: 'checkout_package',
            description: "Mengambil paket {$package->name} (Invoice: {$invoiceCode}, Nominal: Rp" . number_format($finalPrice, 0, ',', '.') . ").",
            subjectType: 'transactions',
            subjectId: (int) $trxId,
            metadata: [
                'package_id'     => (int) $package->id,
                'package_name'   => $package->name,
                'invoice_code'   => $invoiceCode,
                'total_amount'   => $finalPrice,
                'payment_method' => 'QRIS',
            ]
        );

        return redirect()->route('dashboard.payment.invoice', $invoiceCode);
    }

    public function showInvoice($invoiceCode)
    {
        $user = Auth::user();
        $data = $this->getFrameData($user);

        // Ambil detail transaksi + paket (Admin boleh mengintip invoice mana pun untuk pengecekan)
        $transaction = DB::table('transactions as t')
            ->join('packages as p', 'p.id', '=', 't.package_id')
            ->where('t.invoice_code', $invoiceCode)
            ->when($user->role !== 'admin', function ($query) use ($user) {
                $query->where('t.user_id', $user->id);
            })
            ->select(
                't.*',
                'p.name as package_name',
                'p.type as package_type',
                'p.badge_text',
                'p.short_description',
                'p.features',
                'p.private_sessions_count',
                'p.price as original_price',
                'p.discount_price',
                'p.active_period_days'
            )
            ->first();

        if (!$transaction) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: "Percobaan membuka invoice {$invoiceCode} yang tidak ditemukan atau bukan milik akun user #{$user->id}.",
                httpStatus: 403,
                featureModule: 'package_payment',
                errorCode: 'INVOICE_NOT_FOUND_OR_FORBIDDEN'
            );
            return redirect()->route('dashboard.packages')
                ->withErrors(['Invoice pembayaran tidak ditemukan atau bukan milik akun Anda.']);
        }

        ActivityLogger::log(
            module: 'transaction',
            action: 'view_invoice',
            description: "Melihat detail invoice {$transaction->invoice_code} ({$transaction->package_name} - Status: {$transaction->payment_status}).",
            subjectType: 'transactions',
            subjectId: (int) $transaction->id,
            metadata: ['invoice_code' => $transaction->invoice_code, 'payment_status' => $transaction->payment_status]
        );

        $transaction->features_list = json_decode($transaction->features ?? '[]', true) ?: [];

        $packageItemsSummary = DB::table('package_items')
            ->where('package_id', $transaction->package_id)
            ->selectRaw('item_type, COUNT(*) as total')
            ->groupBy('item_type')
            ->pluck('total', 'item_type');

        $qris       = $this->resolveQrisAsset($data['settings']);
        $qrisUrl    = $qris['qrisUrl'];
        $qrisExists = $qris['qrisExists'];

        $waNumber  = $this->getWhatsAppNumber($data['settings']);
        $brandFull = trim(($data['settings']['brand_name'] ?? 'Forecasting') . ' ' . ($data['settings']['brand_subname'] ?? 'Academy'));

        $waMessage = "Halo Admin {$brandFull},\n"
            . "Saya sudah melakukan pembayaran paket melalui *QRIS*. Berikut data akun saya:\n\n"
            . "• Kode Invoice: *{$transaction->invoice_code}*\n"
            . "• Nama Akun: *{$user->name}*\n"
            . "• Email Akun: *{$user->email}*\n"
            . "• Paket Dipilih: *{$transaction->package_name}*\n"
            . "• Total Transfer: *Rp " . number_format($transaction->total_amount, 0, ',', '.') . "*\n\n"
            . "Berikut saya lampirkan screenshot/foto bukti transfer QRIS. Mohon bantuannya untuk verifikasi dan aktivasi paket. Terima kasih!";

        $waLink = 'https://wa.me/' . $waNumber . '?text=' . urlencode($waMessage);

        $recentTransactions = DB::table('transactions as t')
            ->join('packages as p', 'p.id', '=', 't.package_id')
            ->where('t.user_id', $transaction->user_id)
            ->select('t.*', 'p.name as package_name')
            ->orderByDesc('t.created_at')
            ->limit(6)
            ->get();

        return view('dashboard.pages.payment', array_merge($data, compact(
            'transaction',
            'packageItemsSummary',
            'waNumber',
            'waMessage',
            'waLink',
            'qrisUrl',
            'qrisExists',
            'recentTransactions'
        )));
    }

    /**
     * =========================================================================
     * BAGIAN 2: HALAMAN VERIFIKASI PEMBAYARAN ADMIN (/control-admin/verify-payment)
     * View: resources/views/admin/pages/verify-payment.blade.php (extends frame-admin)
     * =========================================================================
     */
    public function verifyIndex(Request $request)
    {
        $admin        = $this->authorizeAdmin();
        $navCounts    = $this->getAdminNavCounts();
        $statusFilter = $request->query('status', 'all');

        $settings = DB::table('site_settings')
            ->whereIn('key', ['brand_name', 'brand_subname', 'footer_whatsapp'])
            ->pluck('value', 'key');

        // Masa aktif terbaru per pasangan (user_id, package_id) agar tidak duplikat baris
        $accessMap = DB::table('user_accesses')
            ->select('user_id', 'package_id', DB::raw('MAX(expires_at) as expires_at'))
            ->groupBy('user_id', 'package_id')
            ->get()
            ->keyBy(fn ($row) => $row->user_id . '_' . $row->package_id);

        // Daftar seluruh transaksi: PENDING paling atas, lalu PAID, lalu EXPIRED
        $allTransactions = DB::table('transactions as t')
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->leftJoin('packages as p', 'p.id', '=', 't.package_id')
            ->select(
                't.*',
                'u.name as user_name',
                'u.email as user_email',
                'u.google_id as user_google_id',
                'u.avatar as user_avatar',
                'u.role as user_role',
                'p.name as package_name',
                'p.type as package_type',
                'p.active_period_days',
                'p.active_period_days as package_days'
            )
            ->orderByRaw("CASE WHEN t.payment_status = 'pending' THEN 0 WHEN t.payment_status = 'paid' THEN 1 ELSE 2 END")
            ->orderByDesc('t.created_at')
            ->orderByDesc('t.id')
            ->get()
            ->map(function ($trx) use ($accessMap) {
                $key                    = $trx->user_id . '_' . $trx->package_id;
                $trx->access_expires_at = $accessMap->has($key) ? $accessMap->get($key)->expires_at : null;
                return $trx;
            });

        $stats = [
            'all'      => $allTransactions->count(),
            'pending'  => $allTransactions->where('payment_status', 'pending')->count(),
            'paid'     => $allTransactions->where('payment_status', 'paid')->count(),
            'rejected' => $allTransactions->whereNotIn('payment_status', ['pending', 'paid'])->count(),
            'revenue'  => (int) $allTransactions->where('payment_status', 'paid')->sum('total_amount'),
        ];

        $transactions = match ($statusFilter) {
            'pending'             => $allTransactions->where('payment_status', 'pending')->values(),
            'paid'                => $allTransactions->where('payment_status', 'paid')->values(),
            'rejected', 'expired' => $allTransactions->whereNotIn('payment_status', ['pending', 'paid'])->values(),
            default               => $allTransactions,
        };

        $students = DB::table('users')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'avatar']);

        $packages = DB::table('packages')
            ->orderBy('sort_order')
            ->get(['id', 'name', 'type', 'price', 'discount_price', 'active_period_days']);

        return view('admin.pages.verify-payment', compact(
            'admin',
            'navCounts',
            'settings',
            'transactions',
            'stats',
            'statusFilter',
            'students',
            'packages'
        ));
    }

    /**
     * Verifikasi Lunas -> Ubah `transactions.payment_status` ke PAID & aktifkan `user_accesses`
     */
    public function approveTransaction($id)
    {
        $this->authorizeAdmin();

        $trx = DB::table('transactions')->where('id', (int) $id)->first();
        if (!$trx) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Approve transaksi gagal: transaksi #{$id} tidak ditemukan.",
                httpStatus: 404,
                featureModule: 'package_payment',
                errorCode: 'TRX_NOT_FOUND'
            );
            return back()->with('error', 'Data transaksi tidak ditemukan.');
        }

        if ($trx->payment_status === 'paid') {
            return back()->with('success', "Invoice {$trx->invoice_code} sudah berstatus LUNAS sebelumnya.");
        }

        $pkg  = DB::table('packages')->where('id', $trx->package_id)->first();
        $days = $pkg ? (int) $pkg->active_period_days : 365;

        DB::transaction(function () use ($trx, $days) {
            DB::table('transactions')
                ->where('id', $trx->id)
                ->update([
                    'payment_status' => 'paid',
                    'paid_at'        => now(),
                    'updated_at'     => now(),
                ]);

            $this->grantOrExtendAccess((int) $trx->user_id, (int) $trx->package_id, $days);
        });

        ActivityLogger::log(
            module: 'transaction',
            action: 'payment_verified',
            description: "Pembayaran {$trx->invoice_code} diverifikasi LUNAS; paket #{$trx->package_id} aktif {$days} hari untuk user #{$trx->user_id}.",
            subjectType: 'transactions',
            subjectId: (int) $trx->id,
            metadata: [
                'invoice_code'   => $trx->invoice_code,
                'target_user_id' => (int) $trx->user_id,
                'package_id'     => (int) $trx->package_id,
                'total_amount'   => (int) $trx->total_amount,
                'active_days'    => $days,
            ]
        );

        return back()->with('success', "Invoice {$trx->invoice_code} berhasil diverifikasi LUNAS dan hak akses paket peserta telah diaktifkan!");
    }

    /**
     * Tolak / Batalkan -> Ubah `transactions.payment_status` ke EXPIRED
     */
    public function rejectTransaction(Request $request, $id)
    {
        $this->authorizeAdmin();

        $trx = DB::table('transactions')->where('id', (int) $id)->first();
        if (!$trx) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Reject transaksi gagal: transaksi #{$id} tidak ditemukan.",
                httpStatus: 404,
                featureModule: 'package_payment',
                errorCode: 'TRX_NOT_FOUND'
            );
            return back()->with('error', 'Data transaksi tidak ditemukan.');
        }

        $reason = trim((string) $request->input('reason', ''));

        DB::transaction(function () use ($trx, $reason) {
            $update = [
                'payment_status' => 'expired',
                'paid_at'        => null,
                'updated_at'     => now(),
            ];

            if ($reason !== '' && Schema::hasColumn('transactions', 'notes')) {
                $update['notes'] = $reason;
            }

            DB::table('transactions')->where('id', $trx->id)->update($update);
            $this->revokeAccessIfNoOtherPaid((int) $trx->user_id, (int) $trx->package_id, [(int) $trx->id]);
        });

        ActivityLogger::log(
            module: 'transaction',
            action: 'payment_rejected',
            description: "Pembayaran {$trx->invoice_code} ditolak / ditandai EXPIRED oleh Admin." . ($reason ? " Alasan: {$reason}" : ''),
            subjectType: 'transactions',
            subjectId: (int) $trx->id,
            metadata: [
                'invoice_code'   => $trx->invoice_code,
                'target_user_id' => (int) $trx->user_id,
                'reason'         => $reason,
            ]
        );

        return back()->with('success', "Invoice {$trx->invoice_code} ditandai sebagai Ditolak / Expired.");
    }

    /**
     * Batalkan Verifikasi (Revert ke PENDING) & cabut `user_accesses` jika tidak ada transaksi PAID lain
     */
    public function revertTransaction($id)
    {
        $this->authorizeAdmin();

        $trx = DB::table('transactions')->where('id', (int) $id)->first();
        if (!$trx) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Revert transaksi gagal: transaksi #{$id} tidak ditemukan.",
                httpStatus: 404,
                featureModule: 'package_payment',
                errorCode: 'TRX_NOT_FOUND'
            );
            return back()->with('error', 'Data transaksi tidak ditemukan.');
        }

        DB::transaction(function () use ($trx) {
            DB::table('transactions')
                ->where('id', $trx->id)
                ->update([
                    'payment_status' => 'pending',
                    'paid_at'        => null,
                    'updated_at'     => now(),
                ]);

            $this->revokeAccessIfNoOtherPaid((int) $trx->user_id, (int) $trx->package_id, [(int) $trx->id]);
        });

        ActivityLogger::log(
            module: 'transaction',
            action: 'payment_reverted',
            description: "Status pembayaran {$trx->invoice_code} dikembalikan ke PENDING oleh Admin.",
            subjectType: 'transactions',
            subjectId: (int) $trx->id,
            metadata: ['invoice_code' => $trx->invoice_code, 'target_user_id' => (int) $trx->user_id]
        );

        return back()->with('success', "Status invoice {$trx->invoice_code} dikembalikan ke PENDING dan hak akses terkait telah disesuaikan.");
    }

    /**
     * Hapus 1 Transaksi dari Antrean Verifikasi Pembayaran QRIS
     */
    public function deleteTransaction(Request $request, $id)
    {
        $this->authorizeAdmin();

        $trx = DB::table('transactions')->where('id', (int) $id)->first();
        if (!$trx) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Hapus transaksi gagal: transaksi #{$id} tidak ditemukan.",
                httpStatus: 404,
                featureModule: 'package_payment',
                errorCode: 'TRX_NOT_FOUND'
            );
            return back()->with('error', 'Data transaksi tidak ditemukan atau sudah dihapus.');
        }

        $revokeAccess = filter_var($request->input('revoke_access', true), FILTER_VALIDATE_BOOLEAN);

        DB::transaction(function () use ($trx, $revokeAccess) {
            DB::table('transactions')->where('id', $trx->id)->delete();

            if ($revokeAccess && $trx->payment_status === 'paid') {
                $this->revokeAccessIfNoOtherPaid((int) $trx->user_id, (int) $trx->package_id, [(int) $trx->id]);
            }
        });

        ActivityLogger::log(
            module: 'transaction',
            action: 'payment_deleted',
            description: "Menghapus transaksi {$trx->invoice_code} (Status sebelumnya: {$trx->payment_status}) dari antrean verifikasi.",
            subjectType: 'transactions',
            subjectId: (int) $trx->id,
            metadata: [
                'invoice_code'   => $trx->invoice_code,
                'target_user_id' => (int) $trx->user_id,
                'package_id'     => (int) $trx->package_id,
                'total_amount'   => (int) $trx->total_amount,
                'previous_state' => $trx->payment_status,
                'revoke_access'  => $revokeAccess,
            ]
        );

        $extraNote = ($revokeAccess && $trx->payment_status === 'paid')
            ? ' Hak akses paket terkait turut disesuaikan.'
            : '';

        return back()->with('success', "Transaksi {$trx->invoice_code} berhasil dihapus permanen.{$extraNote}");
    }

    /**
     * Hapus Massal (Bulk Delete) Transaksi Terpilih dari Antrean Verifikasi
     */
    public function bulkDeleteTransactions(Request $request)
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'transaction_ids'   => 'required|array|min:1',
            'transaction_ids.*' => 'integer|exists:transactions,id',
            'revoke_access'     => 'nullable',
        ], [
            'transaction_ids.required' => 'Pilih minimal 1 transaksi yang akan dihapus.',
        ]);

        $ids          = array_values(array_unique(array_map('intval', $validated['transaction_ids'])));
        $revokeAccess = filter_var($request->input('revoke_access', true), FILTER_VALIDATE_BOOLEAN);

        $rows = DB::table('transactions')->whereIn('id', $ids)->get();
        if ($rows->isEmpty()) {
            return back()->with('error', 'Transaksi yang dipilih tidak ditemukan.');
        }

        $deletedInvoices = $rows->pluck('invoice_code')->all();

        DB::transaction(function () use ($rows, $ids, $revokeAccess) {
            DB::table('transactions')->whereIn('id', $ids)->delete();

            if ($revokeAccess) {
                $paidPairs = $rows
                    ->where('payment_status', 'paid')
                    ->unique(fn ($r) => $r->user_id . '_' . $r->package_id);

                foreach ($paidPairs as $pair) {
                    $this->revokeAccessIfNoOtherPaid((int) $pair->user_id, (int) $pair->package_id, $ids);
                }
            }
        });

        ActivityLogger::log(
            module: 'transaction',
            action: 'payment_bulk_deleted',
            description: 'Menghapus massal ' . count($deletedInvoices) . ' transaksi dari antrean verifikasi QRIS.',
            subjectType: 'transactions',
            subjectId: null,
            metadata: [
                'deleted_count' => count($deletedInvoices),
                'invoices'      => array_slice($deletedInvoices, 0, 25),
                'revoke_access' => $revokeAccess,
            ]
        );

        return back()->with('success', count($deletedInvoices) . ' transaksi berhasil dihapus permanen dari antrean.');
    }

    /**
     * Aktivasi Manual Akun Peserta — Mendukung Single User maupun Bulk Multi-User untuk 1 Paket
     */
    public function manualActivate(Request $request)
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'user_id'            => 'nullable|integer|exists:users,id',
            'user_ids'           => 'nullable|array',
            'user_ids.*'         => 'integer|exists:users,id',
            'bulk_emails'        => 'nullable|string',
            'package_id'         => 'required|integer|exists:packages,id',
            'total_amount'       => 'required|integer|min:0',
            'active_period_days' => 'nullable|integer|min:1',
            'payment_method'     => 'nullable|string|max:50',
            'duplicate_mode'     => 'nullable|in:extend,skip',
        ], [
            'package_id.required'   => 'Silakan pilih paket belajar.',
            'total_amount.required' => 'Nominal pembayaran per peserta wajib diisi.',
        ]);

        // Kumpulkan seluruh target user dari checklist (user_ids[]), single user_id, dan/atau tempel email (bulk_emails)
        $targetUserIds = collect($validated['user_ids'] ?? [])
            ->when(!empty($validated['user_id']), fn ($c) => $c->push((int) $validated['user_id']))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $unmatchedEmails = [];
        if (!empty($validated['bulk_emails'])) {
            $parsedEmails = collect(preg_split('/[\r\n,;\s]+/', (string) $validated['bulk_emails']))
                ->map(fn ($e) => strtolower(trim($e)))
                ->filter(fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL))
                ->unique()
                ->values();

            if ($parsedEmails->isNotEmpty()) {
                $matchedUsers = DB::table('users')
                    ->whereIn(DB::raw('LOWER(email)'), $parsedEmails->all())
                    ->get(['id', 'email']);

                $matchedEmailSet = $matchedUsers->pluck('email')->map(fn ($e) => strtolower($e))->all();
                $unmatchedEmails = $parsedEmails->reject(fn ($e) => in_array($e, $matchedEmailSet, true))->values()->all();

                $targetUserIds = $targetUserIds
                    ->merge($matchedUsers->pluck('id')->map(fn ($id) => (int) $id))
                    ->unique()
                    ->values();
            }
        }

        if ($targetUserIds->isEmpty()) {
            return back()->with('error', 'Pilih minimal 1 akun peserta (melalui daftar pilihan atau tempel email yang terdaftar).');
        }

        $pkg           = DB::table('packages')->where('id', $validated['package_id'])->first();
        $days          = (int) ($validated['active_period_days'] ?? ($pkg ? $pkg->active_period_days : 365));
        $method        = $validated['payment_method'] ?: 'QRIS (Manual WA)';
        $duplicateMode = $validated['duplicate_mode'] ?? 'extend';
        $amountPerUser = (int) $validated['total_amount'];

        // Cek user yang saat ini sudah memiliki paket aktif tersebut (jika mode = skip)
        $currentlyActiveUserIds = [];
        if ($duplicateMode === 'skip') {
            $currentlyActiveUserIds = DB::table('user_accesses')
                ->where('package_id', (int) $validated['package_id'])
                ->whereIn('user_id', $targetUserIds->all())
                ->where('expires_at', '>', now())
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $createdInvoices = [];
        $skippedCount    = 0;
        $createdTrxIds   = [];

        DB::transaction(function () use (
            $targetUserIds,
            $currentlyActiveUserIds,
            $validated,
            $days,
            $method,
            $amountPerUser,
            &$createdInvoices,
            &$skippedCount,
            &$createdTrxIds
        ) {
            foreach ($targetUserIds as $uid) {
                if (in_array($uid, $currentlyActiveUserIds, true)) {
                    $skippedCount++;
                    continue;
                }

                $invoiceCode = 'INV-MAN-' . date('Ymd') . '-' . strtoupper(Str::random(5));

                $trxId = DB::table('transactions')->insertGetId([
                    'user_id'        => $uid,
                    'package_id'     => (int) $validated['package_id'],
                    'invoice_code'   => $invoiceCode,
                    'total_amount'   => $amountPerUser,
                    'payment_status' => 'paid',
                    'payment_method' => $method,
                    'paid_at'        => now(),
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);

                $this->grantOrExtendAccess($uid, (int) $validated['package_id'], $days);

                $createdInvoices[] = $invoiceCode;
                $createdTrxIds[]   = (int) $trxId;
            }
        });

        $activatedCount = count($createdInvoices);

        if ($activatedCount === 0) {
            return back()->with('error', "Tidak ada peserta yang diaktivasi ({$skippedCount} peserta dilewati karena paket tersebut sudah aktif).");
        }

        ActivityLogger::log(
            module: 'transaction',
            action: $activatedCount > 1 ? 'payment_bulk_manual_activated' : 'payment_manual_activated',
            description: $activatedCount > 1
                ? "Aktivasi manual massal paket {$pkg->name} untuk {$activatedCount} peserta ({$days} hari, Rp" . number_format($amountPerUser, 0, ',', '.') . "/peserta)."
                : "Aktivasi manual paket #{$validated['package_id']} untuk User #{$targetUserIds->first()} ({$createdInvoices[0]}, {$days} hari).",
            subjectType: 'transactions',
            subjectId: $activatedCount === 1 ? $createdTrxIds[0] : null,
            metadata: [
                'activated_count'  => $activatedCount,
                'skipped_count'    => $skippedCount,
                'unmatched_emails' => $unmatchedEmails,
                'target_user_ids'  => $targetUserIds->all(),
                'invoices'         => array_slice($createdInvoices, 0, 25),
                'package_id'       => (int) $validated['package_id'],
                'amount_per_user'  => $amountPerUser,
                'total_revenue'    => $amountPerUser * $activatedCount,
                'payment_method'   => $method,
                'active_days'      => $days,
            ]
        );

        $msgParts = [];
        if ($activatedCount === 1) {
            $msgParts[] = "Aktivasi manual berhasil! Invoice {$createdInvoices[0]} tercatat LUNAS & paket aktif {$days} hari.";
        } else {
            $msgParts[] = "Aktivasi massal berhasil! {$activatedCount} peserta telah diaktifkan pada paket \"{$pkg->name}\" ({$days} hari).";
        }
        if ($skippedCount > 0) {
            $msgParts[] = "{$skippedCount} peserta dilewati karena paket sudah aktif.";
        }
        if (!empty($unmatchedEmails)) {
            $msgParts[] = count($unmatchedEmails) . ' email tidak ditemukan di database.';
        }

        return back()->with('success', implode(' ', $msgParts));
    }
}