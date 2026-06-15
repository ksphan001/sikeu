<?php
namespace App\Models;

use App\Core\Database;

class Template
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function countAll($filters = [])
    {
        $sql = "SELECT COUNT(*) FROM transaksi_template t JOIN kategori k ON t.id_kategori = k.id WHERE 1=1";
        $params = [];
        if (!empty($filters['id_kas'])) {
            $sql .= " AND k.id_kas = :id_kas";
            $params['id_kas'] = $filters['id_kas'];
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    public function paginate($limit = 10, $offset = 0, $filters = [])
    {
        $sql = "SELECT t.id, t.uraian, t.pihak_kedua, t.id_kategori, t.jenis, t.jumlah, k.nama_kategori 
                FROM transaksi_template t
                LEFT JOIN kategori k ON t.id_kategori = k.id
                WHERE 1=1";
        $params = [];
        if (!empty($filters['id_kas'])) {
            $sql .= " AND k.id_kas = :id_kas";
            $params['id_kas'] = $filters['id_kas'];
        }
        $sql .= " ORDER BY t.uraian ASC LIMIT $limit OFFSET $offset";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getAll()
    {
        // Join ke kategori agar nama kategori muncul
        $sql = "SELECT t.id, t.uraian, t.pihak_kedua, t.id_kategori, t.jenis, t.jumlah, k.nama_kategori 
                FROM transaksi_template t
                LEFT JOIN kategori k ON t.id_kategori = k.id
                ORDER BY t.uraian ASC";
        return $this->db->query($sql)->fetchAll();
    }

    public function find($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM transaksi_template WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function save($data)
    {
        if (!empty($data['id'])) {
            // Update
            $sql = "UPDATE transaksi_template SET uraian = ?, pihak_kedua = ?, id_kategori = ?, jenis = ?, jumlah = ? WHERE id = ?";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                $data['uraian'],
                $data['pihak_kedua'],
                $data['id_kategori'],
                $data['jenis'],
                $data['jumlah'],
                $data['id']
            ]);
        } else {
            // Create
            $sql = "INSERT INTO transaksi_template (uraian, pihak_kedua, id_kategori, jenis, jumlah) VALUES (?, ?, ?, ?, ?)";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                $data['uraian'],
                $data['pihak_kedua'],
                $data['id_kategori'],
                $data['jenis'],
                $data['jumlah']
            ]);
        }
    }

    public function delete($id)
    {
        $stmt = $this->db->prepare("DELETE FROM transaksi_template WHERE id = ?");
        return $stmt->execute([$id]);
    }
}