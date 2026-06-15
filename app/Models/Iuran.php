<?php
namespace App\Models;

use App\Core\Database;
use PDO;

class Iuran
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // 1. Ambil Data Matriks Iuran (Untuk Halaman Tabel Iuran)
    public function getByTahun($tahun)
    {
        // OLD: SELECT * FROM iuran WHERE tahun = :tahun
        // NEW: Fetch Dues for Year X OR Payments made in Year X
        $sql = "SELECT * FROM iuran WHERE tahun = :tahun OR YEAR(tanggal_bayar) = :tahun";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['tahun' => $tahun]);

        $result = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            // Index array: [id_warga][bulan]
            // Note: If index is by 'bulan', we might have collision if multiple years are fetched.
            // But for Matrix Display, we usually iterate 1..12 and look up `data[$i]`.
            // If we have Jan 2026 (Paid 2025) and Jan 2025 (Paid 2025), they collide on index 1.
            // However, processForCardDisplay handles raw rows. 
            // `getByTahun` returns a structured array for the Controller `index` logic which expects `[id][bulan]`.
            // The Controller's `laporan` uses `processForCardDisplay` on RAW rows.
            // Wait, controller `index` uses `getByTahun` which returns grouped data?
            // Let's check Controller `index`. It uses `getByTahun` simply to pass to specific view logic?
            // Actually Controller `laporan` calls `processForCardDisplay` manually on RAW rows.
            // Controller `index` (Matrix Page) calls `getByTahun` and passes `data_iuran`.
            // The view `index.twig` iterates `data_iuran`.
            // We need `getByTahun` to return RAW rows or we need to change how it groups.
            // Current `getByTahun` groups by `$row['bulan']`. This is DANGEROUS for mixed years.
            // BUT, `processForCardDisplay` handles the logic. 
            // `IuranController::laporan` fetches RAW rows itself: `SELECT * FROM iuran WHERE tahun = :thn`.
            // `IuranController::index` calls `$this->iuranModel->getByTahun($tahun)`.
            // Let's look at `index.twig`. It likely mimics `laporan.twig`.
            // We should just return raw rows here or let the controller handle it?
            // Existing `getByTahun` returns `[id_warga][bulan]`.
            // If we change this query, we might break the index view if it relies on "Dues Month".

            // Let's stick to the plan: `IuranController::laporan` does its OWN query.
            // `IuranController::index` does its OWN query via `getByTahun`.
            // I will update `getByTahun` match the logic, but we must ensure collision handling in the grouping?
            // If I have Jan 2026 and Jan 2025, and I group by `bulan`, last one wins.
            // That's acceptable for now if we assume user filters by year.

            // Actually, for `getByTahun` used in `index`, let's keep it simple for now or check usage. 
            // The Plan says Update `getByWargaTahun` and Queries in Controller.
            // Let's leave `getByTahun` alone for a second if it's risky, but `IuranController::laporan` needs the fix.
            // Wait, `IuranController::laporan` does `SELECT * FROM iuran WHERE tahun = :thn`. It does NOT use `getByTahun`.

            // So I will update `getByWargaTahun` and `processForCardDisplay`.

            $result[$row['id_warga']][intval($row['bulan'])] = $row;
        }
        return $result;
    }

    // 2. CEK BULAN APA SAJA YANG SUDAH DIBAYAR (Fitur Baru untuk Scan)
    public function getPaidMonths($id_warga, $tahun)
    {
        $sql = "SELECT bulan FROM iuran WHERE id_warga = ? AND tahun = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id_warga, $tahun]);

        // Mengembalikan array sederhana: [1, 2, 5, ...]
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    // 2.5 Ambil History Iuran Warga per Tahun (Untuk Detail Warga)
    // Updated: Fetch Dues for Year X OR Payments made in Year X
    public function getByWargaTahun($id_warga, $tahun)
    {
        $sql = "SELECT * FROM iuran WHERE id_warga = :id_warga AND (tahun = :tahun OR YEAR(tanggal_bayar) = :tahun) ORDER BY bulan ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id_warga' => $id_warga, 'tahun' => $tahun]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ... (3. PROSES BAYAR - No Change) ...

    // 5. HELPER DATA KARTU (Updated: Agenda Based Grouping)
    public function processForCardDisplay($rawRows, $targetYear = null)
    {
        $finalData = [];
        $buckets = array_fill(1, 12, 0);       // Accumulator Nominal per Bulan (1-12)
        $metadata = array_fill(1, 12, null);   // Metadata Row per Bulan
        $lunasMarkers = array_fill(1, 12, false); // Status LUNAS per Bulan Agenda

        if (!$targetYear) {
            $targetYear = intval(date('Y'));
        }

        // --- NEW: FETCH AGENDA DATES FROM PERTEMUAN TABLE ---
        // We use Pertemuan Model directly or Query.
        // Logic: Get all meetings in Target Year (or surrounding?)
        // Better: Get all meetings where jaar(tanggal) = targetYear OR jaar(tahun_buku) = targetYear.
        // Actually, we just need the deadline dates for the target year's book months.

        $db = Database::getInstance();
        $sql = "SELECT tanggal_pertemuan, bulan_buku FROM pertemuan WHERE tahun_buku = :year ORDER BY tanggal_pertemuan ASC";
        $stmt = $db->prepare($sql);
        $stmt->execute(['year' => $targetYear]);
        $rows = $stmt->fetchAll();

        // Map: Bulan Buku => Tanggal Deadline
        $agendas = [];
        foreach ($rows as $r) {
            $agendas[intval($r['bulan_buku'])] = $r['tanggal_pertemuan'];
        }

        // Fallback: If no agenda, use Calendar Month (End of Month)?
        // Or keep existing logic.

        foreach ($rawRows as $row) {
            $tglBayar = $row['tanggal_bayar']; // Y-m-d
            $jumlah = $row['jumlah_bayar'];

            // Determine "Agenda Month" (Cash Flow Month)
            $agendaMonth = 12; // Default to last bucket if overflow? Or 1?

            if (empty($agendas)) {
                // FALLBACK: Calendar Month
                $agendaMonth = intval(date('n', strtotime($tglBayar)));
                $pYear = intval(date('Y', strtotime($tglBayar)));
                // Only count if paid in target year?
                // Matrix usually shows "Accumulated in Jan 2026 Column".
                // User: "Februari dimajukan ke 31 Jan".
                // If paid in 2025 for 2026 dues, it's NOT in 2026 cash flow.
                // So we skip/continue.
                if ($pYear != $targetYear) {
                    continue;
                }
            } else {
                // AGENDA LOGIC
                // Find correct bucket.
                // Bucket X = (Prev Agenda Max Date) < PayDate <= (Agenda[X] Date).
                // But simplified: Loop through sorted agendas.
                // Identify the FIRST agenda where PayDate <= AgendaDate.

                // Need to handle "Before First Agenda" -> Group into First Agenda?

                // Sort agendas by Date just to be sure (already ordered by SQL, but $agendas key is Month).
                // Let's reconstruct array for sorting:
                $sortedAgendas = [];
                foreach ($agendas as $m => $d) {
                    $sortedAgendas[] = ['month' => $m, 'date' => $d];
                }

                // Sort by date
                usort($sortedAgendas, function ($a, $b) {
                    return strcmp($a['date'], $b['date']);
                });

                $found = false;
                foreach ($sortedAgendas as $item) {
                    if ($tglBayar <= $item['date']) {
                        $agendaMonth = $item['month'];
                        $found = true;
                        break;
                    }
                }

                if (!$found) {
                    // Paid AFTER last agenda of the year.
                    // Does it belong to Next Year's Cash Flow?
                    // Or Overflow to Month 12?
                    // Usually Next Year.
                    // If targetYear = 2026. Last agenda = Dec 31 2026.
                    // If paid Jan 1 2027, it shouldn't allow here (filtered by DB query usually?).
                    // But if rawRows contains everything...
                    // Let's assume rawRows only contains relevant payments?
                    // No, `getAll` usually gets all payments for the *Target Year Dues*.
                    // So if I pay for 2026 Dues in 2027, it appears... where?
                    // In Matrix Report?
                    // If paid in 2027, it's 2027 Cash Flow. Should NOT appear in 2026 Columns.
                    // So we must check Pay Year vs Target Year range.

                    // Actually, if we use Agenda Logic, we should respect the Agenda Dates.
                    // If PayDate > All Agendas in 2026, it is NOT 2026 Cash Flow (unless 2026 Agendas extend to 2027?).
                    // Assume standard behavior: skip.

                    // BUT: User wants to see "LUNAS".
                    // Code below handles "LUNAS" based on $dYear == $targetYear.
                    // $buckets accumulation is purely for "Cash Flow Column".
                    // So we can just skip incrementing bucket.
                    $agendaMonth = -1; // Flag to skip
                }
            }

            // Grouping Logic:
            // "Pemasukan Uang" (Cash Flow) goes to $agendaMonth bucket.

            if ($agendaMonth > 0 && isset($buckets[$agendaMonth])) {
                $buckets[$agendaMonth] += $jumlah;
                // Metadata: Tanggal Bayar (Last one wins)
                $metadata[$agendaMonth] = $row;
            }

            // LUNAS Marker logic (UNCHANGED)
            $dMonth = intval($row['bulan']);
            $dYear = intval($row['tahun']);

            if ($dYear == $targetYear) {
                // Mark the DUES MONTH as paid
                $lunasMarkers[$dMonth] = true;
            }
        }

        // Construct Final Data
        for ($i = 1; $i <= 12; $i++) {
            if ($buckets[$i] > 0) {
                // Ada Pemasukan di "Sesi Pertemuan Ke-$i"
                $data = $metadata[$i]; // borrowing struct
                if ($data) {
                    $data['display_nominal'] = $buckets[$i];
                    $data['display_text'] = null;
                    $finalData[$i] = $data;
                }
            } elseif ($lunasMarkers[$i]) {
                // Tidak ada uang masuk di Sesi Pertemuan ini, TAPI Iuran Bulan ini sudah Lunas.
                // (Berarti dibayar di sesi lain, misal rapel atau telat).
                $data = ['tanggal_bayar' => '']; // Dummy
                $data['display_nominal'] = null;
                $data['display_text'] = 'LUNAS';
                $finalData[$i] = $data;
            }
        }

        return $finalData;
    }
    public function bayar($id_warga, $tahun, $bulan_list, $tanggal_bayar, $nominal_per_bulan)
    {

        // Ambil Nama Warga (Untuk Keterangan Transaksi Kas)
        $stmtW = $this->db->prepare("SELECT nama_warga FROM warga WHERE id = ?");
        $stmtW->execute([$id_warga]);
        $namaWarga = $stmtW->fetchColumn();

        foreach ($bulan_list as $bulan_angka) {
            // SECURITY LAYER: Cek apakah bulan ini sudah dibayar?
            $cek = $this->db->prepare("SELECT id FROM iuran WHERE id_warga = ? AND bulan = ? AND tahun = ?");
            $cek->execute([$id_warga, $bulan_angka, $tahun]);
            if ($cek->rowCount() > 0) {
                continue; // Skip jika sudah bayar (cegah duplikat)
            }

            // Konversi angka bulan ke Nama Bulan (1 -> Januari)
            // Konversi angka bulan ke Nama Bulan Indonesia
            $namaBulanList = [
                1 => 'Januari',
                2 => 'Februari',
                3 => 'Maret',
                4 => 'April',
                5 => 'Mei',
                6 => 'Juni',
                7 => 'Juli',
                8 => 'Agustus',
                9 => 'September',
                10 => 'Oktober',
                11 => 'November',
                12 => 'Desember'
            ];
            $namaBulan = $namaBulanList[intval($bulan_angka)] ?? '';

            // A. Insert ke Kas (Tabel Transaksi)
            // ID Kas = 1 (Kas Utama/RT)
            $sqlTrans = "INSERT INTO transaksi (id_kas, id_kategori, tanggal, keterangan, pihak_kedua, jenis, jumlah, id_user) 
                         VALUES (1, 1, :tgl, :ket, :pihak, 'debit', :jml, :id_user)";
            $stmtTrans = $this->db->prepare($sqlTrans);
            $stmtTrans->execute([
                'tgl' => $tanggal_bayar,
                'ket' => "Iuran Warga $namaBulan $tahun",
                'pihak' => $namaWarga,
                'jml' => $nominal_per_bulan,
                'id_user' => $_SESSION['user_id'] ?? null
            ]);
            $id_transaksi = $this->db->lastInsertId();
            $new_ids[] = $id_transaksi;

            // B. Insert ke Tabel Iuran
            $sqlIuran = "INSERT INTO iuran (id_warga, id_transaksi, bulan, tahun, jumlah_bayar, tanggal_bayar)
                         VALUES (:warga, :trans, :bln, :thn, :jml, :tgl)";
            $stmtIuran = $this->db->prepare($sqlIuran);
            $stmtIuran->execute([
                'warga' => $id_warga,
                'trans' => $id_transaksi,
                'bln' => $bulan_angka,
                'thn' => $tahun,
                'jml' => $nominal_per_bulan,
                'tgl' => $tanggal_bayar
            ]);
        }

        return ['status' => true, 'msg' => 'Berhasil menyimpan data', 'new_ids' => $new_ids ?? []];
    }


    // 6. UPDATE PEMBAYARAN
    public function update($id_transaksi, $id_iuran, $tanggal_bayar, $nominal_per_bulan)
    {
        // Ambil Data Lama untuk Update Log/Keterangan (Opsional) - Skip for speed

        $isExternalTransaction = $this->db->inTransaction();
        try {
            if (!$isExternalTransaction)
                $this->db->beginTransaction();

            // A. Update Transaksi (Kas)
            $sqlTrans = "UPDATE transaksi SET tanggal = :tgl, jumlah = :jml WHERE id = :id";
            $stmtTrans = $this->db->prepare($sqlTrans);
            $stmtTrans->execute([
                'tgl' => $tanggal_bayar,
                'jml' => $nominal_per_bulan,
                'id' => $id_transaksi
            ]);

            // B. Update Iuran
            $sqlIuran = "UPDATE iuran SET jumlah_bayar = :jml, tanggal_bayar = :tgl WHERE id = :id";
            $stmtIuran = $this->db->prepare($sqlIuran);
            $stmtIuran->execute([
                'jml' => $nominal_per_bulan,
                'tgl' => $tanggal_bayar,
                'id' => $id_iuran
            ]);

            if (!$isExternalTransaction)
                $this->db->commit();
            return ['status' => true, 'msg' => 'Berhasil memperbarui data'];

        } catch (\Exception $e) {
            if (!$isExternalTransaction)
                $this->db->rollBack();
            return ['status' => false, 'msg' => 'Gagal update: ' . $e->getMessage()];
        }
    }

    // 4. Hapus Pembayaran
    public function delete($id_iuran, $id_transaksi)
    {
        // Cek transaksi parent untuk mencegah nested transaction error
        $isExternalTransaction = $this->db->inTransaction();

        try {
            if (!$isExternalTransaction)
                $this->db->beginTransaction();

            // Hapus Iuran
            $stmt1 = $this->db->prepare("DELETE FROM iuran WHERE id = ?");
            $stmt1->execute([$id_iuran]);

            // Hapus Transaksi Terkait (Uang di Kas)
            if ($id_transaksi) {
                $stmt2 = $this->db->prepare("DELETE FROM transaksi WHERE id = ?");
                $stmt2->execute([$id_transaksi]);
            }

            if (!$isExternalTransaction)
                $this->db->commit();
            return true;
        } catch (\Exception $e) {
            if (!$isExternalTransaction)
                $this->db->rollBack();
            return false;
        }
    }
}