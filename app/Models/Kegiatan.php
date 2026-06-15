<?php
namespace App\Models;

use App\Core\Database;
use PDO;

class Kegiatan {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function getAll() {
        $sql = "SELECT * FROM kegiatan ORDER BY created_at DESC";
        $stmt = $this->db->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find($id) {
        $sql = "SELECT * FROM kegiatan WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data) {
        $sql = "INSERT INTO kegiatan (nama_kegiatan, ketua_panitia, tanggal_mulai, tanggal_selesai, anggaran, keterangan, status) 
                VALUES (:nama, :ketua, :mulai, :selesai, :anggaran, :ket, 'rencana')";
        
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':nama' => $data['nama_kegiatan'],
            ':ketua' => $data['ketua_panitia'] ?? null,
            ':mulai' => $data['tanggal_mulai'],
            ':selesai' => $data['tanggal_selesai'],
            ':anggaran' => $data['anggaran'],
            ':ket' => $data['keterangan']
        ]);
    }
    
    public function update($id, $data) {
        $sql = "UPDATE kegiatan 
                SET nama_kegiatan = :nama, ketua_panitia = :ketua, 
                    tanggal_mulai = :mulai, tanggal_selesai = :selesai, 
                    anggaran = :anggaran, keterangan = :ket, status = :status
                WHERE id = :id";
        
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':nama' => $data['nama_kegiatan'],
            ':ketua' => $data['ketua_panitia'] ?? null,
            ':mulai' => $data['tanggal_mulai'],
            ':selesai' => $data['tanggal_selesai'],
            ':anggaran' => $data['anggaran'],
            ':ket' => $data['keterangan'],
            ':status' => $data['status'],
            ':id' => $id
        ]);
    }
    
    public function delete($id) {
        $sql = "DELETE FROM kegiatan WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':id' => $id]);
    }
    
    public function getLaporan($id) {
        // Get total income and expense for this activity
        $sql = "SELECT 
                    SUM(CASE WHEN jenis = 'debit' THEN jumlah ELSE 0 END) as total_masuk,
                    SUM(CASE WHEN jenis = 'kredit' THEN jumlah ELSE 0 END) as total_keluar
                FROM transaksi 
                WHERE id_kegiatan = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    public function getTransaksi($id) {
        $sql = "SELECT * FROM transaksi WHERE id_kegiatan = :id ORDER BY tanggal DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
