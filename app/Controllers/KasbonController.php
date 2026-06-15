<?php
namespace App\Controllers;

use App\Core\Helper;
use App\Models\Kasbon;
use App\Models\Transaksi;
use App\Models\Kategori;

class KasbonController
{
    protected $twig;
    protected $kasbonModel;
    protected $transaksiModel;
    protected $kategoriModel;

    public function __construct($twig)
    {
        $this->twig = $twig;
        $this->kasbonModel = new Kasbon();
        $this->transaksiModel = new Transaksi();
        $this->kategoriModel = new Kategori();
    }

    public function index()
    {
        $status = $_GET['status'] ?? 'open'; // open vs closed
        $data['kasbon_list'] = $this->kasbonModel->getAll($status);

        // Fetch Kategori for Modal
        $data['kategori_list'] = $this->kategoriModel->getAll();

        $data['title'] = 'Manajemen Kasbon';
        $data['active_menu'] = 'kasbon';
        $data['flash'] = Helper::getFlash();
        $data['current_status'] = $status;

        echo $this->twig->render('pages/kasbon/index.twig', $data);
    }

    public function create()
    {
        $data['kategori_list'] = $this->kategoriModel->getAll();
        // Filter kategori pengeluaran only if needed, but getAll is fine usually
        $data['title'] = 'Ajukan Kasbon';
        $data['active_menu'] = 'kasbon';

        echo $this->twig->render('pages/kasbon/create.twig', $data);
    }

    public function store()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                // 1. Buat Transaksi Pengeluaran
                // Format "Kasbon - [Keperluan]"
                $keperluan = $_POST['keperluan'];
                $ket_transaksi = "Kasbon - " . $keperluan;

                // Pastikan nominal positif
                $nominal = (float) str_replace(['Rp', '.', ' '], '', $_POST['nominal']);

                $transaksiData = [
                    'id_kas' => 1, // Default Kas Utama, nanti bisa dinamis jika perlu
                    'id_kategori' => $_POST['id_kategori'],
                    'tanggal' => $_POST['tanggal_pengajuan'], // Tanggal hari ini/input
                    'keterangan' => $ket_transaksi,
                    'pihak_kedua' => $_POST['nama_penerima'],
                    'jenis' => 'kredit',
                    'jumlah' => $nominal,
                    'path_bukti' => null // Belum ada bukti saat kasbon
                ];

                // Insert transaksi -> Create method return boolean, need ID?
                // Model Transaksi need update to return ID or use lastInsertId
                // Assuming Transaksi::create uses execute(), we need to fetch the last ID.
                // We should modify Transaksi model or just use DB instance here?
                // Let's assume we modify Transaksi::create to return ID or handle it.
                // Or better, let's use the DB instance directly in Controller for atomicity? 
                // No, adhere to patterns.

                // Workaround: Insert using model, then get max ID? Risky but common in simple apps.
                // Better: Use PDO::lastInsertId() inside the model. 
                // But for now, let's rely on the fact that we just inserted it.

                $this->transaksiModel->create($transaksiData);
                // Get the ID of the transaction we just created.
                // Since Transaksi::create currently returns bool, we need to fetch it.
                // Assuming the user is alone, MAX(id) is safe-ish.
                $db = \App\Core\Database::getInstance();
                $id_transaksi = $db->lastInsertId();

                // 2. Buat Record Kasbon
                $kasbonData = [
                    'tanggal_pengajuan' => $_POST['tanggal_pengajuan'],
                    'nama_penerima' => $_POST['nama_penerima'],
                    'nominal_diajukan' => $nominal,
                    'keperluan' => $keperluan,
                    'id_transaksi_keluar' => $id_transaksi
                ];
                $this->kasbonModel->create($kasbonData);

