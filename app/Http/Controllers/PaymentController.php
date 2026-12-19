<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

        if ($existingAccess) {
            $currentExp = Carbon::parse($existingAccess->expires_at);
            $newExpiry  = $currentExp->isFuture()
                ? $currentExp->copy()->addDays($days)
                : now()->addDays($days);

            DB::table('user_accesses')
                ->where('id', $existingAccess->id)
                ->update([
                    'expires_at' => $newExpiry,
                    'updated_at' => now(),
                ]);
        } else {
            DB::table('user_accesses')->insert([
                'user_id'    => $userId,
                'package_id' => $packageId,
                'expires_at' => now()->addDays($days),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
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

        // Ringkasan isi bundling dari tabel `package_items`
        $packageItemsSummary = DB::table('package_items')
            ->where('package_id', $transaction->package_id)
            ->selectRaw('item_type, COUNT(*) as total')
            ->groupBy('item_type')
            ->pluck('total', 'item_type');

        // Resolve QRIS Asset
        $qris       = $this->resolveQrisAsset($data['settings']);
        $qrisUrl    = $qris['qrisUrl'];
        $qrisExists = $qris['qrisExists'];

        // Format pesan WhatsApp konfirmasi bukti transfer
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

        // Riwayat tagihan terakhir peserta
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
     * Khusus akun login Google/Manual dengan role === 'admin'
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

        // Ambil masa aktif terbaru per pasangan (user_id, package_id) agar tidak duplikat baris
        $accessMap = DB::table('user_accesses')
            ->select('user_id', 'package_id', DB::raw('MAX(expires_at) as expires_at'))
            ->groupBy('user_id', 'package_id')
            ->get()
            ->keyBy(fn ($row) => $row->user_id . '_' . $row->package_id);

        // Ambil seluruh transaksi: PENDING paling atas, lalu PAID, lalu EXPIRED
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

        // Statistik KPI & Counter Tab Filter
        $stats = [
            'all'      => $allTransactions->count(),
            'pending'  => $allTransactions->where('payment_status', 'pending')->count(),
            'paid'     => $allTransactions->where('payment_status', 'paid')->count(),
            'rejected' => $allTransactions->whereNotIn('payment_status', ['pending', 'paid'])->count(),
            'revenue'  => (int) $allTransactions->where('payment_status', 'paid')->sum('total_amount'),
        ];

        // Terapkan filter status dari tab / KPI card
        $transactions = match ($statusFilter) {
            'pending'             => $allTransactions->where('payment_status', 'pending')->values(),
            'paid'                => $allTransactions->where('payment_status', 'paid')->values(),
            'rejected', 'expired' => $allTransactions->whereNotIn('payment_status', ['pending', 'paid'])->values(),
            default               => $allTransactions,
        };

        $students = DB::table('users')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role']);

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

        // Cegah klik ganda yang bisa memperpanjang masa aktif 2 kali lipat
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
    public function rejectTransaction($id)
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

        DB::transaction(function () use ($trx) {
            DB::table('transactions')
                ->where('id', $trx->id)
                ->update([
                    'payment_status' => 'expired',
                    'paid_at'        => null,
                    'updated_at'     => now(),
                ]);

            $hasOtherPaid = DB::table('transactions')
                ->where('user_id', $trx->user_id)
                ->where('package_id', $trx->package_id)
                ->where('payment_status', 'paid')
                ->where('id', '!=', $trx->id)
                ->exists();

            if (!$hasOtherPaid) {
                DB::table('user_accesses')
                    ->where('user_id', $trx->user_id)
                    ->where('package_id', $trx->package_id)
                    ->delete();
            }
        });

        ActivityLogger::log(
            module: 'transaction',
            action: 'payment_rejected',
            description: "Pembayaran {$trx->invoice_code} ditolak / ditandai EXPIRED oleh Admin.",
            subjectType: 'transactions',
            subjectId: (int) $trx->id,
            metadata: ['invoice_code' => $trx->invoice_code, 'target_user_id' => (int) $trx->user_id]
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

            $hasOtherPaid = DB::table('transactions')
                ->where('user_id', $trx->user_id)
                ->where('package_id', $trx->package_id)
                ->where('payment_status', 'paid')
                ->where('id', '!=', $trx->id)
                ->exists();

            if (!$hasOtherPaid) {
                DB::table('user_accesses')
                    ->where('user_id', $trx->user_id)
                    ->where('package_id', $trx->package_id)
                    ->delete();
            }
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
     * Aktivasi Manual Akun Peserta (jika peserta transfer via WA tanpa membuat invoice checkout dulu)
     */
    public function manualActivate(Request $request)
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'user_id'            => 'required|integer|exists:users,id',
            'package_id'         => 'required|integer|exists:packages,id',
            'total_amount'       => 'required|integer|min:0',
            'active_period_days' => 'nullable|integer|min:1',
            'payment_method'     => 'nullable|string|max:50',
        ], [
            'user_id.required'      => 'Silakan pilih akun peserta.',
            'package_id.required'   => 'Silakan pilih paket belajar.',
            'total_amount.required' => 'Nominal pembayaran wajib diisi.',
        ]);

        $pkg         = DB::table('packages')->where('id', $validated['package_id'])->first();
        $days        = (int) ($validated['active_period_days'] ?? ($pkg ? $pkg->active_period_days : 365));
        $invoiceCode = 'INV-MAN-' . date('Ymd') . '-' . strtoupper(Str::random(4));
        $method      = $validated['payment_method'] ?: 'QRIS (Manual WA)';
        $trxId       = null;

        DB::transaction(function () use ($validated, $days, $invoiceCode, $method, &$trxId) {
            $trxId = DB::table('transactions')->insertGetId([
                'user_id'        => (int) $validated['user_id'],
                'package_id'     => (int) $validated['package_id'],
                'invoice_code'   => $invoiceCode,
                'total_amount'   => (int) $validated['total_amount'],
                'payment_status' => 'paid',
                'payment_method' => $method,
                'paid_at'        => now(),
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);

            $this->grantOrExtendAccess(
                (int) $validated['user_id'],
                (int) $validated['package_id'],
                $days
            );
        });

        ActivityLogger::log(
            module: 'transaction',
            action: 'payment_manual_activated',
            description: "Aktivasi manual paket #{$validated['package_id']} untuk User #{$validated['user_id']} ({$invoiceCode}, {$days} hari).",
            subjectType: 'transactions',
            subjectId: $trxId ? (int) $trxId : null,
            metadata: [
                'invoice_code'   => $invoiceCode,
                'target_user_id' => (int) $validated['user_id'],
                'package_id'     => (int) $validated['package_id'],
                'total_amount'   => (int) $validated['total_amount'],
                'payment_method' => $method,
                'active_days'    => $days,
            ]
        );

        return back()->with('success', "Aktivasi manual berhasil! Invoice {$invoiceCode} tercatat LUNAS & paket peserta aktif {$days} hari.");
    }
}