<?php
namespace App\Controllers;

use App\Core\Helper;
use App\Models\Kegiatan;
use App\Models\Transaksi; // To handle transaction linking if needed
use App\Models\Kas; // To show balance if needed

class KegiatanController {
    protected $twig;
    protected $kegiatanModel;

    public function __construct($twig) {
        $this->twig = $twig;
        $this->kegiatanModel = new Kegiatan();
    }

    public function index() {
        $data['kegiatan'] = $this->kegiatanModel->getAll();
        $data['title'] = 'Manajemen Kegiatan';
        $data['active_menu'] = 'kegiatan';
        $data['flash'] = Helper::getFlash();
        
        // Calculate realization for each activity (quick summary)
        foreach ($data['kegiatan'] as &$k) {
            $rep = $this->kegiatanModel->getLaporan($k['id']);
            $k['realisasi'] = $rep['total_keluar']; // Expenses are realization
        }
        
        echo $this->twig->render('pages/kegiatan/index.twig', $data);
    }

    public function detail($id) {
        $program = $this->kegiatanModel->find($id);
        if (!$program) {
            Helper::setFlash('danger', 'Kegiatan tidak ditemukan.');
            Helper::redirect('/kegiatan');
        }

        $laporan = $this->kegiatanModel->getLaporan($id);
        $transaksi = $this->kegiatanModel->getTransaksi($id);

        $data = [
            'p' => $program,
            'laporan' => $laporan,
            'transaksi' => $transaksi,
            'title' => 'Detail Kegiatan: ' . $program['nama_kegiatan'],
            'flash' => Helper::getFlash()
        ];

        echo $this->twig->render('pages/kegiatan/detail.twig', $data);
    }

    public function store() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $this->kegiatanModel->create([
                    'nama_kegiatan' => $_POST['nama_kegiatan'],
                    'ketua_panitia' => $_POST['ketua_panitia'],
                    'tanggal_mulai' => $_POST['tanggal_mulai'],
                    'tanggal_selesai' => $_POST['tanggal_selesai'],
                    'anggaran' => $_POST['anggaran'],
                    'keterangan' => $_POST['keterangan']
                ]);
                Helper::setFlash('success', 'Kegiatan baru berhasil dibuat.');
            } catch (\Exception $e) {
                Helper::setFlash('danger', 'Gagal membuat kegiatan: ' . $e->getMessage());
            }
            Helper::redirect('/kegiatan');
        }
    }
    
    public function update($id) {
         if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $this->kegiatanModel->update($id, [
                    'nama_kegiatan' => $_POST['nama_kegiatan'],
                    'ketua_panitia' => $_POST['ketua_panitia'],
                    'tanggal_mulai' => $_POST['tanggal_mulai'],
                    'tanggal_selesai' => $_POST['tanggal_selesai'],
                    'anggaran' => $_POST['anggaran'],
                    'keterangan' => $_POST['keterangan'],
                    'status' => $_POST['status']
                ]);
                Helper::setFlash('success', 'Data kegiatan diperbarui.');
            } catch (\Exception $e) {
                Helper::setFlash('danger', 'Gagal update: ' . $e->getMessage());
            }
            Helper::redirect('/kegiatan/detail/' . $id);
        }
    }

    public function cetak($id) {
        $kegiatan = $this->kegiatanModel->find($id);
        if (!$kegiatan) {
            Helper::redirect('/kegiatan');
        }

        $laporan = $this->kegiatanModel->getLaporan($id);
        $transaksi = $this->kegiatanModel->getTransaksi($id);
        
        // Ambil Pengaturan untuk Kop Surat
        $db = \App\Core\Database::getInstance();
        $stmtSetting = $db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        echo $this->twig->render('pages/kegiatan/cetak.twig', [
            'p' => $kegiatan,
            'laporan' => $laporan,
            'transaksi' => $transaksi,
            'settings' => $settings,
            'base_url' => $_ENV['BASE_URL']
        ]);
    }

    public function hapus($id) {
        $this->kegiatanModel->delete($id);
        Helper::setFlash('success', 'Kegiatan dihapus.');
        Helper::redirect('/kegiatan');
    }
}