                Helper::setFlash('success', 'Kasbon berhasil diajukan dan tercatat sebagai pengeluaran.');
                Helper::redirect('/kasbon');
            } catch (\Exception $e) {
                Helper::setFlash('danger', 'Gagal mengajukan kasbon: ' . $e->getMessage());
                Helper::redirect('/kasbon');
            }
        }
    }

    public function realisasi($id)
    {
        $kasbon = $this->kasbonModel->find($id);
        if (!$kasbon || $kasbon['status'] != 'open') {
            Helper::setFlash('warning', 'Data kasbon tidak ditemukan atau sudah ditutup.');
            Helper::redirect('/kasbon');
            return;
        }

        $data['kasbon'] = $kasbon;
        $data['title'] = 'Realisasi Kasbon';
        $data['active_menu'] = 'kasbon';
        echo $this->twig->render('pages/kasbon/realisasi.twig', $data);
    }

    public function processRealisasi($id)
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $kasbon = $this->kasbonModel->find($id);
                $nominal_real = (float) str_replace(['Rp', '.', ' '], '', $_POST['nominal_terpakai']);
                $tanggal_real = $_POST['tanggal_realisasi'];

                // Handle Upload Bukti
                $path_bukti = null;
                if (isset($_FILES['bukti']) && $_FILES['bukti']['error'] == UPLOAD_ERR_OK) {
                    $uploadDir = __DIR__ . '/../../public/uploads/';
                    if (!is_dir($uploadDir))
                        mkdir($uploadDir, 0755, true);

                    $ext = pathinfo($_FILES['bukti']['name'], PATHINFO_EXTENSION);
                    $filename = 'bukti_kasbon_' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES['bukti']['tmp_name'], $uploadDir . $filename)) {
                        $path_bukti = 'uploads/' . $filename;
                    }
                }

                // 1. Update Transaksi Awal (Logic "Clean Ledger")
                // Geser tanggal ke tanggal realisasi
                // Ubah nominal ke nominal asli terpakai
                // Hapus prefix "Kasbon - " dari keterangan

                // Reconstruct data for update
                // Need to fetch original transaction data components to preserve others (kas, kategori, dll)
                // But we know them from finding transaction? Or just overwrite specific fields?
                // Transaksi::update overwrites all fields passed effectively.
                // Let's fetch the original first.
                $trx = $this->transaksiModel->find($kasbon['id_transaksi_keluar']);

                // Clean Description: Remove "Kasbon - "
                $clean_desc = str_replace('Kasbon - ', '', $trx['keterangan']);
                // If it wasn't prefixed (manual edit?), just use what we have or original kasbon keperluan
                if ($clean_desc == $trx['keterangan']) {
                    $clean_desc = $kasbon['keperluan']; // Fallback to original intent
                }

                $updateData = [
                    'id_kas' => $trx['id_kas'],
                    'id_kategori' => $trx['id_kategori'],
                    'id_kegiatan' => $trx['id_kegiatan'],
                    'tanggal' => $tanggal_real, // DATE SHIFT HERE
                    'keterangan' => $clean_desc,
                    'pihak_kedua' => $trx['pihak_kedua'], // Keep receiver name
                    'jenis' => 'kredit',
                    'jumlah' => $nominal_real, // NOMINAL UPDATE HERE
                    'path_bukti' => $path_bukti ? $path_bukti : $trx['path_bukti'] // Update proof if new
                ];

                $this->transaksiModel->update($trx['id'], $updateData);

                // 2. Update Status Kasbon
                $kasbonUpdateData = [
                    'tanggal_realisasi' => $tanggal_real,
                    'nominal_terpakai' => $nominal_real,
                    'keterangan_realisasi' => $_POST['keterangan_realisasi']
                ];
                $this->kasbonModel->realisasi($id, $kasbonUpdateData);

                // Calculate difference for User Feedback
                $selisih = $kasbon['nominal_diajukan'] - $nominal_real;

                if ($selisih > 0) {
                    $msg = "Realisasi berhasil. Sisa uang <b>Rp " . number_format($selisih, 0, ',', '.') . "</b> dikembalikan ke kas.";
                } elseif ($selisih < 0) {
                    $msg = "Realisasi berhasil. Kekurangan <b>Rp " . number_format(abs($selisih), 0, ',', '.') . "</b> diambil dari kas.";
                } else {
                    $msg = "Realisasi berhasil. Nominal pas.";
                }

                Helper::setFlash('success', $msg);
                Helper::redirect('/kasbon');

            } catch (\Exception $e) {
                Helper::setFlash('danger', 'Gagal memproses realisasi: ' . $e->getMessage());
                Helper::redirect('/kasbon/realisasi/' . $id);
            }
        }
    }



    public function update($id)
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $kasbon = $this->kasbonModel->find($id);
                if (!$kasbon || $kasbon['status'] != 'open') {
                    throw new \Exception("Data tidak valid atau sudah ditutup.");
                }

                $nominal = (float) str_replace(['Rp', '.', ' '], '', $_POST['nominal']);
                $keperluan = $_POST['keperluan'];

                // 1. Update Kasbon
                $kasbonData = [
                    'tanggal_pengajuan' => $_POST['tanggal_pengajuan'],
                    'nama_penerima' => $_POST['nama_penerima'],
                    'nominal_diajukan' => $nominal,
                    'keperluan' => $keperluan
                ];
                $this->kasbonModel->update($id, $kasbonData);

                // 2. Update Transaksi Terkait
                $trxData = [
                    'tanggal' => $_POST['tanggal_pengajuan'],
                    'jumlah' => $nominal,
                    'id_kategori' => $_POST['id_kategori'],
                    'keterangan' => "Kasbon - " . $keperluan,
                    'pihak_kedua' => $_POST['nama_penerima']
                ];

                $trx = $this->transaksiModel->find($kasbon['id_transaksi_keluar']);
                if ($trx) {
                    $fullTrxUpdate = array_merge($trx, $trxData);
                    unset($fullTrxUpdate['id']);
                    $this->transaksiModel->update($trx['id'], $fullTrxUpdate);
                }

                Helper::setFlash('success', 'Data kasbon berhasil diperbarui.');
                Helper::redirect('/kasbon');

            } catch (\Exception $e) {
                Helper::setFlash('danger', 'Gagal update kasbon: ' . $e->getMessage());
                Helper::redirect('/kasbon/edit/' . $id);
            }
        }
    }

    public function delete($id)
    {
        try {
            $kasbon = $this->kasbonModel->find($id);
            if (!$kasbon) {
                throw new \Exception("Data tidak ditemukan.");
            }

            // 1. Hapus Transaksi Terkait
            if ($kasbon['id_transaksi_keluar']) {
                $this->transaksiModel->delete($kasbon['id_transaksi_keluar']);
            }

            // 2. Hapus Kasbon
            $this->kasbonModel->delete($id);

            Helper::setFlash('success', 'Data kasbon berhasil dihapus.');
        } catch (\Exception $e) {
            Helper::setFlash('danger', 'Gagal menghapus: ' . $e->getMessage());
        }
        Helper::redirect('/kasbon');
    }

    public function print($id, $type = 'kuitansi')
    {
        $kasbon = $this->kasbonModel->find($id);
        if (!$kasbon) {
            Helper::setFlash('danger', 'Data kasbon tidak ditemukan.');
            Helper::redirect('/kasbon');
            return;
        }

        $data['kasbon'] = $kasbon;
        // Format terbilang for nominal
        $data['terbilang'] = Helper::terbilang($kasbon['nominal_diajukan']) . ' Rupiah';
        $data['title'] = $type == 'struk' ? 'Cetak Struk Kasbon' : 'Cetak Bukti Kasbon';

        // Settings for company info (optional, hardcoded fallback if not available in session/helper)
        // Assuming Helper has access to app settings or we pass hardcoded strings for now.
        // Will check if we can pass generic settings.

        // Fetch Settings (e.g., Nama Bendahara)
        $pengaturanModel = new \App\Models\Pengaturan();
        $data['pengaturan'] = $pengaturanModel->getAll();

        if ($type == 'struk') {
            echo $this->twig->render('pages/kasbon/print_struk.twig', $data);
        } else {
            echo $this->twig->render('pages/kasbon/print_kuitansi.twig', $data);
        }
    }
}
