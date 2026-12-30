# PENCATAT METER AIR

Aplikasi PHP 8.2+, MySQL/MariaDB untuk master meter, pencatatan pemakaian bulanan, estimasi meter rusak, rekap tagihan semester, pembayaran, laporan cetak/PDF, dan PWA.

## Instalasi Laragon/XAMPP

1. Pastikan PHP 8.2+ aktif dengan ekstensi `pdo_mysql` dan `mbstring`.
2. Buat/import database dengan menjalankan `database/schema.sql` di phpMyAdmin atau CLI.
3. Salin `app/config.php` menjadi `app/config.local.php`, lalu isi `DB_DSN`, `DB_USER`, dan `DB_PASS` sesuai database. Default lokal: `mysql:host=127.0.0.1;dbname=catatmeter;charset=utf8mb4`, user `root`, password kosong.
4. Jalankan `composer install` untuk Dompdf. Tanpa Dompdf, preview dan print HTML tetap ada; tombol unduh PDF memberi error jika dependensi belum dipasang.
5. Buka `http://localhost/catatmeter/install.php`, buat administrator dengan password minimal 12 karakter, lalu hapus `install.php` dari document root.
6. Masuk melalui `?page=login`. Aplikasi dapat dibuka pada folder subpath Apache karena tautan relatif.

## Shared hosting cPanel

Unggah seluruh file ke document root/subfolder, buat database dan user lewat MySQL Databases, import `database/schema.sql`, buat `app/config.local.php`, lalu jalankan `composer install` di server atau unggah folder `vendor` hasil Composer. Akses `install.php` sekali untuk membuat admin dan hapus file tersebut setelahnya. HTTPS diperlukan untuk service worker/PWA di luar localhost.

## Akun dan contoh data

Akun administrator dibuat saat instalasi; tidak ada kredensial default yang ditanamkan. Setelah admin dibuat, opsional impor `database/demo.sql` untuk satu meter dan enam catatan semester 1 tahun 2026. Demo mengasumsikan akun admin pertama memiliki ID 1. Total 100 m³ menghasilkan Rp46.800 dengan rumus default. Hapus data demo sebelum pemakaian produksi.

## Aturan perhitungan

- Periode pemakaian tersimpan terpisah dari tanggal pembacaan. Formulir otomatis memilih bulan sebelumnya.
- Satu meter hanya satu catatan per tahun dan bulan. Index unik dan transaksi database mencegah bentrok.
- Kode meter dibuat otomatis: `WM` untuk Watermeter atau `FM` untuk Flowmeter, diikuti ukuran dua digit dan nomor urut per jenis/ukuran (contoh `WM08-01`, `FM06-01`). Ukuran 1/2 inci memakai kode ukuran `05`.
- Kondisi rusak merata-ratakan sampai tiga pemakaian normal paling baru sebelum bulan tersebut, mengabaikan estimasi dan tidak memajukan angka aktual.
- Semester 1 terdiri dari Desember tahun sebelumnya–Mei; semester 2 Juni–November.
- Tagihan dihitung `total m³ × 80% × tarif TDA × 15%`. Tarif TDA dibekukan di setiap pembacaan; finalisasi menyimpan rekap dan tarif snapshot.
- Tarif TDA diatur melalui menu **Pengaturan Tarif**, bukan pada Master Meter Air.
- Pembayaran di menu **Pembayaran** dikumpulkan untuk seluruh Watermeter (`WM`) dan Flowmeter (`FM`) dalam satu semester; pemakaian ditampilkan dalam m³ per meter dan total semester. Pembayaran parsial dialokasikan otomatis ke tagihan meter yang masih memiliki saldo; nomor bukti tersimpan satu kali untuk transaksi kolektif.
- Status finalisasi tampil pada rekap semester. Administrator dapat membatalkan finalisasi selama belum ada pembayaran; setelah pembayaran tercatat, unfinalisasi dikunci agar saldo tetap konsisten.
- Pencatatan offline disimpan di IndexedDB dan dikirim ulang ketika koneksi pulih. UUID unik dan keunikan periode mencegah pengiriman retry menduplikasi data.

## Modul yang tersedia

Dashboard, master meter, pencatatan bulanan, riwayat, rekap/tagihan semester, pembayaran parsial/penuh, pengaturan tarif, pengguna, laporan HTML/print/PDF. Master meter dan tarif/pengguna/tagihan/pembayaran dikelola administrator; petugas dapat melihat meter dan membuat catatan.

PDF memakai Dompdf melalui Composer. Untuk menjalankan secara lokal gunakan Laragon/XAMPP dengan Apache dan MySQL aktif. Browser mendukung Bootstrap, DataTables, Chart.js, SweetAlert2, dan Bootstrap Icons dari CDN; PWA menyimpan aset aplikasi inti lokal.

## Pengujian manual

Setelah membuat admin dan mengimpor data demo:

1. Login, logout, dan login kembali. Coba kredensial salah.
2. Tambah/edit meter, lalu pastikan meter yang sudah punya riwayat tidak dapat dihapus melalui aksi hapus (gunakan status nonaktif).
3. Catat meter normal untuk periode berikutnya dan pastikan pemakaian sama dengan selisih angka.
4. Catat bulan rusak setelah ada catatan normal; cek rata-rata dan penanda estimasi. Periode tanpa data normal harus ditolak.
5. Buka rekap semester 1 2026: demo harus berjumlah 100 m³ dan Rp46.800. Finalisasi lalu cek status final.
6. Catat pembayaran parsial dan pelunasan dengan nomor bukti.
7. Uji laporan print/PDF setelah Dompdf diinstal.
8. Pada HTTPS/localhost, install PWA. Buka pencatatan, putuskan jaringan, simpan catatan; sambungkan kembali dan pastikan catatan disinkronkan satu kali.

## Catatan cakupan

Skema sudah menyediakan riwayat perbaikan dan penggantian meter. UI pencatatan penggantian fisik, filter lanjutan laporan/dashboard, detail rincian bill_details, dan perizinan berbasis policy terperinci belum menjadi menu operasional di rilis ini. Gunakan kondisi normal/rusak/tidak ada pemakaian untuk pencatatan yang didukung antarmuka.

