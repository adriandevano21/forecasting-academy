<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class BerandaController extends Controller
{
    public function index(): Response
    {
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
        $footerSocials = $rawSettings->where('group', 'footer_social')->values();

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

        // 5. Ambil Paket Belajar yang diatur tampil di beranda (show_on_homepage = true)
        $packages = DB::table('packages')
            ->where('show_on_homepage', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function ($pkg) {
                $pkg->features_list = json_decode($pkg->features ?? '[]', true);
                return $pkg;
            });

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
            'css'  => $this->versionedAsset('assets-beranda/beranda.css'),
            'js'   => $this->versionedAsset('assets-beranda/beranda.js'),
            'logo' => $this->versionedAsset('assets/Logo_FAC.png'),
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
                'sampleQuestion',
                'sampleDiagnostics',
                'assetUrls'
            ))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0')
            ->header('X-LiteSpeed-Cache-Control', 'no-cache');
    }

    /**
     * Menghasilkan URL path relatif dengan query string ?v=<mtime>-<md5>
     * Mengecek DOCUMENT_ROOT (public_html di shared hosting) terlebih dahulu, lalu public_path().
     */
    private function versionedAsset(string $relativePath): string
    {
        $cleanRel = ltrim($relativePath, '/');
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
                $mtime = @filemtime($fullPath) ?: 0;
                $hash  = @md5_file($fullPath);
                $shortHash = $hash ? substr($hash, 0, 8) : (@filesize($fullPath) ?: '0');
                $version = $mtime . '-' . $shortHash;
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