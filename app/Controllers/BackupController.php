<?php
namespace App\Controllers;

use App\Core\Database;
use App\Core\Csrf;
use PDO;

class BackupController extends BaseController
{
    private $backupDir;

    public function __construct($twig)
    {
        parent::__construct($twig);
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/');
        }

        // Path absolut ke folder backups
        $this->backupDir = dirname(__DIR__, 2) . '/backups/';
        if (!is_dir($this->backupDir)) {
            mkdir($this->backupDir, 0755, true);
        }
    }

    public function index()
    {
        // Scan folder backups
        $files = array_diff(scandir($this->backupDir), ['.', '..', '.gitignore']);
        $backups = [];

        foreach ($files as $file) {
            if (pathinfo($file, PATHINFO_EXTENSION) === 'sql') {
                $path = $this->backupDir . $file;
                $backups[] = [
                    'filename' => $file,
                    'size' => $this->formatSize(filesize($path)),
                    'date' => date("d F Y H:i", filemtime($path))
                ];
            }
        }

        // Urutkan dari yang terbaru
        rsort($backups);

        // Pagination (Array Slice)
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        $limit = 10;
        $totalItems = count($backups);

        $paginator = new \App\Core\Paginator($totalItems, $limit, $page, "?page=(:num)");
        $pagedBackups = array_slice($backups, $paginator->getOffset(), $paginator->getLimit());

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        echo $this->twig->render('pages/backup/index.twig', [
            'title' => 'Backup & Restore Database',
            'active_menu' => 'backup',
            'backups' => $pagedBackups,
            'flash' => $flash,
            'pagination' => $paginator->getPaginationData()
        ]);
    }

    // PROSES BUAT BACKUP BARU
    public function store()
    {
        // Cek DB Connection parameters dari .env
        $host = $_ENV['DB_HOST'];
        $user = $_ENV['DB_USER'];
        $pass = $_ENV['DB_PASS'];
        $name = $_ENV['DB_NAME'];

        // Nama file output
        $filename = 'SIKeu_' . date('Y-m-d_H-i-s') . '.sql';
        $filepath = $this->backupDir . $filename;

        // Logika Dump Manual (PHP Native)
        try {
            $content = "-- SIKeu RT Backup\n";
            $content .= "-- Date: " . date('Y-m-d H:i:s') . "\n\n";
            $content .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

            // Ambil daftar tabel
            $tables = $this->db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

            foreach ($tables as $table) {
                // Struktur Tabel
                $row = $this->db->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM);
                $content .= "DROP TABLE IF EXISTS `$table`;\n";
                $content .= $row[1] . ";\n\n";

                // Isi Data
                $rows = $this->db->query("SELECT * FROM `$table`");
                while ($item = $rows->fetch(PDO::FETCH_ASSOC)) {
                    $item = array_map(function ($value) {
                        return $value === null ? "NULL" : $this->db->quote($value);
                    }, $item);

                    $content .= "INSERT INTO `$table` (`" . implode("`, `", array_keys($item)) . "`) VALUES (" . implode(", ", $item) . ");\n";
                }
                $content .= "\n";
            }

            $content .= "SET FOREIGN_KEY_CHECKS=1;\n";

            // Tulis ke file
            if (file_put_contents($filepath, $content)) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Backup berhasil dibuat: ' . $filename];
            } else {
                throw new \Exception("Gagal menulis file backup.");
            }

        } catch (\Exception $e) {
            $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Error: ' . $e->getMessage()];
        }

        $this->redirect('/backup');
    }

    // PROSES RESTORE
    public function restore()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            die("CSRF Error");
        }

        if (isset($_FILES['backup_file']) && $_FILES['backup_file']['error'] == 0) {
            $sql = file_get_contents($_FILES['backup_file']['tmp_name']);

            try {
                // Eksekusi SQL
                $this->db->exec($sql);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Database berhasil dipulihkan (Restore Success).'];
            } catch (\Exception $e) {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal restore: ' . $e->getMessage()];
            }
        } else {
            $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Pilih file .sql terlebih dahulu.'];
        }

        $this->redirect('/backup');
    }

    // PROSES RESTORE DARI FILE SERVER (Klik tombol restore di list)
    public function restoreFromFile($filename = null)
    {
        if (!$filename)
            $filename = $_GET['file'] ?? null;
        if (!$filename) {
            $this->redirect('/backup');
        }

        $filepath = $this->backupDir . basename($filename);
        if (file_exists($filepath)) {
            $sql = file_get_contents($filepath);
            try {
                $this->db->exec($sql);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Database berhasil dipulihkan dari file: ' . $filename];
            } catch (\Exception $e) {
                $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Gagal restore: ' . $e->getMessage()];
            }
        }
        $this->redirect('/backup');
    }

    // DOWNLOAD FILE
    public function download($filename = null)
    {
        if (!$filename)
            $filename = $_GET['file'] ?? null;
        if (!$filename) {
            $this->redirect('/backup');
        }

        $filepath = $this->backupDir . basename($filename);
        if (file_exists($filepath)) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . basename($filepath) . '"');
            header('Content-Length: ' . filesize($filepath));
            readfile($filepath);
            exit;
        }
        $this->redirect('/backup');
    }

    // HAPUS FILE
    public function delete($filename = null)
    {
        if (!$filename)
            $filename = $_GET['file'] ?? null;
        if (!$filename) {
            $this->redirect('/backup');
        }

        $filepath = $this->backupDir . basename($filename);
        if (file_exists($filepath)) {
            unlink($filepath);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'File backup dihapus.'];
        }
        $this->redirect('/backup');
    }

    private function formatSize($bytes)
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));
        return round($bytes, 2) . ' ' . $units[$pow];
    }
}