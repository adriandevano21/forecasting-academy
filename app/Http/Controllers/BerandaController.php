<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BerandaController extends Controller
{
    /**
     * Nomor WhatsApp resmi admin Forecasting Academy (format internasional untuk wa.me).
     */
    private const WA_PHONE = '6282285993357';

    public function index(Request $request): Response
    {
        // 0. Rekam kunjungan halaman Beranda (Guest maupun User login) ke ActivityLogger
        $this->recordHomepageVisit($request);

        // 1. Ambil seluruh pengaturan teks Beranda & Footer yang statusnya ditampilkan (is_displayed = true)
        $rawSettings = DB::table('site_settings')
            ->where('is_displayed', true)
            ->orderBy('sort_order')
            ->get();

        // Map key => value untuk pemanggilan cepat di Blade (jika tipe JSON otomatis di-decode)
        $settings = [];
        foreach ($rawSettings as $item) {
            $settings[$item->key] = $item->type === 'json'
                ? json_decode($item->value, true)
                : $item->value;
        }

        // Ambil grup kontak & sosial media khusus untuk perulangan di Footer
        $footerContacts = $rawSettings->where('group', 'footer_contact')->values();
        $footerSocials  = $rawSettings->where('group', 'footer_social')->values();

        // 2. Ambil Menu Navigasi Atas & Tautan Cepat Footer yang aktif (is_displayed = true)
        $navbarMenus = DB::table('landing_menus')
            ->where('location', 'navbar')
            ->where('is_displayed', true)
            ->orderBy('sort_order')
            ->get();

        $footerQuicklinks = DB::table('landing_menus')
            ->where('location', 'footer_quicklink')
            ->where('is_displayed', true)
            ->orderBy('sort_order')
            ->get();

        // 3. Ambil Fitur Unggulan yang aktif (is_displayed = true)
        $features = DB::table('landing_features')
            ->where('is_displayed', true)
            ->orderBy('sort_order')
            ->get();

        // 4. Ambil Program Kurikulum yang diatur tampil di beranda (show_on_homepage = true)
        $programs = DB::table('programs')
            ->where('show_on_homepage', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function ($program) {
                $program->subjects = DB::table('subjects')
                    ->where('program_id', $program->id)
                    ->where('is_displayed', true)
                    ->get();
                return $program;
            });

        // 5. Ambil Paket Belajar yang diatur tampil di beranda (show_on_homepage = true) + kolom baru & isi bundling
        $now     = Carbon::now();
        $rawPkgs = DB::table('packages')
            ->where('show_on_homepage', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $pkgIds       = $rawPkgs->pluck('id')->all();
        $itemsByPkgId = !empty($pkgIds)
            ? DB::table('package_items')->whereIn('package_id', $pkgIds)->get()->groupBy('package_id')
            : collect();

        $packageTabCounts = [
            'all'        => 0,
            'promo'      => 0,
            'tryout'     => 0,
            'per_materi' => 0,
            'exclusive'  => 0,
        ];

        $packages = $rawPkgs->map(function ($pkg) use ($itemsByPkgId, $now, &$packageTabCounts) {
            $decodedFeatures    = json_decode($pkg->features ?? '[]', true);
            $pkg->features_list = is_array($decodedFeatures) ? array_values(array_filter($decodedFeatures)) : [];

            // Ringkasan item bundling dari tabel `package_items`
            $items                       = $itemsByPkgId->get($pkg->id, collect());
            $pkg->tryout_count           = $items->where('item_type', 'tryout')->count();
            $pkg->video_count            = $items->where('item_type', 'video')->count();
            $pkg->pdf_count              = $items->whereIn('item_type', ['pdf', 'material'])->count();
            $pkg->mentor_count           = $items->where('item_type', 'private_1on1')->count();
            $pkg->private_sessions_count = max(0, (int) ($pkg->private_sessions_count ?? 0));

            // Thumbnail paket (URL eksternal, link Google Drive, atau path lokal)
            $thumbRaw           = trim((string) ($pkg->thumbnail ?? ''));
            $pkg->thumbnail     = $thumbRaw !== '' ? $thumbRaw : null;
            $pkg->thumbnail_url = $this->normalizeImageUrl($pkg->thumbnail);

            // Harga, Diskon & Promo
            $price                = max(0, (int) ($pkg->price ?? 0));
            $discountPrice        = !empty($pkg->discount_price) ? (int) $pkg->discount_price : null;
            $pkg->has_discount    = ($discountPrice !== null && $discountPrice > 0 && $price > 0 && $discountPrice < $price);
            $pkg->discount_pct    = $pkg->has_discount
                ? (int) round((($price - $discountPrice) / $price) * 100)
                : 0;
            $pkg->effective_price = $pkg->has_discount ? $discountPrice : $price;

            // Kuota, Status Penuh & Jadwal Pendaftaran
            $pkg->is_full        = (bool) ($pkg->is_full ?? false);
            $pkg->max_quota      = (isset($pkg->max_quota) && (int) $pkg->max_quota > 0) ? (int) $pkg->max_quota : null;
            $pkg->enrolled_count = max(0, (int) ($pkg->enrolled_count ?? 0));
            $pkg->full_note      = !empty($pkg->full_note) ? trim((string) $pkg->full_note) : null;

            $openAt  = !empty($pkg->registration_open_at) ? Carbon::parse($pkg->registration_open_at) : null;
            $closeAt = !empty($pkg->registration_close_at) ? Carbon::parse($pkg->registration_close_at) : null;

            $pkg->registration_open_label  = $openAt ? $openAt->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : null;
            $pkg->registration_close_label = $closeAt ? $closeAt->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : null;

            $scheduleState = 'always';
            if ($openAt && $now->lt($openAt)) {
                $scheduleState = 'upcoming';
            } elseif ($closeAt && $now->gt($closeAt)) {
                $scheduleState = 'closed';
            } elseif ($openAt || $closeAt) {
                $scheduleState = 'open';
            }
            $pkg->schedule_state = $scheduleState;

            $pkg->quota_pct       = $pkg->max_quota ? min(100, (int) round(($pkg->enrolled_count / $pkg->max_quota) * 100)) : null;
            $pkg->remaining_quota = $pkg->max_quota ? max(0, $pkg->max_quota - $pkg->enrolled_count) : null;
            $isQuotaReached       = $pkg->max_quota !== null && $pkg->enrolled_count >= $pkg->max_quota;

            if ($pkg->is_full || $isQuotaReached) {
                $pkg->availability_state = 'full';
                $pkg->is_unavailable     = true;
            } elseif ($scheduleState === 'upcoming') {
                $pkg->availability_state = 'upcoming';
                $pkg->is_unavailable     = true;
            } elseif ($scheduleState === 'closed') {
                $pkg->availability_state = 'closed';
                $pkg->is_unavailable     = true;
            } elseif ($pkg->remaining_quota !== null && ($pkg->quota_pct >= 80 || $pkg->remaining_quota <= 5)) {
                $pkg->availability_state = 'nearly_full';
                $pkg->is_unavailable     = false;
            } else {
                $pkg->availability_state = 'available';
                $pkg->is_unavailable     = false;
            }

            // Pemetaan Filter Tab Beranda: Semua Paket, Promo🔥, TryOut, Per Materi, Exclusive Class
            $type      = strtolower(trim((string) ($pkg->type ?? 'bundling')));
            $textCheck = strtolower(trim(($pkg->name ?? '') . ' ' . ($pkg->badge_text ?? '')));

            $isPromo = $pkg->has_discount
                || (bool) preg_match('/promo|diskon|hemat|flash|spesial|special|off/i', $textCheck);

            $isExclusive = in_array($type, ['private_1on1', 'custom'], true)
                || $pkg->private_sessions_count > 0
                || $pkg->mentor_count > 0
                || (bool) preg_match('/exclusive|eksklusif|vip|privat|private|intensif|intensive|mentoring|kelas/i', $textCheck);

            $isPerMateri = ($type === 'to_materi');

            $isTryout = ($type === 'to_full')
                || ($type === 'bundling' && !$isExclusive)
                || (!$isPerMateri && !$isExclusive && $pkg->tryout_count > 0)
                || ($type === 'bundling' && $pkg->tryout_count > 0);

            $tags = ['all'];
            if ($isPromo) {
                $tags[] = 'promo';
            }
            if ($isTryout) {
                $tags[] = 'tryout';
            }
            if ($isPerMateri) {
                $tags[] = 'per_materi';
            }
            if ($isExclusive) {
                $tags[] = 'exclusive';
            }

            $pkg->is_promo    = $isPromo;
            $pkg->filter_tags = array_values(array_unique($tags));

            foreach ($pkg->filter_tags as $tag) {
                if (isset($packageTabCounts[$tag])) {
                    $packageTabCounts[$tag]++;
                }
            }

            // Link WhatsApp kontekstual (untuk tanya paket penuh / waitlist / info jadwal)
            $waPkgMsg = match ($pkg->availability_state) {
                'full'     => "Halo Admin Forecasting Academy! 👋 Saya tertarik dengan paket *{$pkg->name}* yang saat ini kuotanya penuh. Boleh didaftarkan ke waiting list / info batch berikutnya?",
                'upcoming' => "Halo Admin Forecasting Academy! 👋 Saya ingin diingatkan saat pendaftaran paket *{$pkg->name}* dibuka. Boleh dibantu info detailnya?",
                'closed'   => "Halo Admin Forecasting Academy! 👋 Pendaftaran paket *{$pkg->name}* sudah ditutup, apakah akan dibuka kembali di gelombang berikutnya?",
                default    => "Halo Admin Forecasting Academy! 👋 Saya ingin tanya detail tentang paket *{$pkg->name}*. Boleh dibantu?",
            };
            $pkg->wa_inquiry_url = $this->buildWaUrl($waPkgMsg);

            return $pkg;
        });

        // Urutkan otomatis: Paket tersedia tampil paling atas, lalu Segera Dibuka, lalu Kuota Penuh/Ditutup
        $packages = $packages
            ->sort(function ($a, $b) {
                $rank = function ($pkg): int {
                    if (!$pkg->is_unavailable) {
                        return 0; // Tersedia / Hampir Penuh
                    }

                    return match ($pkg->availability_state ?? 'closed') {
                        'upcoming' => 1,
                        'full'     => 2,
                        default    => 3, // closed
                    };
                };

                $rA = $rank($a);
                $rB = $rank($b);
                if ($rA !== $rB) {
                    return $rA <=> $rB;
                }

                $sA = (int) ($a->sort_order ?? 9999);
                $sB = (int) ($b->sort_order ?? 9999);
                if ($sA !== $sB) {
                    return $sA <=> $sB;
                }

                return (int) $a->id <=> (int) $b->id;
            })
            ->values();

        // Default tab paket di beranda adalah "promo" (Promo🔥)
        $defaultPackageFilter = 'promo';

        // 6. Ambil sampel Live Competency Diagnostic & Soal dari DB
        $sampleQuestion = DB::table('questions')
            ->join('topics', 'questions.topic_id', '=', 'topics.id')
            ->select('questions.*', 'topics.name as topic_name')
            ->first();

        $sampleDiagnostics = DB::table('competency_diagnostics as cd')
            ->join('topics as t', 'cd.topic_id', '=', 't.id')
            ->select(
                't.id as topic_id',
                't.name as topic_name',
                DB::raw('ROUND(AVG(cd.accuracy_percentage), 1) as accuracy_percentage'),
                DB::raw('ROUND(AVG(cd.avg_time_seconds), 0) as avg_time_seconds'),
                DB::raw("CASE WHEN AVG(cd.accuracy_percentage) >= 75 THEN 'Unggul' WHEN AVG(cd.accuracy_percentage) >= 50 THEN 'Cukup' ELSE 'Lemah' END as status_label")
            )
            ->groupBy('t.id', 't.name')
            ->orderByDesc('accuracy_percentage')
            ->get();

        // 7. URL aset dengan cache-busting otomatis (filemtime + MD5 hash) & aman dari mixed-content HTTP/HTTPS
        $assetUrls = [
            'css'         => $this->versionedAsset('assets-beranda/beranda.css'),
            'js'          => $this->versionedAsset('assets-beranda/beranda.js'),
            'logo'        => $this->versionedAsset('assets/Logo_FAC.png'),
            'mascot_full' => $this->versionedAsset('assets/FAC_Full_Body.png'),
            'mascot_head' => $this->versionedAsset('assets/FAC_Head.png'),
        ];

        // 8. Tautan WhatsApp Floating & Konsultasi dengan template pesan siap pakai
        $waConfig = [
            'phone'         => self::WA_PHONE,
            'display_phone' => '0822-8599-3357',
            'floating_url'  => $this->buildWaUrl(
                "Halo Admin Forecasting Academy! 👋\nSaya baru mengunjungi website Forecasting Academy dan ingin berkonsultasi mengenai program belajar & paket promo yang tersedia. Mohon infonya ya!"
            ),
            'consult_url'   => $this->buildWaUrl(
                "Halo Admin Forecasting Academy! 👋\nSaya masih bingung menentukan paket belajar yang paling cocok untuk persiapan ujian saya. Boleh dibantu rekomendasi paket terbaik?"
            ),
        ];

        return response()
            ->view('beranda', compact(
                'settings',
                'footerContacts',
                'footerSocials',
                'navbarMenus',
                'footerQuicklinks',
                'features',
                'programs',
                'packages',
                'packageTabCounts',
                'defaultPackageFilter',
                'sampleQuestion',
                'sampleDiagnostics',
                'assetUrls',
                'waConfig'
            ))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0')
            ->header('X-LiteSpeed-Cache-Control', 'no-cache');
    }

    /**
     * Konversi link Google Drive (/file/d/.../view) menjadi URL gambar langsung,
     * atau gunakan versionedAsset() untuk file gambar lokal.
     */
    private function normalizeImageUrl(?string $rawUrl): ?string
    {
        $url = trim((string) ($rawUrl ?? ''));
        if ($url === '') {
            return null;
        }

        if (preg_match('/(?:drive\.google\.com|docs\.google\.com|lh3\.googleusercontent\.com)/i', $url)) {
            $fileId = null;

            if (preg_match('/\/file\/d\/([a-zA-Z0-9_-]+)/', $url, $m)) {
                $fileId = $m[1];
            } elseif (preg_match('/\/d\/([a-zA-Z0-9_-]+)/', $url, $m)) {
                $fileId = $m[1];
            } elseif (preg_match('/[?&]id=([a-zA-Z0-9_-]+)/', $url, $m)) {
                $fileId = $m[1];
            }

            if ($fileId) {
                return "https://drive.google.com/thumbnail?id={$fileId}&sz=w1600";
            }
        }

        if (preg_match('/^(https?:\/\/|data:image\/)/i', $url)) {
            return $url;
        }

        return $this->versionedAsset($url);
    }

    /**
     * Rekam kunjungan halaman Beranda ke ActivityLogger (termasuk pengunjung Guest yang belum login).
     */
    private function recordHomepageVisit(Request $request): void
    {
        try {
            $ua = (string) $request->userAgent();

            // Abaikan bot/crawler otomatis agar data statistik pengunjung tetap bersih
            if ($ua !== '' && preg_match('/bot|crawl|spider|slurp|mediapartners|headless|uptime|pingdom|curl|wget|lighthouse/i', $ua)) {
                return;
            }

            $user    = Auth::user();
            $isGuest = !$user;
            $referer = trim((string) $request->headers->get('referer', ''));

            $utmSource   = trim((string) $request->query('utm_source', ''));
            $utmMedium   = trim((string) $request->query('utm_medium', ''));
            $utmCampaign = trim((string) $request->query('utm_campaign', ''));

            $sessionKey    = 'fac_beranda_first_visit_at';
            $isFirstInSess = !$request->session()->has($sessionKey);
            if ($isFirstInSess) {
                $request->session()->put($sessionKey, now()->toDateTimeString());
            }

            $visitorLabel = $isGuest
                ? 'Pengunjung Guest (belum login)'
                : "Pengguna {$user->name} ({$user->role})";

            $sourceHint = '';
            if ($utmSource !== '') {
                $sourceHint = " [UTM: {$utmSource}" . ($utmCampaign !== '' ? "/{$utmCampaign}" : '') . ']';
            } elseif ($referer !== '') {
                $refHost = parse_url($referer, PHP_URL_HOST);
                $appHost = $request->getHost();
                if ($refHost && strtolower($refHost) !== strtolower($appHost)) {
                    $sourceHint = " [Referer: {$refHost}]";
                }
            }

            $visitTag = $isFirstInSess ? 'kunjungan baru' : 'kunjungan ulang';

            ActivityLogger::log(
                module: 'beranda',
                action: 'visit_beranda',
                description: "{$visitorLabel} mengunjungi halaman Beranda ({$visitTag}){$sourceHint}.",
                metadata: [
                    'is_guest'               => $isGuest,
                    'visitor_type'           => $isGuest ? 'guest' : ($user->role ?? 'student'),
                    'first_visit_in_session' => $isFirstInSess,
                    'referer'                => $referer !== '' ? $referer : null,
                    'utm_source'             => $utmSource !== '' ? $utmSource : null,
                    'utm_medium'             => $utmMedium !== '' ? $utmMedium : null,
                    'utm_campaign'           => $utmCampaign !== '' ? $utmCampaign : null,
                    'ip_address'             => $request->ip(),
                ]
            );
        } catch (\Throwable $e) {
            // Jangan biarkan kendala logging mengganggu tampilan halaman Beranda
        }
    }

    /**
     * Buat tautan WhatsApp wa.me dengan pesan template ter-encode aman.
     */
    private function buildWaUrl(string $message): string
    {
        return 'https://wa.me/' . self::WA_PHONE . '?text=' . rawurlencode($message);
    }

    /**
     * Menghasilkan URL path relatif dengan query string ?v=<mtime>-<md5>
     * Mengecek DOCUMENT_ROOT (public_html di shared hosting) terlebih dahulu, lalu public_path().
     */
    private function versionedAsset(string $relativePath): string
    {
        $cleanRel   = ltrim($relativePath, '/');
        $candidates = [];

        if (!empty($_SERVER['DOCUMENT_ROOT'])) {
            $candidates[] = rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/\\')
                . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
        }

        $candidates[] = public_path($cleanRel);

        $version = null;
        foreach (array_unique($candidates) as $fullPath) {
            if ($fullPath && is_file($fullPath)) {
                $mtime     = @filemtime($fullPath) ?: 0;
                $hash      = @md5_file($fullPath);
                $shortHash = $hash ? substr($hash, 0, 8) : (@filesize($fullPath) ?: '0');
                $version   = $mtime . '-' . $shortHash;
                break;
            }
        }

        if (!$version) {
            $version = (string) time();
        }

        // Gunakan path relatif (/assets-beranda/...) agar otomatis mengikuti protokol (http/https) & host browser
        $assetPath = parse_url(asset($cleanRel), PHP_URL_PATH) ?: ('/' . $cleanRel);

        return $assetPath . '?v=' . $version;
    }
}