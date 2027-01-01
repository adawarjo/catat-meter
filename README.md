# PENCATAT METER AIR

Aplikasi PHP 8.2+, MySQL/MariaDB untuk master meter, pencatatan pemakaian bulanan, rekap tagihan semester, pembayaran, laporan cetak/PDF, dan PWA.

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
- Kode meter dibuat otomatis: `WM` untuk Watermeter atau `FM` untuk Flowmeter, diikuti ukuran dua digit dan nomor urut per jenis/ukuran (contoh `WM08-01`, `FM06-01`). Ukuran 1/2 inci memakai kode ukuran `05`. Menu **Master Meter Air** menyediakan Tambah, Edit, dan Hapus berbasis modal SweetAlert2 untuk administrator; meter yang memiliki riwayat pencatatan, perbaikan, penggantian, atau tagihan tidak dapat dihapus permanen (gunakan status **nonaktif**). Perubahan tercatat di `activity_logs` (`meter.create`, `meter.update`, `meter.delete`).
- Menu **Pencatatan Bulanan** menyediakan Tambah, Edit, dan Hapus pencatatan berbasis modal SweetAlert2 beserta tabel daftar pencatatan. Pencatatan baru memeriksa kunci finalisasi semester dan keunikan periode per meter; saat offline, pencatatan baru disimpan ke antrean IndexedDB untuk disinkronkan kembali. Edit dan Hapus menghitung ulang pencatatan berikutnya (`recalculateFutureReadings`), dan Hapus hanya untuk administrator.
- Kondisi `rusak` mencatat pemakaian 0 tanpa estimasi dan tidak mengubah angka aktual; keterangan wajib diisi.
- Sebelum finalisasi tagihan, menu **Koreksi Perhitungan** merangkum pemakaian Watermeter per bulan dan ukuran, lalu menyediakan satu angka koreksi bulanan untuk seluruh Watermeter dengan ukuran sama jika ada catatan rusak. Angka itu menggantikan total kelompok ukuran pada bulan tersebut dan ikut dihitung ke tagihan semester; koreksi tersimpan terpisah dari angka pembacaan dan terkunci setelah finalisasi.
- Semester 1 terdiri dari Desember tahun sebelumnya–Mei; semester 2 Juni–November.
- Tagihan dihitung `total m³ × 80% × tarif TDA × 15%`. Tarif TDA dibekukan di setiap pembacaan; finalisasi menyimpan snapshot tagihan gabungan semester.
- Tarif TDA diatur melalui menu **Pengaturan Tarif**, bukan pada Master Meter Air. Setiap tarif menyimpan **Dasar Peraturan** (`tariff_settings.regulation_basis`, misalnya nomor Perda/Perkada/SK) sebagai acuan penetapan tarif. Administrator dapat **menambah, mengedit, dan menghapus** tarif lewat modal SweetAlert2; setiap perubahan tercatat di `activity_logs` (`tariff.create`, `tariff.update`, `tariff.delete`).
- Akun pengguna dikelola administrator di menu **Manajemen Pengguna**: tambah, edit (nama, username, role, status aktif/nonaktif, reset password opsional minimal 12 karakter), dan hapus lewat modal SweetAlert2. Menu **Hak Akses Menu** mengatur akses tiap akun petugas; menu yang tidak pernah diatur tetap terbuka. Administrator selalu memiliki akses penuh. Akun sendiri tidak dapat dihapus/dinonaktifkan/diturunkan role-nya, minimal harus ada satu administrator aktif, dan pengguna yang memiliki riwayat pencatatan/transaksi tidak dapat dihapus permanen (gunakan status **Nonaktif**). Setiap perubahan akun tercatat di `activity_logs` (`user.create`, `user.update`, `user.delete`); perubahan hak akses memakai `user.menu_permissions.update`.
- Seluruh tagihan Watermeter (`WM`) dan Flowmeter (`FM`) dalam satu semester digabung menjadi **satu tagihan gabungan** pada tabel `semester_collective_bills` dengan kunci unik `(year, semester)`. Tagihan dan pembayaran **tiap semester terpisah dan tidak digabung** dengan semester lain. Menu **Tagihan Semester** menampilkan total pemakaian dan total tagihan gabungan, dengan rincian pemakaian per meter.
- Pembayaran di menu **Pembayaran** dicatat satu kali untuk total tagihan gabungan seluruh Watermeter dan Flowmeter dalam satu semester terpilih. Pembayaran parsial mengurangi saldo tagihan gabungan semester tersebut; nomor bukti unik tersimpan satu kali untuk transaksi tersebut. Rincian pemakaian tetap ditampilkan dalam m³ per meter dan total semester.
- Setiap pembayaran otomatis mendapat nomor invoice (`INV-TAHUN-Sn-URUT`, contoh `INV-2026-S1-0001`) yang tersimpan di `payment_batches.invoice_no`. Invoice dapat dibuka dari tabel pembayaran (`?page=invoice&id=...`), dicetak, atau diunduh sebagai PDF (memerlukan Dompdf). Invoice dibatalkan tetap dapat dilihat dengan status **DIBATALKAN**.
- Status finalisasi tampil pada rekap semester. Administrator dapat membatalkan finalisasi selama belum ada pembayaran; setelah pembayaran tercatat, unfinalisasi dikunci agar saldo tetap konsisten.
- Pencatatan offline disimpan di IndexedDB dan dikirim ulang ketika koneksi pulih. UUID unik dan keunikan periode mencegah pengiriman retry menduplikasi data.

