<?php
namespace App\Controllers;

use App\Models\Warga;
use App\Models\Iuran;
use App\Models\Transaksi;
use App\Core\Csrf;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MigrasiController extends BaseController
{
    private $wargaModel;
    private $iuranModel;
    private $transaksiModel;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }

        $this->wargaModel = new Warga();
        $this->iuranModel = new Iuran();
        $this->transaksiModel = new Transaksi();
    }

    public function index()
    {
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/migrasi/index.twig', [
            'title' => 'Import Data Excel',
            'active_menu' => 'migrasi',
            'flash' => $flash
        ]);
    }

    public function proses()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        $jenis = $_POST['jenis_data']; // 'warga' atau 'iuran'

        if (isset($_FILES['file_excel']) && $_FILES['file_excel']['error'] == 0) {
            $file = $_FILES['file_excel']['tmp_name'];

            try {
                // Load file excel
                $spreadsheet = IOFactory::load($file);
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray();

                // Hapus header (baris pertama)
                unset($rows[0]);

                $sukses = 0;
                $gagal = 0;

                $this->db->beginTransaction();

                if ($jenis == 'warga') {
                    foreach ($rows as $row) {
                        // Format Excel Warga: [0]Nama, [1]Alamat, [2]No Rumah, [3]Nominal, [4]Status
                        if (empty($row[0]))
                            continue; // Skip jika nama kosong

                        $nama = trim($row[0]);
                        $alamat = trim($row[1] ?? '-');
                        $noRumah = trim($row[2] ?? '');
                        $nominal = intval($row[3] ?? 15000);
                        $status = strtolower(trim($row[4] ?? 'aktif'));

                        // Cek Duplikat (Berdasarkan Nama)
                        $cek = $this->db->prepare("SELECT id FROM warga WHERE nama_warga = ?");
                        $cek->execute([$nama]);
                        if ($cek->rowCount() > 0) {
                            $gagal++;
                            continue;
                        }

                        // Insert
                        $this->wargaModel->create([
                            'nama_warga' => $nama,
                            'alamat' => $alamat,
                            'no_rumah' => $noRumah,
                            'nominal_iuran' => $nominal,
                            'status' => $status,
                            'wajib_iuran' => 'ya'
                        ]);
                        $sukses++;
                    }
                } elseif ($jenis == 'iuran') {
                    foreach ($rows as $row) {
                        // Format Excel Iuran: [0]Nama Warga, [1]Bulan(Angka), [2]Tahun, [3]Nominal, [4]Tanggal Bayar (Y-m-d)
                        if (empty($row[0]))
                            continue;

                        $namaWarga = trim($row[0]);
                        $bulan = intval($row[1]);
                        $tahun = trim($row[2]);
                        $nominal = intval($row[3]);
                        $tglBayar = trim($row[4]);

                        // Cari ID Warga berdasarkan Nama
                        $stmtW = $this->db->prepare("SELECT id FROM warga WHERE nama_warga = ?");
                        $stmtW->execute([$namaWarga]);
                        $warga = $stmtW->fetch();

                        if ($warga) {
                            $this->iuranModel->bayar($warga['id'], $tahun, [$bulan], $tglBayar, $nominal);
                            $sukses++;
                        } else {
                            $gagal++; // Warga tidak ditemukan
                        }
                    }
                } elseif ($jenis == 'transaksi') {
                    foreach ($rows as $row) {
                        // Format: [0]Tanggal, [1]Keterangan, [2]Jenis, [3]Jumlah, [4]Kategori, [5]PihakKedua
                        if (empty($row[0]) || empty($row[3])) continue;

                        $tanggal = trim($row[0]);
                        $keterangan = trim($row[1]);
                        $jenisTrans = strtolower(trim($row[2])); // debit/kredit
                        $jumlah = intval($row[3]);
                        $namaKategori = trim($row[4] ?? '');
                        $pihakKedua = trim($row[5] ?? null);

                        // Cari ID Kategori
                        $idKategori = null;
                        if (!empty($namaKategori)) {
                            $stmtK = $this->db->prepare("SELECT id FROM kategori WHERE nama_kategori = ?");
                            $stmtK->execute([$namaKategori]);
                            $kat = $stmtK->fetch();
                            if ($kat) {
                                $idKategori = $kat['id'];
                            }
                        }

                        // Simpan
                        $this->transaksiModel->create([
                            'id_kas' => 1, // Default Kas Utama
                            'id_kategori' => $idKategori,
                            'tanggal' => $tanggal,
                            'keterangan' => $keterangan,
                            'pihak_kedua' => $pihakKedua,
                            'jenis' => $jenisTrans,
                            'jumlah' => $jumlah
                        ]);
                        $sukses++;
                    }
                }

                $this->db->commit();
                $_SESSION['flash'] = ['type' => 'success', 'msg' => "Impor Selesai. Berhasil: $sukses, Gagal/Duplikat: $gagal"];

            } catch (\Exception $e) {
                $this->db->rollBack();
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal membaca file: ' . $e->getMessage()];
            }
        } else {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Pilih file Excel terlebih dahulu.'];
        }

        $this->redirect('/migrasi');
    }

    // Fitur Download Template Excel
    public function downloadTemplate($jenis)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        if ($jenis == 'warga') {
            // Header
            $sheet->setCellValue('A1', 'Nama Warga');
            $sheet->setCellValue('B1', 'Jalan / Blok (Alamat)');
            $sheet->setCellValue('C1', 'Nomor Rumah');
            $sheet->setCellValue('D1', 'Nominal Iuran');
            $sheet->setCellValue('E1', 'Status (aktif/pindah)');

            // Contoh Data
            $sheet->setCellValue('A2', 'Budi Santoso');
            $sheet->setCellValue('B2', 'Jl. Merpati');
            $sheet->setCellValue('C2', '12A');
            $sheet->setCellValue('D2', '15000');
            $sheet->setCellValue('E2', 'aktif');

            // Auto size columns
            foreach (range('A', 'E') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }

        } elseif ($jenis == 'iuran') {
            $sheet->setCellValue('A1', 'Nama Warga');
            $sheet->setCellValue('B1', 'Bulan (1-12)');
            $sheet->setCellValue('C1', 'Tahun');
            $sheet->setCellValue('D1', 'Nominal');
            $sheet->setCellValue('E1', 'Tanggal Bayar (YYYY-MM-DD)');

            $sheet->setCellValue('A2', 'Budi Santoso');
            $sheet->setCellValue('B2', '1');
            $sheet->setCellValue('C2', '2025');
            $sheet->setCellValue('D2', '15000');
            $sheet->setCellValue('E2', date('Y-m-d'));

            foreach (range('A', 'E') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
        } elseif ($jenis == 'transaksi') {
            $sheet->setCellValue('A1', 'Tanggal (YYYY-MM-DD)');
            $sheet->setCellValue('B1', 'Keterangan / Uraian');
            $sheet->setCellValue('C1', 'Jenis (debit/kredit)');
            $sheet->setCellValue('D1', 'Jumlah (Angka)');
            $sheet->setCellValue('E1', 'Kategori (Sesuai Master Data)');
            $sheet->setCellValue('F1', 'Pihak Kedua (Opsional)');

            $sheet->setCellValue('A2', date('Y-m-d'));
            $sheet->setCellValue('B2', 'Beli Perlengkapan Kebersihan');
            $sheet->setCellValue('C2', 'kredit');
            $sheet->setCellValue('D2', '50000');
            $sheet->setCellValue('E2', 'Kebersihan & Sampah');
            $sheet->setCellValue('F2', 'Toko Bangunan Jaya');

            foreach (range('A', 'F') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
        }

        $filename = 'template_' . $jenis . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    public function pisahkanAlamat()
    {
        // ... fungsi existing tetap ada jika diperlukan ...
        // Tapi dengan template baru, fungsi ini mungkin jarang dipakai
        // Biarkan untuk backward compatibility
        $wargaList = $this->wargaModel->getAll();
        $count = 0;

        $this->db->beginTransaction();
        try {
            $stmtUpdate = $this->db->prepare("UPDATE warga SET alamat = :jln, no_rumah = :no WHERE id = :id");

            foreach ($wargaList as $w) {
                if (!empty($w['no_rumah']))
                    continue;

                $alamatLama = $w['alamat'];
                $jalan = $alamatLama;
                $nomor = '';

                if (preg_match('/^(.*?)\s*(?:No\.?|Nomor|Blok)\s*([0-9A-Za-z\/\.\-]+)$/i', $alamatLama, $matches)) {
                    $jalan = trim($matches[1]);
                    $nomor = trim($matches[2]);
                } else if (preg_match('/^(.*)\s+(\d+[A-Za-z]*)$/', $alamatLama, $matches)) {
                    $jalan = trim($matches[1]);
                    $nomor = trim($matches[2]);
                }

                if (!empty($nomor)) {
                    $stmtUpdate->execute(['jln' => $jalan, 'no' => $nomor, 'id' => $w['id']]);
                    $count++;
                }
            }

            $this->db->commit();
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "Berhasil memisahkan nomor rumah untuk $count data warga."];

        } catch (\Exception $e) {
            $this->db->rollBack();
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => "Gagal: " . $e->getMessage()];
        }

        $this->redirect('/migrasi');
    }
}