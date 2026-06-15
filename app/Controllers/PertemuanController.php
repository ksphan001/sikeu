<?php
namespace App\Controllers;

use App\Models\Pertemuan;
use App\Models\Warga; // Butuh list warga untuk dropdown tuan rumah
use App\Core\Csrf;

class PertemuanController extends BaseController
{
    private $model;
    private $wargaModel;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }

        $this->model = new Pertemuan();
        $this->wargaModel = new Warga();
    }

    public function index()
    {
        // Pagination
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $limit = 10;

        $totalItems = $this->model->countAll();
        $paginator = new \App\Core\Paginator($totalItems, $limit, $page, "?page=(:num)");

        // Ambil data pertemuan (Paginated)
        $pertemuan = $this->model->paginate($paginator->getLimit(), $paginator->getOffset());

        // LOGIKA PERIODE LAPORAN:
        // Note: Logic ini butuh "Next Meeting" date untuk menentukan periode "H+1 Previous Meeting".
        // Karena kita mem-paginate, kita mungkin kehilangan konteks "next meeting" yang ada di page sebelumnya/berikutnya.
        // TAPI: Untuk list display, logic ini acceptable.

        $enrichedPertemuan = [];
        $count = count($pertemuan);

        for ($i = 0; $i < $count; $i++) {
            $current = $pertemuan[$i];
            $currentDate = $current['tanggal_pertemuan'];

            // Tentukan Start Date
            // Perbaikan logic: Cek item di array page ini
            if (isset($pertemuan[$i + 1])) {
                $prevDate = $pertemuan[$i + 1]['tanggal_pertemuan'];
                $startDate = date('Y-m-d', strtotime($prevDate . ' +1 day'));
            } else {
                // Jika ini item terakhir di page, kita tidak punya akses ke item berikutnya di DB.
                // Fallback: Awal bulan saja.
                $startDate = date('Y-m-01', strtotime($currentDate));
            }

            $current['report_start_date'] = $startDate;
            $current['report_end_date'] = $currentDate;

            $enrichedPertemuan[] = $current;
        }

        $warga = $this->wargaModel->getAll();

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/pertemuan/index.twig', [
            'title' => 'Agenda Pertemuan',
            'active_menu' => 'pertemuan',
            'list_pertemuan' => $enrichedPertemuan,
            'list_warga' => $warga,
            'flash' => $flash,
            'pagination' => $paginator->getPaginationData()
        ]);
    }

    public function detail($id)
    {
        $data = $this->model->find($id);
        if (!$data) {
            $this->redirect('/pertemuan');
        }

        // Ambil Data Pengaturan (Kop Surat)
        // Ambil Data Pengaturan (Kop Surat)
        $db = \App\Core\Database::getInstance();
        $stmtSetting = $db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        // Render view detail (untuk cetak/lihat notulensi lengkap)
        echo $this->twig->render('pages/pertemuan/detail.twig', [
            'title' => 'Detail Pertemuan',
            'active_menu' => 'pertemuan',
            'p' => $data,
            's' => $settings,
            'flash' => $flash
        ]);
    }

    public function saveNotulensi()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        $id = $_POST['id'] ?? null;
        $notulensi = $_POST['notulensi'] ?? '';

        if ($id && $this->model->updateNotulensi($id, $notulensi)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Notulensi berhasil disimpan.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menyimpan notulensi.'];
        }

        $this->redirect("/pertemuan/detail/$id");
    }

    public function store()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        $id = $_POST['id_pertemuan'] ?? '';

        if (!empty($id)) {
            // Update
            if ($this->model->update($id, $_POST)) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Data pertemuan diperbarui.'];
            }
        } else {
            // Create
            if ($this->model->create($_POST)) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Agenda pertemuan baru ditambahkan.'];
            }
        }
        $page = $_POST['page'] ?? 1;
        $redirectUrl = ($page > 1) ? "/pertemuan?page=$page" : "/pertemuan";
        $this->redirect($redirectUrl);
    }

    // Proses Update
    public function update($id)
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        if ($this->model->update($id, $_POST)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Data pertemuan diperbarui.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal memperbarui data.'];
        }
        
        $page = $_POST['page'] ?? 1;
        $redirectUrl = ($page > 1) ? "/pertemuan?page=$page" : "/pertemuan";
        $this->redirect($redirectUrl);
    }

    // Proses Hapus
    public function delete($id)
    {
        if ($this->model->delete($id)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Agenda pertemuan dihapus.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menghapus data.'];
        }
        $this->redirect('/pertemuan');
    }

    public function cetak($id)
    {
        $data = $this->model->find($id);
        if (!$data) {
            $this->redirect('/pertemuan');
        }

        // Ambil Data Pengaturan (Kop Surat)
        $db = \App\Core\Database::getInstance();
        $stmtSetting = $db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        echo $this->twig->render('pages/pertemuan/cetak_notulensi.twig', [
            'p' => $data,
            's' => $settings
        ]);
    }

    public function cetakUndangan($id)
    {
        $data = $this->model->find($id);
        if (!$data) {
            $this->redirect('/pertemuan');
        }

        // Ambil Data Pengaturan
        $db = \App\Core\Database::getInstance();
        $stmtSetting = $db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        echo $this->twig->render('pages/pertemuan/cetak_undangan.twig', [
            'p' => $data,
            's' => $settings
        ]);
    }

    public function cetakAbsensi($id)
    {
        $data = $this->model->find($id);
        if (!$data) {
            $this->redirect('/pertemuan');
        }

        // Ambil Data Pengaturan
        $db = \App\Core\Database::getInstance();
        $stmtSetting = $db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        // Ambil List Warga Peserta Rapat
        // Kita gunakan DB langsung atau model jika ada method custom
        // Tapi method getAll di WargaModel bisa difilter
        $stmtWarga = $db->prepare("SELECT * FROM warga WHERE status = 'aktif' AND is_peserta_rapat = '1' ORDER BY CAST(no_rumah AS UNSIGNED) ASC, nama_warga ASC");
        $stmtWarga->execute();
        $peserta = $stmtWarga->fetchAll(\PDO::FETCH_ASSOC);

        echo $this->twig->render('pages/pertemuan/cetak_absensi.twig', [
            'p' => $data,
            's' => $settings,
            'list_peserta' => $peserta
        ]);
    }
}