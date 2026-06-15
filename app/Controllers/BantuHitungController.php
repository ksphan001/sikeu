<?php
namespace App\Controllers;

use App\Models\Laporan;
use App\Models\Kas;
use App\Models\Rekonsiliasi;
use App\Models\Pengaturan;

class BantuHitungController extends BaseController
{
    private $laporanModel;
    private $kasModel;
    private $rekonsiliasiModel;
    private $pengaturanModel;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }

        $this->laporanModel = new Laporan();
        $this->kasModel = new Kas();
        $this->rekonsiliasiModel = new Rekonsiliasi();
        $this->pengaturanModel = new Pengaturan();
    }

    public function index()
    {
        // 1. Ambil semua Kas
        $listKas = $this->kasModel->getAll();
        
        // 2. Hitung Total Saldo Akhir Sistem (Semua Kas)
        $totalSaldoSistem = 0;
        $tglBesok = date('Y-m-d', strtotime('+1 day'));

        foreach ($listKas as $kas) {
            $saldoKas = $this->laporanModel->hitungSaldoAwal($kas['id'], $tglBesok);
            $totalSaldoSistem += $saldoKas;
        }

        // 3. Load Saved Data
        $savedData = $this->rekonsiliasiModel->getLatest();

        // 4. Jika ada pesan sukses dari save
        $success = $_SESSION['flash_success'] ?? null;
        unset($_SESSION['flash_success']);

        // Ambil Pengaturan for View
        $settings = $this->pengaturanModel->getAll();

        echo $this->twig->render('pages/bantu_hitung/index.twig', [
            'title' => 'Rekonsiliasi Kas',
            'active_menu' => 'bantu_hitung',
            'list_kas' => $listKas,
            'total_saldo_sistem' => $totalSaldoSistem,
            'tgl_cetak' => date('d-m-Y H:i'),
            'saved_data' => $savedData,
            'flash_success' => $success,
            'p' => $settings 
        ]);
    }

    public function save()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = [
                'total_sistem' => $_POST['total_sistem'] ?? 0,
                'total_bank' => $_POST['total_bank'] ?? 0,
                'total_fisik' => $_POST['total_fisik'] ?? 0,
                'detail_bank' => $_POST['detail_bank'] ?? '[]', // JSON string from frontend
                'detail_cash' => $_POST['detail_cash'] ?? '[]'  // JSON string from frontend
            ];

            $this->rekonsiliasiModel->save($data);
            
            $_SESSION['flash_success'] = "Data rekonsiliasi berhasil disimpan.";
            $this->redirect('/bantu-hitung');
        }
    }
    public function cetak()
    {
        // 1. Ambil data terakhir
        $savedData = $this->rekonsiliasiModel->getLatest();

        // 2. Decode JSON details
        $detailBank = json_decode($savedData['detail_bank'] ?? '[]', true);
        $detailCash = json_decode($savedData['detail_cash'] ?? '[]', true);

        // Format Date to Indonesian
        $months = [
            '01' => 'Jan', '02' => 'Feb', '03' => 'Mar', '04' => 'Apr', '05' => 'Mei', '06' => 'Jun',
            '07' => 'Jul', '08' => 'Agt', '09' => 'Sep', '10' => 'Okt', '11' => 'Nov', '12' => 'Des'
        ];
        $d = date('d');
        $m = date('m');
        $y = date('Y H:i');
        $tglIndo = $d . ' ' . ($months[$m] ?? $m) . ' ' . $y;

        // Ambil Pengaturan
        $settings = $this->pengaturanModel->getAll();

        // 3. Render View Struk
        echo $this->twig->render('pages/bantu_hitung/cetak_struk.twig', [
            'total_sistem' => $savedData['total_sistem'],
            'total_bank' => $savedData['total_bank'],
            'total_fisik' => $savedData['total_fisik'],
            'detail_bank' => $detailBank,
            'detail_cash' => $detailCash,
            'tgl_cetak' => $tglIndo,
            'p' => $settings 
        ]);
    }
}

