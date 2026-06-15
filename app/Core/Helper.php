<?php
namespace App\Core;

class Helper {
    public static function terbilang($nilai) {
        $nilai = abs($nilai);
        $huruf = ["", "satu", "dua", "tiga", "empat", "lima", "enam", "tujuh", "delapan", "sembilan", "sepuluh", "sebelas"];
        $temp = "";
        
        if ($nilai < 12) {
            $temp = " ". $huruf[$nilai];
        } else if ($nilai < 20) {
            $temp = self::terbilang($nilai - 10). " belas";
        } else if ($nilai < 100) {
            $temp = self::terbilang($nilai/10)." puluh". self::terbilang($nilai % 10);
        } else if ($nilai < 200) {
            $temp = " seratus" . self::terbilang($nilai - 100);
        } else if ($nilai < 1000) {
            $temp = self::terbilang($nilai/100) . " ratus" . self::terbilang($nilai % 100);
        } else if ($nilai < 2000) {
            $temp = " seribu" . self::terbilang($nilai - 1000);
        } else if ($nilai < 1000000) {
            $temp = self::terbilang($nilai/1000) . " ribu" . self::terbilang($nilai % 1000);
        } else if ($nilai < 1000000000) {
            $temp = self::terbilang($nilai/1000000) . " juta" . self::terbilang($nilai % 1000000);
        }
        
        return $temp;
    }

    public static function formatRupiah($angka) {
        return "Rp " . number_format($angka, 0, ',', '.');
    }

    public static function setFlash($type, $msg) {
        $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
    }

    public static function getFlash() {
        if (isset($_SESSION['flash'])) {
            $flash = $_SESSION['flash'];
            unset($_SESSION['flash']);
            return $flash;
        }
        return null;
    }

    public static function redirect($url) {
        header("Location: " . $_ENV['BASE_URL'] . $url);
        exit();
    }
}