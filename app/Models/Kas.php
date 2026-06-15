<?php
namespace App\Models;

use App\Core\Database;
use PDO;

class Kas
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getAll()
    {
        $stmt = $this->db->query("SELECT * FROM kas");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Method yang sebelumnya hilang
    public function getById($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM kas WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $stmt = $this->db->prepare("INSERT INTO kas (nama_kas, saldo_awal, deskripsi) VALUES (:nama, :saldo, :desk)");
        return $stmt->execute([
            'nama' => $data['nama_kas'],
            'saldo' => $data['saldo_awal'],
            'desk' => $data['deskripsi'] ?? ''
        ]);
    }

    public function update($id, $data)
    {
        $stmt = $this->db->prepare("UPDATE kas SET nama_kas = :nama, saldo_awal = :saldo, deskripsi = :desk WHERE id = :id");
        return $stmt->execute([
            'nama' => $data['nama_kas'],
            'saldo' => $data['saldo_awal'],
            'desk' => $data['deskripsi'] ?? '',
            'id' => $id
        ]);
    }

    public function delete($id)
    {
        // Cek dulu apakah ada transaksi
        $stmtCheck = $this->db->prepare("SELECT COUNT(*) FROM transaksi WHERE id_kas = ?");
        $stmtCheck->execute([$id]);
        if ($stmtCheck->fetchColumn() > 0) {
            return false; // Tidak boleh hapus jika ada transaksi
        }

        $stmt = $this->db->prepare("DELETE FROM kas WHERE id = ?");
        return $stmt->execute([$id]);
    }

    // Alias for getById (for consistency with other models)
    public function find($id)
    {
        return $this->getById($id);
    }

    // Universal save method (create or update)
    public function save($data)
    {
        if (isset($data['id']) && !empty($data['id'])) {
            return $this->update($data['id'], $data);
        } else {
            return $this->create($data);
        }
    }
}