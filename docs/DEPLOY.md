# Panduan Deploy MyAbsen ke Render

Dokumen ini menjelaskan cara men-deploy MyAbsen ke [Render](https://render.com) memakai Docker, beserta checklist `.env` produksi.

## Gambaran Arsitektur

- **Web app**: Render Web Service (runtime Docker), dibangun dari [`Dockerfile`](../Dockerfile). Konfigurasi layanan ada di [`render.yaml`](../render.yaml) (Render Blueprint).
- **Database**: MySQL 8. Render **tidak menyediakan MySQL terkelola** (hanya PostgreSQL), jadi pilih salah satu:
  - **MySQL eksternal terkelola** (disarankan): misalnya Aiven for MySQL atau TiDB Cloud Serverless (kompatibel MySQL). Keduanya mewajibkan koneksi SSL.
  - **MySQL sebagai Private Service di Render** dengan persistent disk (berbayar). Lihat template MySQL resmi Render.
- Saat container start, [`docker/entrypoint.sh`](../docker/entrypoint.sh) otomatis menjalankan:
  1. `config:cache`, `route:cache`, `view:cache`
  2. `php artisan migrate --force` (aman, tidak menghapus data)
  3. `php artisan db:seed --class=AdminSeeder --force` (idempoten, dilewati bila admin sudah ada)
  4. Apache pada port `$PORT` dari Render

Aplikasi tidak memakai upload file, scheduler, maupun job queue. Session dan cache disimpan di database, sehingga aman walaupun filesystem Render hilang setiap deploy.

## Langkah Deploy

### 1. Siapkan database MySQL
1. Buat database MySQL 8 (Aiven/TiDB/lainnya).
2. Catat `host`, `port`, `database`, `username`, dan `password`.
3. Buat database kosong (misalnya `myabsen`) bila penyedia tidak membuatnya otomatis.

### 2. Buat `APP_KEY`
Di komputer lokal jalankan:
```bash
php artisan key:generate --show
```
Salin hasilnya (diawali `base64:`). Jangan commit nilai ini.

### 3. Buat layanan di Render
**Cara A: Blueprint (disarankan)**
1. Pastikan branch yang berisi `render.yaml` sudah ada di GitHub.
2. Di dashboard Render pilih **New → Blueprint**, hubungkan repo, lalu pilih branch.
3. Render meminta nilai untuk variabel bertanda `sync: false`. Isi sesuai checklist di bawah.
4. **Khusus Aiven**: di halaman Overview Aiven, unduh **CA certificate**. Di Render buka layanan → **Environment → Secret Files → Add Secret File**, beri nama `ca.pem`, tempel isi sertifikat, lalu simpan. File ini tersedia di `/etc/secrets/ca.pem`.

**Cara B: Manual**
1. **New → Web Service**, hubungkan repo, pilih **Language: Docker**.
2. Region: Singapore. Health check path: `/up`.
3. Isi seluruh environment variable dari checklist di bawah.

### 4. Isi `APP_URL`
Setelah layanan dibuat, Render memberi alamat seperti `https://myabsen.onrender.com`. Isikan alamat itu ke `APP_URL`, lalu lakukan **Manual Deploy** ulang.

### 5. Login pertama
Masuk memakai `ADMIN_USERNAME` dan `ADMIN_PASSWORD` yang diisi di environment. Bila `ADMIN_PASSWORD` dikosongkan, password acak dibuat dan dicetak satu kali di log deploy Render. Setelah login pertama, segera ganti password admin.

## Checklist `.env` Produksi

| Variabel | Nilai | Catatan |
|---|---|---|
| `APP_ENV` | `production` | Wajib. Mengaktifkan proteksi `DemoSeeder` dan validasi password admin. |
| `APP_DEBUG` | `false` | Wajib. Jangan pernah `true` di produksi. |
| `APP_KEY` | hasil `key:generate --show` | Rahasia. |
| `APP_URL` | `https://<nama-layanan>.onrender.com` | Harus `https`. |
| `APP_TIMEZONE` | `Asia/Jakarta` | Sesuai PRD. |
| `APP_LOCALE` | `id` | |
| `LOG_CHANNEL` | `stderr` | Agar log tampil di dashboard Render. |
| `LOG_LEVEL` | `warning` | |
| `DB_CONNECTION` | `mysql` | |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | dari penyedia database | Rahasia. |
| `MYSQL_ATTR_SSL_CA` | `/etc/secrets/ca.pem` | Aiven: unggah CA certificate sebagai Secret File `ca.pem` (lihat langkah 3). Untuk penyedia bersertifikat publik (misalnya TiDB) pakai `/etc/ssl/certs/ca-certificates.crt`. Kosongkan bila MySQL privat tanpa SSL. |
| `SESSION_DRIVER` | `database` | |
| `SESSION_SECURE_COOKIE` | `true` | Wajib di HTTPS. |
| `CACHE_STORE` | `database` | |
| `QUEUE_CONNECTION` | `sync` | Aplikasi tidak memakai worker antrean. |
| `ABSENSI_PASSWORD_AWAL` | password awal guru/siswa | Minimal 8 karakter, bukan `password`. |
| `ADMIN_NAME`, `ADMIN_USERNAME` | nama dan username admin | |
| `ADMIN_PASSWORD` | password admin awal | Minimal 12 karakter, bukan `password`. Rahasia. |

> Jangan menulis nilai rahasia asli di repo, dokumen, atau `render.yaml`. Isi hanya lewat dashboard Render.

## Catatan Penting

- **Proxy HTTPS**: Render meneruskan request lewat proxy. `bootstrap/app.php` memakai `trustProxies(at: '*')` agar URL dan aset dibuat dengan `https`.
- **Paket gratis Render tertidur** setelah sekitar 15 menit tanpa trafik. Akses pertama setelah tertidur butuh sekitar 30 sampai 60 detik. Untuk pemakaian harian di sekolah, gunakan paket berbayar (Starter) agar selalu aktif.
- **Jangan jalankan `migrate:fresh`** di produksi karena seluruh histori absensi akan terhapus.
- **Cadangan database**: atur backup dari sisi penyedia database (Aiven/TiDB menyediakan backup otomatis), karena Render tidak membackup database eksternal.
- **Migrasi baru** ikut berjalan otomatis setiap deploy melalui entrypoint.

## Pemecahan Masalah

| Gejala | Penyebab umum | Solusi |
|---|---|---|
| Deploy gagal dengan `SQLSTATE[HY000] [2002]` | Host/port database salah, atau IP Render diblokir | Periksa `DB_*`, izinkan akses dari semua IP (`0.0.0.0/0`) di pengaturan database. |
| `SSL connection is required` | `MYSQL_ATTR_SSL_CA` kosong | Isi path sertifikat CA (lihat checklist). |
| `certificate verify failed` / `SSL operation failed` | CA Aiven belum diunggah atau salah | Unggah ulang CA certificate Aiven sebagai Secret File `ca.pem`. |
| Halaman tanpa CSS atau form error 419 | `APP_URL` masih `http` atau belum diisi | Isi `APP_URL` dengan alamat `https`, lalu deploy ulang. |
| `No application encryption key has been specified` | `APP_KEY` kosong | Isi `APP_KEY`, lalu deploy ulang. |
| Perubahan environment tidak berpengaruh | Config masih ter-cache | Lakukan Manual Deploy ulang (cache dibuat ulang saat start). |
