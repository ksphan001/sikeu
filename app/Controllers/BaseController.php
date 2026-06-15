<?php
namespace App\Controllers;

use App\Core\Database;

class BaseController
{
    protected $twig;
    protected $db;

    public function __construct($twig)
    {
        $this->twig = $twig;
        $this->db = Database::getInstance();

        // --- GLOBAL TWIG VARIABLES ---
        // Agar variabel ini selalu tersedia di semua file .twig tanpa harus dikirim dari controller
        $this->twig->addGlobal('user', $_SESSION ?? []);
        $this->twig->addGlobal('current_uri', $_SERVER['REQUEST_URI']);

        // Fetch Global Settings
        $stmt = $this->db->query("SELECT * FROM pengaturan");
        $settings = [];
        while ($row = $stmt->fetch()) {
            $settings[$row['nama_pengaturan']] = $row['nilai_pengaturan'];
        }
        $this->twig->addGlobal('global_p', $settings);
    }

    protected function redirect($path)
    {
        header("Location: " . $_ENV['BASE_URL'] . $path);
        exit;
    }
}