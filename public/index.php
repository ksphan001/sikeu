<?php
session_start();
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use App\Core\Url;

// 1. Load Environment
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

// 2. Setup Twig
$loader = new \Twig\Loader\FilesystemLoader(__DIR__ . '/../views');
$twig = new \Twig\Environment($loader, ['debug' => true]);

$twig->addFunction(new \Twig\TwigFunction('terbilang', function ($angka) {
    return ucwords(trim(\App\Core\Helper::terbilang($angka))) . " Rupiah";
}));

// Filter Format Tanggal Indonesia (d F Y)
$twig->addFilter(new \Twig\TwigFilter('tanggal_indo', function ($date) {
    if (empty($date) || $date == '0000-00-00')
        return '-';

    // Array Nama Bulan
    $bulan = [
        1 => 'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember'
    ];

    $timestamp = is_numeric($date) ? $date : strtotime($date);
    $d = date('d', $timestamp);
    $m = (int) date('m', $timestamp);
    $y = date('Y', $timestamp);

    return "$d " . $bulan[$m] . " $y";
}));

$twig->addGlobal('base_url', Url::base());
$twig->addGlobal('csrf_field', \App\Core\Csrf::field());
$twig->addGlobal('session', $_SESSION);

// 3. Setup Router
$router = new AltoRouter();

// SET BASE PATH (KUNCI PERBAIKAN)
// Kita paksa path sesuai Url::path() yang sudah diperbaiki
$basePath = Url::path();
$router->setBasePath($basePath);

// 4. Load Routes
// Pastikan file routes.php ada dan mendefinisikan rute '/'
require_once __DIR__ . '/../app/routes.php';

// 5. Match Route
$match = $router->match();

// --- DEBUGGING BLOCK (Hapus/Komentari nanti jika sudah fix) ---
// Jika masih 404, uncomment 3 baris ini untuk melihat apa yang dibaca router
// echo "Base Path: '" . $basePath . "'<br>";
// echo "Request URI: '" . $_SERVER['REQUEST_URI'] . "'<br>";
// echo "Match Result: "; var_dump($match); die();
// -----------------------------------------------------------

if ($match && is_callable($match['target'])) {
    call_user_func_array($match['target'], $match['params']);
} elseif ($match) {
    list($controllerName, $methodName) = explode('#', $match['target']);
    $controllerClass = "App\\Controllers\\" . $controllerName;

    if (class_exists($controllerClass)) {
        $controller = new $controllerClass($twig);
        if (method_exists($controller, $methodName)) {
            // FIX: Gunakan array_values agar parameter dikirim urut (bukan assoc array)
            // Ini penting untuk controller yang punya signature function($id, $status)
            call_user_func_array([$controller, $methodName], array_values($match['params']));
        } else {
            die("Error: Method '$methodName' tidak ditemukan di $controllerClass");
        }
    } else {
        die("Error: Controller '$controllerClass' tidak ditemukan. Cek namespace dan nama file.");
    }
} else {
    // Masuk ke sini berarti URL browser tidak cocok dengan daftar di routes.php
    header($_SERVER["SERVER_PROTOCOL"] . ' 404 Not Found');
    echo "<h1>404 Not Found</h1>";
    echo "<p>Router gagal mencocokkan URL.</p>";
    echo "<p>Coba cek setting BASE_URL di .env atau folder penempatan project.</p>";
}