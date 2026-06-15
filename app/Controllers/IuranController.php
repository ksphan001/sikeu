<?php
namespace App\Controllers;

use App\Models\Iuran;
use App\Models\Warga;
use App\Models\IuranKhusus; // Added
use App\Core\Csrf;
use App\Models\Pengaturan;
use App\Core\Database;
use App\Core\Url;

class IuranController extends BaseController
{
    private $iuranModel;
    private $wargaModel;
    private $iuranKhususModel; // Added

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }

        $this->iuranModel = new Iuran();
        $this->wargaModel = new Warga();
        $this->iuranKhususModel = new IuranKhusus(); // Added
    }

    // 1. HALAMAN UTAMA (MATRIKS IURAN)
    public function index()
    {
        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');
        $sort = $_GET['sort'] ?? 'nama'; // nama | rumah

        $listWarga = $this->wargaModel->getAllForIuranReport($tahun);

        // Sorting Logic
        if ($sort == 'rumah') {
            usort($listWarga, function ($a, $b) {
                $c = strnatcmp($a['no_rumah'] ?? '', $b['no_rumah'] ?? '');
                if ($c == 0)
                    return strcasecmp($a['nama_warga'], $b['nama_warga']);
                return $c;
            });
        } else {
            // Default Name
            usort($listWarga, function ($a, $b) {
                return strcasecmp($a['nama_warga'], $b['nama_warga']);
            });
        }

        $dataIuran = $this->iuranModel->getByTahun($tahun);

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/iuran/index.twig', [
            'title' => 'Iuran Warga',
            'active_menu' => 'iuran',
            'tahun' => $tahun,
            'current_sort' => $sort,
            'list_warga' => $listWarga,
            'data_iuran' => $dataIuran,
            'flash' => $flash,
            'bulan_list' => [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des']
        ]);
    }

    // 2. PROSES BAYAR (Action POST)
    public function store()
    {
        // Validasi Keamanan CSRF yang Lebih Ramah
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Sesi Anda telah kedaluwarsa atau token tidak valid. Silakan coba lagi.'];
            $this->redirect("/iuran?tahun=" . ($_POST['tahun'] ?? date('Y')));
            return;
        }

        $id_warga = $_POST['id_warga'];
        $tahun = $_POST['tahun'];
        $bulan_bayar = $_POST['bulan_bayar'] ?? [];

        if (empty($bulan_bayar)) {
            $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Pilih minimal satu bulan untuk dibayar.'];
            $this->redirect("/iuran?tahun=$tahun");
            return;
        }

        // Cek Mode Pembayaran (Detail vs Simple)
        // Jika nominal adalah array, berarti Mode Detail (per bulan beda nominal/tanggal)
        if (is_array($_POST['nominal'])) {
            $nominals = $_POST['nominal'];
            $dates = $_POST['tanggal_bayar']; // Array juga

            $successCount = 0;
            $failCount = 0;

            foreach ($bulan_bayar as $bulan) {
                // Ambil nominal spesifik bulan ini
                $nom = isset($nominals[$bulan]) ? intval($nominals[$bulan]) : 0;
                // Ambil tanggal spesifik bulan ini, fallback ke hari ini
                $tgl = isset($dates[$bulan]) && !empty($dates[$bulan]) ? $dates[$bulan] : date('Y-m-d H:i:s');

                // Ambil ID Transaksi & ID Iuran jika ada (Mode Edit)
                $idTrx = isset($_POST['id_transaksi'][$bulan]) ? $_POST['id_transaksi'][$bulan] : 0;
                $idIuran = isset($_POST['id_iuran'][$bulan]) ? $_POST['id_iuran'][$bulan] : 0;

                if ($nom > 0) {
                    if ($idTrx && $idIuran) {
                        // UPDATE EXISTING
                        $res = $this->iuranModel->update($idTrx, $idIuran, $tgl, $nom);
                    } else {
                        // INSERT NEW
                        $res = $this->iuranModel->bayar($id_warga, $tahun, [$bulan], $tgl, $nom);
                    }

                    if ($res['status']) {
                        $successCount++;
                    } else {
                        $failCount++;
                    }
                }
            }

            if ($successCount > 0) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => "Berhasil menyimpan pembayaran untuk $successCount bulan."];
            } else {
                $_SESSION['flash'] = ['type' => 'warning', 'msg' => "Tidak ada data yang disimpan. Pastikan nominal diisi."];
            }

        } else {
            // Mode Simple (Satu Nominal & Tanggal untuk Semua Bulan Terpilih)
            $tanggal_bayar = $_POST['tanggal_bayar'];
            $nominal = intval($_POST['nominal']);

            // Panggil fungsi bayar model (Batch)
            $result = $this->iuranModel->bayar($id_warga, $tahun, $bulan_bayar, $tanggal_bayar, $nominal);

            if ($result['status'] === true) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pembayaran berhasil disimpan!'];
            } else {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => $result['msg']];
            }
        }

        $this->redirect("/iuran?tahun=$tahun");
    }

    // 3. HAPUS PEMBAYARAN
    public function delete($id)
    {
        $id_transaksi = $_GET['trx'] ?? 0;
        $tahun = $_GET['tahun'] ?? date('Y');

        if ($this->iuranModel->delete($id, $id_transaksi)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pembayaran berhasil dibatalkan.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menghapus data.'];
        }
        $this->redirect("/iuran?tahun=$tahun");
    }

    // 3b. HAPUS PEMBAYARAN (POST SECURE)
    public function deletePost()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Token keamanan tidak valid.'];
            $this->redirect('/iuran');
            return;
        }

        $id = $_POST['id_iuran'] ?? 0;
        $tahun = $_POST['tahun'] ?? date('Y');

        // Ambil id_transaksi sebelum hapus
        $stmt = $this->db->prepare("SELECT id_transaksi FROM iuran WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        $id_transaksi = ($row && isset($row['id_transaksi'])) ? $row['id_transaksi'] : 0;

        if ($this->iuranModel->delete($id, $id_transaksi)) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Pembayaran berhasil dibatalkan.'];
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal menghapus data.'];
        }
        $this->redirect("/iuran?tahun=$tahun");
    }

    // 4. HALAMAN REKAPITULASI (Ringkasan Total)
    public function rekap()
    {
        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');

        $rekapBulan = array_fill(1, 12, 0);
        $totalTahun = 0;

        $sql = "SELECT bulan, SUM(jumlah_bayar) as total FROM iuran WHERE tahun = :thn GROUP BY bulan";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['thn' => $tahun]);
        $rows = $stmt->fetchAll();

        foreach ($rows as $r) {
            $bln = intval($r['bulan']);
            $rekapBulan[$bln] = $r['total'];
            $totalTahun += $r['total'];
        }

        echo $this->twig->render('pages/iuran/rekap.twig', [
            'title' => 'Rekapitulasi Iuran',
            'active_menu' => 'iuran',
            'tahun' => $tahun,
            'rekap_bulan' => $rekapBulan,
            'total_tahun' => $totalTahun
        ]);
    }

    // 4c. REKAP TOTAL SELURUH WARGA (CASH FLOW & STATUS)
    public function rekapTotal()
    {
        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');

        // 1. Ambil Semua Warga
        $listWarga = $this->wargaModel->getAll();

        // 2. Ambil Semua Transaksi Iuran Tahun Ini
        // Kita butuh tahu:
        // - Kapan dibayar (tanggal_bayar) -> untuk kolom bulan pembayaran (Cash Flow)
        // - Bulan apa yang dibayar (bulan) -> untuk status lunas bulan tersebut
        $sql = "SELECT * FROM iuran WHERE tahun = :thn ORDER BY tanggal_bayar ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['thn' => $tahun]);
        $transaksi = $stmt->fetchAll();

        // 3. Struktur Data Matriks
        // $data[id_warga][bulan_1..12] = [ 'cash_in' => 0, 'paid_date' => null ]
        $matrix = [];
        $totalPerBulan = array_fill(1, 12, 0);

        // Inisialisasi Matriks
        foreach ($listWarga as $w) {
            for ($m = 1; $m <= 12; $m++) {
                $matrix[$w['id']][$m] = [
                    'cash_in' => 0,      // Uang masuk di bulan ini (dari warga ini)
                    'paid_date' => null, // Kapan bulan ini dibayar? (Tanggal)
                    'is_paid' => false   // Apakah bulan ini sudah lunas?
                ];
            }
        }

        // 4. Isi Matriks dengan Logic
        foreach ($transaksi as $t) {
            $idWarga = $t['id_warga'];
            $bulanDibayar = intval($t['bulan']); // Bulan iuran (Jan, Feb, dst)
            $tglBayar = $t['tanggal_bayar'];     // Kapan bayarnya (misal 2025-10-05)
            $bulanBayar = intval(date('n', strtotime($tglBayar))); // Bulan saat bayar (10)
            $nominal = intval($t['jumlah_bayar']);

            // A. Catat Cash In (Uang Masuk Real) di Bulan Pembayaran
            // Jika warga bayar di bulan Nov, maka cash_in Nov bertambah.
            // Logic: Kita akumulasi cash_in di bulan pembayaran.
            // Note: Satu transaksi row di DB = satu bulan iuran.
            // Jika bayar 2 bulan sekaligus, akan ada 2 row.
            // Kita perlu hati-hati agar tidak double counting cash_in jika bayar sekaligus.
            // TAPI, user minta: "pada bulan november berikan nominal yang dibayarkan selama 2 bulan"
            // Jadi kita akumulasi nominal ke bulan pembayaran.

            if (isset($matrix[$idWarga][$bulanBayar])) {
                $matrix[$idWarga][$bulanBayar]['cash_in'] += $nominal;
                $totalPerBulan[$bulanBayar] += $nominal;
            }

            // B. Catat Status Bulan Iuran (Kapan dibayar)
            if (isset($matrix[$idWarga][$bulanDibayar])) {
                $matrix[$idWarga][$bulanDibayar]['is_paid'] = true;
                $matrix[$idWarga][$bulanDibayar]['paid_date'] = date('d/m', strtotime($tglBayar));
            }
        }

        echo $this->twig->render('pages/iuran/rekap_total.twig', [
            'title' => 'Rekap Total Iuran',
            'active_menu' => 'iuran',
            'tahun' => $tahun,
            'list_warga' => $listWarga,
            'matrix' => $matrix,
            'total_per_bulan' => $totalPerBulan,
            'bulan_list' => [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des']
        ]);
    }

    // 4b. DETAIL LAPORAN BULANAN (AUDIT)
    public function detailBulan()
    {
        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');
        $bulan = isset($_GET['bulan']) ? intval($_GET['bulan']) : date('n');

        // Ambil data pembayaran detail join warga
        $sql = "SELECT i.*, w.nama_warga, w.no_rumah 
                FROM iuran i
                JOIN warga w ON i.id_warga = w.id
                WHERE i.tahun = :thn AND i.bulan = :bln
                ORDER BY i.tanggal_bayar ASC, w.nama_warga ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['thn' => $tahun, 'bln' => $bulan]);
        $dataLaporan = $stmt->fetchAll();

        // Ambil Setting (Kop Surat)
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        echo $this->twig->render('pages/iuran/laporan_detail.twig', [
            'title' => 'Laporan Detail Iuran',
            'active_menu' => 'iuran',
            'tahun' => $tahun,
            'bulan' => $bulan,
            'nama_bulan' => $this->getNamaBulan($bulan),
            'laporan' => $dataLaporan,
            'p' => $settings
        ]);
    }

    // 5. HALAMAN KARTU IURAN (Detail Per Orang)
    public function kartu($id)
    {
        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');
        $warga = $this->wargaModel->find($id);

        if (!$warga)
            $this->redirect('/iuran');

        $sql = "SELECT * FROM iuran WHERE id_warga = :id AND (tahun = :thn OR YEAR(tanggal_bayar) = :thn) ORDER BY bulan ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id, 'thn' => $tahun]);
        $rawRows = $stmt->fetchAll();

        // GUNAKAN HELPER BARU UNTUK AGGREGASI NOMINAL
        $pembayaran = $this->iuranModel->processForCardDisplay($rawRows, $tahun);

        echo $this->twig->render('pages/iuran/kartu.twig', [
            'title' => 'Kartu Iuran: ' . $warga['nama_warga'],
            'active_menu' => 'iuran',
            'warga' => $warga,
            'tahun' => $tahun,
            'pembayaran' => $pembayaran,
            'bulan_list' => [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember']
        ]);
    }

    // 6. HALAMAN LAPORAN TUNGGAKAN
    public function tunggakan()
    {
        $tahun = $_GET['tahun'] ?? date('Y');
        $bulan_sekarang = ($tahun == date('Y')) ? date('n') : 12;
        if ($tahun > date('Y'))
            $bulan_sekarang = 0;

        $listWarga = $this->wargaModel->getAll();
        $dataIuran = $this->iuranModel->getByTahun($tahun);

        $laporanTunggakan = [];
        $totalTunggakanGlobal = 0;

        foreach ($listWarga as $warga) {
            // 1. Hitung Tunggakan Iuran Khusus (Program)
            // Ambil program yang diikuti tapi belum lunas
            $unpaidPrograms = $this->iuranKhususModel->getUnpaidProgramsByWarga($warga['id']);
            $total_khusus = 0;
            $list_khusus = [];

            foreach ($unpaidPrograms as $prog) {
                $total_khusus += $prog['nominal_per_warga'];
                $list_khusus[] = $prog['nama_program'] . " (Rp " . number_format($prog['nominal_per_warga'], 0, ',', '.') . ")";
            }

            // 1b. Hitung Tunggakan Denda Ronda
            $rondaModel = new \App\Models\Ronda();
            $unpaidDenda = $rondaModel->getDendaBelumLunasByWarga($warga['id']);
            $total_denda = 0;
            $list_denda = [];
            foreach ($unpaidDenda as $d) {
                $total_denda += $d['nominal'];
                $list_denda[] = "Denda Ronda Tanggal " . date('d/m/Y', strtotime($d['tanggal'])) . " (Rp " . number_format($d['nominal'], 0, ',', '.') . ")";
            }

            // 2. Hitung Tunggakan Bulanan
            $bulan_menunggak = [];
            $total_bulanan = 0;

            if (($warga['wajib_iuran'] ?? 'ya') != 'tidak') {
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

                for ($i = $start_month; $i <= $bulan_sekarang; $i++) {
                    if (!isset($dataIuran[$warga['id']][$i])) {
                        $bulan_menunggak[] = $this->getNamaBulan($i);
                        $total_bulanan += $warga['nominal_iuran'];
                    }
                }
            }

            // Hanya masukkan jika ada tunggakan (Bulanan ATAU Khusus ATAU Denda)
            if (!empty($bulan_menunggak) || !empty($unpaidPrograms) || !empty($unpaidDenda)) {

                $total_warga = $total_bulanan + $total_khusus + $total_denda;

                $laporanTunggakan[] = [
                    'id' => $warga['id'], // Penting untuk Link
                    'nama' => $warga['nama_warga'],
                    'jenis_kelamin' => $warga['jenis_kelamin'],
                    'status_perkawinan' => $warga['status_perkawinan'],
                    'alamat' => $warga['alamat'],
                    'no_rumah' => $warga['no_rumah'],

                    // Info Bulanan
                    'bulan' => implode(", ", $bulan_menunggak),
                    'username' => $warga['nama_warga'],
                    'jumlah_bulan' => count($bulan_menunggak),
                    'total_bulanan' => $total_bulanan,

                    // Info Khusus (Gabungan khusus & denda ronda)
                    'list_khusus' => array_merge($list_khusus, $list_denda),
                    'total_khusus' => $total_khusus + $total_denda,

                    // Grand Total Warga
                    'total' => $total_warga
                ];
                $totalTunggakanGlobal += $total_warga;
            }
        }

        // Sorting berdasarkan Nama
        usort($laporanTunggakan, function ($a, $b) {
            return strcasecmp($a['nama'], $b['nama']);
        });

        // Pagination Logic (Array Slice)
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $limit = 10;
        $totalItems = count($laporanTunggakan);

        $paginator = new \App\Core\Paginator($totalItems, $limit, $page, "?tahun=$tahun&page=(:num)");
        $pagedTunggakan = array_slice($laporanTunggakan, $paginator->getOffset(), $paginator->getLimit());

        echo $this->twig->render('pages/iuran/tunggakan.twig', [
            'title' => 'Laporan Tunggakan',
            'active_menu' => 'laporan_tunggakan',
            'tahun' => $tahun,
            'list_tunggakan' => $pagedTunggakan,
            'grand_total' => $totalTunggakanGlobal,
            'pagination' => $paginator->getPaginationData()
        ]);
    }

    // 7. FORM SETTING IURAN MASSAL (YANG HILANG)
    public function massal()
    {
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $limit = 10;

        // Gunakan WargaModel untuk count & paginate
        $totalItems = $this->wargaModel->countAll('aktif');
        $paginator = new \App\Core\Paginator($totalItems, $limit, $page, "?page=(:num)");

        $listWarga = $this->wargaModel->paginate('aktif', $paginator->getLimit(), $paginator->getOffset());

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/iuran/massal.twig', [
            'title' => 'Pengaturan Iuran Massal',
            'active_menu' => 'iuran',
            'list_warga' => $listWarga,
            'flash' => $flash,
            'pagination' => $paginator->getPaginationData()
        ]);
    }

    // 8. PROSES UPDATE MASSAL (YANG HILANG)
    public function updateMassal()
    {
        // Di dalam method updateMassal()
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Gagal memverifikasi keamanan form. Silakan refresh halaman.'];
            $this->redirect('/iuran/massal');
            return;
        }

        // Cek Mode Global
        if (isset($_POST['mode']) && $_POST['mode'] == 'global') {
            $nominalGlobal = intval($_POST['global_nominal']);

            try {
                $sql = "UPDATE warga SET nominal_iuran = :nominal WHERE status = 'aktif'";
                $stmt = $this->db->prepare($sql);
                $stmt->execute(['nominal' => $nominalGlobal]);

                $count = $stmt->rowCount();
                $_SESSION['flash'] = ['type' => 'success', 'msg' => "Berhasil memperbarui nominal untuk SEMUA ($count) warga aktif."];
            } catch (\Exception $e) {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal update global: ' . $e->getMessage()];
            }

            $this->redirect('/iuran/massal');
            return;
        }

        // Logic Update Per Halaman (Existing)
        $nominals = $_POST['nominal'] ?? [];
        $sukses = 0;

        $this->db->beginTransaction();
        try {
            $sql = "UPDATE warga SET nominal_iuran = :nominal WHERE id = :id";
            $stmt = $this->db->prepare($sql);

            foreach ($nominals as $id_warga => $nominal) {
                $stmt->execute([
                    'nominal' => intval($nominal),
                    'id' => intval($id_warga)
                ]);
                $sukses++;
            }

            $this->db->commit();
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "Berhasil memperbarui nominal untuk $sukses warga."];

        } catch (\Exception $e) {
            $this->db->rollBack();
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal update massal: ' . $e->getMessage()];
        }

        $this->redirect('/iuran/massal');
    }

    private function getNamaBulan($i)
    {
        $bulan = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
        return $bulan[$i];
    }

    public function cetakKartu($id)
    {
        $startYear = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');

        // Ambil Data Warga
        $warga = $this->wargaModel->find($id);
        if (!$warga)
            $this->redirect('/iuran');

        // Ambil Data Pengaturan (Kop Surat)
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        // Ambil Data Pembayaran untuk 4 Tahun (Looping)
        $pembayaranList = [];
        for ($i = 0; $i < 4; $i++) {
            $currentYear = $startYear + $i;

            $sql = "SELECT * FROM iuran WHERE id_warga = :id AND tahun = :thn";
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['id' => $id, 'thn' => $currentYear]);
            $rawRows = $stmt->fetchAll();

            // Simpan data per tahun
            $pembayaranList[$currentYear] = $this->iuranModel->processForCardDisplay($rawRows);
        }

        // Render View Khusus Cetak
        echo $this->twig->render('pages/iuran/cetak_kartu_fisik.twig', [
            'warga' => $warga,
            'start_year' => $startYear,
            'p' => $settings,
            'pembayaran_list' => $pembayaranList, // Pass array 4 tahun
            // Helper bulan
            'bulan_list' => [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember']
        ]);
    }

    public function cetakMassal()
    {
        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');
        $mode = isset($_GET['mode']) ? $_GET['mode'] : 'standard'; // standard or 4tahun

        // 1. Ambil Semua Warga (Aktif + Non-Aktif yg ada transaksi)
        $listWarga = $this->wargaModel->getAllForIuranReport($tahun);

        // 2. Ambil Setting (Kop Surat)
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        // 3. Ambil Data Pembayaran sesuai Mode
        $dataIuran = [];

        if ($mode == '4tahun') {
            // MODE 4 TAHUN: Ambil range 4 tahun
            $startYear = $tahun;
            $endYear = $tahun + 3;

            // Ambil semua data dalam range
            $sql = "SELECT * FROM iuran WHERE tahun >= :start AND tahun <= :end";
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['start' => $startYear, 'end' => $endYear]);
            $rawIuran = $stmt->fetchAll();

            // Grouping: [warga_id][tahun][bulan]
            foreach ($rawIuran as $row) {
                // Pre-process display (sederhana)
                // Note: Logic processForCardDisplay agak berat jika dipanggil ribuan kali.
                // Kita replicate simple logic di sini atau gunakan bulk processing jika perlu.
                // Untuk sekarang kita manual formatting demi performa massal.
                $wId = $row['id_warga'];
                $th = $row['tahun'];
                $bln = intval($row['bulan']); // Pastikan int

                // Kita simpan raw dulu, nanti di-render view atau process simple
                // Agar konsisten dengan view, kita butuh field 'display_text', 'display_nominal', 'jumlah_bayar', 'tanggal_bayar'
                // Di sini kita asumsikan 1 bulan 1 row utama (transaksi terakhir/terbesar)
                // Jika ada multiple transaksi per bulan, ambil yang success/terakhir.
                // Simple override:
                $dataIuran[$wId][$th][$bln] = [
                    'tanggal_bayar' => $row['tanggal_bayar'],
                    'jumlah_bayar' => $row['jumlah_bayar'],
                    'display_nominal' => $row['jumlah_bayar'], // Default
                    'display_text' => null
                ];
            }

            // Note: Data massal 4 tahun mungkin tidak perlu "Total Batch" logic yang rumit kecuali diminta.
            // Logic "Total Batch" di code lama (standard mode) sangat spesifik untuk menghandle cicilan di tanggal yang sama.
            // Untuk mode 4 tahun ini kita pakai simplifikasi: 1 bulan = 1 entry transaksi.

        } else {
            // MODE STANDARD: 1 Tahun (Logic Lama)
            // 3. Ambil Semua Data Pembayaran Tahun Ini
            $sql = "SELECT * FROM iuran WHERE tahun = :thn";
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['thn' => $tahun]);

            // 3b. PROSES DATA: Grouping by Date untuk Akumulasi Nominal (Logic Lama)
            $rawIuran = $stmt->fetchAll();

            // Group per Warga
            $iuranPerWarga = [];
            foreach ($rawIuran as $row) {
                $iuranPerWarga[$row['id_warga']][] = $row;
            }

            foreach ($iuranPerWarga as $idWarga => $transaksiList) {
                // Group per Tanggal Bayar
                $byDate = [];
                foreach ($transaksiList as $t) {
                    $byDate[$t['tanggal_bayar']][] = $t;
                }

                foreach ($byDate as $tgl => $batch) {
                    $totalBatch = 0;
                    $maxBulan = 0;

                    // Hitung total dan cari bulan terakhir di batch ini
                    foreach ($batch as $item) {
                        $totalBatch += $item['jumlah_bayar'];
                        if ($item['bulan'] > $maxBulan)
                            $maxBulan = $item['bulan'];
                    }

                    // Assign data kembali
                    foreach ($batch as $item) {
                        $idxBulan = intval($item['bulan']);

                        // Logic: Nominal hanya muncul di bulan terbesar (terakhir) pada batch tanggal tersebut
                        if ($idxBulan == $maxBulan) {
                            $item['display_nominal'] = $totalBatch;
                            $item['display_text'] = null;
                        } else {
                            $item['display_nominal'] = null;
                            $item['display_text'] = 'LUNAS'; // Tambahkan ini
                        }

                        $dataIuran[$idWarga][$idxBulan] = $item;
                    }
                }
            }
        }

        // 4. Render View Khusus Massal
        echo $this->twig->render('pages/iuran/cetak_massal.twig', [
            'list_warga' => $listWarga,
            'data_iuran' => $dataIuran,
            'tahun' => $tahun,
            'mode' => $mode, // Pass Mode
            'p' => $settings,
            'bulan_list' => [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember']
        ]);
    }

    public function cetak()
    {
        // 1. Ambil Filter Tahun
        $tahun = $_GET['tahun'] ?? date('Y');

        // 2. Ambil Pengaturan (Kop Surat)
        $db = Database::getInstance();
        $settings = [];
        try {
            $stmtSetting = $db->query("SELECT nama_pengaturan, nilai_pengaturan FROM pengaturan");
            while ($row = $stmtSetting->fetch()) {
                $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
            }
        } catch (\Exception $e) {
            $settings['nama_organisasi'] = 'RUKUN TETANGGA';
        }

        // 3. LOGIKA YANG DIPERBAIKI (Menggunakan tabel Warga & Iuran yang valid)
        $listWarga = $this->wargaModel->getAll();
        $dataIuran = $this->iuranModel->getByTahun($tahun);

        // Tentukan batas bulan yang harus dicek
        $bulanSekarang = ($tahun == date('Y')) ? date('n') : 12;
        if ($tahun > date('Y'))
            $bulanSekarang = 0;

        $listTunggakan = [];

        foreach ($listWarga as $warga) {
            if (($warga['status_warga'] ?? '') == 'Pindah')
                continue;
            if (($warga['status_warga'] ?? '') == 'Meninggal')
                continue;

            // 1. Tunggakan Iuran Khusus
            $unpaidPrograms = $this->iuranKhususModel->getUnpaidProgramsByWarga($warga['id']);
            $totalKhususWarga = 0;
            $listKhusus = [];
            foreach ($unpaidPrograms as $prog) {
                $totalKhususWarga += $prog['nominal_per_warga'];
                $listKhusus[] = $prog['nama_program'];
            }

            // 1b. Tunggakan Denda Ronda
            $rondaModel = new \App\Models\Ronda();
            $unpaidDenda = $rondaModel->getDendaBelumLunasByWarga($warga['id']);
            $totalDendaWarga = 0;
            $listDenda = [];
            foreach ($unpaidDenda as $d) {
                $totalDendaWarga += $d['nominal'];
                $listDenda[] = "Denda Ronda: " . date('d/m/Y', strtotime($d['tanggal']));
            }

            // 2. Tunggakan Bulanan
            $bulanNunggak = [];
            $totalTagihanWarga = 0;
            $nominalPerBulan = intval($warga['nominal_iuran'] ?? 0);

            if (($warga['wajib_iuran'] ?? 'ya') != 'tidak') {
                // Loop dari bulan 1 sampai bulan ini/Desember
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

                for ($i = $start_month; $i <= $bulanSekarang; $i++) {
                    // Cek apakah data pembayaran ada di array iuranModel
                    if (!isset($dataIuran[$warga['id']][$i])) {
                        // Jika tidak ada, catat sebagai tunggakan
                        $bulanNunggak[] = $this->getNamaBulan($i);
                        $totalTagihanWarga += $nominalPerBulan;
                    }
                }
            }

            // Jika ada tunggakan, masukkan ke list
            if (!empty($bulanNunggak) || !empty($unpaidPrograms) || !empty($unpaidDenda)) {
                $listTunggakan[] = [
                    'nama_warga' => $warga['nama_warga'],
                    'jenis_kelamin' => $warga['jenis_kelamin'],
                    'status_perkawinan' => $warga['status_perkawinan'],
                    'alamat' => $warga['alamat'] ?? '',    // PERBAIKAN: Menggunakan 'alamat', bukan 'blok_rumah'
                    'nomor_rumah' => $warga['no_rumah'],
                    'jumlah_bulan' => count($bulanNunggak),
                    'rincian_bulan' => implode(", ", $bulanNunggak),
                    'list_khusus' => implode(", ", array_merge($listKhusus, $listDenda)),
                    'total_tagihan' => $totalTagihanWarga + $totalKhususWarga + $totalDendaWarga
                ];
            }
        }

        // 4. Render ke Template
        echo $this->twig->render('pages/iuran/cetak_tunggakan.twig', [
            'p' => $settings,
            'list_tunggakan' => $listTunggakan,
            'tahun' => $tahun,
            'nama_kas' => 'Iuran Warga'
        ]);
    }

    // 9. LAPORAN MATRIKS IURAN (New Feature)
    public function laporan()
    {
        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');
        $isExcel = isset($_GET['export']) && $_GET['export'] == 'excel';

        // 1. Ambil Warga (Aktif + Non-Aktif yg ada transaksi)
        $listWarga = $this->wargaModel->getAllForIuranReport($tahun);

        // 1b. Ambil Pengaturan (Kop Surat)
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        // 2. Ambil Data Iuran (Raw) - Fetch Dues for Year X OR Payments made in Year X
        $sql = "SELECT * FROM iuran WHERE tahun = :thn OR YEAR(tanggal_bayar) = :thn";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['thn' => $tahun]);
        $rawIuran = $stmt->fetchAll();

        // 3. Grouping per Warga
        $iuranPerWarga = [];
        foreach ($rawIuran as $row) {
            $iuranPerWarga[$row['id_warga']][] = $row;
        }

        // 4. Proses Aggregasi & Hitung Total Vertikal
        $dataIuran = [];
        $totalPerBulan = array_fill(1, 12, 0);

        foreach ($listWarga as $w) {
            $id = $w['id'];
            $rows = $iuranPerWarga[$id] ?? [];

            // Gunakan Helper Aggregasi yang sudah dibuat
            $processed = $this->iuranModel->processForCardDisplay($rows, $tahun);
            $dataIuran[$id] = $processed;

            // Hitung Total Vertikal
            foreach ($processed as $bln => $item) {
                $nominal = 0;
                if (isset($item['display_nominal']) && $item['display_nominal'] > 0) {
                    $nominal = $item['display_nominal'];
                } elseif (!isset($item['display_text']) && isset($item['jumlah_bayar'])) {
                    // Fallback jika logic aggregasi tidak set property (single item)
                    $nominal = $item['jumlah_bayar'];
                }

                $totalPerBulan[$bln] += $nominal;
            }
        }

        // 5. Render View
        if ($isExcel) {
            header("Content-Type: application/vnd.ms-excel");
            header("Content-Disposition: attachment; filename=Laporan_Iuran_$tahun.xls");
            header("Pragma: no-cache");
            header("Expires: 0");
        }

        echo $this->twig->render('pages/iuran/laporan.twig', [
            'title' => "Laporan Matriks Iuran $tahun",
            'is_excel' => $isExcel,
            'tahun' => $tahun,
            'p' => $settings,
            'list_warga' => $listWarga,
            'data_iuran' => $dataIuran,
            'total_per_bulan' => $totalPerBulan,
            'bulan_list' => [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des']
        ]);
    }

    // Laporan Matriks Sederhana (View Only)
    public function laporan_simple()
    {
        $tahun = $_GET['tahun'] ?? date('Y');

        // 1. Ambil Warga (Aktif + Non-Aktif yg ada transaksi)
        // Sorting Logic
        $sort = $_GET['sort'] ?? 'nama';
        $orderBy = "nama_warga ASC"; // Default

        // Ambil Data Warga
        $listWarga = $this->wargaModel->getAllForIuranReport($tahun);

        if ($sort == 'rumah') {
            usort($listWarga, function ($a, $b) {
                // Natural sort handles "No 2" vs "No 10" correctly
                $c = strnatcmp($a['no_rumah'], $b['no_rumah']);
                if ($c == 0)
                    return strcasecmp($a['nama_warga'], $b['nama_warga']);
                return $c;
            });
        } else {
            usort($listWarga, function ($a, $b) {
                return strcasecmp($a['nama_warga'], $b['nama_warga']);
            });
        }

        // 2. Ambil Data Iuran (Raw) - Fetch Dues for Year X OR Payments made in Year X
        $sql = "SELECT * FROM iuran WHERE tahun = :thn OR YEAR(tanggal_bayar) = :thn";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['thn' => $tahun]);
        $rawIuran = $stmt->fetchAll();

        // 3. Grouping per Warga
        $iuranPerWarga = [];
        foreach ($rawIuran as $row) {
            $iuranPerWarga[$row['id_warga']][] = $row;
        }

        // 4. Proses Aggregasi
        $dataIuran = [];
        $totalPerBulan = array_fill(1, 12, 0);

        foreach ($listWarga as $w) {
            $id = $w['id'];
            $rows = $iuranPerWarga[$id] ?? [];

            // Gunakan Helper Aggregasi yang sudah dibuat
            $processed = $this->iuranModel->processForCardDisplay($rows, $tahun);
            $dataIuran[$id] = $processed;

            // Hitung Total Vertikal (Hanya Nominal Cash Flow yang dihitung)
            foreach ($processed as $bln => $data) {
                if (isset($data['display_nominal'])) {
                    $totalPerBulan[$bln] += $data['display_nominal'];
                }
            }
        }

        $bulanList = [
            1 => 'Jan',
            2 => 'Feb',
            3 => 'Mar',
            4 => 'Apr',
            5 => 'Mei',
            6 => 'Jun',
            7 => 'Jul',
            8 => 'Agu',
            9 => 'Sep',
            10 => 'Okt',
            11 => 'Nov',
            12 => 'Des'
        ];

        echo $this->twig->render('pages/iuran/laporan_simple.twig', [
            'title' => 'Laporan Matriks Iuran ' . $tahun,
            'active_menu' => 'laporan',
            'active_submenu' => 'laporan_simple',
            'tahun' => $tahun,
            'list_warga' => $listWarga,
            'data_iuran' => $dataIuran,
            'total_per_bulan' => $totalPerBulan,
            'bulan_list' => $bulanList,
            'current_sort' => $sort,
            'base_url' => Url::base()
        ]);
    }

    public function cetakStruk($id)
    {
        $warga = $this->wargaModel->find($id);
        if (!$warga)
            $this->redirect('/iuran');

        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');

        $transaksi = $this->iuranModel->getByWargaTahun($id, $tahun);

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
        $tunggakan_khusus = $this->iuranKhususModel->getUnpaidProgramsByWarga($id);

        // Hitung Tunggakan Denda Ronda
        $rondaModel = new \App\Models\Ronda();
        $tunggakan_denda = $rondaModel->getDendaBelumLunasByWarga($id);

        // Group denda by month
        $denda_grouped = [];
        $bulan_indo = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        foreach ($tunggakan_denda as $d) {
            $month_num = intval(date('n', strtotime($d['tanggal'])));
            $month_name = $bulan_indo[$month_num];
            if (!isset($denda_grouped[$month_num])) {
                $denda_grouped[$month_num] = [
                    'bulan' => $month_name,
                    'count' => 0,
                    'nominal' => 0
                ];
            }
            $denda_grouped[$month_num]['count']++;
            $denda_grouped[$month_num]['nominal'] += $d['nominal'];
        }
        ksort($denda_grouped);
        $denda_grouped = array_values($denda_grouped);

        // Settings untuk Header Struk
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        // Grand Total
        $total_khusus = 0;
        foreach ($tunggakan_khusus as $k) {
            $total_khusus += $k['nominal_per_warga'];
        }
        $total_denda = 0;
        foreach ($tunggakan_denda as $d) {
            $total_denda += $d['nominal'];
        }
        $grand_total = $total_tunggakan + $total_khusus + $total_denda;

        echo $this->twig->render('pages/iuran/cetak_tagihan_struk.twig', [
            'warga' => $warga,
            'tahun' => $tahun,
            'list_bulanan' => $list_menunggak,
            'total_bulanan' => $total_tunggakan,
            'list_khusus' => $tunggakan_khusus,
            'list_denda' => $denda_grouped,
            'total_denda' => $total_denda,
            'grand_total' => $grand_total,
            'p' => $settings,
            'now' => date('d/m/Y H:i')
        ]);
    }


    public function getJsonStruk($id)
    {
        header('Content-Type: application/json');

        $warga = $this->wargaModel->find($id);
        if (!$warga) {
            echo json_encode(['status' => 'error', 'msg' => 'Data warga tidak ditemukan']);
            return;
        }

        $tahun = isset($_GET['tahun']) ? intval($_GET['tahun']) : date('Y');
        $transaksi = $this->iuranModel->getByWargaTahun($id, $tahun);

        // Hitung Tunggakan Bulanan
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
        $tunggakan_khusus = $this->iuranKhususModel->getUnpaidProgramsByWarga($id);

        // Hitung Tunggakan Denda Ronda
        $rondaModel = new \App\Models\Ronda();
        $tunggakan_denda = $rondaModel->getDendaBelumLunasByWarga($id);

        // Group denda by month
        $denda_grouped = [];
        $bulan_indo = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        foreach ($tunggakan_denda as $d) {
            $month_num = intval(date('n', strtotime($d['tanggal'])));
            $month_name = $bulan_indo[$month_num];
            if (!isset($denda_grouped[$month_num])) {
                $denda_grouped[$month_num] = [
                    'bulan' => $month_name,
                    'count' => 0,
                    'nominal' => 0
                ];
            }
            $denda_grouped[$month_num]['count']++;
            $denda_grouped[$month_num]['nominal'] += $d['nominal'];
        }
        ksort($denda_grouped);
        $denda_grouped = array_values($denda_grouped);

        // Settings untuk Header Struk
        $stmtSetting = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmtSetting->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }

        // Grand Total
        $total_khusus = 0;
        foreach ($tunggakan_khusus as $k) {
            $total_khusus += $k['nominal_per_warga'];
        }
        $total_denda = 0;
        foreach ($tunggakan_denda as $d) {
            $total_denda += $d['nominal'];
        }
        $grand_total = $total_tunggakan + $total_khusus + $total_denda;

        echo json_encode([
            'status' => 'success',
            'warga' => $warga,
            'settings' => $settings,
            'tahun' => $tahun,
            'list_bulanan' => $list_menunggak,
            'total_bulanan' => $total_tunggakan,
            'list_khusus' => $tunggakan_khusus,
            'list_denda' => $denda_grouped,
            'total_denda' => $total_denda,
            'grand_total' => $grand_total,
            'formatted_total' => number_format($grand_total, 0, ',', '.'),
            'date' => date('d/m/Y H:i')
        ]);
    }
}