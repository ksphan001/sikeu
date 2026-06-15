<?php
/**
 * Definisi Route Aplikasi SIKeu-RT
 * Menggunakan AltoRouter
 * * Format: $router->map('METHOD', '/route', 'Controller#action', 'name');
 */

// ==========================================
// 1. OTENTIKASI (LOGIN & LOGOUT)
// ==========================================
$router->map('GET', '/', 'AuthController#login', 'login');
$router->map('POST', '/login', 'AuthController#processLogin', 'login_process');
$router->map('GET', '/logout', 'AuthController#logout', 'logout');

// ==========================================
// 2. DASHBOARD
// ==========================================
$router->map('GET', '/dashboard', 'DashboardController#index', 'dashboard');

// ==========================================
// 3. MANAJEMEN WARGA (CRUD)
// ==========================================
$router->map('GET', '/warga', 'WargaController#index', 'warga_index');
$router->map('GET', '/warga/detail/[i:id]', 'WargaController#detail', 'warga_detail');
$router->map('GET', '/warga/cetak-tunggakan/[i:id]', 'WargaController#cetakTunggakan', 'warga_cetak_tunggakan');
$router->map('GET', '/warga/create', 'WargaController#create', 'warga_create');
$router->map('POST', '/warga/simpan', 'WargaController#store', 'warga_store');
$router->map('GET', '/warga/edit/[i:id]', 'WargaController#edit', 'warga_edit');
$router->map('POST', '/warga/update/[i:id]', 'WargaController#update', 'warga_update');
$router->map('POST', '/warga/update-akun/[i:id]', 'WargaController#updateAkun', 'warga_update_akun');
$router->map('GET', '/warga/hapus/[i:id]', 'WargaController#delete', 'warga_delete');
$router->map('GET', '/warga/arsip', 'WargaController#arsip', 'warga_arsip');
$router->map('GET', '/warga/cetak-qr', 'QrController#index', 'warga_cetak_qr');
$router->map('GET', '/warga/cetak-daftar', 'WargaController#cetakDaftar', 'warga_cetak_daftar');

// ==========================================
// 3b. MANAJEMEN ASET
// ==========================================
$router->map('GET', '/aset', 'AsetController#index', 'aset_index');
$router->map('POST', '/aset/simpan', 'AsetController#store', 'aset_store');
$router->map('POST', '/aset/update/[i:id]', 'AsetController#update', 'aset_update');
$router->map('POST', '/aset/hapus/[i:id]', 'AsetController#delete', 'aset_delete');
$router->map('GET', '/aset/laporan', 'AsetController#cetak', 'aset_laporan');

// ==========================================
// 3c. MANAJEMEN PEMINJAMAN ASET
// ==========================================
$router->map('GET', '/peminjaman', 'PeminjamanController#index', 'peminjaman_index');
$router->map('POST', '/peminjaman/simpan', 'PeminjamanController#store', 'peminjaman_store');
$router->map('POST', '/peminjaman/kembali/[i:id]', 'PeminjamanController#kembali', 'peminjaman_kembali');
$router->map('GET', '/peminjaman/hapus/[i:id]', 'PeminjamanController#hapus', 'peminjaman_hapus');
$router->map('GET', '/peminjaman/cetak', 'PeminjamanController#cetak', 'peminjaman_cetak');

