<?php
namespace App\Controllers;

use App\Models\Pengaturan;
use App\Core\Csrf;

class PengaturanController extends BaseController
{
    private $model;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }
        $this->model = new Pengaturan();
    }

    public function index()
    {
        $pengaturan = $this->model->getAll();

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/pengaturan/index.twig', [
            'title' => 'Pengaturan Aplikasi',
            'active_menu' => 'pengaturan',
            'p' => $pengaturan, // Variabel 'p' berisi array setting
            'flash' => $flash
        ]);
    }

    public function update()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        // 1. Proses Upload Logo (Jika ada)
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] == UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/../../public/uploads/';
            if (!is_dir($uploadDir))
                mkdir($uploadDir, 0755, true);

            $ext = pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION);
            $filename = 'logo_' . time() . '.' . $ext;

            if (move_uploaded_file($_FILES['logo']['tmp_name'], $uploadDir . $filename)) {
                // Simpan path relatif ke DB
                $this->model->update('logo_path', 'uploads/' . $filename);
            }
        }

        // 2. Proses Data Teks
        $keys = [
            'nama_rt',
            'kelurahan',
            'kecamatan',
            'kota',
            'nama_ketua_rt',
            'nama_bendahara',
            'nama_sekretaris',
            'kota_saja',
            'nama_seksi_aset',
            'judul_seksi_aset',
            'h_pria_menikah',
            'h_pria_single',
            'h_wanita_menikah',
            'h_pria_menikah',
            'h_pria_single',
            'h_wanita_menikah',
            'h_wanita_single',
            'use_honorific',
            'mode_cetak_transaksi',
            'mode_driver_printer',
            'scan_auto_print',
            'cetak_qr_tagihan',
            'bendahara_kelola_denda'
        ];

        foreach ($keys as $key) {
            // Khusus checkbox: jika tidak ada di POST, berarti 0 (unchecked)
            if (($key === 'use_honorific' || $key === 'scan_auto_print' || $key === 'cetak_qr_tagihan' || $key === 'bendahara_kelola_denda') && !isset($_POST[$key])) {
                $this->model->update($key, '0');
                continue;
            }

            if (isset($_POST[$key])) {
                $this->model->update($key, $_POST[$key]);
            }
        }

        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pengaturan berhasil disimpan.'];
        $this->redirect('/pengaturan');
    }
}