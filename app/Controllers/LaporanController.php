<?php
namespace App\Controllers;

use App\Models\Laporan;
use App\Models\Kas;
use App\Models\Pengaturan; // Tambahkan ini
use App\Models\Pertemuan;
use App\Models\Peminjaman;

class LaporanController extends BaseController
{
    private Laporan $model;
    private Kas $kasModel;
    private Pengaturan $pengaturanModel;
    private Peminjaman $peminjamanModel;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }

        $this->model = new Laporan();
        $this->kasModel = new Kas();
        $this->pengaturanModel = new Pengaturan(); // Init model
        $this->peminjamanModel = new Peminjaman();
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
            // Check if this meeting is the Target Book Month
            // Fallback: If bulan_buku is null, assume Calendar Month of Meeting Date? 
            // Our migration added columns, so it should be fine.

            $mBulan = $m['bulan_buku'] ?? date('n', strtotime($m['tanggal_pertemuan']));
            $mTahun = $m['tahun_buku'] ?? date('Y', strtotime($m['tanggal_pertemuan']));

            if ($mBulan == $bulan && $mTahun == $tahun) {
                $targetMeeting = $m;
                // Previous meeting is the one before this index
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

    private function enforceKeamananRoleKas(&$id_kas)
    {
        $user_role = $_SESSION['user_role'] ?? '';
        if ($user_role === 'keamanan') {
            $id_kas = 2;
        }
    }

    private function getKeamananFullName()
    {
        $stmt = $this->db->prepare("SELECT nama_lengkap FROM users WHERE role = 'keamanan' LIMIT 1");
        $stmt->execute();
        $name = $stmt->fetchColumn();
        return $name ?: 'Seksi Keamanan';
    }

    public function bulanan()
    {
        $bulan = $_GET['bulan'] ?? date('m');
        $tahun = $_GET['tahun'] ?? date('Y');
        $id_kas = $_GET['id_kas'] ?? 1;
        $this->enforceKeamananRoleKas($id_kas);
        $title = ($id_kas == 2) ? 'Laporan Bulanan Keamanan' : 'Laporan Bulanan';

        // NEW LOGIC: Use Agenda Period
        $period = $this->getAgendaPeriod($bulan, $tahun);
        $start_date = $period['start'];
        $end_date = $period['end'];

        $listKas = $this->kasModel->getAll();
        $saldoAwal = $this->model->hitungSaldoAwal($id_kas, $start_date);

        // Ambil transaksi
        $transaksi = $this->model->getTransaksiPeriode($id_kas, $start_date, $end_date);

        // Ambil Rekap Kategori
        $rekapMasuk = $this->model->getRekapKategoriPeriode($id_kas, $start_date, $end_date, 'debit');
        $rekapKeluar = $this->model->getRekapKategoriPeriode($id_kas, $start_date, $end_date, 'kredit');

        $dataLaporan = [];
        $saldoRunning = $saldoAwal;

        foreach ($transaksi as $row) {
            if ($row['jenis'] == 'debit') {
                $saldoRunning += $row['jumlah'];
            } else {
                $saldoRunning -= $row['jumlah'];
            }
            $row['saldo_akhir'] = $saldoRunning;
            $dataLaporan[] = $row;
        }

        echo $this->twig->render('pages/laporan/bulanan.twig', [
            'title' => $title,
            'active_menu' => 'laporan_bulanan',
            'list_kas' => $listKas,
            'filter' => ['bulan' => $bulan, 'tahun' => $tahun, 'id_kas' => $id_kas],
            'period_info' => ['start' => $start_date, 'end' => $end_date], // Pass for UI info
            'saldo_awal' => $saldoAwal,
            'laporan' => $dataLaporan,
            'saldo_akhir_periode' => $saldoRunning,
            'pemasukan' => $rekapMasuk,
            'pengeluaran' => $rekapKeluar
        ]);
    }


    public function periode()
    {
        // ... (unchanged) ...
        // Fetch completed meetings for dropdown
        $pertemuanModel = new Pertemuan();
        $allMeetings = $pertemuanModel->getAll();

        // Filter only completed meetings
        $listPertemuan = array_filter($allMeetings, function ($m) {
            return isset($m['status']) && $m['status'] == 'selesai';
        });
        // Re-index array
        $listPertemuan = array_values($listPertemuan);

        // Default dates
        $start_date = $_GET['start_date'] ?? date('Y-m-01');
        $end_date = $_GET['end_date'] ?? date('Y-m-t');
        $id_kas = $_GET['id_kas'] ?? 1;
        $this->enforceKeamananRoleKas($id_kas);
        $title = ($id_kas == 2) ? 'Laporan Periode Keamanan' : 'Laporan Periode';
        $id_pertemuan = $_GET['id_pertemuan'] ?? '';

        // If meeting selected, calculate period dates
        if ($id_pertemuan != '') {
            $selectedIndex = -1;
            foreach ($listPertemuan as $idx => $m) {
                if ($m['id'] == $id_pertemuan) {
                    $selectedIndex = $idx;
                    break;
                }
            }

            if ($selectedIndex !== -1) {
                $selectedMeeting = $listPertemuan[$selectedIndex];
                $end_date = $selectedMeeting['tanggal_pertemuan'];

                // Calculate start date: H+1 from previous meeting OR 1st of month
                if (isset($listPertemuan[$selectedIndex + 1])) {
                    // Previous meeting exists (array is DESC sorted)
                    $previousMeeting = $listPertemuan[$selectedIndex + 1];
                    $prevDate = $previousMeeting['tanggal_pertemuan'];
                    // H+1 = add 1 day
                    $start_date = date('Y-m-d', strtotime($prevDate . ' +1 day'));
                } else {
                    // No previous meeting, use 1st of the month
                    $start_date = date('Y-m-01', strtotime($end_date));
                }
            }
        }

        $listKas = $this->kasModel->getAll();

        // 1. Hitung Saldo Awal (Saldo sebelum start_date)
        $saldoAwal = $this->model->hitungSaldoAwal($id_kas, $start_date);

        // 2. Ambil Transaksi dalam Periode
        $transaksi = $this->model->getTransaksiPeriode($id_kas, $start_date, $end_date);

        // 3. Hitung Running Balance
        $dataLaporan = [];
        $saldoRunning = $saldoAwal;

        foreach ($transaksi as $row) {
            if ($row['jenis'] == 'debit') {
                $saldoRunning += $row['jumlah'];
            } else {
                $saldoRunning -= $row['jumlah'];
            }
            $row['saldo_akhir'] = $saldoRunning;
            $dataLaporan[] = $row;
        }

        echo $this->twig->render('pages/laporan/periode.twig', [
            'title' => $title,
            'active_menu' => 'laporan_periode',
            'list_kas' => $listKas,
            'list_pertemuan' => $listPertemuan,
            'filter' => [
                'start_date' => $start_date,
                'end_date' => $end_date,
                'id_kas' => $id_kas,
                'id_pertemuan' => $id_pertemuan
            ],
            'saldo_awal' => $saldoAwal,
            'laporan' => $dataLaporan,
            'saldo_akhir_periode' => $saldoRunning
        ]);
    }

    public function audit()
    {
        $pertemuanModel = new Pertemuan();
        $allMeetings = $pertemuanModel->getAll();

        $listPertemuan = array_filter($allMeetings, function ($m) {
            return isset($m['status']) && $m['status'] == 'selesai';
        });
        $listPertemuan = array_values($listPertemuan);

        $start_date = $_GET['start_date'] ?? date('Y-m-01');
        $end_date = $_GET['end_date'] ?? date('Y-m-t');
        $id_kas = $_GET['id_kas'] ?? 1;
        $this->enforceKeamananRoleKas($id_kas);
        $title = ($id_kas == 2) ? 'Laporan Audit Keamanan' : 'Laporan Audit Transaksi';
        $id_pertemuan = $_GET['id_pertemuan'] ?? '';

        if ($id_pertemuan != '') {
            $selectedIndex = -1;
            foreach ($listPertemuan as $idx => $m) {
                if ($m['id'] == $id_pertemuan) {
                    $selectedIndex = $idx;
                    break;
                }
            }

            if ($selectedIndex !== -1) {
                $selectedMeeting = $listPertemuan[$selectedIndex];
                $end_date = $selectedMeeting['tanggal_pertemuan'];

                if (isset($listPertemuan[$selectedIndex + 1])) {
                    $previousMeeting = $listPertemuan[$selectedIndex + 1];
                    $prevDate = $previousMeeting['tanggal_pertemuan'];
                    $start_date = date('Y-m-d', strtotime($prevDate . ' +1 day'));
                } else {
                    $start_date = date('Y-m-01', strtotime($end_date));
                }
            }
        }

        $listKas = $this->kasModel->getAll();
        $saldoAwal = $this->model->hitungSaldoAwal($id_kas, $start_date);
        
        // Transaksi Audit NO GROUPING
        $transaksi = $this->model->getTransaksiAudit($id_kas, $start_date, $end_date);

        $dataLaporan = [];
        $saldoRunning = $saldoAwal;

        foreach ($transaksi as $row) {
            if ($row['jenis'] == 'debit') {
                $saldoRunning += $row['jumlah'];
            } else {
                $saldoRunning -= $row['jumlah'];
            }
            $row['saldo_akhir'] = $saldoRunning;
            $dataLaporan[] = $row;
        }

        echo $this->twig->render('pages/laporan/audit.twig', [
            'title' => $title,
            'active_menu' => 'laporan_audit',
            'list_kas' => $listKas,
            'list_pertemuan' => $listPertemuan,
            'filter' => [
                'start_date' => $start_date,
                'end_date' => $end_date,
                'id_kas' => $id_kas,
                'id_pertemuan' => $id_pertemuan
            ],
            'saldo_awal' => $saldoAwal,
            'laporan' => $dataLaporan,
            'saldo_akhir_periode' => $saldoRunning
        ]);
    }

    public function tahunan()
    {
        $tahun = $_GET['tahun'] ?? date('Y');
        $id_kas = $_GET['id_kas'] ?? 1;
        $this->enforceKeamananRoleKas($id_kas);
        $title = ($id_kas == 2) ? 'Laporan Tahunan Keamanan' : 'Laporan Tahunan';

        $listKas = $this->kasModel->getAll();

        // 1. Calculate Period Boundaries & Trend Data based on AGENDAS
        // We need specific start/end dates for EACH month to build the trend accurately.
        // And use Month 1 Start and Month 12 End as the "Annual" range.

        $trendBulanan = [];
        $annualStart = "$tahun-01-01"; // Fallback
        $annualEnd = "$tahun-12-31";   // Fallback

        for ($b = 1; $b <= 12; $b++) {
            $p = $this->getAgendaPeriod($b, $tahun);

            // Capture Annual Boundaries
            if ($b == 1)
                $annualStart = $p['start'];
            if ($b == 12)
                $annualEnd = $p['end'];

            // Get Summary for this specific chunk
            $sum = $this->model->getSummaryPeriode($id_kas, $p['start'], $p['end']);

            $trendBulanan[$b] = [
                'masuk' => $sum['masuk'] ?? 0,
                'keluar' => $sum['keluar'] ?? 0,
                'surplus' => ($sum['masuk'] ?? 0) - ($sum['keluar'] ?? 0)
            ];

            // Debug info if needed: 'period' => $p
        }

        // 2. Saldo Awal (Using Annual Start Date)
        $saldoAwalTahun = $this->model->hitungSaldoAwal($id_kas, $annualStart);

        // 3. Rekap Kategori (Using Annual Range)
        $rekapMasuk = $this->model->getRekapKategoriPeriode($id_kas, $annualStart, $annualEnd, 'debit');
        $rekapKeluar = $this->model->getRekapKategoriPeriode($id_kas, $annualStart, $annualEnd, 'kredit');

        $totalMasuk = array_sum(array_column($rekapMasuk, 'total'));
        $totalKeluar = array_sum(array_column($rekapKeluar, 'total'));
        $saldoAkhir = $saldoAwalTahun + $totalMasuk - $totalKeluar;

        echo $this->twig->render('pages/laporan/tahunan.twig', [
            'title' => $title,
            'active_menu' => 'laporan_tahunan',
            'period_info' => ['start' => $annualStart, 'end' => $annualEnd], // Show actual date range
            'list_kas' => $listKas,
            'filter' => ['tahun' => $tahun, 'id_kas' => $id_kas],
            'saldo_awal' => $saldoAwalTahun,
            'pemasukan' => $rekapMasuk,
            'pengeluaran' => $rekapKeluar,
            'trend_bulanan' => $trendBulanan,
            'total_masuk' => $totalMasuk,
            'total_keluar' => $totalKeluar,
            'saldo_akhir' => $saldoAkhir
        ]);
    }

    public function cetak()
    {
        $bulan = $_GET['bulan'] ?? date('m');
        $tahun = $_GET['tahun'] ?? date('Y');
        $id_kas = $_GET['id_kas'] ?? 1;
        $this->enforceKeamananRoleKas($id_kas);

        // NEW LOGIC: Use Agenda Period
        $period = $this->getAgendaPeriod($bulan, $tahun);
        $start_date = $period['start'];
        $end_date = $period['end'];

        // Hitung Saldo Awal
        $saldoAwal = $this->model->hitungSaldoAwal($id_kas, $start_date);

        // Ambil transaksi
        $transaksi = $this->model->getTransaksiPeriode($id_kas, $start_date, $end_date);

        // Ambil Rekap Kategori
        $rekapMasuk = $this->model->getRekapKategoriPeriode($id_kas, $start_date, $end_date, 'debit');
        $rekapKeluar = $this->model->getRekapKategoriPeriode($id_kas, $start_date, $end_date, 'kredit');

        $kasData = $this->kasModel->getById($id_kas);
        $namaKas = $kasData ? $kasData['nama_kas'] : 'Kas Tidak Ditemukan';

        $settings = $this->model->getSettingsKeyValue();

        $dataLaporan = [];
        $saldoRunning = $saldoAwal;
        foreach ($transaksi as $row) {
            if ($row['jenis'] == 'debit')
                $saldoRunning += $row['jumlah'];
            else
                $saldoRunning -= $row['jumlah'];
            $row['saldo_akhir'] = $saldoRunning;
            $dataLaporan[] = $row;
        }

        echo $this->twig->render('pages/laporan/cetak_laporan.twig', [
            'p' => $settings,
            'nama_kas' => $namaKas,
            'id_kas' => $id_kas,
            'nama_keamanan' => $this->getKeamananFullName(),
            'bulan' => $bulan,
            'tahun' => $tahun,
            'period_info' => ['start' => $start_date, 'end' => $end_date], // Pass Date Range being used
            'saldo_awal' => $saldoAwal,
            'laporan' => $dataLaporan,
            'saldo_akhir' => $saldoRunning,
            'pemasukan' => $rekapMasuk,
            'pengeluaran' => $rekapKeluar
        ]);
    }

    public function cetak_periode()
    {
        $start_date = $_GET['start_date'] ?? date('Y-m-01');
        $end_date = $_GET['end_date'] ?? date('Y-m-t');
        $id_kas = $_GET['id_kas'] ?? 1;
        $this->enforceKeamananRoleKas($id_kas);

        // 1. Hitung Saldo Awal (Saldo sebelum start_date)
        $saldoAwal = $this->model->hitungSaldoAwal($id_kas, $start_date);

        // 2. Ambil Transaksi dalam Periode
        $transaksi = $this->model->getTransaksiPeriode($id_kas, $start_date, $end_date);

        $kasData = $this->kasModel->getById($id_kas);
        $namaKas = $kasData ? $kasData['nama_kas'] : 'Kas Tidak Ditemukan';

        $settings = $this->model->getSettingsKeyValue();

        $dataLaporan = [];
        $saldoRunning = $saldoAwal;
        foreach ($transaksi as $row) {
            if ($row['jenis'] == 'debit')
                $saldoRunning += $row['jumlah'];
            else
                $saldoRunning -= $row['jumlah'];
            $row['saldo_akhir'] = $saldoRunning;
            $dataLaporan[] = $row;
        }

        echo $this->twig->render('pages/laporan/cetak_periode.twig', [
            'p' => $settings,
            'nama_kas' => $namaKas,
            'id_kas' => $id_kas,
            'nama_keamanan' => $this->getKeamananFullName(),
            'start_date' => $start_date,
            'end_date' => $end_date,
            'saldo_awal' => $saldoAwal,
            'laporan' => $dataLaporan,
            'saldo_akhir' => $saldoRunning
        ]);
    }
    public function cetak_audit()
    {
        $start_date = $_GET['start_date'] ?? date('Y-m-01');
        $end_date = $_GET['end_date'] ?? date('Y-m-t');
        $id_kas = $_GET['id_kas'] ?? 1;
        $this->enforceKeamananRoleKas($id_kas);

        $saldoAwal = $this->model->hitungSaldoAwal($id_kas, $start_date);
        
        // Transaksi Audit NO GROUPING
        $transaksi = $this->model->getTransaksiAudit($id_kas, $start_date, $end_date);

        $kasData = $this->kasModel->getById($id_kas);
        $namaKas = $kasData ? $kasData['nama_kas'] : 'Kas Tidak Ditemukan';

        $settings = $this->model->getSettingsKeyValue();

        $dataLaporan = [];
        $saldoRunning = $saldoAwal;
        foreach ($transaksi as $row) {
            if ($row['jenis'] == 'debit')
                $saldoRunning += $row['jumlah'];
            else
                $saldoRunning -= $row['jumlah'];
            $row['saldo_akhir'] = $saldoRunning;
            $dataLaporan[] = $row;
        }

        echo $this->twig->render('pages/laporan/cetak_audit.twig', [
            'p' => $settings,
            'nama_kas' => $namaKas,
            'id_kas' => $id_kas,
            'nama_keamanan' => $this->getKeamananFullName(),
            'start_date' => $start_date,
            'end_date' => $end_date,
            'saldo_awal' => $saldoAwal,
            'laporan' => $dataLaporan,
            'saldo_akhir' => $saldoRunning
        ]);
    }

    public function cetak_tahunan()
    {
        $tahun = $_GET['tahun'] ?? date('Y');
        $id_kas = $_GET['id_kas'] ?? 1;
        $this->enforceKeamananRoleKas($id_kas);

        // 1. Ambil Nama Kas
        $kasData = $this->kasModel->getById($id_kas);
        $namaKas = $kasData ? $kasData['nama_kas'] : 'Kas Tidak Ditemukan';

        // 2. Ambil Setting (Kop)
        $settings = $this->model->getSettingsKeyValue();

        // 3. Process Monthly Data Loop
        // We calculate Trend AND build the Transaction List incrementally
        $trendBulanan = [];
        $dataDetail = [];

        $annualStart = "$tahun-01-01";
        $annualEnd = "$tahun-12-31";

        // Helper Month Names
        $namaBulanIndo = [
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

        for ($b = 1; $b <= 12; $b++) {
            $p = $this->getAgendaPeriod($b, $tahun);
            if ($b == 1)
                $annualStart = $p['start'];
            if ($b == 12)
                $annualEnd = $p['end'];

            // A. Trend Data
            $sum = $this->model->getSummaryPeriode($id_kas, $p['start'], $p['end']);
            $trendBulanan[$b] = [
                'masuk' => $sum['masuk'] ?? 0,
                'keluar' => $sum['keluar'] ?? 0,
                'surplus' => ($sum['masuk'] ?? 0) - ($sum['keluar'] ?? 0)
            ];

            // B. Detailed Transactions
            // Fetch transactions for this Agenda Period
            $chunk = $this->model->getTransaksiPeriode($id_kas, $p['start'], $p['end']);

            // Append to main list
            if (!empty($chunk)) {
                $dataDetail = array_merge($dataDetail, $chunk);
            }
        }

        // 4. Hitung Data Tahunan (Financials)
        $saldoAwalTahun = $this->model->hitungSaldoAwal($id_kas, $annualStart);
        $rekapMasuk = $this->model->getRekapKategoriPeriode($id_kas, $annualStart, $annualEnd, 'debit');
        $rekapKeluar = $this->model->getRekapKategoriPeriode($id_kas, $annualStart, $annualEnd, 'kredit');

        $totalMasuk = array_sum(array_column($rekapMasuk, 'total'));
        $totalKeluar = array_sum(array_column($rekapKeluar, 'total'));
        $saldoAkhir = $saldoAwalTahun + $totalMasuk - $totalKeluar;

        // 5. Calculate Running Balance for Detailed List
        // Note: dataDetail is now a concatenation of 12 merged months.
        $saldoRunning = $saldoAwalTahun;
        foreach ($dataDetail as &$row) {
            if ($row['jenis'] == 'debit')
                $saldoRunning += $row['jumlah'];
            else
                $saldoRunning -= $row['jumlah'];
            $row['saldo_akhir'] = $saldoRunning;
        }
        unset($row); // break reference

        echo $this->twig->render('pages/laporan/cetak_tahunan.twig', [
            'p' => $settings,
            'nama_kas' => $namaKas,
            'id_kas' => $id_kas,
            'nama_keamanan' => $this->getKeamananFullName(),
            'tahun' => $tahun,
            'period_info' => ['start' => $annualStart, 'end' => $annualEnd],
            'saldo_awal' => $saldoAwalTahun,
            'pemasukan' => $rekapMasuk,
            'pengeluaran' => $rekapKeluar,
            'trend_bulanan' => $trendBulanan,
            'total_masuk' => $totalMasuk,
            'total_keluar' => $totalKeluar,
            'saldo_akhir' => $saldoAkhir,
            'detail_transaksi' => $dataDetail
        ]);
    }

    public function peminjaman()
    {
        $start_date = $_GET['start_date'] ?? date('Y-m-01');
        $end_date = $_GET['end_date'] ?? date('Y-m-t');

        $laporan = $this->peminjamanModel->getLaporanPeriode($start_date, $end_date);

        echo $this->twig->render('pages/laporan/peminjaman.twig', [
            'title' => 'Laporan Peminjaman Aset',
            'active_menu' => 'laporan_peminjaman',
            'laporan' => $laporan,
            'filter' => [
                'start_date' => $start_date,
                'end_date' => $end_date
            ]
        ]);
    }

    public function cetak_peminjaman()
    {
        $start_date = $_GET['start_date'] ?? date('Y-m-01');
        $end_date = $_GET['end_date'] ?? date('Y-m-t');

        $laporan = $this->peminjamanModel->getLaporanPeriode($start_date, $end_date);
        $settings = $this->model->getSettingsKeyValue();

        echo $this->twig->render('pages/laporan/cetak_peminjaman.twig', [
            'p' => $settings,
            'laporan' => $laporan,
            'start_date' => $start_date,
            'end_date' => $end_date
        ]);
    }

    public function setoranDenda()
    {
        // Query list of denda ronda transactions processed by bendahara
        $sql = "SELECT t.*, u.nama_lengkap as nama_penerima 
                FROM transaksi t
                JOIN users u ON t.id_user = u.id
                WHERE t.id_kas = 2 AND t.id_kategori = 23 AND u.role = 'bendahara'
                ORDER BY t.tanggal DESC";
        $stmt = $this->db->query($sql);
        $list_setoran = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Calculate totals
        $total_belum = 0;
        $total_sudah = 0;
        foreach ($list_setoran as $s) {
            if ($s['status_setor'] === 'belum') {
                $total_belum += $s['jumlah'];
            } else {
                $total_sudah += $s['jumlah'];
            }
        }

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/laporan/setoran_denda.twig', [
            'title' => 'Laporan Setoran Denda Jaga',
            'active_menu' => 'laporan_setoran_denda',
            'list_setoran' => $list_setoran,
            'total_belum' => $total_belum,
            'total_sudah' => $total_sudah,
            'flash' => $flash
        ]);
    }

    public function prosesSetoranDenda()
    {
        $ids = $_POST['ids'] ?? [];
        if (empty($ids)) {
            $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Pilih transaksi yang akan disetorkan.'];
            $this->redirect('/laporan/setoran-denda');
            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "UPDATE transaksi SET status_setor = 'sudah' WHERE id IN ($placeholders)";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($ids);

        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Berhasil memperbarui status penyerahan uang denda.'];
        $this->redirect('/laporan/setoran-denda');
    }

    public function cetakSetoranDenda()
    {
        $ids = $_GET['ids'] ?? [];
        if (empty($ids)) {
            die("Pilih transaksi terlebih dahulu.");
        }

        $ids = array_map('intval', $ids);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT t.*, u.nama_lengkap as nama_penerima 
                FROM transaksi t
                JOIN users u ON t.id_user = u.id
                WHERE t.id IN ($placeholders)
                ORDER BY t.tanggal DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($ids);
        $transaksi = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $total = 0;
        foreach ($transaksi as $t) {
            $total += $t['jumlah'];
        }

        $settings = $this->model->getSettingsKeyValue();
        $nama_keamanan = $this->getKeamananFullName();
        $nama_bendahara = $_SESSION['nama_lengkap'] ?? 'Bendahara';

        echo $this->twig->render('pages/laporan/cetak_setoran_denda.twig', [
            'p' => $settings,
            'transaksi' => $transaksi,
            'total' => $total,
            'nama_keamanan' => $nama_keamanan,
            'nama_bendahara' => $nama_bendahara
        ]);
    }
}