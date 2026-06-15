<?php
namespace App\Models;

use App\Core\Database;
use PDO;

class User {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function findByUsername($username) {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE username = :username LIMIT 1");
        $stmt->execute(['username' => $username]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // --- TAMBAHAN BARU ---

    public function countAll() {
        return $this->db->query("SELECT COUNT(*) FROM users")->fetchColumn();
    }

    public function paginate($limit = 10, $offset = 0) {
        return $this->db->query("SELECT * FROM users ORDER BY username ASC LIMIT $limit OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAll() {
        return $this->db->query("SELECT * FROM users ORDER BY username ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find($id) {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE id = :id");
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data) {
        $sql = "INSERT INTO users (username, password, nama_lengkap, role) VALUES (:user, :pass, :nama, :role)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'user' => $data['username'],
            'pass' => password_hash($data['password'], PASSWORD_DEFAULT),
            'nama' => $data['nama_lengkap'],
            'role' => $data['role'] ?? 'bendahara'
        ]);
    }

    public function update($id, $data) {
        // Jika password diisi, update password. Jika tidak, skip.
        if (!empty($data['password'])) {
            $sql = "UPDATE users SET username = :user, nama_lengkap = :nama, password = :pass, role = :role WHERE id = :id";
            $params = [
                'user' => $data['username'],
                'nama' => $data['nama_lengkap'],
                'pass' => password_hash($data['password'], PASSWORD_DEFAULT),
                'role' => $data['role'] ?? 'bendahara',
                'id'   => $id
            ];
        } else {
            $sql = "UPDATE users SET username = :user, nama_lengkap = :nama, role = :role WHERE id = :id";
            $params = [
                'user' => $data['username'],
                'nama' => $data['nama_lengkap'],
                'role' => $data['role'] ?? 'bendahara',
                'id'   => $id
            ];
        }
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function delete($id) {
        $stmt = $this->db->prepare("DELETE FROM users WHERE id = :id");
        return $stmt->execute(['id' => $id]);
    }
}