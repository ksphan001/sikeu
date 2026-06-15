<?php
namespace App\Controllers;

use App\Models\Transaksi;
use App\Models\Kas;
use App\Models\Kategori;
use App\Models\Warga;
use App\Core\Csrf;

class TransaksiController extends BaseController
{
    private $transaksiModel;
    private $kasModel;
    private $kategoriModel;
    private $wargaModel;
    private $kegiatanModel;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }

        $this->transaksiModel = new Transaksi();
        $this->kasModel = new Kas();
        $this->kategoriModel = new Kategori();
        $this->wargaModel = new Warga();
        $this->kegiatanModel = new \App\Models\Kegiatan();
    }

    public function index()
    {
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $limit = 10;

        // Filter Param
        $filters = [
            'bulan' => $_GET['bulan'] ?? '',
            'kategori' => $_GET['kategori'] ?? '',
            'jenis' => $_GET['jenis'] ?? ''
        ];

        $user_role = $_SESSION['user_role'] ?? '';
        if ($user_role === 'keamanan') {
            $filters['id_kas'] = 2;
        }

        $totalItems = $this->transaksiModel->countAll($filters);

        // Build Query String for Pagination (to keep filters)
        $filterQuery = http_build_query($filters);
        $baseUrl = "?page=(:num)";
        if ($filterQuery) {
            $baseUrl .= "&" . $filterQuery;
        }

        $paginator = new \App\Core\Paginator($totalItems, $limit, $page, $baseUrl);

        $transaksi = $this->transaksiModel->paginate($paginator->getLimit(), $paginator->getOffset(), $filters);

        // Data untuk Modal Form & Filter UI
        $templateModel = new \App\Models\Template();
        $dataTemplate = $templateModel->getAll();
        $dataKas = $this->kasModel->getAll();
        $dataKategori = $this->kategoriModel->getAll();
        $dataWarga = $this->wargaModel->getAll();
        $dataKegiatan = $this->kegiatanModel->getAll(); // Fetch Kegiatan

        if ($user_role === 'keamanan') {
            $dataKas = array_values(array_filter($dataKas, function($k) { return $k['id'] == 2; }));
            $dataKategori = array_values(array_filter($dataKategori, function($c) { return $c['id_kas'] == 2; }));
            $catIds = array_column($dataKategori, 'id');
            $dataTemplate = array_values(array_filter($dataTemplate, function($t) use ($catIds) { return in_array($t['id_kategori'], $catIds); }));
        }

        // Flash Message
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        $title = ($user_role === 'keamanan') ? 'Transaksi Keamanan' : 'Data Transaksi';
        $active_menu = ($user_role === 'keamanan') ? 'transaksi_keamanan' : 'transaksi';

        echo $this->twig->render('pages/transaksi/index.twig', [
            'title' => $title,
            'active_menu' => $active_menu,
            'transaksi_list' => $transaksi,
            'flash' => $flash,
            'pagination' => $paginator->getPaginationData(),
            'filters' => $filters, // Pass filter state to view
            // Data untuk form modal & dropdown filter
            'kas_list' => $dataKas,
            'kategori_list' => $dataKategori,
            'template_list' => $dataTemplate,
            'list_warga' => $dataWarga,
            'list_kegiatan' => $dataKegiatan, // Pass to View
            'action_url' => $_ENV['BASE_URL'] . '/transaksi/simpan'
        ]);
    }

    public function create()
    {
        $templateModel = new \App\Models\Template(); // Panggil model
        $dataTemplate = $templateModel->getAll();

        $dataKas = $this->kasModel->getAll();
        $dataKategori = $this->kategoriModel->getAll();

        $user_role = $_SESSION['user_role'] ?? '';
        if ($user_role === 'keamanan') {
            $dataKas = array_values(array_filter($dataKas, function($k) { return $k['id'] == 2; }));
            $dataKategori = array_values(array_filter($dataKategori, function($c) { return $c['id_kas'] == 2; }));
            $catIds = array_column($dataKategori, 'id');
            $dataTemplate = array_values(array_filter($dataTemplate, function($t) use ($catIds) { return in_array($t['id_kategori'], $catIds); }));
        }

        $title = ($user_role === 'keamanan') ? 'Catat Transaksi Keamanan' : 'Catat Transaksi Baru';
        $active_menu = ($user_role === 'keamanan') ? 'transaksi_keamanan' : 'transaksi';

        echo $this->twig->render('pages/transaksi/form.twig', [
            'title' => $title,
            'active_menu' => $active_menu,
            'kas_list' => $dataKas,
            'kategori_list' => $dataKategori,
            'template_list' => $dataTemplate, // KIRIM KE VIEW
            'action_url' => $_ENV['BASE_URL'] . '/transaksi/simpan'
        ]);
    }

    public function store()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Token Invalid");
        }

        $user_role = $_SESSION['user_role'] ?? '';
        if ($user_role === 'keamanan') {
            $_POST['id_kas'] = 2;
            $kategoriId = $_POST['id_kategori'] ?? '';
            $checkKat = $this->db->prepare("SELECT id_kas FROM kategori WHERE id = ?");
            $checkKat->execute([$kategoriId]);
            $kasId = $checkKat->fetchColumn();
            if ($kasId != 2) {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Kategori transaksi tidak valid untuk Keamanan.'];
                $this->redirect('/transaksi');
                return;
            }
        }

        // Handle File Upload (Simple Implementation)
        $path_bukti = null;
        if (isset($_FILES['bukti']) && $_FILES['bukti']['error'] == 0) {
            $uploadDir = __DIR__ . '/../../public/uploads/bukti/';
            if (!is_dir($uploadDir))
                mkdir($uploadDir, 0777, true);

            $ext = pathinfo($_FILES['bukti']['name'], PATHINFO_EXTENSION);
            $filename = uniqid() . '.' . $ext;
            if (move_uploaded_file($_FILES['bukti']['tmp_name'], $uploadDir . $filename)) {
                $path_bukti = 'uploads/bukti/' . $filename;
            }
        }

        // Merge file path into POST data
        if ($path_bukti) {
            $_POST['path_bukti'] = $path_bukti;
        }

        $id = $_POST['id'] ?? '';
        $page = $_POST['page'] ?? 1;

        if (!empty($id)) {
            if ($user_role === 'keamanan') {
                $stmt = $this->db->prepare("SELECT id_kas FROM transaksi WHERE id = ?");
                $stmt->execute([$id]);
                $kasId = $stmt->fetchColumn();
                if ($kasId != 2) {
                    $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Anda tidak memiliki hak untuk mengubah transaksi ini.'];
                    $this->redirect('/transaksi');
                    return;
                }
            }
            // UPDATE
            if ($this->transaksiModel->update($id, $_POST)) {
                // SYNC: Update pembayaran_iuran_khusus if this transaction is linked
                $stmtCheck = $this->db->prepare("SELECT id FROM pembayaran_iuran_khusus WHERE id_transaksi = ?");
                $stmtCheck->execute([$id]);
                $pikId = $stmtCheck->fetchColumn();

                if ($pikId) {
                    // Check if category still matches a special program
                    $stmtProg = $this->db->prepare("SELECT id FROM program_iuran WHERE id_kategori = ?");
                    $stmtProg->execute([$_POST['id_kategori']]);
                    if ($stmtProg->fetch()) {
                        $sqlUpd = "UPDATE pembayaran_iuran_khusus SET jumlah_bayar = :jml, tanggal_bayar = :tgl WHERE id = :id";
                        $this->db->prepare($sqlUpd)->execute([
                            'jml' => $_POST['jumlah'],
                            'tgl' => $_POST['tanggal'],
                            'id' => $pikId
                        ]);
                    } else {
                        // Category changed to non-program: Remove link
                        $this->db->prepare("DELETE FROM pembayaran_iuran_khusus WHERE id = ?")->execute([$pikId]);
                    }
                }

                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Transaksi berhasil diperbarui!'];
            } else {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal memperbarui transaksi.'];
            }
        } else {
            // CREATE
            if ($this->transaksiModel->create($_POST)) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Transaksi berhasil dicatat!'];
            } else {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menyimpan transaksi.'];
            }
        }
        $redirectUrl = ($page > 1) ? "/transaksi?page=$page" : "/transaksi";
        $this->redirect($redirectUrl);
    }

    public function delete($id)
    {
        $user_role = $_SESSION['user_role'] ?? '';
        if ($user_role === 'keamanan') {
            $stmt = $this->db->prepare("SELECT id_kas FROM transaksi WHERE id = ?");
            $stmt->execute([$id]);
            $kasId = $stmt->fetchColumn();
            if ($kasId != 2) {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Anda tidak memiliki hak untuk menghapus transaksi ini.'];
                $this->redirect('/transaksi');
                return;
            }
        }

        // 1. Cek & Hapus dari Iuran Wajib (Jika ada)
        // Kita gunakan DB instance langsung karena tidak semua Logic ada di Model
        $stmtIuran = $this->db->prepare("DELETE FROM iuran WHERE id_transaksi = ?");
        $stmtIuran->execute([$id]);

        // 2. Cek & Hapus dari Iuran Khusus (Jika ada)
        // Note: Using id_transaksi to ensure the special dues status is updated to 'unpaid'
        $stmtKhusus = $this->db->prepare("DELETE FROM pembayaran_iuran_khusus WHERE id_transaksi = ?");
        $stmtKhusus->execute([$id]);

        // 3. Hapus Transaksi Utama
        if ($this->transaksiModel->delete($id)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Transaksi (beserta data iuran terkait) berhasil dihapus.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menghapus transaksi.'];
        }
        $this->redirect('/transaksi');
    }

    public function cetakBukti($id)
    {
        // Ambil data transaksi by ID (Kita perlu query manual atau tambah method di Model)
        // Agar cepat, kita query langsung via db instance di sini atau tambahkan find() di model
        // Asumsi: Model Transaksi belum punya method find(), mari kita buat manual query joinnya

        $sql = "SELECT t.*, k.nama_kas, c.nama_kategori, w.nama_warga 
                FROM transaksi t
                JOIN kas k ON t.id_kas = k.id
                LEFT JOIN kategori c ON t.id_kategori = c.id
                LEFT JOIN iuran i ON i.id_transaksi = t.id
                LEFT JOIN warga w ON i.id_warga = w.id
                WHERE t.id = :id
                LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        $transaksi = $stmt->fetch();

        if (!$transaksi) {
            $this->redirect('/transaksi');
        }

        // Ambil Pengaturan untuk Kop Surat
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        // Cek Mode Cetak
        $mode = $settings['mode_cetak_transaksi'] ?? 'kwitansi';

        if ($mode == 'struk') {
             echo $this->twig->render('pages/transaksi/cetak_struk.twig', [
                't' => $transaksi,
                'p' => $settings
            ]);
        } else {
             // Render View Khusus Cetak (Tanpa Layout Base)
            echo $this->twig->render('pages/transaksi/cetak_bukti.twig', [
                't' => $transaksi,
            ]);
        }
    }

    // API untuk Fetch Data Struk (JSON) - Untuk Direct Print
    public function getJson($id)
    {
        header('Content-Type: application/json');

        // Logic sama dengan cetakBukti, tapi return JSON
        $sql = "SELECT t.*, k.nama_kas, c.nama_kategori, w.nama_warga 
                FROM transaksi t
                JOIN kas k ON t.id_kas = k.id
                LEFT JOIN kategori c ON t.id_kategori = c.id
                LEFT JOIN iuran i ON i.id_transaksi = t.id
                LEFT JOIN warga w ON i.id_warga = w.id
                WHERE t.id = :id
                LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        $transaksi = $stmt->fetch();

        if (!$transaksi) {
            echo json_encode(['status' => 'error', 'msg' => 'Transaksi tidak ditemukan']);
            return;
        }
        
        // Settings
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        echo json_encode(['status' => 'success', 'data' => $transaksi, 'settings' => $settings]);
    }

    public function bukti()
    {
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $limit = 18; // Increased limit for smaller thumbnails

        // Count items with proof
        $sqlCount = "SELECT COUNT(*) FROM transaksi WHERE path_bukti IS NOT NULL AND path_bukti != ''";
        $totalItems = $this->db->query($sqlCount)->fetchColumn();

        $paginator = new \App\Core\Paginator($totalItems, $limit, $page, "?page=(:num)");

        // Fetch items
        $offset = $paginator->getOffset();
        $sql = "SELECT t.*, k.nama_kategori 
                FROM transaksi t
                LEFT JOIN kategori k ON t.id_kategori = k.id
                WHERE t.path_bukti IS NOT NULL AND t.path_bukti != ''
                ORDER BY t.tanggal DESC, t.id DESC
                LIMIT $limit OFFSET $offset";
        
        $stmt = $this->db->query($sql);
        $data = $stmt->fetchAll();

        echo $this->twig->render('pages/transaksi/manajemen_bukti.twig', [
            'title' => 'Galeri Bukti Transaksi',
            'active_menu' => 'bukti_upload',
            'list_bukti' => $data,
            'pagination' => $paginator->getPaginationData()
        ]);
    }

    public function hapusBukti($id)
    {
        header('Content-Type: application/json');
        
        $stmt = $this->db->prepare("SELECT path_bukti FROM transaksi WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        if (!$row || empty($row['path_bukti'])) {
            echo json_encode(['status' => 'error', 'message' => 'Bukti tidak ditemukan']);
            return;
        }

        $filePath = __DIR__ . '/../../public/' . $row['path_bukti'];
        if (file_exists($filePath)) {
            unlink($filePath);
        }

        $update = $this->db->prepare("UPDATE transaksi SET path_bukti = NULL WHERE id = :id");
        if ($update->execute(['id' => $id])) {
            echo json_encode(['status' => 'success', 'message' => 'Bukti berhasil dihapus']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Gagal mengupdate database']);
        }
    }

    public function gantiBukti($id)
    {
        header('Content-Type: application/json');

        if (!isset($_FILES['bukti']) || $_FILES['bukti']['error'] != 0) {
            echo json_encode(['status' => 'error', 'message' => 'Tidak ada file yang diupload']);
            return;
        }

        // Get Old File
        $stmt = $this->db->prepare("SELECT path_bukti FROM transaksi WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        $uploadDir = __DIR__ . '/../../public/uploads/bukti/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $ext = pathinfo($_FILES['bukti']['name'], PATHINFO_EXTENSION);
        $allowed = ['jpg', 'jpeg', 'png', 'pdf'];
        if (!in_array(strtolower($ext), $allowed)) {
            echo json_encode(['status' => 'error', 'message' => 'Format file tidak didukung']);
            return;
        }

        $filename = uniqid() . '.' . $ext;
        if (move_uploaded_file($_FILES['bukti']['tmp_name'], $uploadDir . $filename)) {
            $newPath = 'uploads/bukti/' . $filename;
            
            // Delete Old File
            if ($row && !empty($row['path_bukti'])) {
                $oldPath = __DIR__ . '/../../public/' . $row['path_bukti'];
                if (file_exists($oldPath)) unlink($oldPath);
            }

            // Update DB
            $update = $this->db->prepare("UPDATE transaksi SET path_bukti = :path WHERE id = :id");
            if ($update->execute(['path' => $newPath, 'id' => $id])) {
                echo json_encode(['status' => 'success', 'message' => 'Bukti berhasil diganti']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Gagal simpan ke database']);
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Gagal upload file']);
        }
    }
}