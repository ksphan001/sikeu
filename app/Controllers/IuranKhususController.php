<?php
namespace App\Controllers;

use App\Models\IuranKhusus;
use App\Models\Kategori;
use App\Models\Warga;
use App\Core\Csrf;

class IuranKhususController extends BaseController
{
    private $model;
    private $kategoriModel;
    private $wargaModel;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }

        $this->model = new IuranKhusus();
        $this->kategoriModel = new Kategori();
        $this->wargaModel = new Warga();
    }

    public function index()
    {
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $limit = 10;

        $totalItems = $this->model->countAllPrograms();
        $paginator = new \App\Core\Paginator($totalItems, $limit, $page, "?page=(:num)");

        $programs = $this->model->paginatePrograms($paginator->getLimit(), $paginator->getOffset());

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/iuran_khusus/index.twig', [
            'title' => 'Program Iuran Khusus',
            'active_menu' => 'iuran_khusus',
            'programs' => $programs,
            'flash' => $flash,
            'pagination' => $paginator->getPaginationData()
        ]);
    }

    public function create()
    {
        // Ambil Kategori yang jenisnya 'pemasukan' saja
        $allKategori = $this->kategoriModel->getAll();
        $kategoriMasuk = array_filter($allKategori, function ($k) {
            return $k['jenis_kategori'] == 'pemasukan';
        });

        // Ambil Semua Warga Aktif
        $allWarga = $this->wargaModel->getAll();

        echo $this->twig->render('pages/iuran_khusus/form.twig', [
            'title' => 'Buat Program Baru',
            'active_menu' => 'iuran_khusus',
            'list_kategori' => $kategoriMasuk,
            'list_warga' => $allWarga
        ]);
    }

    public function store()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        $data = [
            'nama_program' => $_POST['nama_program'],
            'id_kategori' => $_POST['id_kategori'],
            'nominal' => str_replace('.', '', $_POST['nominal']), // Hapus titik format rupiah
            'tanggal' => $_POST['tanggal']
        ];

        // Ambil list ID warga yang dipilih (checkboxes)
        $selected_warga = $_POST['warga_ids'] ?? [];
        $nominal_kustoms = $_POST['nominal_kustom'] ?? [];

        if (isset($_POST['id']) && !empty($_POST['id'])) {
            // Update
            $id_program = $_POST['id'];
            $this->model->updateProgram($id_program, $data);
            $this->model->syncPeserta($id_program, $selected_warga, $nominal_kustoms); // SYNC PESERTA
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Program berhasil diperbarui.'];
        } else {
            // Create
            $id_program = $this->model->createProgram($data);

            if ($id_program) {
                $this->model->syncPeserta($id_program, $selected_warga, $nominal_kustoms);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Program baru berhasil dibuat.'];
            } else {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal membuat program.'];
            }
        }
        $this->redirect('/iuran-khusus');
    }

    public function edit($id)
    {
        $program = $this->model->findProgram($id);
        if (!$program) {
            $this->redirect('/iuran-khusus');
        }

        $allKategori = $this->kategoriModel->getAll();
        $kategoriMasuk = array_filter($allKategori, function ($k) {
            return $k['jenis_kategori'] == 'pemasukan';
        });

        $allWarga = $this->wargaModel->getAll();

        // Ambil ID peserta yang sudah ikut
        $pesertaIds = $this->model->getPesertaIds($id);
        $pesertaNominals = $this->model->getPesertaNominals($id);

        // Untuk fitur warning: Kita butuh tahu mana warga yang SUDAH bayar
        // Biar di view bisa kasih warning "Warga ini sudah bayar lho"
        $paidWarga = [];
        foreach ($pesertaIds as $wid) {
            $status = $this->model->cekStatusBayarWarga($id, $wid);
            if ($status) {
                $paidWarga[] = $wid;
            }
        }

        echo $this->twig->render('pages/iuran_khusus/form.twig', [
            'title' => 'Edit Program',
            'active_menu' => 'iuran_khusus',
            'program' => $program,
            'edit_mode' => true,
            'list_kategori' => $kategoriMasuk,
            'list_warga' => $allWarga,
            'peserta_ids' => $pesertaIds, // array [1, 5, 8]
            'paid_warga_ids' => $paidWarga, // array [1, 5] yang sudah bayar
            'peserta_nominals' => $pesertaNominals
        ]);
    }

    public function detail($id)
    {
        $program = $this->model->findProgram($id);
        if (!$program) {
            $this->redirect('/iuran-khusus');
        }

        // Ambil data peserta (semua wajib iuran beserta status pembayarannya)
        $peserta = $this->model->getLaporanPeserta($id);

        // Ambil list semua warga
        $allWarga = $this->wargaModel->getAll();

        // Ambil ID peserta yang terdaftar di program ini
        $pesertaIds = $this->model->getPesertaIds($id);
        $pesertaNominals = $this->model->getPesertaNominals($id);

        // Ambil ID warga yang SUDAH bayar (dari data $peserta yang id_pembayaran-nya tidak null)
        $paidWargaIds = [];
        foreach ($peserta as $p) {
            if ($p['id_pembayaran'] !== null) {
                $paidWargaIds[] = $p['id_warga'];
            }
        }

        // Filter: Hanya warga yang terdaftar AND BELUM bayar (untukan input baru)
        $warga = array_filter($allWarga, function($w) use ($pesertaIds, $paidWargaIds) {
            return in_array($w['id'], $pesertaIds) && !in_array($w['id'], $paidWargaIds);
        });

        // Filter: Semua warga yang terdaftar di program (untuk mode edit)
        $semuaPeserta = array_filter($allWarga, function($w) use ($pesertaIds) {
            return in_array($w['id'], $pesertaIds);
        });

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/iuran_khusus/detail.twig', [
            'title' => 'Detail Program',
            'active_menu' => 'iuran_khusus',
            'program' => $program,
            'list_peserta' => $peserta,
            'list_warga' => $warga,
            'list_semua_peserta' => $semuaPeserta,
            'paid_warga_ids' => $paidWargaIds,
            'peserta_nominals' => $pesertaNominals,
            'flash' => $flash
        ]);
    }

    // Proses Bayar Manual via Halaman Detail
    public function bayarManual()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        // Ambil Data Warga untuk nama
        $warga = $this->wargaModel->find($_POST['id_warga']);

        $data = [
            'id_program' => $_POST['id_program'],
            'id_kategori_program' => $_POST['id_kategori_program'],
            'id_warga' => $_POST['id_warga'],
            'nama_warga' => $warga['nama_warga'],
            'nama_program' => $_POST['nama_program_hidden'],
            'jumlah_bayar' => str_replace('.', '', $_POST['jumlah_bayar']),
            'tanggal_bayar' => $_POST['tanggal_bayar']
        ];

        // CHECK IF EDIT (UPDATE)
        if (isset($_POST['id_pembayaran']) && !empty($_POST['id_pembayaran'])) {
            if ($this->model->updatePembayaran($_POST['id_pembayaran'], $data)) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pembayaran berhasil diperbarui.'];
            } else {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal memperbarui pembayaran.'];
            }
        } else {
            // INSERT NEW
            if ($this->model->bayar($data)) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pembayaran berhasil dicatat.'];
            } else {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal mencatat pembayaran.'];
            }
        }

        $this->redirect('/iuran-khusus/detail/' . $data['id_program']);
    }

    // Batalkan Satu Pembayaran
    public function cancelPayment()
    {
        $id_pembayaran = $_POST['id_pembayaran'] ?? null;
        $id_program = $_POST['id_program'] ?? null;

        if ($id_pembayaran && $this->model->deletePembayaran($id_pembayaran)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pembayaran berhasil dibatalkan & dana dikembalikan.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal membatalkan pembayaran.'];
        }

        if ($id_program) {
            $this->redirect('/iuran-khusus/detail/' . $id_program);
        } else {
            $this->redirect('/iuran-khusus');
        }
    }

    // Hapus Program Total
    public function deleteProgram($id)
    {
        if ($this->model->deleteProgram($id)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Program dan seluruh data pembayarannya telah dihapus.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menghapus program.'];
        }
        $this->redirect('/iuran-khusus');
    }

    // Toggle Status
    public function status($id, $status)
    {
        // Validasi status string
        if (in_array($status, ['aktif', 'selesai'])) {
            $this->model->setStatus($id, $status);
        }
        $this->redirect('/iuran-khusus');
    }

    public function report($id)
    {
        $program = $this->model->findProgram($id);
        if (!$program) {
            $this->redirect('/iuran-khusus');
        }

        // Ambil data laporan
        $laporan_data = $this->model->getLaporanPeserta($id);

        // Ambil PENGATURAN untuk KOP SURAT
        // Bisa pakai Model Pengaturan atau query manual seperti di TransaksiController
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        echo $this->twig->render('pages/iuran_khusus/laporan.twig', [
            'p' => $settings, // setting untuk kop
            'program' => $program,
            'list_peserta' => $laporan_data,
            'now' => date('d F Y')
        ]);
    }

    public function printBill($id)
    {
        $program = $this->model->findProgram($id);
        if (!$program) {
            $this->redirect('/iuran-khusus');
        }

        // Ambil data laporan (Same data source as report, gives us all participants)
        $laporan_data = $this->model->getLaporanPeserta($id);

        // Ambil PENGATURAN untuk KOP SURAT
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        echo $this->twig->render('pages/iuran_khusus/tagihan.twig', [
            'p' => $settings,
            'program' => $program,
            'list_peserta' => $laporan_data,
            'now' => date('d F Y')
        ]);
    }
}