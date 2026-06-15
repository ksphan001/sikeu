<?php
namespace App\Controllers;

use App\Models\Ronda;
use App\Models\Warga;
use App\Core\Csrf;

class KeamananController extends BaseController
{
    private $rondaModel;
    private $wargaModel;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }
        $this->rondaModel = new Ronda();
        $this->wargaModel = new Warga();
    }

    // --- DASHBOARD KEAMANAN ---
    public function index()
    {
        $saldoKas = $this->rondaModel->getSaldoKasKeamanan();
        $totalTunggakanDenda = $this->rondaModel->countDendaBelumLunasGlobal();
        
        // Ambil jadwal hari ini
        $hari_ini = $this->getHariIndo(date('N'));
        $jadwalHariIni = $this->rondaModel->getJadwalByHari($hari_ini);
        
        // Ambil nama-nama warga yang jaga malam ini
        $wargaJaga = [];
        if (!empty($jadwalHariIni)) {
            $allWarga = $this->wargaModel->getAll();
            foreach ($allWarga as $w) {
                if (in_array($w['id'], $jadwalHariIni)) {
                    $wargaJaga[] = $w;
                }
            }
        }

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        $pengaturan = new \App\Models\Pengaturan();
        $settings = $pengaturan->getAll();
        $nominalDenda = $settings['nominal_denda_jaga'] ?? 50000;

        echo $this->twig->render('pages/keamanan/dashboard.twig', [
            'title' => 'Dashboard Keamanan',
            'active_menu' => 'dashboard_keamanan',
            'saldo_kas' => $saldoKas,
            'total_tunggakan_denda' => $totalTunggakanDenda,
            'hari_ini' => $hari_ini,
            'warga_jaga' => $wargaJaga,
            'nominal_denda' => $nominalDenda,
            'flash' => $flash
        ]);
    }

    // --- JADWAL RONDA ---
    public function jadwal()
    {
        $allWarga = $this->wargaModel->getAll('aktif', false, true);
        
        // Group jadwal by Hari
        $jadwalRaw = $this->rondaModel->getJadwal();
        $jadwal = [
            'Senin' => [], 'Selasa' => [], 'Rabu' => [], 'Kamis' => [], 
            'Jumat' => [], 'Sabtu' => [], 'Minggu' => []
        ];
        
        foreach ($jadwalRaw as $j) {
            $jadwal[$j['hari']][] = $j;
        }

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/keamanan/jadwal.twig', [
            'title' => 'Jadwal Ronda',
            'active_menu' => 'jadwal_ronda',
            'list_warga' => $allWarga,
            'jadwal' => $jadwal,
            'flash' => $flash
        ]);
    }

    public function saveJadwal()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        $hari = $_POST['hari'] ?? '';
        $warga_ids = $_POST['warga_ids'] ?? [];

        if (empty($hari)) {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Hari tidak valid.'];
            $this->redirect('/keamanan/jadwal');
            return;
        }

        $this->rondaModel->saveJadwal($hari, $warga_ids);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Jadwal ronda ' . $hari . ' berhasil disimpan.'];
        $this->redirect('/keamanan/jadwal');
    }

    // --- ABSENSI RONDA ---
    public function absensi()
    {
        $tanggal = $_GET['tanggal'] ?? date('Y-m-d');
        $listAbsensi = $this->rondaModel->getAbsensi($tanggal);

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        $pengaturan = new \App\Models\Pengaturan();
        $settings = $pengaturan->getAll();
        $nominalDenda = $settings['nominal_denda_jaga'] ?? 50000;

        echo $this->twig->render('pages/keamanan/absensi.twig', [
            'title' => 'Absensi Ronda',
            'active_menu' => 'absensi_ronda',
            'tanggal' => $tanggal,
            'list_absensi' => $listAbsensi,
            'nominal_denda' => $nominalDenda,
            'flash' => $flash
        ]);
    }

    public function saveAbsensi()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
        $kehadiran = $_POST['status'] ?? []; // Array [id_warga => status]

        if (empty($kehadiran)) {
            $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Tidak ada data absensi untuk disimpan.'];
            $this->redirect('/keamanan/absensi?tanggal=' . $tanggal);
            return;
        }

        $this->rondaModel->saveAbsensi($tanggal, $kehadiran);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Absensi ronda tanggal ' . date('d/m/Y', strtotime($tanggal)) . ' berhasil disimpan. Warga mangkir otomatis dikenakan denda.'];
        $this->redirect('/keamanan/absensi?tanggal=' . $tanggal);
    }

    // --- DAFTAR DENDA JAGA ---
    public function denda()
    {
        $listDenda = $this->rondaModel->getDaftarDendaGrouped();
        $allWarga = $this->wargaModel->getAll('aktif', false, true);

        $db = \App\Core\Database::getInstance();
        $stmtSchedules = $db->query("SELECT id_warga, hari FROM ronda_jadwal");
        $schedules = $stmtSchedules->fetchAll(\PDO::FETCH_GROUP|\PDO::FETCH_COLUMN);

        $pengaturan = new \App\Models\Pengaturan();
        $settings = $pengaturan->getAll();
        $nominalDenda = $settings['nominal_denda_jaga'] ?? 50000;

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/keamanan/denda.twig', [
            'title' => 'Tunggakan Denda Ronda',
            'active_menu' => 'denda_jaga',
            'list_denda' => $listDenda,
            'list_warga' => $allWarga,
            'nominal_denda' => $nominalDenda,
            'warga_schedules' => $schedules,
            'flash' => $flash
        ]);
    }

    public function dendaDetail($warga_id)
    {
        $warga = $this->wargaModel->find($warga_id);
        if (!$warga) {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Data warga tidak ditemukan.'];
            $this->redirect('/keamanan/denda');
            return;
        }

        $listDenda = $this->rondaModel->getDetailDendaByWarga($warga_id);

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/keamanan/denda_detail.twig', [
            'title' => 'Detail Denda Ronda',
            'active_menu' => 'denda_jaga',
            'warga' => $warga,
            'list_denda' => $listDenda,
            'flash' => $flash
        ]);
    }

    public function saveDendaSetting()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        $nominal = intval($_POST['nominal_denda'] ?? 50000);
        
        $pengaturan = new \App\Models\Pengaturan();
        $pengaturan->update('nominal_denda_jaga', $nominal);

        // Update nominal denda yang belum dibayar agar ikut menyesuaikan
        $stmt = $this->db->prepare("UPDATE denda_jaga SET nominal = ? WHERE status = 'belum_bayar'");
        $stmt->execute([$nominal]);

        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Nominal denda ronda berhasil diperbarui menjadi Rp ' . number_format($nominal, 0, ',', '.') . ' (tunggakan belum bayar otomatis disesuaikan)'];
        $this->redirect('/keamanan/denda');
    }

    public function saveDendaMasal()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        $bulan = intval($_POST['bulan'] ?? date('m'));
        $tahun = intval($_POST['tahun'] ?? date('Y'));
        $mangkirList = $_POST['mangkir'] ?? []; // Array [id_warga => jumlah_mangkir]
        $mangkirTanggal = $_POST['mangkir_tanggal'] ?? []; // Array [id_warga => [tanggal1, tanggal2, ...]]
        
        $pengaturan = new \App\Models\Pengaturan();
        $settings = $pengaturan->getAll();
        $nominal = $settings['nominal_denda_jaga'] ?? 50000;

        $count = 0;
        $this->db->beginTransaction();
        try {
            foreach ($mangkirList as $id_warga => $jumlah) {
                $jumlah = intval($jumlah);

                // Dapatkan semua tanggal denda belum_bayar lama untuk warga ini pada bulan/tahun ini
                $stmtOldDates = $this->db->prepare("
                    SELECT tanggal FROM denda_jaga 
                    WHERE id_warga = ? 
                      AND MONTH(tanggal) = ? 
                      AND YEAR(tanggal) = ? 
                      AND status = 'belum_bayar'
                ");
                $stmtOldDates->execute([$id_warga, $bulan, $tahun]);
                $oldDates = $stmtOldDates->fetchAll(\PDO::FETCH_COLUMN);

                if (!empty($oldDates)) {
                    // Hapus denda lama tersebut
                    $stmtDelDenda = $this->db->prepare("
                        DELETE FROM denda_jaga 
                        WHERE id_warga = ? 
                          AND tanggal IN (" . implode(',', array_fill(0, count($oldDates), '?')) . ") 
                          AND status = 'belum_bayar'
                    ");
                    $stmtDelDenda->execute(array_merge([$id_warga], $oldDates));

                    // Kembalikan status absen lama pada tanggal-tanggal tersebut menjadi 'Hadir'
                    $stmtResetAbsen = $this->db->prepare("
                        UPDATE ronda_absen SET status = 'Hadir' 
                        WHERE id_warga = ? 
                          AND tanggal IN (" . implode(',', array_fill(0, count($oldDates), '?')) . ")
                    ");
                    $stmtResetAbsen->execute(array_merge([$id_warga], $oldDates));
                }

                // Jika mangkir baru > 0, masukkan yang baru
                if ($jumlah > 0) {
                    // Cek jika ada tanggal spesifik yang dipilih
                    $targetDates = $mangkirTanggal[$id_warga] ?? [];

                    if (empty($targetDates)) {
                        // Dapatkan hari jadwal warga
                        $stmtDays = $this->db->prepare("SELECT hari FROM ronda_jadwal WHERE id_warga = ?");
                        $stmtDays->execute([$id_warga]);
                        $scheduledDays = $stmtDays->fetchAll(\PDO::FETCH_COLUMN);

                        // Dapatkan seluruh tanggal di bulan/tahun tersebut yang cocok dengan hari jadwal
                        if (!empty($scheduledDays)) {
                            foreach ($scheduledDays as $hariNama) {
                                $datesForDay = $this->getDatesForDayOfWeek($hariNama, $bulan, $tahun);
                                foreach ($datesForDay as $d) {
                                    $targetDates[] = "$tahun-" . str_pad($bulan, 2, '0', STR_PAD_LEFT) . "-" . str_pad($d, 2, '0', STR_PAD_LEFT);
                                }
                            }
                            sort($targetDates);
                        }
                    }

                    for ($i = 1; $i <= $jumlah; $i++) {
                        // Tentukan tanggal denda
                        if (!empty($targetDates) && isset($targetDates[$i - 1])) {
                            $tanggal = $targetDates[$i - 1];
                        } else {
                            // Fallback jika tidak ada jadwal atau jumlah mangkir melebihi jumlah hari jadwal di bulan tersebut
                            $day = str_pad($i, 2, '0', STR_PAD_LEFT);
                            $tanggal = "$tahun-" . str_pad($bulan, 2, '0', STR_PAD_LEFT) . "-$day";
                        }

                        // Catat ke denda_jaga
                        $stmt = $this->db->prepare("INSERT INTO denda_jaga (id_warga, tanggal, nominal, status) VALUES (?, ?, ?, 'belum_bayar')");
                        $stmt->execute([$id_warga, $tanggal, $nominal]);

                        // Catat ke ronda_absen untuk kesinkronan
                        $stmtAbsen = $this->db->prepare("INSERT INTO ronda_absen (tanggal, id_warga, status) VALUES (?, ?, 'Mangkir') ON DUPLICATE KEY UPDATE status = 'Mangkir'");
                        $stmtAbsen->execute([$tanggal, $id_warga]);

                        $count++;
                    }
                }
            }
            $this->db->commit();
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "Berhasil mencatat $count denda ronda masal secara bulanan."];
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal mencatat denda masal: ' . $e->getMessage()];
        }

        $this->redirect('/keamanan/denda');
    }

    public function cetakAbsensiBulanan()
    {
        $bulan = isset($_GET['bulan']) ? intval($_GET['bulan']) : intval(date('m'));
        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : intval(date('Y'));

        // Group jadwal by Hari (wajib_jaga = 'ya')
        $jadwalRaw = $this->rondaModel->getJadwal();
        $jadwal = [
            'Senin' => [], 'Selasa' => [], 'Rabu' => [], 'Kamis' => [], 
            'Jumat' => [], 'Sabtu' => [], 'Minggu' => []
        ];
        
        // Filter only active and wajib_jaga warga
        $listWarga = $this->wargaModel->getAll('aktif', false, true);
        $wajibJagaIds = array_column($listWarga, 'id');

        foreach ($jadwalRaw as $j) {
            if (in_array($j['id_warga'], $wajibJagaIds)) {
                $jadwal[$j['hari']][] = $j;
            }
        }

        // Dapatkan nama bulan Indonesia
        $bulanList = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        $bulanNama = $bulanList[$bulan] ?? 'Januari';

        // Hitung tanggal untuk masing-masing hari dalam sebulan
        $tanggalHari = [];
        $hariNamaList = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        foreach ($hariNamaList as $hariNama) {
            $tanggalHari[$hariNama] = $this->getDatesForDayOfWeek($hariNama, $bulan, $tahun);
        }

        $pengaturan = new \App\Models\Pengaturan();
        $settings = $pengaturan->getAll();

        echo $this->twig->render('pages/keamanan/cetak_absensi_bulanan.twig', [
            'title' => 'Cetak Absensi Ronda Manual',
            'bulan_nama' => $bulanNama,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'jadwal' => $jadwal,
            'tanggal_hari' => $tanggalHari,
            'nama_rt' => $settings['nama_rt'] ?? ''
        ]);
    }

    private function getDatesForDayOfWeek($hariNama, $month, $year)
    {
        $dayMap = [
            'Senin' => 'Monday',
            'Selasa' => 'Tuesday',
            'Rabu' => 'Wednesday',
            'Kamis' => 'Thursday',
            'Jumat' => 'Friday',
            'Sabtu' => 'Saturday',
            'Minggu' => 'Sunday'
        ];
        $englishDay = $dayMap[$hariNama] ?? 'Monday';
        $dates = [];

        $startDate = new \DateTime("$year-$month-01");
        $endDate = new \DateTime("$year-$month-01");
        $endDate->modify('last day of this month');

        $interval = new \DateInterval('P1D');
        $period = new \DatePeriod($startDate, $interval, $endDate->modify('+1 day'));

        foreach ($period as $date) {
            if ($date->format('l') === $englishDay) {
                $dates[] = $date->format('j');
            }
        }
        return $dates;
    }

    // Helper hari Indonesia
    private function getHariIndo($num)
    {
        $hari = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu'
        ];
        return $hari[$num] ?? 'Senin';
    }

    public function hapusDenda($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM denda_jaga WHERE id = ?");
        $stmt->execute([$id]);
        $denda = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$denda) {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Denda tidak ditemukan.'];
            $this->redirect('/keamanan/denda');
            return;
        }

        if ($denda['status'] === 'lunas') {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Denda yang sudah lunas tidak dapat dihapus/dibatalkan.'];
            $this->redirect('/keamanan/denda/detail/' . $denda['id_warga']);
            return;
        }

        $this->db->beginTransaction();
        try {
            // Hapus denda_jaga
            $stmtDel = $this->db->prepare("DELETE FROM denda_jaga WHERE id = ?");
            $stmtDel->execute([$id]);

            // Hapus ronda_absen (kembalikan agar tidak dianggap mangkir)
            $stmtDelAbsen = $this->db->prepare("DELETE FROM ronda_absen WHERE tanggal = ? AND id_warga = ?");
            $stmtDelAbsen->execute([$denda['tanggal'], $denda['id_warga']]);

            $this->db->commit();
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Denda ronda berhasil dihapus/dibatalkan.'];
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menghapus denda: ' . $e->getMessage()];
        }

        $this->redirect('/keamanan/denda/detail/' . $denda['id_warga']);
    }
}