// ==========================================
// 4. KEUANGAN - TRANSAKSI UMUM
// ==========================================
$router->map('GET', '/transaksi', 'TransaksiController#index', 'transaksi_index');
$router->map('GET', '/transaksi/tambah', 'TransaksiController#create', 'transaksi_create');
$router->map('POST', '/transaksi/simpan', 'TransaksiController#store', 'transaksi_store');
$router->map('GET', '/transaksi/edit/[i:id]', 'TransaksiController#edit', 'transaksi_edit');
$router->map('POST', '/transaksi/update/[i:id]', 'TransaksiController#update', 'transaksi_update');
$router->map('GET', '/transaksi/hapus/[i:id]', 'TransaksiController#delete', 'transaksi_delete');
$router->map('GET', '/transaksi/bukti/[i:id]', 'TransaksiController#cetakBukti', 'transaksi_cetak');
$router->map('GET', '/transaksi/get-json/[i:id]', 'TransaksiController#getJson', 'transaksi_get_json');
$router->map('GET', '/transaksi/bukti-upload', 'TransaksiController#bukti', 'transaksi_bukti');
$router->map('POST', '/transaksi/hapus-bukti/[i:id]', 'TransaksiController#hapusBukti', 'transaksi_hapus_bukti');
$router->map('POST', '/transaksi/ganti-bukti/[i:id]', 'TransaksiController#gantiBukti', 'transaksi_ganti_bukti');


// ==========================================
// 5. KEUANGAN - IURAN RUTIN
// ==========================================
$router->map('GET', '/iuran', 'IuranController#index', 'iuran_index');
$router->map('POST', '/iuran/bayar', 'IuranController#store', 'iuran_bayar'); // Bayar Single/Multi
$router->map('POST', '/iuran/massal', 'IuranController#updateMassal', 'iuran_massal'); // Update nominal massal
$router->map('GET', '/iuran/hapus/[i:id]', 'IuranController#delete', 'iuran_delete'); // Hapus history bayar
$router->map('POST', '/iuran/hapus', 'IuranController#deletePost', 'iuran_delete_post'); // Hapus via POST (Secure)
$router->map('GET', '/tunggakan', 'IuranController#tunggakan', 'iuran_tunggakan');
$router->map('GET', '/iuran/massal', 'IuranController#massal', 'iuran_massal_form');
$router->map('POST', '/iuran/massal/simpan', 'IuranController#updateMassal', 'iuran_massal_save');
$router->map('GET', '/iuran/rekap', 'IuranController#rekap', 'iuran_rekap');
$router->map('GET', '/iuran/rekap-total', 'IuranController#rekapTotal', 'iuran_rekap_total');
$router->map('GET', '/iuran/detail-bulan', 'IuranController#detailBulan', 'iuran_detail_bulan');
$router->map('GET', '/iuran/kartu/[i:id]', 'IuranController#kartu', 'iuran_kartu');
$router->map('GET', '/iuran/cetak-kartu/[i:id]', 'IuranController#cetakKartu', 'iuran_cetak_kartu_fisik');
$router->map('GET', '/iuran/cetak-massal', 'IuranController#cetakMassal', 'iuran_cetak_massal');
$router->map('GET', '/iuran/cetak-tunggakan', 'IuranController#cetak', 'iuran_cetak_tunggakan');
$router->map('GET', '/iuran/cetak-struk/[i:id]', 'IuranController#cetakStruk', 'iuran_cetak_struk');
$router->map('GET', '/iuran/get-json-struk/[i:id]', 'IuranController#getJsonStruk', 'iuran_get_json_struk');
$router->map('GET', '/iuran/laporan', 'IuranController#laporan', 'iuran_laporan'); // <-- Tambahan Route Laporan
$router->map('GET', '/iuran/laporan_simple', 'IuranController#laporan_simple', 'iuran_laporan_simple'); // <-- New Simple View

// ==========================================
// 6. KEUANGAN - IURAN KHUSUS (PROGRAM)
// ==========================================
// Halaman Utama & Detail
$router->map('GET', '/iuran-khusus', 'IuranKhususController#index', 'khusus_index');
$router->map('GET', '/iuran-khusus/detail/[i:id]', 'IuranKhususController#detail', 'khusus_detail');

// Form Tambah & Edit Program
$router->map('GET', '/iuran-khusus/tambah', 'IuranKhususController#create', 'khusus_create');
$router->map('GET', '/iuran-khusus/edit/[i:id]', 'IuranKhususController#edit', 'khusus_edit');

