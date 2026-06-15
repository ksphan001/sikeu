<?php
namespace App\Models;

use App\Core\Database;
use PDO;

class Peminjaman
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getAll()
    {
        $sql = "SELECT p.*, a.nama_barang, a.kode_aset 
                FROM peminjaman_aset p
                JOIN aset a ON p.id_aset = a.id
                ORDER BY p.created_at DESC";
        $stmt = $this->db->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countAll()
    {
        $sql = "SELECT COUNT(*) FROM peminjaman_aset";
        return $this->db->query($sql)->fetchColumn();
    }

    public function paginate($limit, $offset)
    {
        $sql = "SELECT p.*, a.nama_barang, a.kode_aset 
                FROM peminjaman_aset p
                JOIN aset a ON p.id_aset = a.id
                ORDER BY p.created_at DESC LIMIT $limit OFFSET $offset";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $sql = "INSERT INTO peminjaman_aset (id_aset, nama_peminjam, tanggal_pinjam, tanggal_kembali_rencana, keterangan, status) 
                VALUES (:id_aset, :nama_peminjam, :tanggal_pinjam, :tanggal_kembali_rencana, :keterangan, 'dipinjam')";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':id_aset' => $data['id_aset'],
            ':nama_peminjam' => $data['nama_peminjam'],
            ':tanggal_pinjam' => $data['tanggal_pinjam'],
            ':tanggal_kembali_rencana' => $data['tanggal_kembali_rencana'],
            ':keterangan' => $data['keterangan']
        ]);
    }

    public function kembalikan($id, $tanggal_kembali)
    {
        $sql = "UPDATE peminjaman_aset 
                SET status = 'kembali', tanggal_kembali_realisasi = :tgl 
                WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':tgl' => $tanggal_kembali,
            ':id' => $id
        ]);
    }

    public function delete($id)
    {
        $sql = "DELETE FROM peminjaman_aset WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':id' => $id]);
    }

    public function getLaporanPeriode($start_date, $end_date, $scope = 'active')
    {
        $sql = "SELECT p.*, a.nama_barang, a.kode_aset 
                FROM peminjaman_aset p
                JOIN aset a ON p.id_aset = a.id";

        $params = [];

        if ($scope == 'active') {
            // Filter hanya yang 
            $sql .= " WHERE p.status = 'dipinjam'";
        } else {
            // Filter berdasarkan periode tanggal
            $sql .= " WHERE p.tanggal_pinjam BETWEEN :start_date AND :end_date";
            $params[':start_date'] = $start_date;
            $params[':end_date'] = $end_date;
        }

        $sql .= " ORDER BY p.tanggal_pinjam ASC, p.created_at ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
