<?php
namespace App\Core;

class Url {
    public static function base() {
        // Prioritaskan konfigurasi .env
        if (isset($_ENV['BASE_URL']) && !empty($_ENV['BASE_URL'])) {
            return rtrim($_ENV['BASE_URL'], '/');
        }

        $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
        $host = $_SERVER['HTTP_HOST'];
        $path = self::path(); // Gunakan fungsi path di bawah

        return $protocol . "://" . $host . $path;
    }

    public static function path() {
        // Jika BASE_URL diset manual di .env, parsing path-nya
        if (isset($_ENV['BASE_URL']) && !empty($_ENV['BASE_URL'])) {
            $parsed = parse_url($_ENV['BASE_URL']);
            return rtrim($parsed['path'] ?? '', '/');
        }

        // Deteksi Otomatis
        $scriptName = $_SERVER['SCRIPT_NAME']; // /index.php
        $dirName = dirname($scriptName); // / atau \ (di windows)

        // Normalisasi slash (ubah backslash Windows \ menjadi /)
        $dirName = str_replace('\\', '/', $dirName);

        // Pastikan tidak ada slash di akhir, dan jika root "/" jadikan string kosong ""
        if ($dirName === '/' || $dirName === '.') {
            return '';
        }

        return rtrim($dirName, '/');
    }
}