// Proses Simpan (Create & Update Program)
// Kita arahkan kedua URL ini ke method store() yang sama
$router->map('POST', '/iuran-khusus/store', 'IuranKhususController#store', 'khusus_store');
$router->map('POST', '/iuran-khusus/tambah', 'IuranKhususController#store', 'khusus_store_new');       // Jaga-jaga jika view masih pakai url ini
$router->map('POST', '/iuran-khusus/update/[i:id]', 'IuranKhususController#store', 'khusus_store_update'); // Jaga-jaga jika view masih pakai url ini

// Transaksi (Bayar Manual & Pembatalan)
$router->map('POST', '/iuran-khusus/bayar-manual', 'IuranKhususController#bayarManual', 'khusus_bayar_manual');
$router->map('POST', '/iuran-khusus/batalkan', 'IuranKhususController#cancelPayment', 'khusus_cancel_payment');

// Manajemen Status & Hapus
$router->map('GET', '/iuran-khusus/hapus/[i:id]', 'IuranKhususController#deleteProgram', 'khusus_delete_program');
$router->map('GET', '/iuran-khusus/status/[i:id]/[a:status]', 'IuranKhususController#status', 'khusus_status');
$router->map('GET', '/iuran-khusus/laporan/[i:id]', 'IuranKhususController#report', 'khusus_report');
$router->map('GET', '/iuran-khusus/printBill/[i:id]', 'IuranKhususController#printBill', 'khusus_print_bill');
// Contoh URL Status: /iuran-khusus/status/1/aktif atau /iuran-khusus/status/1/selesai

// ==========================================
// 7. ADMINISTRASI & PENGATURAN
// ==========================================
// Kas
$router->map('GET', '/kas', 'KasController#index', 'kas_index');
$router->map('POST', '/kas/simpan', 'KasController#store', 'kas_store');
$router->map('GET', '/kas/hapus/[i:id]', 'KasController#delete', 'kas_delete');

// Kategori
$router->map('GET', '/kategori', 'KategoriController#index', 'kategori_index');
$router->map('POST', '/kategori/simpan', 'KategoriController#store', 'kategori_store');

// Template Transaksi
$router->map('GET', '/template', 'TemplateController#index', 'template_index');
$router->map('POST', '/template/simpan', 'TemplateController#store', 'template_store');
$router->map('GET', '/template/hapus/[i:id]', 'TemplateController#delete', 'template_delete');

// User Management
$router->map('GET', '/users', 'UserController#index', 'user_index');
$router->map('POST', '/users/simpan', 'UserController#store', 'user_store');
$router->map('GET', '/users/hapus/[i:id]', 'UserController#delete', 'user_delete');

// Pengaturan Umum
$router->map('GET', '/pengaturan', 'PengaturanController#index', 'pengaturan_index');
$router->map('POST', '/pengaturan/update', 'PengaturanController#update', 'pengaturan_update');

// Backup & Restore
$router->map('GET', '/backup', 'BackupController#index', 'backup_index');
$router->map('GET', '/backup/create', 'BackupController#store', 'backup_create');
$router->map('GET', '/backup/download', 'BackupController#download', 'backup_download');
$router->map('GET', '/backup/delete', 'BackupController#delete', 'backup_delete');
$router->map('GET', '/backup/restore-file', 'BackupController#restoreFromFile', 'backup_restore_file');
$router->map('POST', '/backup/restore', 'BackupController#restore', 'backup_restore_upload');

// ==========================================
// 8. LAPORAN & CETAK
// ==========================================
$router->map('GET', '/laporan/bulanan', 'LaporanController#bulanan', 'laporan_bulanan');
$router->map('GET', '/laporan/periode', 'LaporanController#periode', 'laporan_periode');
$router->map('GET', '/laporan/audit', 'LaporanController#audit', 'laporan_audit');
$router->map('GET', '/laporan/tahunan', 'LaporanController#tahunan', 'laporan_tahunan');
$router->map('GET', '/laporan/cetak', 'LaporanController#cetak', 'laporan_cetak_pdf');
$router->map('GET', '/laporan/cetak_periode', 'LaporanController#cetak_periode', 'laporan_cetak_periode');
$router->map('GET', '/laporan/cetak_audit', 'LaporanController#cetak_audit', 'laporan_cetak_audit');
$router->map('GET', '/laporan/cetak_tahunan', 'LaporanController#cetak_tahunan', 'laporan_cetak_tahunan');
$router->map('GET', '/laporan/setoran-denda', 'LaporanController#setoranDenda', 'laporan_setoran_denda');
$router->map('GET', '/laporan/setoran-denda/cetak', 'LaporanController#cetakSetoranDenda', 'laporan_setoran_denda_cetak');
$router->map('POST', '/laporan/setoran-denda/setor', 'LaporanController#prosesSetoranDenda', 'laporan_setoran_denda_proses');

