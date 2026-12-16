# RAB Management System - Centralized LAN Edition

Paket ini mengubah aplikasi HTML menjadi aplikasi multi-komputer dengan server Ubuntu 22.04, Apache/PHP, dan MariaDB/MySQL. Tampilan dan fitur UI asli dipertahankan; penyimpanan RAB, jabatan, log login, akun dan autentikasi diarahkan ke server.

## Isi paket
- `index.html`: UI asli dengan client API terpusat.
- `api/index.php`: API PHP, session login, password hash, penyimpanan relasional MySQL pada tabel `rab`, `rab_items`, `rab_approvals`, `positions`, `users`, `login_logs`, dan `audit_logs` (riwayat aktivitas sistem), serta optimistic revision check untuk mencegah overwrite diam-diam.
- `sql/schema.sql`: skema database.
- `install-ubuntu22.sh`: instalasi awal Apache/PHP/MariaDB dan deployment.
- `scripts/create-admin.php`: utilitas membuat akun admin dengan password hash.

## Instalasi Ubuntu 22.04
1. Ekstrak `rab-centralized-ubuntu22-lan.zip` pada server Ubuntu 22.04.
2. Pastikan server memiliki IP LAN tetap atau DHCP reservation.
3. Dari terminal, masuk ke folder hasil ekstraksi dan jalankan:
   ```bash
   cd rab-centralized
   sudo bash install-ubuntu22.sh
   ```
   Installer memasang Apache, PHP, MariaDB, membuat database dan user database dengan password acak, lalu menyimpan kredensial pada `api/config.local.php` dengan permission terbatas.
4. Buat akun administrator. Perintah akan meminta password secara interaktif (minimal 12 karakter):
   ```bash
   sudo php /var/www/html/rab/scripts/create-admin.php admin 'Administrator RAB'
   ```
5. Cari IP server:
   ```bash
   hostname -I
   ```
6. Dari komputer client di LAN, buka:
   ```text
   http://IP-SERVER/rab/
   ```
7. Login menggunakan akun administrator yang baru dibuat, lalu tambahkan akun user melalui menu **Manajemen User**.

> Jangan membuka port MySQL 3306 ke komputer client. Client hanya mengakses Apache melalui port 80. Sesuaikan firewall dengan subnet LAN perusahaan.

## Catatan penting sebelum operasional
- File asal memakai `localStorage`. Data lama tidak otomatis dipindahkan ke MySQL. Pada browser lama, gunakan menu **Pengaturan → Export Semua Data** untuk membuat JSON backup. Login ke server, lalu gunakan **Import Data** untuk memindahkan data. Jika backup lama berisi array `users`, hapus properti `users` dari JSON terlebih dahulu agar kredensial default lama tidak mengganti akun server yang baru dibuat. Lakukan backup database sebelum import.
- Akun default dari HTML asal sudah dihilangkan dari client. Buat akun administrator baru dengan `create-admin.php` dan tambahkan user lain dari menu Manajemen User.
- User baru wajib memiliki password minimal 8 karakter. Password disimpan sebagai hash di server.
- Sinkronisasi otomatis dilakukan setiap 15 detik saat aplikasi tidak sedang berada di halaman Buat RAB. Setelah Save, data langsung dikirim ke server.
- Jika dua pengguna menyimpan perubahan bersamaan berdasarkan revisi lama, server menolak penyimpanan kedua (HTTP 409) agar data tidak tertimpa diam-diam. Pengguna perlu refresh/muat ulang lalu menerapkan ulang perubahan.
- Log aktivitas tersimpan di server pada tabel `audit_logs`: login/logout, akses menu, input/edit/hapus RAB, tambah/edit/hapus user, perubahan pengaturan, ubah password, import/backup data, ekspor laporan, preview/download PDF, dan penghapusan riwayat. Riwayat lama dari tabel `login_logs` tetap dapat ditampilkan. PDF/CSV tetap dihasilkan di browser menggunakan library CDN seperti pada file asal; client memerlukan akses internet untuk mengambil library CDN, kecuali library tersebut di-host secara lokal.
- API memakai PHP session cookie. Untuk jaringan perusahaan yang sensitif, tambahkan HTTPS internal (sertifikat CA perusahaan), pembatasan firewall ke subnet LAN yang benar, backup rutin, dan audit keamanan sebelum go-live.


## Pembaruan fitur Log Aktivitas (untuk server yang sudah berjalan)
Jika server RAB sudah pernah dipasang, lakukan backup database terlebih dahulu, lalu:

1. Ekstrak paket pembaruan di komputer administrator/server, lalu salin file `sql/audit_logs_migration.sql` ke server.
2. Backup database, kemudian jalankan migrasi tabel aktivitas **sebelum** mengganti API:
   ```bash
   sudo mariadb rab_management < /lokasi/audit_logs_migration.sql
   ```
3. Salin file `index.html` dan folder `api/` dari paket pembaruan ke `/var/www/html/rab/` (jangan menimpa atau menghapus `api/config.local.php`). Folder `sql/` juga boleh disalin agar file migrasi tersimpan bersama aplikasi.
4. Pastikan permission tetap dapat dibaca Apache:
   ```bash
   sudo chown -R www-data:www-data /var/www/html/rab
   sudo chmod 640 /var/www/html/rab/api/config.local.php
   ```
5. Buka ulang aplikasi (Ctrl+F5), login sebagai administrator, lalu buka menu **Log Aktivitas**.

Log aktivitas baru mulai tercatat setelah pembaruan dipasang; aktivitas yang terjadi sebelum tabel audit tersedia tidak dapat direkonstruksi. Riwayat login lama tetap dipertahankan dari tabel `login_logs`.

## Firewall
Installer mengizinkan HTTP dari rentang private IPv4. Sesuaikan rule UFW ke subnet perusahaan, misalnya:
```bash
sudo ufw delete allow from 192.168.0.0/16 to any port 80 proto tcp
sudo ufw allow from 192.168.10.0/24 to any port 80 proto tcp
```
Jangan mengaktifkan aturan contoh tanpa menyesuaikan topologi LAN.

## Pemeriksaan
```bash
sudo systemctl status apache2 mariadb
sudo tail -f /var/log/apache2/error.log
```
Tes API tanpa login akan mengembalikan JSON `user:null`:
`http://IP-SERVER/rab/api/index.php?action=bootstrap`
