<?php
namespace App\Models;

use App\Core\Database;
use PDO;

class Pertemuan
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function countAll()
    {
        return $this->db->query("SELECT COUNT(*) FROM pertemuan")->fetchColumn();
    }

    public function paginate($limit = 10, $offset = 0)
    {
        $sql = "SELECT p.*, w.nama_warga, w.jenis_kelamin, w.status_perkawinan 
                FROM pertemuan p 
                LEFT JOIN warga w ON p.id_warga_tuan_rumah = w.id 
                ORDER BY p.tanggal_pertemuan DESC LIMIT $limit OFFSET $offset";
        return $this->db->query($sql)->fetchAll();
    }

    public function getAll()
    {
        // Join dengan tabel warga untuk mengambil nama tuan rumah
        $sql = "SELECT p.*, w.nama_warga, w.jenis_kelamin, w.status_perkawinan 
                FROM pertemuan p 
                LEFT JOIN warga w ON p.id_warga_tuan_rumah = w.id 
                ORDER BY p.tanggal_pertemuan DESC";
        return $this->db->query($sql)->fetchAll();
    }

    public function find($id)
    {
        $sql = "SELECT p.*, w.nama_warga, w.jenis_kelamin, w.status_perkawinan 
                FROM pertemuan p 
                LEFT JOIN warga w ON p.id_warga_tuan_rumah = w.id 
                WHERE p.id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        return $stmt->fetch();
    }

    public function create($data)
    {
        $sql = "INSERT INTO pertemuan (tanggal_pertemuan, waktu_pertemuan, id_warga_tuan_rumah, lokasi_tambahan, agenda, notulensi, bulan_buku, tahun_buku) 
                VALUES (:tgl, :waktu, :tuan_rumah, :lokasi, :agenda, :notulensi, :bulan_buku, :tahun_buku)";

        // Handle tuan rumah null
        $tuan_rumah = !empty($data['id_warga_tuan_rumah']) ? $data['id_warga_tuan_rumah'] : null;

        // Handle new columns defaults (handled in controller usually, but fallback here)
        $bulan_buku = !empty($data['bulan_buku']) ? $data['bulan_buku'] : date('n', strtotime($data['tanggal_pertemuan']));
        $tahun_buku = !empty($data['tahun_buku']) ? $data['tahun_buku'] : date('Y', strtotime($data['tanggal_pertemuan']));

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'tgl' => $data['tanggal_pertemuan'],
            'waktu' => $data['waktu_pertemuan'],
            'tuan_rumah' => $tuan_rumah,
            'lokasi' => $data['lokasi_tambahan'],
            'agenda' => $data['agenda'],
            'notulensi' => $data['notulensi'],
            'bulan_buku' => $bulan_buku,
            'tahun_buku' => $tahun_buku
        ]);
    }

    public function update($id, $data)
    {
        $sql = "UPDATE pertemuan SET 
                tanggal_pertemuan = :tgl, 
                waktu_pertemuan = :waktu, 
                id_warga_tuan_rumah = :tuan_rumah, 
                lokasi_tambahan = :lokasi, 
                agenda = :agenda, 
                notulensi = :notulensi,
                status = :status,
                bulan_buku = :bulan_buku,
                tahun_buku = :tahun_buku
                WHERE id = :id";

        $tuan_rumah = !empty($data['id_warga_tuan_rumah']) ? $data['id_warga_tuan_rumah'] : null;
        $status = !empty($data['status']) ? $data['status'] : 'terjadwal';
        $bulan_buku = !empty($data['bulan_buku']) ? $data['bulan_buku'] : date('n', strtotime($data['tanggal_pertemuan']));
        $tahun_buku = !empty($data['tahun_buku']) ? $data['tahun_buku'] : date('Y', strtotime($data['tanggal_pertemuan']));

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'tgl' => $data['tanggal_pertemuan'],
            'waktu' => $data['waktu_pertemuan'],
            'tuan_rumah' => $tuan_rumah,
            'lokasi' => $data['lokasi_tambahan'],
            'agenda' => $data['agenda'],
            'notulensi' => $data['notulensi'],
            'status' => $status,
            'bulan_buku' => $bulan_buku,
            'tahun_buku' => $tahun_buku,
            'id' => $id
        ]);
    }

    public function delete($id)
    {
        $stmt = $this->db->prepare("DELETE FROM pertemuan WHERE id = :id");
        return $stmt->execute(['id' => $id]);
    }

    public function updateNotulensi($id, $notulensi)
    {
        $sql = "UPDATE pertemuan SET notulensi = :notulensi WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute(['notulensi' => $notulensi, 'id' => $id]);
    }
}