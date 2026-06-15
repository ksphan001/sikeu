<?php
namespace App\Models;

use App\Core\Database;
use PDO;

class Warga
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // 0. Hitung Total (Untuk Pagination)
    public function countAll($status = 'aktif', $keyword = null)
    {
        $sql = "SELECT COUNT(*) FROM warga WHERE 1=1";
        $params = [];

        if ($status != 'all') {
            $sql .= " AND status = :status";
            $params['status'] = $status;
        }

        if (!empty($keyword)) {
            $sql .= " AND (nama_warga LIKE :key OR alamat LIKE :key OR no_rumah LIKE :key)";
            $params['key'] = "%$keyword%";
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    // 1. Ambil Semua Warga (Paginated)
    public function paginate($status = 'aktif', $limit = 10, $offset = 0, $keyword = null)
    {
        $sql = "SELECT * FROM warga WHERE 1=1";
        $params = [];

        if ($status != 'all') {
            $sql .= " AND status = :status";
            $params['status'] = $status;
        }

        if (!empty($keyword)) {
            $sql .= " AND (nama_warga LIKE :key OR alamat LIKE :key OR no_rumah LIKE :key)";
            $params['key'] = "%$keyword%";
        }

        $sql .= " ORDER BY CAST(no_rumah AS UNSIGNED) ASC, no_rumah ASC, nama_warga ASC LIMIT $limit OFFSET $offset";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // Kept for backward compatibility if needed, or aliased
    public function getAll($status = 'aktif', $onlyWajib = false, $onlyWajibJaga = false)
    {
        // CAST(no_rumah AS UNSIGNED) digunakan agar sorting angka benar (1, 2, 10) bukan (1, 10, 2)
        $sql = "SELECT * FROM warga";
        $params = [];
        $conditions = [];

        if ($status != 'all') {
            $conditions[] = "status = :status";
            $params['status'] = $status;
        }

        if ($onlyWajib) {
            $conditions[] = "wajib_iuran = 'ya'";
        }

        if ($onlyWajibJaga) {
            $conditions[] = "wajib_jaga = 'ya'";
        }

        if (!empty($conditions)) {
            $sql .= " WHERE " . implode(" AND ", $conditions);
        }

        $sql .= " ORDER BY CAST(no_rumah AS UNSIGNED) ASC, no_rumah ASC, nama_warga ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // 2. Ambil Warga Arsip (Pindah/Meninggal)
    public function getArsip()
    {
        $stmt = $this->db->query("SELECT * FROM warga WHERE status = 'pindah' ORDER BY nama_warga ASC");
        return $stmt->fetchAll();
    }

    // 3. Ambil 1 Data Warga (Untuk Edit)
    public function find($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM warga WHERE id = :id");
        $stmt->execute(['id' => $id]);
        return $stmt->fetch();
    }

    // 4. Simpan Data Baru
    public function create($data)
    {
        $sql = "INSERT INTO warga (nama_warga, username, nik, no_hp, password, alamat, no_rumah, nominal_iuran, tanggal_masuk, status, wajib_iuran, is_peserta_rapat,
                                   tempat_lahir, tanggal_lahir, jenis_kelamin, agama, pendidikan, pekerjaan, status_perkawinan, jumlah_keluarga, wajib_jaga) 
                VALUES (:nama, :username, :nik, :hp, :password, :alamat, :no_rumah, :nominal, :tgl_masuk, :status, :wajib, :peserta_rapat,
                        :tmpl, :tgll, :jk, :agama, :pendidikan, :pekerjaan, :kawin, :jml_kel, :wajib_jaga)";

        // Generate username default jika kosong
        $username = trim($data['username'] ?? '');
        if (empty($username)) {
            $words = explode(' ', trim($data['nama_warga']));
            $base = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $words[0]));
            if (empty($base)) {
                $base = 'warga';
            }
            $username = $base;
            
            $checkStmt = $this->db->prepare("SELECT COUNT(*) FROM warga WHERE username = ?");
            $checkStmt->execute([$username]);
            $exists = $checkStmt->fetchColumn();
            
            $counter = 2;
            while ($exists > 0) {
                $username = $base . $counter;
                $checkStmt->execute([$username]);
                $exists = $checkStmt->fetchColumn();
                $counter++;
            }
        } else {
            $username = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $username));
        }

        // Generate password default jika tidak diisi
        $plainPassword = '';
        if (!empty($data['password'])) {
            $plainPassword = $data['password'];
        } elseif (!empty($data['nik'])) {
            $plainPassword = trim($data['nik']);
        } elseif (!empty($data['no_hp'])) {
            $plainPassword = trim($data['no_hp']);
        } else {
            $plainPassword = $username; // Fallback ke username
        }
        if (empty($plainPassword)) {
            $plainPassword = 'warga123';
        }
        $hashedPassword = password_hash($plainPassword, PASSWORD_DEFAULT);

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'nama' => $data['nama_warga'],
            'username' => $username,
            'nik' => $data['nik'] ?? null,
            'hp' => $data['no_hp'] ?? null,
            'password' => $hashedPassword,
            'alamat' => $data['alamat'],
            'no_rumah' => $data['no_rumah'] ?? null,
            'nominal' => $data['nominal_iuran'],
            'tgl_masuk' => !empty($data['tanggal_masuk']) ? $data['tanggal_masuk'] : null,
            'status' => 'aktif',
            'wajib' => $data['wajib_iuran'] ?? 'ya',
            'peserta_rapat' => $data['is_peserta_rapat'] ?? '0',
            'tmpl' => $data['tempat_lahir'] ?? null,
            'tgll' => !empty($data['tanggal_lahir']) ? $data['tanggal_lahir'] : null,
            'jk' => $data['jenis_kelamin'] ?? null,
            'agama' => $data['agama'] ?? null,
            'pendidikan' => $data['pendidikan'] ?? null,
            'pekerjaan' => $data['pekerjaan'] ?? null,
            'kawin' => $data['status_perkawinan'] ?? null,
            'jml_kel' => $data['jumlah_keluarga'] ?? 1,
            'wajib_jaga' => $data['wajib_jaga'] ?? 'ya'
        ]);
    }

    // 5. Update Data
    public function update($id, $data)
    {
        $passwordUpdate = "";
        
        $username = trim($data['username'] ?? '');
        if (empty($username)) {
            // Jika kosong, ambil nama depan sebagai username
            $words = explode(' ', trim($data['nama_warga']));
            $username = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $words[0]));
            if (empty($username)) {
                $username = 'warga';
            }
        } else {
            $username = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $username));
        }

        $params = [
            'nama' => $data['nama_warga'],
            'username' => $username,
            'nik' => $data['nik'] ?? null,
            'hp' => $data['no_hp'] ?? null,
            'alamat' => $data['alamat'],
            'no_rumah' => $data['no_rumah'] ?? null,
            'nominal' => $data['nominal_iuran'],
            'tgl_masuk' => !empty($data['tanggal_masuk']) ? $data['tanggal_masuk'] : null,
            'wajib' => $data['wajib_iuran'],
            'status' => $data['status'] ?? 'aktif',
            'peserta_rapat' => $data['is_peserta_rapat'] ?? '0',
            'tmpl' => $data['tempat_lahir'] ?? null,
            'tgll' => !empty($data['tanggal_lahir']) ? $data['tanggal_lahir'] : null,
            'jk' => $data['jenis_kelamin'] ?? null,
            'agama' => $data['agama'] ?? null,
            'pendidikan' => $data['pendidikan'] ?? null,
            'pekerjaan' => $data['pekerjaan'] ?? null,
            'kawin' => $data['status_perkawinan'] ?? null,
            'jml_kel' => $data['jumlah_keluarga'] ?? 1,
            'wajib_jaga' => $data['wajib_jaga'] ?? 'ya',
            'id' => $id
        ];

        // Jika admin menginput password baru
        if (!empty($data['password'])) {
            $passwordUpdate = ", password = :password";
            $params['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }

        $sql = "UPDATE warga SET nama_warga = :nama, username = :username, nik = :nik, no_hp = :hp, alamat = :alamat, no_rumah = :no_rumah,
                nominal_iuran = :nominal, tanggal_masuk = :tgl_masuk, wajib_iuran = :wajib, status = :status, is_peserta_rapat = :peserta_rapat,
                tempat_lahir = :tmpl, tanggal_lahir = :tgll, jenis_kelamin = :jk, agama = :agama,
                pendidikan = :pendidikan, pekerjaan = :pekerjaan, status_perkawinan = :kawin, jumlah_keluarga = :jml_kel, wajib_jaga = :wajib_jaga
                $passwordUpdate
                WHERE id = :id";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    // 6. Hapus Permanen (Hati-hati)
    public function delete($id)
    {
        $stmt = $this->db->prepare("DELETE FROM warga WHERE id = :id");
        return $stmt->execute(['id' => $id]);
    }

    public function search($keyword)
    {
        $sql = "SELECT id, nama_warga, alamat, no_rumah 
                FROM warga 
                WHERE (nama_warga LIKE :key OR alamat LIKE :key) 
                AND status != 'pindah' 
                LIMIT 10";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['key' => "%$keyword%"]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 7. Ambil Warga untuk Laporan Iuran (Aktif + Non-Aktif yang pernah bayar di tahun tsb)
    public function getAllForIuranReport($tahun)
    {
        $sql = "SELECT * FROM warga 
                WHERE (status = 'aktif' AND wajib_iuran = 'ya') 
                OR id IN (SELECT id_warga FROM iuran WHERE tahun = :tahun)
                ORDER BY CAST(no_rumah AS UNSIGNED) ASC, no_rumah ASC, nama_warga ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['tahun' => $tahun]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}