// ==========================================
// 9. PERTEMUAN (AGENDA)
// ==========================================


$router->map('GET', '/pertemuan', 'PertemuanController#index', 'pertemuan_index');
$router->map('GET', '/pertemuan/detail/[i:id]', 'PertemuanController#detail', 'pertemuan_detail');
$router->map('GET', '/pertemuan/cetak/[i:id]', 'PertemuanController#cetak', 'pertemuan_cetak');
$router->map('POST', '/pertemuan/simpan-notulen', 'PertemuanController#saveNotulensi', 'pertemuan_simpan_notulen');
$router->map('POST', '/pertemuan/simpan', 'PertemuanController#store', 'pertemuan_store');
$router->map('GET', '/pertemuan/hapus/[i:id]', 'PertemuanController#delete', 'pertemuan_delete');
$router->map('GET', '/pertemuan/cetak-undangan/[i:id]', 'PertemuanController#cetakUndangan', 'pertemuan_cetak_undangan');
$router->map('GET', '/pertemuan/cetak-absensi/[i:id]', 'PertemuanController#cetakAbsensi', 'pertemuan_cetak_absensi');

// ==========================================
// 9b. MANAJEMEN KEGIATAN (PROYEK)
// ==========================================
$router->map('GET', '/kegiatan', 'KegiatanController#index', 'kegiatan_index');
$router->map('POST', '/kegiatan/simpan', 'KegiatanController#store', 'kegiatan_store');
$router->map('GET', '/kegiatan/detail/[i:id]', 'KegiatanController#detail', 'kegiatan_detail');
$router->map('POST', '/kegiatan/update/[i:id]', 'KegiatanController#update', 'kegiatan_update');
$router->map('GET', '/kegiatan/hapus/[i:id]', 'KegiatanController#hapus', 'kegiatan_hapus');
$router->map('GET', '/kegiatan/cetak/[i:id]', 'KegiatanController#cetak', 'kegiatan_cetak');

// 10. MIGRASI DATA
// ==========================================
$router->map('GET', '/migrasi', 'MigrasiController#index', 'migrasi_index');
$router->map('POST', '/migrasi/proses', 'MigrasiController#proses', 'migrasi_proses');
$router->map('GET', '/migrasi/template/[a:jenis]', 'MigrasiController#downloadTemplate', 'migrasi_template');

// ==========================================
// 11. SCAN QR CODE (PEMBAYARAN)
// ==========================================
// Halaman Utama Scan
$router->map('GET', '/scan', 'ScanController#index', 'scan_index');

// API: Cek Data Warga (Dipanggil saat QR discan)
$router->map('POST', '/scan/check-warga', 'ScanController#checkWarga', 'scan_check_warga');

// API: Proses Bayar (Dipanggil saat tombol bayar ditekan)
$router->map('POST', '/scan/bayar', 'ScanController#bayar', 'scan_process_bayar');
$router->map('GET', '/scan/cari', 'ScanController#searchWarga', 'scan_search_manual');

