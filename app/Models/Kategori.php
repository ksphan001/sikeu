<?php
namespace App\Models;

use App\Core\Database;

class Kategori {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function countAll($search = '', $filters = []) {
        $sql = "SELECT COUNT(*) FROM kategori c LEFT JOIN kas k ON c.id_kas = k.id WHERE 1=1";
        $params = [];

        if (!empty($search)) {
            $sql .= " AND (c.nama_kategori LIKE ?)";
            $params[] = "%$search%";
        }

        if (!empty($filters['jenis_kategori'])) {
            $sql .= " AND c.jenis_kategori = ?";
            $params[] = $filters['jenis_kategori'];
        }

        if (!empty($filters['id_kas'])) {
            $sql .= " AND c.id_kas = ?";
            $params[] = $filters['id_kas'];
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    public function paginate($limit = 10, $offset = 0, $search = '', $filters = []) {
        $sql = "SELECT c.*, k.nama_kas FROM kategori c 
                LEFT JOIN kas k ON c.id_kas = k.id 
                WHERE 1=1";
        $params = [];

        if (!empty($search)) {
            $sql .= " AND (c.nama_kategori LIKE ?)";
            $params[] = "%$search%";
        }

        if (!empty($filters['jenis_kategori'])) {
            $sql .= " AND c.jenis_kategori = ?";
            $params[] = $filters['jenis_kategori'];
        }

        if (!empty($filters['id_kas'])) {
            $sql .= " AND c.id_kas = ?";
            $params[] = $filters['id_kas'];
        }

        $sql .= " ORDER BY c.jenis_kategori, c.nama_kategori LIMIT $limit OFFSET $offset";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getAll() {
        // Join dengan tabel Kas untuk menampilkan nama kas
        $sql = "SELECT c.*, k.nama_kas FROM kategori c 
                LEFT JOIN kas k ON c.id_kas = k.id 
                ORDER BY c.jenis_kategori, c.nama_kategori";
        return $this->db->query($sql)->fetchAll();
    }

    public function find($id) {
        $stmt = $this->db->prepare("SELECT * FROM kategori WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function save($data) {
        if (!empty($data['id'])) {
            $sql = "UPDATE kategori SET nama_kategori = ?, id_kas = ?, jenis_kategori = ? WHERE id = ?";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([$data['nama_kategori'], $data['id_kas'], $data['jenis_kategori'], $data['id']]);
        } else {
            $sql = "INSERT INTO kategori (nama_kategori, id_kas, jenis_kategori) VALUES (?, ?, ?)";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([$data['nama_kategori'], $data['id_kas'], $data['jenis_kategori']]);
        }
    }
    
    // Hapus kategori (Opsional, hati-hati jika sudah dipakai transaksi)
    public function delete($id) {
        $stmt = $this->db->prepare("DELETE FROM kategori WHERE id = ?");
        return $stmt->execute([$id]);
    }
}