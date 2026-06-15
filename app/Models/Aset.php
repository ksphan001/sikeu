<?php
namespace App\Models;

use App\Core\Database;

class Aset
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getAll()
    {
        $sql = "SELECT * FROM aset ORDER BY created_at DESC";
        return $this->db->query($sql)->fetchAll();
    }

    public function countAll()
    {
        $sql = "SELECT COUNT(*) FROM aset";
        return $this->db->query($sql)->fetchColumn();
    }

    public function paginate($limit, $offset)
    {
        $sql = "SELECT * FROM aset ORDER BY created_at DESC LIMIT $limit OFFSET $offset";
        return $this->db->query($sql)->fetchAll();
    }

    public function find($id)
    {
        $sql = "SELECT * FROM aset WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        return $stmt->fetch();
    }

    public function create($data)
    {
        $sql = "INSERT INTO aset (nama_barang, kode_aset, jumlah, kondisi, lokasi, tanggal_beli, harga_beli, keterangan, foto_path) 
                VALUES (:nama, :kode, :jml, :kondisi, :lokasi, :tgl, :harga, :ket, :foto)";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'nama' => $data['nama_barang'],
            'kode' => $data['kode_aset'],
            'jml' => $data['jumlah'],
            'kondisi' => $data['kondisi'],
            'lokasi' => $data['lokasi'],
            'tgl' => !empty($data['tanggal_beli']) ? $data['tanggal_beli'] : null,
            'harga' => $data['harga_beli'],
            'ket' => $data['keterangan'],
            'foto' => $data['foto_path'] ?? null
        ]);
    }

    public function update($id, $data)
    {
        $sql = "UPDATE aset SET 
                nama_barang = :nama, 
                kode_aset = :kode, 
                jumlah = :jml, 
                kondisi = :kondisi, 
                lokasi = :lokasi, 
                tanggal_beli = :tgl, 
                harga_beli = :harga, 
                keterangan = :ket
                WHERE id = :id";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'id' => $id,
            'nama' => $data['nama_barang'],
            'kode' => $data['kode_aset'],
            'jml' => $data['jumlah'],
            'kondisi' => $data['kondisi'],
            'lokasi' => $data['lokasi'],
            'tgl' => !empty($data['tanggal_beli']) ? $data['tanggal_beli'] : null,
            'harga' => $data['harga_beli'],
            'ket' => $data['keterangan']
        ]);
    }

    public function delete($id)
    {
        $sql = "DELETE FROM aset WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute(['id' => $id]);
    }

    public function getSummaryKondisi()
    {
        $sql = "SELECT kondisi, SUM(jumlah) as total FROM aset GROUP BY kondisi";
        return $this->db->query($sql)->fetchAll();
    }
}
