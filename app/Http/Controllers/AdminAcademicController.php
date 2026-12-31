<?php

namespace App\Http\Controllers;

abstract class AdminAcademicController extends AdminController
{
    /**
     * Ubah isian kosong atau tanda strip ("-", "–", "—") menjadi NULL.
     */
    protected function nullableValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '' || in_array($trimmed, ['-', '–', '—'], true)) {
            return null;
        }

        return $trimmed;
    }

    /**
     * Normalisasi URL gambar (soal, opsi A-E, pembahasan) agar link Google Drive
     * (/file/d/.../view) maupun path lokal bisa langsung tampil di tag <img>.
     */
    protected function normalizeImageUrl(?string $url): ?string
    {
        $url = $this->nullableValue($url);
        if ($url === null) {
            return null;
        }

        // Konversi berbagai format link Google Drive ke endpoint thumbnail resolusi tinggi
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

        // Jika URL eksternal penuh (http/https) atau base64 data URI
        if (preg_match('/^(https?:\/\/|data:image\/)/i', $url)) {
            return $url;
        }

        // Jika path lokal (misal: storage/questions/soal1.png)
        return asset(ltrim($url, '/'));
    }
}