// ==========================================
// 12. MANAJEMEN KASBON
// ==========================================
$router->map('GET', '/kasbon', 'KasbonController#index', 'kasbon_index');
$router->map('GET', '/kasbon/create', 'KasbonController#create', 'kasbon_create');
$router->map('POST', '/kasbon/store', 'KasbonController#store', 'kasbon_store');
$router->map('GET', '/kasbon/realisasi/[i:id]', 'KasbonController#realisasi', 'kasbon_realisasi');
$router->map('POST', '/kasbon/process-realisasi/[i:id]', 'KasbonController#processRealisasi', 'kasbon_process_realisasi');
$router->map('GET', '/kasbon/edit/[i:id]', 'KasbonController#edit', 'kasbon_edit');
$router->map('POST', '/kasbon/update/[i:id]', 'KasbonController#update', 'kasbon_update');
$router->map('GET', '/kasbon/delete/[i:id]', 'KasbonController#delete', 'kasbon_delete');
$router->map('GET', '/kasbon/print/[i:id]/[a:type]', 'KasbonController#print', 'kasbon_print');


// ==========================================
// 13. ALAT BANTU (TOOLS)
// ==========================================
$router->map('GET', '/bantu-hitung', 'BantuHitungController#index', 'bantu_hitung');
$router->map('POST', '/bantu-hitung/simpan', 'BantuHitungController#save', 'bantu_hitung_save');
$router->map('GET', '/bantu-hitung/cetak', 'BantuHitungController#cetak', 'bantu_hitung_cetak');

// ==========================================
// 14. FITUR KEAMANAN & RONDA
// ==========================================
$router->map('GET', '/keamanan', 'KeamananController#index', 'keamanan_index');
$router->map('GET', '/keamanan/jadwal', 'KeamananController#jadwal', 'keamanan_jadwal');
$router->map('GET', '/keamanan/jadwal/cetak', 'KeamananController#cetakAbsensiBulanan', 'keamanan_jadwal_cetak');
$router->map('POST', '/keamanan/jadwal/simpan', 'KeamananController#saveJadwal', 'keamanan_jadwal_simpan');
$router->map('GET', '/keamanan/absensi', 'KeamananController#absensi', 'keamanan_absensi');
$router->map('POST', '/keamanan/absensi/simpan', 'KeamananController#saveAbsensi', 'keamanan_absensi_simpan');
$router->map('GET', '/keamanan/denda', 'KeamananController#denda', 'keamanan_denda');
$router->map('GET', '/keamanan/denda/detail/[i:warga_id]', 'KeamananController#dendaDetail', 'keamanan_denda_detail');
$router->map('POST', '/keamanan/denda/setting', 'KeamananController#saveDendaSetting', 'keamanan_denda_setting');
$router->map('POST', '/keamanan/denda/proses-masal', 'KeamananController#saveDendaMasal', 'keamanan_denda_proses_masal');
$router->map('GET', '/keamanan/denda/hapus/[i:id]', 'KeamananController#hapusDenda', 'keamanan_denda_hapus');


// ==========================================
// 15. PORTAL WARGA (CLIENT-SIDE)
// ==========================================
$router->map('GET', '/portal', 'PortalWargaController#login', 'portal_login');
$router->map('POST', '/portal/login', 'PortalWargaController#processLogin', 'portal_login_process');
$router->map('GET', '/portal/logout', 'PortalWargaController#logout', 'portal_logout');

$router->map('GET', '/portal/dashboard', 'PortalWargaController#index', 'portal_dashboard');
$router->map('GET', '/portal/iuran', 'PortalWargaController#iuran', 'portal_iuran');
$router->map('GET', '/portal/iuran/cetak-tunggakan', 'PortalWargaController#cetakTunggakan', 'portal_cetak_tunggakan');
$router->map('GET', '/portal/ronda', 'PortalWargaController#ronda', 'portal_ronda');
$router->map('GET', '/portal/pertemuan', 'PortalWargaController#pertemuan', 'portal_pertemuan');
$router->map('GET', '/portal/profil', 'PortalWargaController#profil', 'portal_profil');
$router->map('GET', '/portal/ganti-password', 'PortalWargaController#changePassword', 'portal_ganti_password');
$router->map('POST', '/portal/ganti-password', 'PortalWargaController#updatePassword', 'portal_update_password');
