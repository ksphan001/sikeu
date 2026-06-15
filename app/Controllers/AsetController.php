<?php
namespace App\Controllers;

use App\Models\Aset;
use App\Core\Csrf;

class AsetController extends BaseController
{
    private $asetModel;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }
        $this->asetModel = new Aset();
    }

    public function index()
    {
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = 10;

        $totalItems = $this->asetModel->countAll();
        // Use full URL pattern to support existing or future query params
        $paginator = new \App\Core\Paginator($totalItems, $limit, $page, "?page=(:num)");

        $assets = $this->asetModel->paginate($paginator->getLimit(), $paginator->getOffset());
        $summary = $this->asetModel->getSummaryKondisi();

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/aset/index.twig', [
            'title' => 'Manajemen Aset',
            'active_menu' => 'aset',
            'assets' => $assets,
            'summary' => $summary,
            'flash' => $flash,
            'pagination' => $paginator->getPaginationData()
        ]);
    }

    public function store()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        $data = [
            'nama_barang' => trim($_POST['nama_barang']),
            'kode_aset' => trim($_POST['kode_aset']),
            'jumlah' => intval($_POST['jumlah']),
            'kondisi' => $_POST['kondisi'],
            'lokasi' => trim($_POST['lokasi']),
            'tanggal_beli' => $_POST['tanggal_beli'],
            'harga_beli' => intval($_POST['harga_beli']),
            'keterangan' => trim($_POST['keterangan'])
        ];

        // Handle File Upload (Foto) - Optional
        // if (isset($_FILES['foto']) ... ) { ... }

        if ($this->asetModel->create($data)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Aset berhasil ditambahkan'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menambahkan aset'];
        }

        $this->redirect('/aset');
    }

    public function update($id)
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        $data = [
            'nama_barang' => trim($_POST['nama_barang']),
            'kode_aset' => trim($_POST['kode_aset']),
            'jumlah' => intval($_POST['jumlah']),
            'kondisi' => $_POST['kondisi'],
            'lokasi' => trim($_POST['lokasi']),
            'tanggal_beli' => $_POST['tanggal_beli'],
            'harga_beli' => intval($_POST['harga_beli']),
            'keterangan' => trim($_POST['keterangan'])
        ];

        if ($this->asetModel->update($id, $data)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Data aset diperbarui'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal update aset'];
        }

        $this->redirect('/aset');
    }

    public function delete($id)
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($this->asetModel->delete($id)) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Aset dihapus'];
            } else {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menghapus aset'];
            }
            $this->redirect('/aset');
        }
    }

    public function cetak()
    {
        $assets = $this->asetModel->getAll();
        $summary = $this->asetModel->getSummaryKondisi();

        // Ambil PENGATURAN untuk KOP SURAT
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        echo $this->twig->render('pages/aset/laporan.twig', [
            'p' => $settings,
            'assets' => $assets,
            'summary' => $summary,
            'now' => date('d F Y')
        ]);
    }
}