## Import pencatatan bulanan

Menu **Import Pencatatan** menerima file CSV (pemisah koma atau titik koma, ukuran maksimal 2 MB, maksimal 5.000 baris) dengan kolom header berikut:

| Kolom | Wajib | Keterangan |
|---|---|---|
| `kode_meter` | Ya | Kode meter yang terdaftar, contoh `WM02-01`. |
| `bulan` | Ya | Angka `1`–`12` atau nama bulan Indonesia (Januari–Desember). |
| `tahun` | Ya | Empat digit tahun, contoh `2026`. |
| `tanggal_pencatatan` | Ya | Tanggal pembacaan, format `YYYY-MM-DD`. |
| `kondisi` | Ya | `normal`, `rusak`, atau `tidak_ada`. |
| `angka_meter` | Ya untuk `normal` | Angka meter sekarang; diabaikan untuk `rusak` dan `tidak_ada`. |
| `keterangan` | Ya untuk `rusak` dan `tidak_ada` | Alasan kondisi rusak atau tidak ada pemakaian; opsional untuk normal. |
| `client_uuid` | Tidak | UUID unik opsional untuk mencegah duplikasi. |

Contoh file format tersedia di `database/template_pencatatan.csv` dan dapat diunduh dari menu Import. Hapus baris contoh sebelum mengunggah data asli. Baris diproses berurutan per meter dan periode. Import bersifat atomik: jika ada satu baris galat, seluruh file dibatalkan dan daftar kesalahan ditampilkan.

## Modul yang tersedia

Dashboard, master meter, pencatatan bulanan, import pencatatan CSV, riwayat, rekap/tagihan gabungan semester, pembayaran tagihan gabungan parsial/penuh beserta invoice cetak/PDF, pengaturan tarif, pengguna, laporan HTML/print/PDF/CSV. Menu **Laporan** menyediakan filter Tahun dan Semester (dropdown, plus tombol *Periode Saat Ini*), keterangan rentang periode dan status tagihan, kartu ringkasan (total pemakaian, tagihan gabungan, sudah dibayar, sisa tagihan), bar progres pembayaran, tabel rekap dengan total pemakaian per bulan, serta tombol Print, Download PDF, dan Download CSV di bagian atas. Master meter dan tarif/pengguna/tagihan/pembayaran dikelola administrator; petugas dapat melihat meter dan membuat catatan.

PDF memakai Dompdf melalui Composer. Untuk menjalankan secara lokal gunakan Laragon/XAMPP dengan Apache dan MySQL aktif. Browser mendukung Bootstrap, DataTables, Chart.js, SweetAlert2, dan Bootstrap Icons dari CDN; PWA menyimpan aset aplikasi inti lokal.

## Pengujian manual

Setelah membuat admin dan mengimpor data demo:

1. Login, logout, dan login kembali. Coba kredensial salah.
2. Tambah/edit meter, lalu pastikan meter yang sudah punya riwayat tidak dapat dihapus melalui aksi hapus (gunakan status nonaktif).
3. Catat meter normal untuk periode berikutnya dan pastikan pemakaian sama dengan selisih angka.
4. Catat meter dengan kondisi rusak dan pastikan pemakaian 0 tanpa estimasi serta angka aktual tidak berubah.
5. Buka rekap semester 1 2026: demo harus berjumlah 100 m³ dan Rp46.800. Finalisasi lalu cek status final.
6. Catat pembayaran parsial dan pelunasan dengan nomor bukti.
7. Uji laporan print/PDF setelah Dompdf diinstal.
8. Pada HTTPS/localhost, install PWA. Buka pencatatan, putuskan jaringan, simpan catatan; sambungkan kembali dan pastikan catatan disinkronkan satu kali.

## Catatan cakupan

Skema sudah menyediakan riwayat perbaikan dan penggantian meter. UI pencatatan penggantian fisik, filter lanjutan laporan/dashboard, detail rincian bill_details, dan perizinan berbasis policy terperinci belum menjadi menu operasional di rilis ini. Gunakan kondisi normal/rusak/tidak ada pemakaian untuk pencatatan yang didukung antarmuka.
