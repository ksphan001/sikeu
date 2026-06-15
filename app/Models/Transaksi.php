<?php
namespace App\Models;

use App\Core\Database;

class Transaksi
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function countAll($filters = [])
    {
        $sql = "SELECT COUNT(*) FROM transaksi t WHERE 1=1";
        $params = [];

        if (!empty($filters['bulan'])) {
            $sql .= " AND MONTH(t.tanggal) = :bulan";
            $params['bulan'] = $filters['bulan'];
        }
        if (!empty($filters['kategori'])) {
            $sql .= " AND t.id_kategori = :kategori";
            $params['kategori'] = $filters['kategori'];
        }
        if (!empty($filters['jenis'])) {
            $sql .= " AND t.jenis = :jenis";
            $params['jenis'] = $filters['jenis'];
        }
        if (!empty($filters['id_kas'])) {
            $sql .= " AND t.id_kas = :id_kas";
            $params['id_kas'] = $filters['id_kas'];
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    public function paginate($limit = 10, $offset = 0, $filters = [])
    {
        $sql = "SELECT t.*, k.nama_kas, c.nama_kategori, c.jenis_kategori 
                FROM transaksi t
                JOIN kas k ON t.id_kas = k.id
                LEFT JOIN kategori c ON t.id_kategori = c.id
                WHERE 1=1";

        $params = [];

        if (!empty($filters['bulan'])) {
            $sql .= " AND MONTH(t.tanggal) = :bulan";
            $params['bulan'] = $filters['bulan'];
        }
        if (!empty($filters['kategori'])) {
            $sql .= " AND t.id_kategori = :kategori";
            $params['kategori'] = $filters['kategori'];
        }
        if (!empty($filters['jenis'])) {
            $sql .= " AND t.jenis = :jenis";
            $params['jenis'] = $filters['jenis'];
        }
        if (!empty($filters['id_kas'])) {
            $sql .= " AND t.id_kas = :id_kas";
            $params['id_kas'] = $filters['id_kas'];
        }

        $sql .= " ORDER BY t.tanggal DESC, t.id DESC LIMIT $limit OFFSET $offset";

        $stmt = $this->db->prepare($sql);
        // Add limit/offset manually because PDO params are strings by default and LIMIT needs int
        // or just bind all params. For simplicity in App\Core\Database context, let's bind manual or uses logic.
        // Assuming your Database wrapper or PDO.

        // Safe way:
        foreach ($params as $key => $val) {
            // we will bind in loop? No, execute accepts array.
        }

        // Wait, LIMIT/OFFSET in prepared statements can be tricky with array execution.
        // Let's stick to query concatenation for LIMIT if we use execute(array).
        // OR better:

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        // These must be integers for LIMIT/OFFSET in some drivers, but MySQL usually accepts string '10'. 
        // Safer to bindValue explicitly if strict.
        // But for consistency with previous code `query($sql)`, previously vars were injected.
        // Let's use bindValue for filters and inject ints for limit/offset or bind them too.

        // Re-writing SQL with :limit and :offset?
        // Original code was: "LIMIT $limit OFFSET $offset" (interpolated).
        // I will keep interpolation for limit/offset to avoid breaking changes if driver is strict, 
        // filtering params will be bound.

        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getAll()
    {
        $sql = "SELECT t.*, k.nama_kas, c.nama_kategori, c.jenis_kategori 
                FROM transaksi t
                JOIN kas k ON t.id_kas = k.id
                LEFT JOIN kategori c ON t.id_kategori = c.id
                ORDER BY t.tanggal DESC, t.id DESC";
        return $this->db->query($sql)->fetchAll();
    }

    // --- TAMBAHAN BARU ---
    public function getRecent($limit = 5, $id_kas = null)
    {
        $sql = "SELECT t.*, c.nama_kategori 
                FROM transaksi t
                LEFT JOIN kategori c ON t.id_kategori = c.id";
        
        $params = [];
        if ($id_kas !== null) {
            $sql .= " WHERE t.id_kas = :id_kas";
            $params['id_kas'] = $id_kas;
        }
        
        $sql .= " ORDER BY t.id DESC LIMIT " . intval($limit);
        
        if (!empty($params)) {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        }
        
        return $this->db->query($sql)->fetchAll();
    }
    // ---------------------

    public function create($data)
    {
        $path_bukti = $data['path_bukti'] ?? null;
        // Default to NULL if empty string
        $id_kegiatan = !empty($data['id_kegiatan']) ? $data['id_kegiatan'] : null;

        // Auto-append current time if input is date-only (YYYY-MM-DD)
        $tanggal = $data['tanggal'];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal .= ' ' . date('H:i:s');
        }

        $sql = "INSERT INTO transaksi (id_kas, id_kategori, id_kegiatan, tanggal, keterangan, pihak_kedua, jenis, jumlah, path_bukti, id_user) 
                VALUES (:kas, :kategori, :kegiatan, :tanggal, :ket, :pihak, :jenis, :jumlah, :bukti, :id_user)";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'kas' => $data['id_kas'],
            'kategori' => $data['id_kategori'],
            'kegiatan' => $id_kegiatan,
            'tanggal' => $tanggal,
            'ket' => $data['keterangan'],
            'pihak' => $data['pihak_kedua'] ?? null,
            'jenis' => $data['jenis'],
            'jumlah' => $data['jumlah'],
            'bukti' => $path_bukti,
            'id_user' => $_SESSION['user_id'] ?? null
        ]);
    }

    public function update($id, $data)
    {
        $path_bukti = $data['path_bukti'] ?? null;
        $id_kegiatan = !empty($data['id_kegiatan']) ? $data['id_kegiatan'] : null;

        // Auto-append current time if input is date-only (YYYY-MM-DD)
        $tanggal = $data['tanggal'];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal .= ' ' . date('H:i:s');
        }

        $sql = "UPDATE transaksi 
                SET id_kas = :kas, 
                    id_kategori = :kategori, 
                    id_kegiatan = :kegiatan,
                    tanggal = :tanggal, 
                    keterangan = :ket, 
                    pihak_kedua = :pihak, 
                    jenis = :jenis, 
                    jumlah = :jumlah";

        $params = [
            'kas' => $data['id_kas'],
            'kategori' => $data['id_kategori'],
            'kegiatan' => $id_kegiatan,
            'tanggal' => $tanggal,
            'ket' => $data['keterangan'],
            'pihak' => $data['pihak_kedua'] ?? null,
            'jenis' => $data['jenis'],
            'jumlah' => $data['jumlah'],
            'id' => $id
        ];

        // Only update path_bukti if provided
        if ($path_bukti) {
            $sql .= ", path_bukti = :bukti";
            $params['bukti'] = $path_bukti;
        }

        $sql .= " WHERE id = :id";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    // --- TAMBAHKAN KODE DI BAWAH INI UNTUK MEMPERBAIKI ERROR ---

    public function find($id)
    {
        $sql = "SELECT * FROM transaksi WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        return $stmt->fetch();
    }

    public function delete($id)
    {
        $sql = "DELETE FROM transaksi WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute(['id' => $id]);
    }

}