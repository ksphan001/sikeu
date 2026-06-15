<?php
namespace App\Models;

use App\Core\Database;
use PDO;

class Ronda
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // --- JADWAL RONDA ---

    public function getJadwal()
    {
        $sql = "SELECT rj.*, w.nama_warga, w.no_rumah, w.alamat 
                FROM ronda_jadwal rj 
                JOIN warga w ON rj.id_warga = w.id 
                ORDER BY FIELD(rj.hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'), w.nama_warga ASC";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getJadwalByHari($hari)
    {
        $stmt = $this->db->prepare("SELECT id_warga FROM ronda_jadwal WHERE hari = ?");
        $stmt->execute([$hari]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function saveJadwal($hari, $warga_ids = [])
    {
        if (empty($warga_ids)) $warga_ids = [];

        // Hapus jadwal lama untuk hari tersebut
        $stmtDel = $this->db->prepare("DELETE FROM ronda_jadwal WHERE hari = ?");
        $stmtDel->execute([$hari]);

        // Simpan yang baru
        $stmtIns = $this->db->prepare("INSERT INTO ronda_jadwal (hari, id_warga) VALUES (?, ?)");
        foreach ($warga_ids as $id_warga) {
            $stmtIns->execute([$hari, $id_warga]);
        }
        return true;
    }

    // --- ABSENSI & DENDA OTOMATIS ---

    public function getAbsensi($tanggal)
    {
        // Cari absensi yang sudah tercatat
        $stmt = $this->db->prepare("SELECT ra.*, w.nama_warga, w.no_rumah, w.alamat, w.jenis_kelamin, w.status_perkawinan
                                    FROM ronda_absen ra
                                    JOIN warga w ON ra.id_warga = w.id
                                    WHERE ra.tanggal = ?
                                    ORDER BY w.nama_warga ASC");
        $stmt->execute([$tanggal]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($rows)) {
            return $rows;
        }

        // Jika belum ada absensi tercatat pada tanggal tersebut,
        // load warga berdasarkan jadwal hari tersebut
        $hari_ind = $this->getHariIndo(date('N', strtotime($tanggal)));
        $stmtJadwal = $this->db->prepare("SELECT w.id AS id_warga, w.nama_warga, w.no_rumah, w.alamat, w.jenis_kelamin, w.status_perkawinan, 
                                                 'Hadir' AS status, '' AS keterangan
                                          FROM ronda_jadwal rj
                                          JOIN warga w ON rj.id_warga = w.id
                                          WHERE rj.hari = ?
                                          ORDER BY w.nama_warga ASC");
        $stmtJadwal->execute([$hari_ind]);
        return $stmtJadwal->fetchAll(PDO::FETCH_ASSOC);
    }

    public function saveAbsensi($tanggal, $kehadiran = [])
    {
        $this->db->beginTransaction();
        try {
            foreach ($kehadiran as $id_warga => $status) {
                // Cek apakah sudah ada absen untuk warga ini pada tanggal ini
                $stmtCheck = $this->db->prepare("SELECT id, status FROM ronda_absen WHERE tanggal = ? AND id_warga = ?");
                $stmtCheck->execute([$tanggal, $id_warga]);
                $existing = $stmtCheck->fetch();

                if ($existing) {
                    $oldStatus = $existing['status'];
                    $stmtUpd = $this->db->prepare("UPDATE ronda_absen SET status = ? WHERE id = ?");
                    $stmtUpd->execute([$status, $existing['id']]);
                } else {
                    $oldStatus = null;
                    $stmtIns = $this->db->prepare("INSERT INTO ronda_absen (tanggal, id_warga, status) VALUES (?, ?, ?)");
                    $stmtIns->execute([$tanggal, $id_warga, $status]);
                }

                // LOGIC DENDA OTOMATIS:
                if ($status == 'Mangkir') {
                    // Cek denda belum lunas
                    $stmtDenda = $this->db->prepare("SELECT id FROM denda_jaga WHERE id_warga = ? AND tanggal = ?");
                    $stmtDenda->execute([$id_warga, $tanggal]);
                    if (!$stmtDenda->fetch()) {
                        $this->generateDendaOtomatis($id_warga, $tanggal);
                    }
                } else {
                    // Jika status diubah dari Mangkir ke Hadir/Izin, hapus denda yang BELUM LUNAS
                    if ($oldStatus == 'Mangkir' || $oldStatus === null) {
                        $stmtDelDenda = $this->db->prepare("DELETE FROM denda_jaga WHERE id_warga = ? AND tanggal = ? AND status = 'belum_bayar'");
                        $stmtDelDenda->execute([$id_warga, $tanggal]);
                    }
                }
            }
            $this->db->commit();
            return true;
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function generateDendaOtomatis($id_warga, $tanggal)
    {
        // Fetch custom fine from settings, default to 50000 if not found/empty
        $stmtSet = $this->db->prepare("SELECT nilai_pengaturan FROM pengaturan WHERE nama_pengaturan = 'nominal_denda_jaga'");
        $stmtSet->execute();
        $settingVal = $stmtSet->fetchColumn();
        $nominal = ($settingVal !== false && $settingVal !== '') ? intval($settingVal) : 50000;

        $stmt = $this->db->prepare("INSERT INTO denda_jaga (id_warga, tanggal, nominal, status) VALUES (?, ?, ?, 'belum_bayar')");
        return $stmt->execute([$id_warga, $tanggal, $nominal]);
    }

    // --- DENDA JAGA ---

    public function getDaftarDenda()
    {
        $sql = "SELECT dj.*, w.nama_warga, w.no_rumah, w.alamat, w.jenis_kelamin, w.status_perkawinan
                FROM denda_jaga dj
                JOIN warga w ON dj.id_warga = w.id
                ORDER BY dj.tanggal DESC, w.nama_warga ASC";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDaftarDendaGrouped()
    {
        $sql = "SELECT 
                    w.id AS id_warga, 
                    w.nama_warga, 
                    w.no_rumah, 
                    w.alamat, 
                    w.jenis_kelamin, 
                    w.status_perkawinan,
                    SUM(dj.nominal) AS total_denda,
                    SUM(CASE WHEN dj.status = 'belum_bayar' THEN dj.nominal ELSE 0 END) AS total_tunggakan,
                    COUNT(dj.id) AS total_kasus,
                    COUNT(CASE WHEN dj.status = 'belum_bayar' THEN 1 END) AS total_belum_bayar
                FROM denda_jaga dj
                JOIN warga w ON dj.id_warga = w.id
                GROUP BY w.id, w.nama_warga, w.no_rumah, w.alamat, w.jenis_kelamin, w.status_perkawinan
                ORDER BY total_tunggakan DESC, w.nama_warga ASC";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDetailDendaByWarga($id_warga)
    {
        $stmt = $this->db->prepare("SELECT dj.*, w.nama_warga, w.no_rumah, w.alamat, w.jenis_kelamin, w.status_perkawinan
                                    FROM denda_jaga dj
                                    JOIN warga w ON dj.id_warga = w.id
                                    WHERE dj.id_warga = ?
                                    ORDER BY dj.tanggal DESC");
        $stmt->execute([$id_warga]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDendaBelumLunasByWarga($id_warga)
    {
        $stmt = $this->db->prepare("SELECT * FROM denda_jaga WHERE id_warga = ? AND status = 'belum_bayar' ORDER BY tanggal ASC");
        $stmt->execute([$id_warga]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countDendaBelumLunasGlobal()
    {
        return $this->db->query("SELECT COUNT(*) FROM denda_jaga WHERE status = 'belum_bayar'")->fetchColumn();
    }

    public function getSaldoKasKeamanan()
    {
        $id_kas = 2; // Kas Keamanan
        $stmtKas = $this->db->prepare("SELECT saldo_awal FROM kas WHERE id = ?");
        $stmtKas->execute([$id_kas]);
        $saldoAwal = $stmtKas->fetchColumn() ?: 0;

        $stmtMasuk = $this->db->prepare("SELECT SUM(jumlah) FROM transaksi WHERE id_kas = ? AND jenis = 'debit'");
        $stmtMasuk->execute([$id_kas]);
        $totalMasuk = $stmtMasuk->fetchColumn() ?: 0;

        $stmtKeluar = $this->db->prepare("SELECT SUM(jumlah) FROM transaksi WHERE id_kas = ? AND jenis = 'kredit'");
        $stmtKeluar->execute([$id_kas]);
        $totalKeluar = $stmtKeluar->fetchColumn() ?: 0;

        return $saldoAwal + $totalMasuk - $totalKeluar;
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
}
