<?php
namespace App\Controllers;

use App\Models\Laporan; // Kita butuh model ini untuk query data chart

use App\Models\Pertemuan; // Added for Agenda Period
use App\Models\IuranKhusus; // Added for Special Dues

class DashboardController extends BaseController
{
    public function index()
    {
        if (!isset($_SESSION['user_id'])) {
            return $this->redirect('/');
        }

        if (isset($_SESSION['user_role']) && $_SESSION['user_role'] == 'keamanan') {
            return $this->redirect('/keamanan');
        }

        // 1. Statistik Warga
        $stmtWarga = $this->db->query("SELECT COUNT(*) as total FROM warga WHERE status='aktif'");
        $totalWarga = $stmtWarga->fetch()['total'];

        // 2. Saldo Kas Utama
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

        $saldoAkhir = $saldoAwal + $totalMasuk - $totalKeluar;

        // 3. STATISTIK BULAN INI (Agenda Based)
        $bulanIni = date('n'); // Numeric 1-12
        $tahunIni = date('Y');

        // Determine Agenda Period
        $period = $this->getAgendaPeriod($bulanIni, $tahunIni);
        $startDate = $period['start'];
        $endDate = $period['end'];

        // Pemasukan Bulan Ini (Range)
        $stmtMasukBulan = $this->db->prepare("SELECT SUM(jumlah) as total FROM transaksi WHERE id_kas = ? AND jenis = 'debit' AND tanggal BETWEEN ? AND ?");
        $stmtMasukBulan->execute([$id_kas, $startDate, $endDate]);
        $masukBulanIni = $stmtMasukBulan->fetch()['total'] ?? 0;

        // Pengeluaran Bulan Ini (Range)
        $stmtKeluarBulan = $this->db->prepare("SELECT SUM(jumlah) as total FROM transaksi WHERE id_kas = ? AND jenis = 'kredit' AND tanggal BETWEEN ? AND ?");
        $stmtKeluarBulan->execute([$id_kas, $startDate, $endDate]);
        $keluarBulanIni = $stmtKeluarBulan->fetch()['total'] ?? 0;

        // 4. TRANSAKSI TERAKHIR (Recent Transactions) - Limit 5
        $stmtRecent = $this->db->prepare("SELECT * FROM transaksi WHERE id_kas = ? ORDER BY tanggal DESC, id DESC LIMIT 5");
        $stmtRecent->execute([$id_kas]);
        $recentTrans = $stmtRecent->fetchAll();

        // 3. DATA CHART (Pemasukan & Pengeluaran per Bulan Tahun Ini - Agenda Based)
        $tahun = date('Y');

        // Inisialisasi array 0 untuk 12 bulan
        $chartDebit = array_fill(0, 12, 0);
        $chartKredit = array_fill(0, 12, 0);

        // Loop setiap bulan, dapatkan periode agenda, hitung total
        for ($b = 1; $b <= 12; $b++) {
            $p = $this->getAgendaPeriod($b, $tahun);

            // Query untuk Debit (Pemasukan)
            $stmtDebit = $this->db->prepare("SELECT SUM(jumlah) as total FROM transaksi WHERE id_kas = ? AND jenis = 'debit' AND tanggal BETWEEN ? AND ?");
            $stmtDebit->execute([$id_kas, $p['start'], $p['end']]);
            $chartDebit[$b - 1] = (int) ($stmtDebit->fetch()['total'] ?? 0);

            // Query untuk Kredit (Pengeluaran)
            $stmtKredit = $this->db->prepare("SELECT SUM(jumlah) as total FROM transaksi WHERE id_kas = ? AND jenis = 'kredit' AND tanggal BETWEEN ? AND ?");
            $stmtKredit->execute([$id_kas, $p['start'], $p['end']]);
            $chartKredit[$b - 1] = (int) ($stmtKredit->fetch()['total'] ?? 0);
        }

        // 5. IURAN KHUSUS AKTIF (Active Special Dues Programs)
        $iuranKhususModel = new IuranKhusus();
        $activePrograms = $iuranKhususModel->getAllPrograms();
        // Filter only active programs
        $activePrograms = array_filter($activePrograms, function ($p) {
            return $p['status'] === 'aktif';
        });
        // Limit to 3 most recent
        $activePrograms = array_slice($activePrograms, 0, 3);

        // 6. Render View
        echo $this->twig->render('pages/dashboard.twig', [
            'title' => 'Dashboard Utama',
            'active_menu' => 'dashboard',
            'total_warga' => $totalWarga,
            'saldo_kas' => $saldoAkhir,
            'masuk_bulan' => $masukBulanIni,
            'keluar_bulan' => $keluarBulanIni,
            'recent' => $recentTrans,
            'iuran_khusus_aktif' => $activePrograms,
            // Kirim data chart sebagai JSON string
            'chart_debit' => json_encode($chartDebit),
            'chart_kredit' => json_encode($chartKredit),
            'tahun_ini' => $tahun
        ]);
    }

    // Helper: Determine Report Period based on Agenda/Pertemuan
    private function getAgendaPeriod($bulan, $tahun)
    {
        $pertemuanModel = new Pertemuan();
        $allMeetings = $pertemuanModel->getAll();

        // Sort ASC by Date for easier processing
        usort($allMeetings, function ($a, $b) {
            return strtotime($a['tanggal_pertemuan']) - strtotime($b['tanggal_pertemuan']);
        });

        $targetMeeting = null;
        $prevMeeting = null;

        foreach ($allMeetings as $i => $m) {
            $mBulan = $m['bulan_buku'] ?? date('n', strtotime($m['tanggal_pertemuan']));
            $mTahun = $m['tahun_buku'] ?? date('Y', strtotime($m['tanggal_pertemuan']));

            if ($mBulan == $bulan && $mTahun == $tahun) {
                $targetMeeting = $m;
                if (isset($allMeetings[$i - 1])) {
                    $prevMeeting = $allMeetings[$i - 1];
                }
                break;
            }
        }

        if ($targetMeeting) {
            $endDate = $targetMeeting['tanggal_pertemuan']; // Cutoff date

            if ($prevMeeting) {
                $startDate = date('Y-m-d', strtotime($prevMeeting['tanggal_pertemuan'] . ' +1 day'));
            } else {
                // If no previous meeting, default to Start of Month (Calendar)
                $startDate = "$tahun-$bulan-01";
            }
        } else {
            // Fallback: Calendar Month
            $startDate = "$tahun-$bulan-01";
            $endDate = date("Y-m-t", strtotime($startDate));
        }

        return ['start' => $startDate, 'end' => $endDate];
    }
}