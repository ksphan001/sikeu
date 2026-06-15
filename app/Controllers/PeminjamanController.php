<?php
namespace App\Controllers;

use App\Core\Helper;
use App\Models\Peminjaman;
use App\Models\Aset;
use App\Models\Laporan;

class PeminjamanController
{
    protected $twig;
    protected $peminjamanModel;
    protected $asetModel;
    protected $laporanModel;

    public function __construct($twig)
    {
        $this->twig = $twig;
        $this->peminjamanModel = new Peminjaman();
        $this->asetModel = new Aset();
        $this->laporanModel = new Laporan();
    }

    public function index()
    {
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $limit = 10;

        $totalItems = $this->peminjamanModel->countAll();
        $paginator = new \App\Core\Paginator($totalItems, $limit, $page, "?page=(:num)");

        $data['peminjaman'] = $this->peminjamanModel->paginate($paginator->getLimit(), $paginator->getOffset());
        $data['pagination'] = $paginator->getPaginationData();

        $data['aset_list'] = $this->asetModel->getAll(); // For dropdown dropdown
        $data['title'] = 'Peminjaman Aset';
        $data['active_menu'] = 'peminjaman';
        $data['flash'] = Helper::getFlash();

        echo $this->twig->render('pages/peminjaman/index.twig', $data);
    }

    public function store()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $this->peminjamanModel->create([
                    'id_aset' => $_POST['id_aset'],
                    'nama_peminjam' => $_POST['nama_peminjam'],
                    'tanggal_pinjam' => $_POST['tanggal_pinjam'],
                    'tanggal_kembali_rencana' => $_POST['tanggal_kembali_rencana'],
                    'keterangan' => $_POST['keterangan']
                ]);
                Helper::setFlash('success', 'Data peminjaman berhasil ditambahkan.');
            } catch (\Exception $e) {
                Helper::setFlash('danger', 'Gagal menambahkan data: ' . $e->getMessage());
            }
            Helper::redirect('/peminjaman');
        }
    }

    public function kembali($id)
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $tgl = $_POST['tanggal_kembali_realisasi'] ?? date('Y-m-d');
            $this->peminjamanModel->kembalikan($id, $tgl);
            Helper::setFlash('success', 'Aset berhasil dikembalikan.');
            Helper::redirect('/peminjaman');
        }
    }

    public function hapus($id)
    {
        $this->peminjamanModel->delete($id);
        Helper::setFlash('success', 'Data peminjaman dihapus.');
        Helper::redirect('/peminjaman');
    }

    public function cetak()
    {
        $scope = $_GET['scope'] ?? 'active';
        $start_date = $_GET['start_date'] ?? date('Y-m-01');
        $end_date = $_GET['end_date'] ?? date('Y-m-t');

        // Jika scope active, periode diabaikan di Model, tapi kita kirim saja
        $laporan = $this->peminjamanModel->getLaporanPeriode($start_date, $end_date, $scope);
        $settings = $this->laporanModel->getSettingsKeyValue();

        echo $this->twig->render('pages/laporan/cetak_peminjaman.twig', [
            'p' => $settings,
            'laporan' => $laporan,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'scope' => $scope
        ]);
    }
}
