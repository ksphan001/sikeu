<?php
namespace App\Controllers;

use App\Models\Warga;
use App\Core\Csrf;

class WargaController extends BaseController
{
    private $wargaModel;

    public function __construct($twig)
    {
        parent::__construct($twig); // Panggil parent agar Session User jalan
        $this->wargaModel = new Warga();

        // Cek Login (Keamanan)
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }
    }

    // Halaman Utama (Daftar Warga - Paginated)
    public function index()
    {
        $status = $_GET['status'] ?? 'aktif';
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $keyword = $_GET['q'] ?? ''; // Ambil keyword
        $limit = 10; // Item per halaman

        // 1. Hitung Total Data (Filter Keyword)
        $totalWarga = $this->wargaModel->countAll($status, $keyword);

        // 2. Setup Library Paginator
        // Tambahkan &q=keyword ke URL paginasi
        $urlPattern = "?status=$status&q=$keyword&page=(:num)";
        $paginator = new \App\Core\Paginator($totalWarga, $limit, $page, $urlPattern);

        // 3. Ambil Data Sesuai Limit, Offset & Keyword
        $dataWarga = $this->wargaModel->paginate($status, $limit, $paginator->getOffset(), $keyword);

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/warga/index.twig', [
            'title' => 'Data Warga',
            'active_menu' => 'warga',
            'warga_list' => $dataWarga,
            'current_status' => $status,
            'current_keyword' => $keyword,
            'flash' => $flash,
            'total_warga' => $totalWarga,
            'pagination' => $paginator->getPaginationData()
        ]);
    }

    // Halaman Arsip (Warga Pindah)
    public function arsip()
    {
        $dataWarga = $this->wargaModel->getArsip();
        echo $this->twig->render('pages/warga/index.twig', [
            'title' => 'Arsip Warga Pindah',
            'active_menu' => 'warga',
            'warga_list' => $dataWarga,
            'is_arsip' => true // Penanda khusus tampilan
        ]);
    }

    // Halaman Form Tambah
    public function create()
    {
        echo $this->twig->render('pages/warga/form.twig', [
            'title' => 'Tambah Warga Baru',
            'active_menu' => 'warga',
            'action_url' => $_ENV['BASE_URL'] . '/warga/simpan',
            'mode' => 'tambah'
        ]);
    }

    // Proses Simpan Baru
    public function store()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Token Invalid");
        }

        // Cek apakah ada ID (jika ada = Edit/Update, jika kosong = Insert/Tambah)
        $id = $_POST['id'] ?? '';

        if (!empty($id)) {
            // Sanitize Dropdowns (ENUM/NULL)
            $data = $_POST;
            $data['jenis_kelamin'] = !empty($data['jenis_kelamin']) ? $data['jenis_kelamin'] : null;
            $data['status_perkawinan'] = !empty($data['status_perkawinan']) ? $data['status_perkawinan'] : null;

            // LOGIKA UPDATE
            if ($this->wargaModel->update($id, $data)) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Data warga berhasil diperbarui!'];
            } else {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal memperbarui data.'];
            }
        } else {
            // Sanitize Dropdowns (ENUM/NULL)
            $data = $_POST;
            $data['jenis_kelamin'] = !empty($data['jenis_kelamin']) ? $data['jenis_kelamin'] : null;
            $data['status_perkawinan'] = !empty($data['status_perkawinan']) ? $data['status_perkawinan'] : null;

            // LOGIKA CREATE
            if ($this->wargaModel->create($data)) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Warga baru berhasil ditambahkan!'];
            } else {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menambah warga.'];
            }
        }

        // Redirect kembali ke halaman index dengan query lengkap
        $page = $_POST['page'] ?? 1;
        $status = $_POST['status'] ?? 'aktif';
        $q = $_POST['q'] ?? '';

        $params = [];
        if ($status !== 'aktif') {
            $params[] = "status=" . urlencode($status);
        }
        if (!empty($q)) {
            $params[] = "q=" . urlencode($q);
        }
        if ($page > 1) {
            $params[] = "page=" . urlencode($page);
        }

        $queryStr = !empty($params) ? "?" . implode('&', $params) : "";
        $this->redirect("/warga" . $queryStr);
    }

    // Halaman Form Edit
    public function edit($id)
    {
        $warga = $this->wargaModel->find($id);

        if (!$warga) {
            $this->redirect('/warga');
        }

        echo $this->twig->render('pages/warga/form.twig', [
            'title' => 'Edit Data Warga',
            'active_menu' => 'warga',
            'warga' => $warga,
            'action_url' => $_ENV['BASE_URL'] . '/warga/update/' . $id,
            'mode' => 'edit'
        ]);
    }

    // Proses Update
    public function update($id)
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Token Invalid");
        }

        if ($this->wargaModel->update($id, $_POST)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Data warga berhasil diperbarui!'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal memperbarui data.'];
        }
        $this->redirect('/warga');
    }

    // Proses Hapus
    public function delete($id)
    {
        if ($this->wargaModel->delete($id)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Data warga dihapus permanen.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menghapus data.'];
        }
        $this->redirect('/warga');
    }

    public function cetakDaftar()
    {
        // Ambil Data Warga
        $listWarga = $this->wargaModel->getAll();

        // Ambil Pengaturan (Kop Surat)
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        echo $this->twig->render('pages/warga/cetak_daftar.twig', [
            'list_warga' => $listWarga,
            'p' => $settings,
            // Judul laporan opsional dari GET, default "DAFTAR HADIR"
            'judul_laporan' => $_GET['judul'] ?? 'DAFTAR HADIR WARGA'
        ]);
    }

    public function detail($id)
    {
        $warga = $this->wargaModel->find($id);

        if (!$warga) {
            $this->redirect('/warga');
        }

        // Ambil tahun dari parameter GET, default ke tahun sekarang
        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');

        $iuranModel = new \App\Models\Iuran();
        $transaksi = $iuranModel->getByWargaTahun($id, $tahun);

        // Hitung Tunggakan
        $tunggakan_bulan = 0;
        $total_tunggakan = 0;
        $list_menunggak = [];
        $bulan_names = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember'
        ];

        if ($warga['wajib_iuran'] == 'ya') {
            $tahun_ini = date('Y');
            $bulan_ini = date('n');

            if ($tahun < $tahun_ini) {
                $target_bulan = 12;
            } elseif ($tahun == $tahun_ini) {
                $target_bulan = $bulan_ini;
            } else {
                $target_bulan = 0;
            }

            // Proses Data Transaksi menjadi Array Assosiatif (Key: Bulan)
            // GUNAKAN HELPER BARU UNTUK AGGREGASI NOMINAL
            $transaksi_list = $iuranModel->processForCardDisplay($transaksi, $tahun);

            $paid_months = [];
            foreach ($transaksi as $t) {
                $paid_months[] = intval($t['bulan']);
            }

            // Tentukan Bulan Mulai Cek (Berdasarkan Tanggal Masuk)
            $start_month = 1;
            if (!empty($warga['tanggal_masuk'])) {
                $tm_year = date('Y', strtotime($warga['tanggal_masuk']));
                $tm_month = date('n', strtotime($warga['tanggal_masuk']));

                if ($tm_year == $tahun) {
                    $start_month = $tm_month;
                } elseif ($tm_year > $tahun) {
                    $start_month = 13; // Skip (belum masuk)
                }
            }

            // Cek bulan apa saja yang belum bayar
            for ($i = $start_month; $i <= $target_bulan; $i++) {
                if (!in_array($i, $paid_months)) {
                    $list_menunggak[] = $bulan_names[$i];
                }
            }

            $tunggakan_bulan = count($list_menunggak);
            $total_tunggakan = $tunggakan_bulan * $warga['nominal_iuran'];
        }

        // Hitung Tunggakan Iuran Khusus
        $khususModel = new \App\Models\IuranKhusus();
        $tunggakan_khusus = $khususModel->getUnpaidProgramsByWarga($id);

        // Hitung Tunggakan Denda Ronda
        $rondaModel = new \App\Models\Ronda();
        $tunggakan_denda = $rondaModel->getDendaBelumLunasByWarga($id);

        echo $this->twig->render('pages/warga/detail.twig', [
            'title' => 'Detail Warga',
            'active_menu' => 'warga',
            'warga' => $warga,
            'tahun' => $tahun,
            'transaksi' => $transaksi_list,
            'tunggakan_bulan' => $tunggakan_bulan,
            'total_tunggakan' => $total_tunggakan,
            'list_menunggak' => $list_menunggak,
            'tunggakan_khusus' => $tunggakan_khusus,
            'tunggakan_denda' => $tunggakan_denda
        ]);
    }

    public function cetakTunggakan($id)
    {
        $warga = $this->wargaModel->find($id);
        if (!$warga)
            $this->redirect('/warga');

        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');

        $iuranModel = new \App\Models\Iuran();
        $transaksi = $iuranModel->getByWargaTahun($id, $tahun);

        // Hitung Tunggakan (Logic Sama dengan Detail)
        $list_menunggak = [];
        $bulan_names = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember'
        ];

        $total_tunggakan = 0;
        if ($warga['wajib_iuran'] == 'ya') {
            $tahun_ini = date('Y');
            $bulan_ini = date('n');

            if ($tahun < $tahun_ini) {
                $target_bulan = 12;
            } elseif ($tahun == $tahun_ini) {
                $target_bulan = $bulan_ini;
            } else {
                $target_bulan = 0;
            }

            $paid_months = [];
            foreach ($transaksi as $t) {
                $paid_months[] = intval($t['bulan']);
            }

            // Tentukan Bulan Mulai Cek (Berdasarkan Tanggal Masuk)
            $start_month = 1;
            if (!empty($warga['tanggal_masuk'])) {
                $tm_year = date('Y', strtotime($warga['tanggal_masuk']));
                $tm_month = date('n', strtotime($warga['tanggal_masuk']));

                if ($tm_year == $tahun) {
                    $start_month = $tm_month;
                } elseif ($tm_year > $tahun) {
                    $start_month = 13; // Skip (belum masuk)
                }
            }

            for ($i = $start_month; $i <= $target_bulan; $i++) {
                if (!in_array($i, $paid_months)) {
                    $list_menunggak[] = $bulan_names[$i];
                }
            }
            $total_tunggakan = count($list_menunggak) * $warga['nominal_iuran'];
        }

        // Hitung Tunggakan Iuran Khusus
        $khususModel = new \App\Models\IuranKhusus();
        $tunggakan_khusus = $khususModel->getUnpaidProgramsByWarga($id);

        // Hitung Tunggakan Denda Ronda
        $rondaModel = new \App\Models\Ronda();
        $tunggakan_denda = $rondaModel->getDendaBelumLunasByWarga($id);

        // Ambil Data Kop Surat
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        echo $this->twig->render('pages/warga/cetak_tunggakan.twig', [
            'warga' => $warga,
            'tahun' => $tahun,
            'list_menunggak' => $list_menunggak,
            'total_tunggakan' => $total_tunggakan,
            'tunggakan_khusus' => $tunggakan_khusus,
            'tunggakan_denda' => $tunggakan_denda,
            'p' => $settings
        ]);
    }

    public function updateAkun($id)
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Token Invalid");
        }

        $page = $_POST['page'] ?? 1;
        $statusFilter = $_POST['status'] ?? 'aktif';
        $qFilter = $_POST['q'] ?? '';

        $redirectParams = [];
        if ($statusFilter !== 'aktif') {
            $redirectParams[] = "status=" . urlencode($statusFilter);
        }
        if (!empty($qFilter)) {
            $redirectParams[] = "q=" . urlencode($qFilter);
        }
        if ($page > 1) {
            $redirectParams[] = "page=" . urlencode($page);
        }
        $queryStr = !empty($redirectParams) ? "?" . implode('&', $redirectParams) : "";
        $redirectUrl = "/warga" . $queryStr;

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($username)) {
            $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Username tidak boleh kosong!'];
            $this->redirect($redirectUrl);
            return;
        }

        if (!preg_match('/^[a-zA-Z0-9]+$/', $username)) {
            $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Username hanya boleh berisi huruf dan angka tanpa spasi.'];
            $this->redirect($redirectUrl);
            return;
        }

        $db = \App\Core\Database::getInstance();
        $stmt = $db->prepare("SELECT COUNT(*) FROM warga WHERE username = ? AND id != ?");
        $stmt->execute([$username, $id]);
        if ($stmt->fetchColumn() > 0) {
            $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Username sudah digunakan oleh warga lain!'];
            $this->redirect($redirectUrl);
            return;
        }

        $params = [
            'username' => $username,
            'id' => $id
        ];
        $passwordSql = "";
        if (!empty($password)) {
            $passwordSql = ", password = :password";
            $params['password'] = password_hash($password, PASSWORD_DEFAULT);
        }

        $sql = "UPDATE warga SET username = :username $passwordSql WHERE id = :id";
        $stmt = $db->prepare($sql);
        
        if ($stmt->execute($params)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Akun portal warga berhasil diperbarui!'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal memperbarui akun portal warga.'];
        }

        $this->redirect($redirectUrl);
    }
}