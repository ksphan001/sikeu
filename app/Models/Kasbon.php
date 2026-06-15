<?php
namespace App\Models;

use App\Core\Database;
use PDO;

class Kasbon
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getAll($status = null)
    {
        $sql = "SELECT k.*, t.nama_kategori 
                FROM kasbon k
                JOIN transaksi tr ON k.id_transaksi_keluar = tr.id
                LEFT JOIN kategori t ON tr.id_kategori = t.id
                WHERE 1=1";

        $params = [];
        if ($status) {
            $sql .= " AND k.status = :status";
            $params['status'] = $status;
        }

        $sql .= " ORDER BY k.tanggal_pengajuan DESC, k.id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find($id)
    {
        $sql = "SELECT k.*, tr.id_kategori 
                FROM kasbon k 
                JOIN transaksi tr ON k.id_transaksi_keluar = tr.id
                WHERE k.id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $sql = "INSERT INTO kasbon (tanggal_pengajuan, nama_penerima, nominal_diajukan, keperluan, status, id_transaksi_keluar) 
                VALUES (:tgl, :nama, :nominal, :keperluan, 'open', :id_trx)";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'tgl' => $data['tanggal_pengajuan'],
            'nama' => $data['nama_penerima'],
            'nominal' => $data['nominal_diajukan'],
            'keperluan' => $data['keperluan'],
            'id_trx' => $data['id_transaksi_keluar']
        ]);
    }

    public function update($id, $data)
    {
        $sql = "UPDATE kasbon 
                SET tanggal_pengajuan = :tgl,
                    nama_penerima = :nama,
                    nominal_diajukan = :nominal,
                    keperluan = :keperluan
                WHERE id = :id";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'tgl' => $data['tanggal_pengajuan'],
            'nama' => $data['nama_penerima'],
            'nominal' => $data['nominal_diajukan'],
            'keperluan' => $data['keperluan'],
            'id' => $id
        ]);
    }

    public function delete($id)
    {
        $sql = "DELETE FROM kasbon WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute(['id' => $id]);
    }

    public function realisasi($id, $data)
    {
        $sql = "UPDATE kasbon 
                SET status = 'closed',
                    tanggal_realisasi = :tgl,
                    nominal_terpakai = :nominal,
                    keterangan_realisasi = :ket
                WHERE id = :id";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'tgl' => $data['tanggal_realisasi'],
            'nominal' => $data['nominal_terpakai'],
            'ket' => $data['keterangan_realisasi'],
            'id' => $id
        ]);
    }
}
