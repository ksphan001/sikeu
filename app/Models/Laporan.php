<?php
namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * @method array getTransaksiAudit(int $id_kas, string $start_date, string $end_date)
 */
class Laporan
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // Helper untuk mengambil pengaturan format Key-Value (untuk Kop Surat di Cetak)
    public function getSettingsKeyValue()
    {
        $stmt = $this->db->query("SELECT nama_pengaturan, nilai_pengaturan FROM pengaturan");
        $settings = [];
        while ($row = $stmt->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }
        return $settings;
    }

    // 1. Hitung Saldo Awal
    public function hitungSaldoAwal($id_kas, $tanggal_mulai)
    {
        $stmtKas = $this->db->prepare("SELECT saldo_awal FROM kas WHERE id = ?");
        $stmtKas->execute([$id_kas]);
        $saldoKas = $stmtKas->fetchColumn() ?: 0;

        $stmtMasuk = $this->db->prepare("SELECT SUM(jumlah) FROM transaksi WHERE id_kas = ? AND jenis = 'debit' AND tanggal < ?");
        $stmtMasuk->execute([$id_kas, $tanggal_mulai]);
        $totalMasuk = $stmtMasuk->fetchColumn() ?: 0;

        $stmtKeluar = $this->db->prepare("SELECT SUM(jumlah) FROM transaksi WHERE id_kas = ? AND jenis = 'kredit' AND tanggal < ?");
        $stmtKeluar->execute([$id_kas, $tanggal_mulai]);
        $totalKeluar = $stmtKeluar->fetchColumn() ?: 0;

        return $saldoKas + $totalMasuk - $totalKeluar;
    }

    // 2. Ambil Transaksi Periode Ini (Tergabung / Grouping per Bulan untuk Laporan Umum)
    public function getTransaksiPeriode($id_kas, $start_date, $end_date)
    {
        $sql = "SELECT 
                    MAX(t.id) as id,
                    MAX(t.tanggal) as tanggal,
                    
                    CASE 
                        -- 1. Iuran Warga (Sistem)
                        WHEN t.jenis = 'debit' AND MAX(t.keterangan) LIKE 'Iuran Warga%' AND MAX(i.id) IS NOT NULL THEN 
                            CONCAT('Total Penerimaan Iuran Rutin (', 
                                CASE DATE_FORMAT(MAX(t.tanggal), '%m')
                                    WHEN '01' THEN 'Januari'
                                    WHEN '02' THEN 'Februari'
                                    WHEN '03' THEN 'Maret'
                                    WHEN '04' THEN 'April'
                                    WHEN '05' THEN 'Mei'
                                    WHEN '06' THEN 'Juni'
                                    WHEN '07' THEN 'Juli'
                                    WHEN '08' THEN 'Agustus'
                                    WHEN '09' THEN 'September'
                                    WHEN '10' THEN 'Oktober'
                                    WHEN '11' THEN 'November'
                                    WHEN '12' THEN 'Desember'
                                END, 
                                ' ', DATE_FORMAT(MAX(t.tanggal), '%Y'), 
                            ')')
                        
                        -- 2. Iuran Khusus
                        WHEN t.jenis = 'debit' AND MAX(t.keterangan) LIKE 'Iuran Khusus:%' THEN 
                            MAX(t.keterangan)
                        
                        ELSE MAX(t.keterangan) 
                    END as keterangan,

                    CASE 
                        WHEN t.jenis = 'debit' AND MAX(t.keterangan) LIKE 'Iuran Warga%' AND MAX(i.id) IS NOT NULL THEN 
                            CONCAT(COUNT(DISTINCT i.id_warga), ' Warga (', COUNT(i.id), ' bln)')
                        WHEN t.jenis = 'debit' AND MAX(t.keterangan) LIKE 'Iuran Khusus:%' THEN 
                            CONCAT(COUNT(t.id), ' Warga')
                        ELSE MAX(t.pihak_kedua) 
                    END as pihak_kedua,

                    t.jenis,
                    MAX(k.nama_kategori) as nama_kategori,
                    
                    SUM(t.jumlah) as jumlah

                FROM transaksi t
                LEFT JOIN kategori k ON t.id_kategori = k.id
                LEFT JOIN iuran i ON t.id = i.id_transaksi
                WHERE t.id_kas = :kas AND t.tanggal BETWEEN :start AND :end
                
                GROUP BY 
                    t.jenis,
                    CASE 
                        -- Group Iuran Warga (Rutin) as one group for the whole period
                        WHEN t.jenis = 'debit' AND t.keterangan LIKE 'Iuran Warga%' AND i.id IS NOT NULL THEN 
                            'Iuran Rutin'
                        
                        -- Group Iuran Khusus by their description (keep distinct special dues separate)
                        WHEN t.jenis = 'debit' AND t.keterangan LIKE 'Iuran Khusus:%' THEN 
                            t.keterangan
                        
                        -- Otherwise, group by transaction ID (individual items)
                        ELSE t.id 
                    END
                
                ORDER BY tanggal ASC, id ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'kas' => $id_kas,
            'start' => $start_date,
            'end' => $end_date
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 2b. Ambil Transaksi Audit (Tanpa Grouping)
    public function getTransaksiAudit($id_kas, $start_date, $end_date)
    {
        $sql = "SELECT 
                    t.id as id,
                    t.tanggal as tanggal,
                    t.keterangan as keterangan,
                    t.pihak_kedua as pihak_kedua,
                    t.jenis as jenis,
                    k.nama_kategori as nama_kategori,
                    t.jumlah as jumlah
                FROM transaksi t
                LEFT JOIN kategori k ON t.id_kategori = k.id
                WHERE t.id_kas = :kas AND t.tanggal BETWEEN :start AND :end
                ORDER BY t.tanggal ASC, t.id ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'kas' => $id_kas,
            'start' => $start_date,
            'end' => $end_date
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 3. Rekap Per Kategori
    public function getRekapKategori($id_kas, $tahun, $jenis)
    {
        $sql = "SELECT MAX(k.nama_kategori) as nama_kategori, SUM(t.jumlah) as total
                FROM transaksi t
                JOIN kategori k ON t.id_kategori = k.id
                WHERE t.id_kas = :kas AND YEAR(t.tanggal) = :tahun AND t.jenis = :jenis
                GROUP BY k.id
                ORDER BY total DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['kas' => $id_kas, 'tahun' => $tahun, 'jenis' => $jenis]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 3b. Rekap Per Kategori (Custom Periode - untuk Bulanan)
    public function getRekapKategoriPeriode($id_kas, $start_date, $end_date, $jenis)
    {
        $sql = "SELECT MAX(k.nama_kategori) as nama_kategori, SUM(t.jumlah) as total
                FROM transaksi t
                JOIN kategori k ON t.id_kategori = k.id
                WHERE t.id_kas = :kas AND t.tanggal BETWEEN :start AND :end AND t.jenis = :jenis
                GROUP BY k.id
                ORDER BY total DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['kas' => $id_kas, 'start' => $start_date, 'end' => $end_date, 'jenis' => $jenis]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    // 4. Rekap Per Bulan (Trend Chart)
    public function getRekapBulanan($id_kas, $tahun)
    {
        $sql = "SELECT MONTH(tanggal) as bulan, jenis, SUM(jumlah) as total
                FROM transaksi
                WHERE id_kas = :kas AND YEAR(tanggal) = :tahun
                GROUP BY MONTH(tanggal), jenis";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['kas' => $id_kas, 'tahun' => $tahun]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Init 12 bulan
        $result = [];
        for ($i = 1; $i <= 12; $i++) {
            $result[$i] = ['masuk' => 0, 'keluar' => 0, 'surplus' => 0];
        }

        foreach ($rows as $r) {
            if ($r['jenis'] == 'debit') {
                $result[$r['bulan']]['masuk'] = $r['total'];
            } else {
                $result[$r['bulan']]['keluar'] = $r['total'];
            }
        }

        // Hitung Surplus
        for ($i = 1; $i <= 12; $i++) {
            $result[$i]['surplus'] = $result[$i]['masuk'] - $result[$i]['keluar'];
        }

        return $result;
    }
    // 5. Helper Summary Periode (Masuk/Keluar saja)
    public function getSummaryPeriode($id_kas, $start_date, $end_date)
    {
        $stmt = $this->db->prepare("SELECT 
            SUM(CASE WHEN jenis = 'debit' THEN jumlah ELSE 0 END) as masuk,
            SUM(CASE WHEN jenis = 'kredit' THEN jumlah ELSE 0 END) as keluar
            FROM transaksi 
            WHERE id_kas = ? AND tanggal BETWEEN ? AND ?");
        $stmt->execute([$id_kas, $start_date, $end_date]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}