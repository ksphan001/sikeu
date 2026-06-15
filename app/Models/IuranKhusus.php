<?php
namespace App\Models;

use App\Core\Database;
use PDO;

class IuranKhusus
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function countAllPrograms()
    {
        return $this->db->query("SELECT COUNT(*) FROM program_iuran")->fetchColumn();
    }

    public function paginatePrograms($limit = 10, $offset = 0)
    {
        $sql = "SELECT p.*, k.nama_kategori,
                (SELECT COUNT(*) FROM pembayaran_iuran_khusus pik WHERE pik.id_program = p.id) as total_donatur,
                (SELECT COUNT(*) FROM program_iuran_peserta pip WHERE pip.id_program = p.id) as total_peserta,
                (SELECT SUM(jumlah_bayar) FROM pembayaran_iuran_khusus pik WHERE pik.id_program = p.id) as terkumpul,
                (SELECT GROUP_CONCAT(w.nama_warga SEPARATOR ', ') FROM pembayaran_iuran_khusus pik JOIN warga w ON pik.id_warga = w.id WHERE pik.id_program = p.id) as daftar_pembayar
                FROM program_iuran p 
                JOIN kategori k ON p.id_kategori = k.id 
                ORDER BY p.tanggal_dibuat DESC LIMIT $limit OFFSET $offset";
        return $this->db->query($sql)->fetchAll();
    }

    public function getAllPrograms()
    {
        $sql = "SELECT p.*, k.nama_kategori,
                (SELECT COUNT(*) FROM pembayaran_iuran_khusus pik WHERE pik.id_program = p.id) as total_donatur,
                (SELECT COUNT(*) FROM program_iuran_peserta pip WHERE pip.id_program = p.id) as total_peserta,
                (SELECT SUM(jumlah_bayar) FROM pembayaran_iuran_khusus pik WHERE pik.id_program = p.id) as terkumpul,
                (SELECT GROUP_CONCAT(w.nama_warga SEPARATOR ', ') FROM pembayaran_iuran_khusus pik JOIN warga w ON pik.id_warga = w.id WHERE pik.id_program = p.id) as daftar_pembayar
                FROM program_iuran p 
                JOIN kategori k ON p.id_kategori = k.id 
                ORDER BY p.tanggal_dibuat DESC";
        return $this->db->query($sql)->fetchAll();
    }

    public function findProgram($id)
    {
        $stmt = $this->db->prepare("SELECT p.*, k.nama_kategori FROM program_iuran p JOIN kategori k ON p.id_kategori = k.id WHERE p.id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function createProgram($data)
    {
        $sql = "INSERT INTO program_iuran (nama_program, id_kategori, nominal_per_warga, tanggal_dibuat, status) 
                VALUES (:nama, :kat, :nom, :tgl, 'aktif')";
        $stmt = $this->db->prepare($sql);
        $res = $stmt->execute([
            'nama' => $data['nama_program'],
            'kat' => $data['id_kategori'],
            'nom' => $data['nominal'] ?? 0,
            'tgl' => $data['tanggal'] ?? date('Y-m-d')
        ]);

        if ($res) {
            return $this->db->lastInsertId();
        }
        return false;
    }

    // Helper untuk mengambil ID terakhir (fallback if needed)
    public function getLastProgramId()
    {
        return $this->db->lastInsertId();
    }

    public function updateProgram($id, $data)
    {
        // 1. Update Program
        $sql = "UPDATE program_iuran SET nama_program = :nama, id_kategori = :kat, 
                nominal_per_warga = :nom, tanggal_dibuat = :tgl 
                WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $res = $stmt->execute([
            'nama' => $data['nama_program'],
            'kat' => $data['id_kategori'],
            'nom' => $data['nominal'],
            'tgl' => $data['tanggal'],
            'id' => $id
        ]);

        if ($res) {
            // 2. Sync Kategori & Kas to Existing Transactions
            // Ambil ID Kas baru
            $stmtK = $this->db->prepare("SELECT id_kas FROM kategori WHERE id = ?");
            $stmtK->execute([$data['id_kategori']]);
            $new_id_kas = $stmtK->fetchColumn();

            if ($new_id_kas) {
                // Update tabel transaksi
                // Logic: Update t JOIN pembayaran_iuran_khusus pik ON t.id = pik.id_transaksi
                //        SET t.id_kategori = ?, t.id_kas = ?
                //        WHERE pik.id_program = ?

                $updateSql = "UPDATE transaksi t
                              JOIN pembayaran_iuran_khusus pik ON t.id = pik.id_transaksi
                              SET t.id_kategori = :kat, t.id_kas = :kas
                              WHERE pik.id_program = :prog";

                $stmtUpd = $this->db->prepare($updateSql);
                $stmtUpd->execute([
                    'kat' => $data['id_kategori'],
                    'kas' => $new_id_kas,
                    'prog' => $id
                ]);
            }
        }

        return $res;
    }

    public function setStatus($id, $status)
    {
        $stmt = $this->db->prepare("UPDATE program_iuran SET status = ? WHERE id = ?");
        return $stmt->execute([$status, $id]);
    }

    public function getPeserta($id_program)
    {
        $sql = "SELECT pik.id as id_pembayaran, pik.jumlah_bayar, pik.tanggal_bayar, pik.id_transaksi,
                       w.nama_warga, w.alamat, w.no_rumah, w.id as id_warga, w.jenis_kelamin, w.status_perkawinan
                FROM pembayaran_iuran_khusus pik
                JOIN warga w ON pik.id_warga = w.id
                WHERE pik.id_program = ?
                ORDER BY pik.tanggal_bayar DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id_program]);
        return $stmt->fetchAll();
    }

    // Ambil data Laporan (Semua peserta + status bayar)
    public function getLaporanPeserta($id_program)
    {
        $sql = "SELECT pip.id_warga, w.nama_warga, w.alamat, w.no_rumah, w.jenis_kelamin, w.status_perkawinan,
                       pik.jumlah_bayar, pik.tanggal_bayar, pik.id as id_pembayaran,
                       COALESCE(pip.nominal_kustom, p.nominal_per_warga) AS nominal_tagihan
                FROM program_iuran_peserta pip
                JOIN warga w ON pip.id_warga = w.id
                JOIN program_iuran p ON pip.id_program = p.id
                LEFT JOIN pembayaran_iuran_khusus pik ON (pip.id_warga = pik.id_warga AND pip.id_program = pik.id_program)
                WHERE pip.id_program = ?
                ORDER BY CAST(w.no_rumah AS UNSIGNED) ASC, w.no_rumah ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id_program]);
        return $stmt->fetchAll();
    }

    // --- PERBAIKAN LOGIKA TRANSAKSI (NESTED TRANSACTION FIX) ---

    public function bayar($data)
    {
        // Cek apakah sudah ada transaksi dari luar (misal dari ScanController)
        $isExternalTransaction = $this->db->inTransaction();

        try {
            // Hanya mulai transaksi jika belum ada
            if (!$isExternalTransaction)
                $this->db->beginTransaction();

            // A. Masuk ke Transaksi (Kas)
            $stmtK = $this->db->prepare("SELECT id_kas FROM kategori WHERE id = ?");
            $stmtK->execute([$data['id_kategori_program']]);
            $id_kas = $stmtK->fetchColumn();

            $sqlTrans = "INSERT INTO transaksi (id_kas, id_kategori, tanggal, keterangan, pihak_kedua, jenis, jumlah, id_user) 
                         VALUES (:kas, :kat, :tgl, :ket, :pihak, 'debit', :jml, :id_user)";
            $stmtTrans = $this->db->prepare($sqlTrans);
            $stmtTrans->execute([
                'kas' => $id_kas,
                'kat' => $data['id_kategori_program'],
                'tgl' => $data['tanggal_bayar'],
                'ket' => "Iuran Khusus: " . $data['nama_program'],
                'pihak' => $data['nama_warga'],
                'jml' => $data['jumlah_bayar'],
                'id_user' => $_SESSION['user_id'] ?? null
            ]);
            $id_transaksi = $this->db->lastInsertId();

            // B. Masuk ke Tabel Pembayaran Khusus
            $sqlBayar = "INSERT INTO pembayaran_iuran_khusus (id_program, id_warga, id_transaksi, jumlah_bayar, tanggal_bayar)
                         VALUES (:prog, :warga, :trans, :jml, :tgl)";
            $stmtBayar = $this->db->prepare($sqlBayar);
            $stmtBayar->execute([
                'prog' => $data['id_program'],
                'warga' => $data['id_warga'],
                'trans' => $id_transaksi,
                'jml' => $data['jumlah_bayar'],
                'tgl' => $data['tanggal_bayar']
            ]);

            // Hanya commit jika kita yang memulai transaksi
            if (!$isExternalTransaction)
                $this->db->commit();

            // MODIFIED: Return array with ID
            return ['status' => true, 'id_transaksi' => $id_transaksi];

        } catch (\Exception $e) {
            // Jika transaksi milik sendiri, rollback & return false
            if (!$isExternalTransaction) {
                $this->db->rollBack();
                return false;
            }
            // Jika transaksi milik Controller luar, LEMPAR ERROR agar Controller tahu ada yang salah
            else {
                throw $e;
            }
        }
    }

    public function deletePembayaran($id_pembayaran)
    {
        $isExternalTransaction = $this->db->inTransaction();

        try {
            if (!$isExternalTransaction)
                $this->db->beginTransaction();

            $stmt = $this->db->prepare("SELECT id_transaksi FROM pembayaran_iuran_khusus WHERE id = ?");
            $stmt->execute([$id_pembayaran]);
            $id_transaksi = $stmt->fetchColumn();

            $stmtDel = $this->db->prepare("DELETE FROM pembayaran_iuran_khusus WHERE id = ?");
            $stmtDel->execute([$id_pembayaran]);

            if ($id_transaksi) {
                $stmtTrans = $this->db->prepare("DELETE FROM transaksi WHERE id = ?");
                $stmtTrans->execute([$id_transaksi]);
            }

            if (!$isExternalTransaction)
                $this->db->commit();
            return true;

        } catch (\Exception $e) {
            if (!$isExternalTransaction) {
                $this->db->rollBack();
                return false;
            } else {
                throw $e;
            }
        }
    }

    public function updatePembayaran($id_pembayaran, $data)
    {
        $isExternalTransaction = $this->db->inTransaction();

        try {
            if (!$isExternalTransaction)
                $this->db->beginTransaction();

            // 1. Ambil ID Transaksi
            $stmt = $this->db->prepare("SELECT id_transaksi FROM pembayaran_iuran_khusus WHERE id = ?");
            $stmt->execute([$id_pembayaran]);
            $id_transaksi = $stmt->fetchColumn();

            // 2. Update Transaksi (Kas)
            if ($id_transaksi) {
                // Ambil ID Kas berdasarkan kategori (jika berubah kategori, meski jarang di update payment)
                // Asumsi Kategori tidak berubah saat edit pembayaran (hanya nominal/tanggal/warga)
                // Namun description perlu update jika nama warga berubah

                $sqlTrans = "UPDATE transaksi SET tanggal = :tgl, jumlah = :jml, pihak_kedua = :pihak, keterangan = :ket WHERE id = :id";
                $stmtTrans = $this->db->prepare($sqlTrans);
                $stmtTrans->execute([
                    'tgl' => $data['tanggal_bayar'],
                    'jml' => $data['jumlah_bayar'],
                    'pihak' => $data['nama_warga'],
                    'ket' => "Iuran Khusus: " . $data['nama_program'],
                    'id' => $id_transaksi
                ]);
            }

            // 3. Update Pembayaran Khusus
            $sqlBayar = "UPDATE pembayaran_iuran_khusus SET id_warga = :warga, jumlah_bayar = :jml, tanggal_bayar = :tgl WHERE id = :id";
            $stmtBayar = $this->db->prepare($sqlBayar);
            $stmtBayar->execute([
                'warga' => $data['id_warga'],
                'jml' => $data['jumlah_bayar'],
                'tgl' => $data['tanggal_bayar'],
                'id' => $id_pembayaran
            ]);

            if (!$isExternalTransaction)
                $this->db->commit();
            return true;

        } catch (\Exception $e) {
            if (!$isExternalTransaction) {
                $this->db->rollBack();
                return false;
            } else {
                throw $e;
            }
        }
    }

    public function deleteProgram($id_program)
    {
        $isExternalTransaction = $this->db->inTransaction();

        try {
            if (!$isExternalTransaction)
                $this->db->beginTransaction();

            // 1. Hapus Transaksi Terkait
            $peserta = $this->getPeserta($id_program);
            foreach ($peserta as $p) {
                if ($p['id_transaksi']) {
                    $stmtT = $this->db->prepare("DELETE FROM transaksi WHERE id = ?");
                    $stmtT->execute([$p['id_transaksi']]);
                }
            }

            // 2. Hapus Pembayaran
            $stmtDelPay = $this->db->prepare("DELETE FROM pembayaran_iuran_khusus WHERE id_program = ?");
            $stmtDelPay->execute([$id_program]);

            // 3. Hapus Peserta Program
            $stmtDelPeserta = $this->db->prepare("DELETE FROM program_iuran_peserta WHERE id_program = ?");
            $stmtDelPeserta->execute([$id_program]);

            // 4. Hapus Program
            $stmtProg = $this->db->prepare("DELETE FROM program_iuran WHERE id = ?");
            $stmtProg->execute([$id_program]);

            if (!$isExternalTransaction)
                $this->db->commit();
            return true;

        } catch (\Exception $e) {
            if (!$isExternalTransaction) {
                $this->db->rollBack();
                return false;
            } else {
                throw $e;
            }
        }
    }

    // --- MANAJEMEN PESERTA PROGRAM (BARU) ---

    // Ambil array ID warga yang ikut program
    public function getPesertaIds($id_program)
    {
        $stmt = $this->db->prepare("SELECT id_warga FROM program_iuran_peserta WHERE id_program = ?");
        $stmt->execute([$id_program]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    // Ambil data pembayaran spesifik warga di program ini (untuk cek sudah bayar belum)
    public function cekStatusBayarWarga($id_program, $id_warga)
    {
        $stmt = $this->db->prepare("SELECT * FROM pembayaran_iuran_khusus WHERE id_program = ? AND id_warga = ?");
        $stmt->execute([$id_program, $id_warga]);
        return $stmt->fetch();
    }

    // Tambah satu peserta
    public function addPeserta($id_program, $id_warga)
    {
        // Cek duplicate via primary key / unique constraint handled by DB exception usually, check first to be safe
        $stmt = $this->db->prepare("INSERT IGNORE INTO program_iuran_peserta (id_program, id_warga) VALUES (?, ?)");
        return $stmt->execute([$id_program, $id_warga]);
    }

    // Hapus satu peserta (dan transaksinya jika ada)
    public function removePeserta($id_program, $id_warga)
    {
        // Cek apakah sudah ada pembayaran
        $bayar = $this->cekStatusBayarWarga($id_program, $id_warga);

        if ($bayar) {
            // Hapus dari pembayaran & transaksi
            $this->deletePembayaran($bayar['id']);
        }

        // Hapus dari list peserta
        $stmt = $this->db->prepare("DELETE FROM program_iuran_peserta WHERE id_program = ? AND id_warga = ?");
        return $stmt->execute([$id_program, $id_warga]);
    }

    // Sync Peserta (Dipanggil dari store/update)
    public function syncPeserta($id_program, $new_warga_ids = [], $nominal_kustoms = [])
    {
        if (empty($new_warga_ids))
            $new_warga_ids = [];

        // Ambil peserta lama
        $current_ids = $this->getPesertaIds($id_program); // [1, 2, 3]

        // 1. Yang perlu dihapus (ada di lama, tidak ada di baru)
        $to_delete = array_diff($current_ids, $new_warga_ids);
        foreach ($to_delete as $id_warga) {
            $this->removePeserta($id_program, $id_warga);
        }

        // 2. Yang perlu ditambah atau diupdate (ada di baru)
        foreach ($new_warga_ids as $id_warga) {
            $nom = (isset($nominal_kustoms[$id_warga]) && $nominal_kustoms[$id_warga] !== '') ? intval(str_replace('.', '', $nominal_kustoms[$id_warga])) : null;
            if (in_array($id_warga, $current_ids)) {
                // Update nominal_kustom jika warga sudah terdaftar
                $stmt = $this->db->prepare("UPDATE program_iuran_peserta SET nominal_kustom = ? WHERE id_program = ? AND id_warga = ?");
                $stmt->execute([$nom, $id_program, $id_warga]);
            } else {
                // Tambah baru dengan nominal_kustom
                $stmt = $this->db->prepare("INSERT INTO program_iuran_peserta (id_program, id_warga, nominal_kustom) VALUES (?, ?, ?)");
                $stmt->execute([$id_program, $id_warga, $nom]);
            }
        }
    }

    public function getPesertaNominals($id_program)
    {
        $stmt = $this->db->prepare("SELECT id_warga, nominal_kustom FROM program_iuran_peserta WHERE id_program = ?");
        $stmt->execute([$id_program]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR); // Menghasilkan array [id_warga => nominal_kustom]
    }

    public function getUnpaidProgramsByWarga($id_warga)
    {
        $sql = "SELECT p.id, p.nama_program, p.id_kategori, COALESCE(pip.nominal_kustom, p.nominal_per_warga) AS nominal_per_warga, p.tanggal_dibuat
                FROM program_iuran_peserta pip
                JOIN program_iuran p ON pip.id_program = p.id
                LEFT JOIN pembayaran_iuran_khusus pik ON (pip.id_program = pik.id_program AND pik.id_warga = pip.id_warga)
                WHERE pip.id_warga = ? AND p.status = 'aktif' AND pik.id IS NULL";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id_warga]);
        return $stmt->fetchAll();
    }
}