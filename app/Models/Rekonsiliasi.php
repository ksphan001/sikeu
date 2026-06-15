<?php
namespace App\Models;

use App\Core\Database;
use PDO;

class Rekonsiliasi
{
    private $db;
    private $table = 'rekonsiliasi';

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Get the singleton record (ID 1).
     * If not exists, insert it.
     */
    public function getLatest()
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = 1");
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            // Should be created by migration, but auto-create if missing
            $this->db->query("INSERT INTO {$this->table} (id, total_sistem, total_bank, total_fisik, detail_bank, detail_cash, updated_at) VALUES (1, 0, 0, 0, '[]', '[]', NOW())");
            return $this->getLatest();
        }

        return $row;
    }

    /**
     * Update the singleton record (ID 1).
     */
    public function save($data)
    {
        $sql = "UPDATE {$this->table} SET 
                total_sistem = :sys,
                total_bank = :bank,
                total_fisik = :cash,
                detail_bank = :dbank,
                detail_cash = :dcash,
                updated_at = NOW()
                WHERE id = 1";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'sys' => $data['total_sistem'],
            'bank' => $data['total_bank'],
            'cash' => $data['total_fisik'],
            'dbank' => $data['detail_bank'],
            'dcash' => $data['detail_cash']
        ]);
    }
}
