<?php
namespace App\Controllers;

use App\Models\Warga;
use App\Models\Iuran;
use App\Models\IuranKhusus;
use App\Models\Ronda;
use App\Models\Pertemuan;
use App\Core\Csrf;

class PortalWargaController extends BaseController
{
    private $wargaModel;

    public function __construct($twig)
    {
        parent::__construct($twig);
        $this->wargaModel = new Warga();
        
        // Cek jika warga sudah login untuk inject global variabel ke Twig
        if (isset($_SESSION['warga_id'])) {
            $warga = $this->wargaModel->find($_SESSION['warga_id']);
            $this->twig->addGlobal('warga_user', $warga);
        }
    }

    // Auth Middleware untuk halaman terproteksi
    private function authCheck()
    {
        if (!isset($_SESSION['warga_id'])) {
            $this->redirect('/portal');
        }
    }

    // Halaman Login Warga
    public function login()
    {
        if (isset($_SESSION['warga_id'])) {
            return $this->redirect('/portal/dashboard');
        }

        $error = $_SESSION['error'] ?? null;
        unset($_SESSION['error']);

        echo $this->twig->render('portal/login.twig', [
            'title' => 'Login Portal Warga',
            'error' => $error
        ]);
    }

    // Proses Login Warga
    public function processLogin()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Token Invalid. Silakan muat ulang halaman.");
        }

        $identifier = trim($_POST['username'] ?? ''); // NIK atau No. HP atau Nama
        $password = $_POST['password'] ?? '';

        // Cari warga berdasarkan Username, NIK, atau No HP
        $stmt = $this->db->prepare("SELECT * FROM warga WHERE (username = :id OR nik = :id OR no_hp = :id) AND status = 'aktif' LIMIT 1");
        $stmt->execute(['id' => $identifier]);
        $warga = $stmt->fetch();

        if ($warga && password_verify($password, $warga['password'])) {
            // Login Sukses
            session_regenerate_id(true);
            $_SESSION['warga_id'] = $warga['id'];
            $_SESSION['warga_nama'] = $warga['nama_warga'];
            $_SESSION['warga_nik'] = $warga['nik'];
            return $this->redirect('/portal/dashboard');
        } else {
            $_SESSION['error'] = "Kredensial salah atau warga tidak aktif!";
            return $this->redirect('/portal');
        }
    }

    // Logout Warga
    public function logout()
    {
        unset($_SESSION['warga_id']);
        unset($_SESSION['warga_nama']);
        unset($_SESSION['warga_nik']);
        return $this->redirect('/portal');
    }

    // Dashboard Portal Warga
    public function index()
    {
        $this->authCheck();
        $wargaId = $_SESSION['warga_id'];

        $warga = $this->wargaModel->find($wargaId);

        // Ambil Data Ronda Warga Ini
        $rondaModel = new Ronda();
        $jadwalRonda = $this->db->prepare("SELECT hari FROM ronda_jadwal WHERE id_warga = ?");
        $jadwalRonda->execute([$wargaId]);
        $hariRonda = $jadwalRonda->fetchAll(\PDO::FETCH_COLUMN);

        // Hitung Keuangan (Tunggakan & History Singkat)
        $tahun = date('Y');
        $iuranModel = new Iuran();
        $transaksi = $iuranModel->getByWargaTahun($wargaId, $tahun);
        
        $tunggakan_bulan = 0;
        $total_tunggakan = 0;
        $list_menunggak = [];
        $bulan_names = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
            7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];

        if ($warga['wajib_iuran'] == 'ya') {
            $bulan_ini = date('n');
            $paid_months = [];
            foreach ($transaksi as $t) {
                $paid_months[] = intval($t['bulan']);
            }

            $start_month = 1;
            if (!empty($warga['tanggal_masuk'])) {
                $tm_year = date('Y', strtotime($warga['tanggal_masuk']));
                $tm_month = date('n', strtotime($warga['tanggal_masuk']));
                if ($tm_year == $tahun) {
                    $start_month = $tm_month;
                } elseif ($tm_year > $tahun) {
                    $start_month = 13;
                }
            }

            for ($i = $start_month; $i <= $bulan_ini; $i++) {
                if (!in_array($i, $paid_months)) {
                    $list_menunggak[] = $bulan_names[$i];
                }
            }
            $tunggakan_bulan = count($list_menunggak);
            $total_tunggakan = $tunggakan_bulan * $warga['nominal_iuran'];
        }

        // Tunggakan Iuran Khusus
        $khususModel = new IuranKhusus();
        $tunggakan_khusus = $khususModel->getUnpaidProgramsByWarga($wargaId);
        $total_tunggakan_khusus = 0;
        foreach ($tunggakan_khusus as $k) {
            $total_tunggakan_khusus += intval($k['nominal_per_warga']);
        }

        // Tunggakan Denda Ronda
        $tunggakan_denda = $rondaModel->getDendaBelumLunasByWarga($wargaId);
        $total_tunggakan_denda = 0;
        foreach ($tunggakan_denda as $d) {
            $total_tunggakan_denda += intval($d['nominal']);
        }

        // Grand Total Tagihan
        $grand_total_tagihan = $total_tunggakan + $total_tunggakan_khusus + $total_tunggakan_denda;

        // Ambil Data Saldo Kas RT
        $id_kas = 1;
        $stmtKas = $this->db->prepare("SELECT saldo_awal FROM kas WHERE id = ?");
        $stmtKas->execute([$id_kas]);
        $saldoAwal = $stmtKas->fetch()['saldo_awal'] ?? 0;

        $stmtMasuk = $this->db->prepare("SELECT SUM(jumlah) as total FROM transaksi WHERE id_kas = ? AND jenis = 'debit'");
        $stmtMasuk->execute([$id_kas]);
        $totalMasuk = $stmtMasuk->fetch()['total'] ?? 0;

        $stmtKeluar = $this->db->prepare("SELECT SUM(jumlah) as total FROM transaksi WHERE id_kas = ? AND jenis = 'kredit'");
        $stmtKeluar->execute([$id_kas]);
        $totalKeluar = $stmtKeluar->fetch()['total'] ?? 0;

        $saldoKas = $saldoAwal + $totalMasuk - $totalKeluar;

        // Ambil Jumlah Warga Aktif
        $stmtWargaCount = $this->db->query("SELECT COUNT(*) as total FROM warga WHERE status='aktif'");
        $totalWargaActive = $stmtWargaCount->fetch()['total'] ?? 0;

        // Ambil Pertemuan Mendatang (Upcoming)
        $pertemuanModel = new Pertemuan();
        $pertemuanTerbaru = $this->db->query("SELECT p.*, w.nama_warga 
                                              FROM pertemuan p 
                                              LEFT JOIN warga w ON p.id_warga_tuan_rumah = w.id 
                                              WHERE p.tanggal_pertemuan >= CURDATE() 
                                              ORDER BY p.tanggal_pertemuan ASC LIMIT 3")->fetchAll();

        echo $this->twig->render('portal/dashboard.twig', [
            'title' => 'Dashboard Warga',
            'warga' => $warga,
            'hari_ronda' => $hariRonda,
            'tunggakan_bulan' => $tunggakan_bulan,
            'total_tunggakan' => $total_tunggakan,
            'total_tunggakan_khusus' => $total_tunggakan_khusus,
            'total_tunggakan_denda' => $total_tunggakan_denda,
            'grand_total_tagihan' => $grand_total_tagihan,
            'list_menunggak' => $list_menunggak,
            'pertemuan_terbaru' => $pertemuanTerbaru,
            'saldo_kas' => $saldoKas,
            'total_warga' => $totalWargaActive,
            'active_menu' => 'dashboard'
        ]);
    }

    // Detail Iuran Warga
    public function iuran()
    {
        $this->authCheck();
        $wargaId = $_SESSION['warga_id'];
        $warga = $this->wargaModel->find($wargaId);
        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');

        $iuranModel = new Iuran();
        $transaksi = $iuranModel->getByWargaTahun($wargaId, $tahun);
        $transaksi_list = $iuranModel->processForCardDisplay($transaksi, $tahun);

        // Iuran Khusus
        $khususModel = new IuranKhusus();
        $tunggakan_khusus = $khususModel->getUnpaidProgramsByWarga($wargaId);

        // Ambil denda ronda
        $rondaModel = new Ronda();
        $tunggakan_denda = $rondaModel->getDendaBelumLunasByWarga($wargaId);

        // Ambil riwayat transaksi khusus / iuran program yang telah dibayar pada tahun terpilih
        $riwayatKhusus = $this->db->prepare("
            SELECT pik.*, pi.nama_program 
            FROM pembayaran_iuran_khusus pik
            JOIN program_iuran pi ON pik.id_program = pi.id
            WHERE pik.id_warga = ? AND YEAR(pik.tanggal_bayar) = ?
            ORDER BY pik.tanggal_bayar DESC
        ");
        $riwayatKhusus->execute([$wargaId, $tahun]);
        $riwayat_khusus_list = $riwayatKhusus->fetchAll();

        // Ambil denda ronda yang lunas (riwayat denda lunas) pada tahun terpilih
        $stmtDendaLunas = $this->db->prepare("
            SELECT dj.*, COALESCE(t.tanggal, dj.tanggal) as tanggal_bayar, COALESCE(t.jumlah, dj.nominal) as jumlah_bayar
            FROM denda_jaga dj
            LEFT JOIN transaksi t ON dj.id_transaksi = t.id
            WHERE dj.id_warga = ? AND dj.status = 'lunas' AND YEAR(COALESCE(t.tanggal, dj.tanggal)) = ?
            ORDER BY dj.tanggal DESC
        ");
        $stmtDendaLunas->execute([$wargaId, $tahun]);
        $riwayat_denda_lunas = $stmtDendaLunas->fetchAll();

        // Hitung Tunggakan Rutin Bulanan secara konsisten dengan WargaController#detail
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

        echo $this->twig->render('portal/iuran.twig', [
            'title' => 'Riwayat & Keuangan Mandiri',
            'warga' => $warga,
            'tahun' => $tahun,
            'transaksi' => $transaksi_list,
            'tunggakan_khusus' => $tunggakan_khusus,
            'tunggakan_denda' => $tunggakan_denda,
            'riwayat_khusus' => $riwayat_khusus_list,
            'riwayat_denda_lunas' => $riwayat_denda_lunas,
            'tunggakan_bulan' => $tunggakan_bulan,
            'total_tunggakan' => $total_tunggakan,
            'list_menunggak' => $list_menunggak,
            'active_menu' => 'iuran'
        ]);
    }

    // Cetak Surat Tagihan Warga via Portal (Aman & Terautorisasi)
    public function cetakTunggakan()
    {
        $this->authCheck();
        $wargaId = $_SESSION['warga_id'];
        $warga = $this->wargaModel->find($wargaId);
        if (!$warga) {
            $this->redirect('/portal');
        }

        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');

        $iuranModel = new \App\Models\Iuran();
        $transaksi = $iuranModel->getByWargaTahun($wargaId, $tahun);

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
        $tunggakan_khusus = $khususModel->getUnpaidProgramsByWarga($wargaId);

        // Hitung Tunggakan Denda Ronda
        $rondaModel = new \App\Models\Ronda();
        $tunggakan_denda = $rondaModel->getDendaBelumLunasByWarga($wargaId);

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

    // Detail Jadwal & Absen Ronda Warga
    public function ronda()
    {
        $this->authCheck();
        $wargaId = $_SESSION['warga_id'];
        $warga = $this->wargaModel->find($wargaId);

        $rondaModel = new Ronda();
        $jadwalRonda = $rondaModel->getJadwal();
        
        // Filter jadwal ronda khusus untuk warga ini
        $myJadwal = $this->db->prepare("SELECT hari FROM ronda_jadwal WHERE id_warga = ?");
        $myJadwal->execute([$wargaId]);
        $myHari = $myJadwal->fetchAll(\PDO::FETCH_COLUMN);

        // Ambil riwayat absen warga ini
        $stmtAbsen = $this->db->prepare("SELECT * FROM ronda_absen WHERE id_warga = ? ORDER BY tanggal DESC LIMIT 20");
        $stmtAbsen->execute([$wargaId]);
        $riwayatAbsen = $stmtAbsen->fetchAll();

        // Ambil denda ronda (baik belum bayar / lunas)
        $stmtDenda = $this->db->prepare("SELECT * FROM denda_jaga WHERE id_warga = ? ORDER BY tanggal DESC");
        $stmtDenda->execute([$wargaId]);
        $riwayatDenda = $stmtDenda->fetchAll();

        echo $this->twig->render('portal/ronda.twig', [
            'title' => 'Jadwal & Absensi Ronda',
            'warga' => $warga,
            'my_hari' => $myHari,
            'jadwal_ronda' => $jadwalRonda,
            'riwayat_absen' => $riwayatAbsen,
            'riwayat_denda' => $riwayatDenda,
            'active_menu' => 'ronda'
        ]);
    }

    // Detail Agenda Pertemuan Warga
    public function pertemuan()
    {
        $this->authCheck();
        
        $pertemuanModel = new Pertemuan();
        $pertemuan = $pertemuanModel->getAll();

        echo $this->twig->render('portal/pertemuan.twig', [
            'title' => 'Jadwal Rapat & Pengumuman',
            'pertemuan' => $pertemuan,
            'active_menu' => 'pertemuan'
        ]);
    }

    // Halaman Profil Warga (Data Lengkap, Ganti Password, & Logout)
    public function profil()
    {
        $this->authCheck();
        $wargaId = $_SESSION['warga_id'];
        $warga = $this->wargaModel->find($wargaId);

        $error = $_SESSION['error'] ?? null;
        $success = $_SESSION['success'] ?? null;
        unset($_SESSION['error'], $_SESSION['success']);

        echo $this->twig->render('portal/profil.twig', [
            'title' => 'Profil Saya',
            'warga' => $warga,
            'error' => $error,
            'success' => $success,
            'active_menu' => 'profil'
        ]);
    }

    // Tampilan Form Ganti Password (Legacy redirect ke Profil)
    public function changePassword()
    {
        return $this->redirect('/portal/profil');
    }

    // Proses Update Password Warga
    public function updatePassword()
    {
        $this->authCheck();
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Token Invalid");
        }

        $oldPassword = $_POST['old_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        $wargaId = $_SESSION['warga_id'];
        $warga = $this->wargaModel->find($wargaId);

        if (!password_verify($oldPassword, $warga['password'])) {
            $_SESSION['error'] = "Password lama Anda tidak sesuai!";
            return $this->redirect('/portal/profil');
        }

        if ($newPassword !== $confirmPassword) {
            $_SESSION['error'] = "Konfirmasi password baru tidak cocok!";
            return $this->redirect('/portal/profil');
        }

        if (strlen($newPassword) < 5) {
            $_SESSION['error'] = "Password baru minimal harus 5 karakter!";
            return $this->redirect('/portal/profil');
        }

        $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare("UPDATE warga SET password = ? WHERE id = ?");
        $stmt->execute([$hashed, $wargaId]);

        $_SESSION['success'] = "Password berhasil diperbarui!";
        return $this->redirect('/portal/profil');
    }
}
