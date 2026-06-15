<?php
namespace App\Controllers;

use App\Models\Warga;
use App\Models\Pengaturan;

class QrController extends BaseController {
    private $wargaModel;
    private $pengaturanModel;

    public function __construct($twig) {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) { $this->redirect('/'); }
        
        $this->wargaModel = new Warga();
        $this->pengaturanModel = new Pengaturan();
    }

    public function index() {
        $listWarga = $this->wargaModel->getAll();
        $pengaturan = $this->pengaturanModel->getAll();

        // Render tampilan cetak (tanpa layout base)
        echo $this->twig->render('pages/warga/cetak_qr.twig', [
            'list_warga' => $listWarga,
            'p' => $pengaturan
        ]);
    }
}