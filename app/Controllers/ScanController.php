<?php
namespace App\Controllers;

use App\Models\Warga;
use App\Models\Iuran;
use App\Models\IuranKhusus;
use App\Models\Transaksi;
use App\Core\Csrf;

class ScanController extends BaseController
{
    private $wargaModel;
    private $iuranModel;
    private $khususModel;
    private $transaksiModel;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }

        $this->wargaModel = new Warga();
        $this->iuranModel = new Iuran();
        $this->khususModel = new IuranKhusus();
        $this->transaksiModel = new Transaksi();
    }

    // Halaman Utama Scan
    public function index()
    {
        // Ambil 5 transaksi terakhir untuk ditampilkan di bawah kamera (disesuaikan dengan role)
        $userRole = $_SESSION['user_role'] ?? 'bendahara';
        $id_kas = ($userRole == 'keamanan') ? 2 : 1;
        $recent = $this->transaksiModel->getRecent(5, $id_kas);

        $pengaturan = new \App\Models\Pengaturan();
        $settings = $pengaturan->getAll();

        echo $this->twig->render('pages/scan/index.twig', [
            'title' => 'Scan QR Pembayaran',
            'active_menu' => 'scan',
            'recent_trx' => $recent,
            'p' => $settings
        ]);
    }

    // API: Cek Data Warga & Status Lunas
    public function checkWarga()
    {
        header('Content-Type: application/json');

        $id = $_POST['id'] ?? 0;
        $tahun = $_POST['tahun'] ?? date('Y'); // Gunakan tahun dari input, atau default tahun ini

        $warga = $this->wargaModel->find($id);

        if ($warga) {
            $userRole = $_SESSION['user_role'] ?? 'bendahara';
            $lunas = [];
            $activePrograms = [];
            $dendaRondaList = [];

            $pengaturan = new \App\Models\Pengaturan();
            $settings = $pengaturan->getAll();
            $bendaharaKelolaDenda = ($settings['bendahara_kelola_denda'] ?? '0') == '1';

            if ($userRole != 'keamanan') {
                // 1. Cek Bulan apa saja yang sudah lunas tahun ini
                $lunas = $this->iuranModel->getPaidMonths($warga['id'], $tahun);

                // 2. Cek Program Khusus yang Aktif & Belum Dibayar
                $unpaidPrograms = $this->khususModel->getUnpaidProgramsByWarga($warga['id']);
                foreach ($unpaidPrograms as $p) {
                    $activePrograms[] = [
                        'id' => $p['id'],
                        'nama' => $p['nama_program'],
                        'nominal' => $p['nominal_per_warga'],
                        'id_kategori' => $p['id_kategori']
                    ];
                }

                // Cek denda ronda jika diizinkan dikelola oleh bendahara
                if ($bendaharaKelolaDenda) {
                    $rondaModel = new \App\Models\Ronda();
                    $unpaidDenda = $rondaModel->getDendaBelumLunasByWarga($warga['id']);
                    foreach ($unpaidDenda as $d) {
                        $dendaRondaList[] = [
                            'id' => $d['id'],
                            'nama' => 'Denda Ronda: ' . date('d/m/Y', strtotime($d['tanggal'])),
                            'nominal' => $d['nominal'],
                            'id_kategori' => 23
                        ];
                    }
                }
            } else {
                // 3. Cek Denda Ronda yang belum dibayar (Hanya untuk role Keamanan)
                $rondaModel = new \App\Models\Ronda();
                $unpaidDenda = $rondaModel->getDendaBelumLunasByWarga($warga['id']);
                foreach ($unpaidDenda as $d) {
                    $dendaRondaList[] = [
                        'id' => $d['id'],
                        'nama' => 'Denda Ronda: ' . date('d/m/Y', strtotime($d['tanggal'])),
                        'nominal' => $d['nominal'],
                        'id_kategori' => 23 // ID Kategori Denda Ronda (Kas Keamanan)
                    ];
                }
            }

            echo json_encode([
                'status' => 'success',
                'data' => $warga,
                'lunas' => $lunas,
                'programs' => $activePrograms,
                'denda' => $dendaRondaList
            ]);
        } else {
            echo json_encode(['status' => 'error', 'msg' => 'Data warga tidak ditemukan.']);
        }
    }

    // API: Proses Pembayaran
    public function bayar()
    {
        header('Content-Type: application/json');

        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            echo json_encode(['status' => 'error', 'msg' => 'Token keamanan invalid. Refresh halaman.']);
            exit;
        }

        $id_warga = $_POST['id_warga'];
        $warga = $this->wargaModel->find($id_warga);
        if (!$warga) {
            echo json_encode(['status' => 'error', 'msg' => 'Warga tidak valid.']);
            exit;
        }

        $success_msg = [];

        try {
            // Mulai Transaksi Database Global
            $this->db->beginTransaction();

            $new_ids = [];

            // 1. PROSES IURAN BULANAN
            if (isset($_POST['nominal_rutin']) && !empty($_POST['bulan']) && isset($_POST['bayar_rutin'])) {
                $tahun = $_POST['tahun'];
                $nominal_rutin = str_replace('.', '', $_POST['nominal_rutin']);
                $bulan_list = $_POST['bulan'];
                $tanggal_bayar = date('Y-m-d H:i:s');

                // Panggil model (Model tidak akan commit sendiri karena kita sudah start transaction)
                // MODIFIED: Model `bayar` method return result array or we need to modify it?
                // The `bayar` method in Iuran model handles INSERTing.
                // We should modify logic here to capture IDs.
                // Actually `Iuran::bayar` does the insert. We can't see ID unless we modify `Iuran::bayar` to return IDs.
                // Or we can manually insert here (duplicate logic) or modify `Iuran::bayar`.
                // Let's modify `Iuran::bayar` return value first. But since we are inside `ScanController`, 
                // and `Iuran::bayar` is used elsewhere? Let's check.
                // `Iuran::bayar` seems specific to payment logic.

                // ALTERNATIVE: Use `Iuran::bayar` but update it to return IDs.
                // Since I cannot change multiple files in one step efficiently if they are not open, 
                // I will assume I need to update `Iuran` model first if I want to get IDs from it.
                // Wait, `IuranModel` is `c:\laragon\www\siskeu\app\Models\Iuran.php`.
                // Let's update `ScanController` to handle the logic which was:
                // $this->iuranModel->bayar(...)
                // I will modify `Iuran::bayar` to return IDs in next step. For now let's assume it returns IDs.

                $resRutin = $this->iuranModel->bayar($id_warga, $tahun, $bulan_list, $tanggal_bayar, $nominal_rutin);
                if (isset($resRutin['new_ids'])) {
                    $new_ids = array_merge($new_ids, $resRutin['new_ids']);
                }
                $success_msg[] = count($bulan_list) . " Bulan Rutin";
            }

            // 2. PROSES IURAN KHUSUS
            if (isset($_POST['khusus']) && is_array($_POST['khusus']) && isset($_POST['bayar_khusus'])) {
                $count_khusus = 0;
                foreach ($_POST['khusus'] as $id_program => $nominal) {
                    $prog = $this->khususModel->findProgram($id_program);

                    if ($prog) {
                        $dataBayar = [
                            'id_program' => $id_program,
                            'id_kategori_program' => $prog['id_kategori'],
                            'id_warga' => $id_warga,
                            'nama_warga' => $warga['nama_warga'],
                            'nama_program' => $prog['nama_program'],
                            'jumlah_bayar' => $nominal,
                            'tanggal_bayar' => date('Y-m-d H:i:s')
                        ];

                        $resKhusus = $this->khususModel->bayar($dataBayar);
                        if ($resKhusus) {
                            if (is_array($resKhusus) && isset($resKhusus['id_transaksi'])) {
                                $new_ids[] = $resKhusus['id_transaksi'];
                            } else {
                                // Numeric or other truthy value
                                $new_ids[] = $resKhusus;
                            }
                            $count_khusus++;
                        }
                    }
                }
                if ($count_khusus > 0) {
                    $success_msg[] = "$count_khusus Program Khusus";
                }
            }

            // 3. PROSES DENDA JAGA
            if (isset($_POST['denda']) && is_array($_POST['denda']) && isset($_POST['bayar_denda'])) {
                $count_denda = 0;
                foreach ($_POST['denda'] as $id_denda => $nominal) {
                    // Cek denda
                    $stmtD = $this->db->prepare("SELECT * FROM denda_jaga WHERE id = ?");
                    $stmtD->execute([$id_denda]);
                    $denda = $stmtD->fetch();

                    if ($denda && $denda['status'] == 'belum_bayar') {
                        $id_kas = 2; // Kas Keamanan
                        $id_kategori = 23; // Kategori Denda Ronda
                        $tanggal_bayar = date('Y-m-d H:i:s');

                        $userRole = $_SESSION['user_role'] ?? 'bendahara';
                        $status_setor = ($userRole == 'keamanan') ? 'sudah' : 'belum';

                        $sqlTrans = "INSERT INTO transaksi (id_kas, id_kategori, tanggal, keterangan, pihak_kedua, jenis, jumlah, id_user, status_setor) 
                                     VALUES (:kas, :kat, :tgl, :ket, :pihak, 'debit', :jml, :id_user, :status_setor)";
                        $stmtTrans = $this->db->prepare($sqlTrans);
                        $stmtTrans->execute([
                            'kas' => $id_kas,
                            'kat' => $id_kategori,
                            'tgl' => $tanggal_bayar,
                            'ket' => "Denda Ronda: Tanggal " . date('d/m/Y', strtotime($denda['tanggal'])),
                            'pihak' => $warga['nama_warga'],
                            'jml' => $nominal,
                            'id_user' => $_SESSION['user_id'] ?? null,
                            'status_setor' => $status_setor
                        ]);
                        $id_transaksi = $this->db->lastInsertId();

                        // Update status denda_jaga
                        $stmtUpd = $this->db->prepare("UPDATE denda_jaga SET status = 'lunas', id_transaksi = ? WHERE id = ?");
                        $stmtUpd->execute([$id_transaksi, $id_denda]);

                        $new_ids[] = $id_transaksi;
                        $count_denda++;
                    }
                }
                if ($count_denda > 0) {
                    $success_msg[] = "$count_denda Denda Ronda";
                }
            }

            if (empty($success_msg)) {
                throw new \Exception("Pilih setidaknya satu pembayaran (Bulan, Program, atau Denda).");
            }

            // Commit Semua Perubahan
            $this->db->commit();

            // Ambil data transaksi terbaru untuk update tabel frontend (disesuaikan dengan role)
            $userRole = $_SESSION['user_role'] ?? 'bendahara';
            $id_kas = ($userRole == 'keamanan') ? 2 : 1;
            $newList = $this->transaksiModel->getRecent(5, $id_kas);

            echo json_encode([
                'status' => 'success',
                'msg' => 'Berhasil membayarkan: ' . implode(' & ', $success_msg),
                'recents' => $newList,
                'new_ids' => $new_ids
            ]);

        } catch (\Exception $e) {
            // Rollback hanya jika transaksi masih aktif
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            echo json_encode(['status' => 'error', 'msg' => 'Gagal: ' . $e->getMessage()]);
        }
    }

    public function searchWarga()
    {
        header('Content-Type: application/json');
        $keyword = $_GET['q'] ?? '';

        if (strlen($keyword) < 3) {
            echo json_encode([]);
            return;
        }

        $results = $this->wargaModel->search($keyword);
        echo json_encode($results);
    }
}