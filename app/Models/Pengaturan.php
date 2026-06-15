<?php
namespace App\Models;

use App\Core\Database;
use PDO;

class Pengaturan {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    // Ambil semua pengaturan, ubah jadi format ['kunci' => 'nilai']
    public function getAll() {
        $stmt = $this->db->query("SELECT * FROM pengaturan");
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $config = [];
        foreach ($results as $row) {
            $config[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }
        return $config;
    }

    // Update satu pengaturan
    public function update($key, $value) {
        // Gunakan ON DUPLICATE KEY UPDATE agar jika belum ada otomatis insert
        $sql = "INSERT INTO pengaturan (nama_pengaturan, nilai_pengaturan) VALUES (:key, :val)
                ON DUPLICATE KEY UPDATE nilai_pengaturan = :val";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute(['key' => $key, 'val' => $value]);
    }
}