# Panduan Deploy MyAbsen

Dokumen ini menjelaskan cara men-deploy MyAbsen ke server produksi beserta checklist `.env` produksi.

- **Utama: VPS (Ubuntu) + Docker Compose.** Aplikasi, MySQL 8, dan Caddy (HTTPS otomatis) berjalan di satu VPS.
- **Alternatif: Render (Docker).** Butuh verifikasi kartu Visa/Mastercard dan database MySQL eksternal. Lihat [Alternatif: Render](#alternatif-render-docker).

---

## Deploy ke VPS (Docker Compose)

### Gambaran
File yang dipakai:
- [`docker-compose.yml`](../docker-compose.yml): tiga layanan, yaitu `app` (dibangun dari [`Dockerfile`](../Dockerfile)), `db` (MySQL 8.4, disetel hemat memori), dan `caddy` (reverse proxy + sertifikat HTTPS Let's Encrypt otomatis).
- [`docker/Caddyfile`](../docker/Caddyfile): domain dibaca dari variabel `APP_DOMAIN`; `www.` dialihkan ke domain utama.
- [`docker/entrypoint.sh`](../docker/entrypoint.sh): setiap container `app` start menjalankan cache, `migrate --force`, dan `AdminSeeder` (idempoten).
- [`docker/backup-db.sh`](../docker/backup-db.sh): cadangan database terkompresi dengan rotasi.

Data MySQL disimpan di volume Docker `db-data`, sehingga tetap aman saat container dibangun ulang.

### Spesifikasi minimal
- Ubuntu 22.04/24.04, 1 vCPU, RAM 1 GB **+ swap 2 GB** (build image butuh memori lebih), disk 20 GB.
- Domain dengan record DNS **A** untuk `@` dan `www` mengarah ke IP publik VPS.

### 1. Siapkan server (sekali saja)
Masuk SSH ke VPS, lalu jalankan:
```bash
# Swap 2 GB
sudo fallocate -l 2G /swapfile && sudo chmod 600 /swapfile && sudo mkswap /swapfile && sudo swapon /swapfile
echo "/swapfile none swap sw 0 0" | sudo tee -a /etc/fstab
echo "vm.swappiness=10" | sudo tee /etc/sysctl.d/99-swap.conf && sudo sysctl -p /etc/sysctl.d/99-swap.conf

# Zona waktu, Docker, firewall
sudo timedatectl set-timezone Asia/Jakarta
sudo apt-get update && sudo apt-get install -y docker.io docker-compose-v2 git ufw
sudo systemctl enable --now docker
sudo usermod -aG docker $USER
sudo ufw allow OpenSSH && sudo ufw allow 80/tcp && sudo ufw allow 443/tcp && sudo ufw --force enable
```
Keluar lalu masuk SSH lagi agar grup `docker` aktif.

### 2. Clone kode
```bash
sudo mkdir -p /opt/myabsen && sudo chown $USER:$USER /opt/myabsen
git clone https://github.com/iwp10/myabsen.git /opt/myabsen
cd /opt/myabsen
```

### 3. Buat `.env` produksi
Buat file `/opt/myabsen/.env` (lihat [Checklist `.env` Produksi](#checklist-env-produksi)). Contoh pembuatan nilai acak:
```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)"
echo "DB_PASSWORD=$(openssl rand -hex 16)"
echo "DB_ROOT_PASSWORD=$(openssl rand -hex 16)"
```
Lindungi file: `chmod 600 .env`. Jangan pernah commit file ini.

### 4. Jalankan
```bash
docker compose up -d --build
docker compose logs -f app
```
Build pertama sekitar 5 sampai 15 menit di VPS kecil. Bila berhasil, log menampilkan migrasi `DONE` lalu `Akun admin ... berhasil dibuat`. Bila `ADMIN_PASSWORD` dikosongkan, password acak dicetak satu kali di log ini; catat lalu ganti setelah login pertama.

Caddy otomatis meminta sertifikat HTTPS saat domain pertama kali dibuka. Pastikan DNS sudah mengarah ke VPS dan port 80/443 terbuka.

### Update versi berikutnya
```bash
cd /opt/myabsen
git pull origin main
docker compose up -d --build
```
Migrasi baru ikut berjalan otomatis saat container `app` start ulang.

### Cadangan database
```bash
cd /opt/myabsen && sh docker/backup-db.sh
```
Cadangan disimpan di `/opt/myabsen-backup` dan cadangan lebih dari 14 hari dihapus otomatis. Jadwalkan harian lewat `crontab -e`:
```
0 1 * * * cd /opt/myabsen && sh docker/backup-db.sh >> /opt/myabsen-backup/backup.log 2>&1
```
Pulihkan cadangan:
```bash
gunzip -c /opt/myabsen-backup/myabsen-TANGGAL.sql.gz | docker compose exec -T db sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
```
Salin cadangan secara berkala ke luar VPS (misalnya diunduh lewat `scp`).

### Perintah berguna
| Keperluan | Perintah |
|---|---|
| Status layanan | `docker compose ps` |
| Log aplikasi | `docker compose logs -f app` |
| Log HTTPS/Caddy | `docker compose logs -f caddy` |
| Menjalankan artisan | `docker compose exec app php artisan <perintah>` |
| Restart setelah ubah `.env` | `docker compose up -d` (container `app` dibuat ulang dan cache dibangun ulang) |
| Masuk MySQL | `docker compose exec db sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'` |

### Membuka database dari laptop (TablePlus/HeidiSQL)
MySQL terbuka di **IP publik VPS port `3307`** (port berbeda dari MySQL lokal `3306`). Untuk akses dari luar, gunakan **user read-only** yang hanya boleh `SELECT` dan wajib SSL, bukan user aplikasi.

Membuat user read-only (sekali saja, di server):
```bash
cd /opt/myabsen
echo "DB_READONLY_USERNAME=pembaca" >> .env
echo "DB_READONLY_PASSWORD=$(openssl rand -hex 20)" >> .env
docker compose exec -T db sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD"' <<SQL
CREATE USER IF NOT EXISTS '$(grep ^DB_READONLY_USERNAME= .env | cut -d= -f2)'@'%' IDENTIFIED BY '$(grep ^DB_READONLY_PASSWORD= .env | cut -d= -f2)' REQUIRE SSL;
GRANT SELECT ON \`$(grep ^DB_DATABASE= .env | cut -d= -f2)\`.* TO '$(grep ^DB_READONLY_USERNAME= .env | cut -d= -f2)'@'%';
SQL
sudo ufw allow 3307/tcp
```

Pengaturan TablePlus:
- **Host**: IP publik VPS, **Port**: `3307`
- **User**: `DB_READONLY_USERNAME`, **Password**: `DB_READONLY_PASSWORD`, **Database**: `DB_DATABASE` (lihat `.env` di server)
- **SSL mode**: `REQUIRED`

Mencabut akses (mis. password bocor): `docker compose exec db sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" -e "DROP USER pembaca@\"%\""'`, lalu buat ulang dengan password baru.

Alternatif lebih aman tanpa membuka port: hapus `ports` pada layanan `db` lalu gunakan SSH tunnel di TablePlus (bagian **Over SSH**).

Hindari mengubah data langsung di database; gunakan menu admin aplikasi agar aturan bisnis tetap berlaku.

---

## Checklist `.env` Produksi

| Variabel | Nilai | Catatan |
|---|---|---|
| `APP_NAME` | `MyAbsen` | |
| `APP_ENV` | `production` | Wajib. Mengaktifkan proteksi `DemoSeeder` dan validasi password. |
| `APP_DEBUG` | `false` | Wajib. Jangan pernah `true` di produksi. |
| `APP_KEY` | `base64:...` | Rahasia. |
| `APP_URL` | `https://domain-sekolah` | Harus `https`, sama persis dengan alamat yang dibuka pengguna. |
| `APP_DOMAIN` | `domain-sekolah` | VPS saja: domain untuk Caddy, tanpa `https://`. |
| `APP_TIMEZONE` | `Asia/Jakarta` | Sesuai PRD. |
| `APP_LOCALE` | `id` | |
| `LOG_CHANNEL` | `stderr` | Log tampil di `docker compose logs` / dashboard Render. |
| `LOG_LEVEL` | `warning` | |
| `DB_CONNECTION` | `mysql` | |
| `DB_HOST`, `DB_PORT` | VPS: otomatis (`db`, `3306`) | Render: dari penyedia database. |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | VPS: bebas, dibuat otomatis oleh container MySQL | Rahasia. |
| `DB_ROOT_PASSWORD` | acak | VPS saja: password root MySQL. Rahasia. |
| `MYSQL_ATTR_SSL_CA` | VPS: tidak diisi | Render: lihat bagian Render. |
| `SESSION_DRIVER` | `database` | |
| `SESSION_SECURE_COOKIE` | `true` | Wajib di HTTPS. |
| `CACHE_STORE` | `database` | |
| `QUEUE_CONNECTION` | `sync` | Aplikasi tidak memakai worker antrean. |
| `ABSENSI_PASSWORD_AWAL` | password awal guru/siswa | Minimal 8 karakter, bukan `password`. |
| `ADMIN_NAME`, `ADMIN_USERNAME` | nama dan username admin | |
| `ADMIN_PASSWORD` | password admin awal, atau kosong | Minimal 12 karakter, bukan `password`. Kosong: dibuat acak dan dicetak di log. |

> Jangan menulis nilai rahasia asli di repo atau dokumen. Isi hanya di `.env` server atau dashboard hosting.

---

## Catatan Penting
- **Proxy HTTPS**: `bootstrap/app.php` memakai `trustProxies(at: '*')` agar URL dan aset dibuat dengan `https` di belakang Caddy/Render.
- **Jangan jalankan `migrate:fresh`** di produksi karena seluruh histori absensi akan terhapus.
- **Jangan hapus volume** `db-data` (`docker compose down -v`) karena seluruh data ikut terhapus. Gunakan `docker compose down` tanpa `-v`.
- Image PHP memakai **PHP 8.4** karena `composer.lock` mengunci paket yang mewajibkan PHP >= 8.4.1.

## Pemecahan Masalah

| Gejala | Penyebab umum | Solusi |
|---|---|---|
| Build berhenti dengan `Killed` | Memori habis | Pastikan swap 2 GB aktif (`free -m`). |
| Browser menampilkan error sertifikat | DNS belum mengarah ke VPS atau port 80/443 tertutup | Cek `docker compose logs caddy`, record A domain, dan `sudo ufw status`. |
| Halaman tanpa CSS atau form error 419 | `APP_URL` tidak sama dengan alamat yang dibuka | Samakan `APP_URL`, lalu `docker compose up -d`. |
| `SQLSTATE[HY000] [2002]` | Database belum siap atau `DB_*` salah | `docker compose ps`, cek `docker compose logs db`. |
| `SQLSTATE[HY000] [1045] Access denied` | `DB_PASSWORD` diubah setelah volume dibuat | Password MySQL hanya diatur saat volume pertama kali dibuat; ubah lewat MySQL atau kembalikan nilai lama. |
| `Password awal belum diatur dengan aman` | `ABSENSI_PASSWORD_AWAL` kosong/lemah | Isi minimal 8 karakter, lalu `docker compose up -d`. |
| `No application encryption key has been specified` | `APP_KEY` kosong | Isi `APP_KEY`, lalu `docker compose up -d`. |

---

## Alternatif: Render (Docker)

Render menjalankan [`Dockerfile`](../Dockerfile) yang sama. Konfigurasi Blueprint ada di [`render.yaml`](../render.yaml).

Catatan:
- Render mewajibkan **verifikasi kartu Visa/Mastercard**, termasuk untuk instance Free.
- Render **tidak menyediakan MySQL**. Gunakan MySQL eksternal (misalnya Aiven atau TiDB Cloud) yang mewajibkan SSL.
- Instance Free tertidur setelah sekitar 15 menit tanpa trafik.

Langkah ringkas:
1. Buat database MySQL eksternal, catat host, port, database, username, password.
2. Render → **New → Web Service** → repo, branch `main`, Language **Docker**, Instance **Free**, Health Check Path `/up`.
3. Isi environment variable sesuai checklist di atas dengan `DB_HOST`/`DB_PORT` dari penyedia database dan `APP_URL=https://<nama-layanan>.onrender.com`.
4. **Aiven**: unggah **CA certificate** sebagai Secret File `ca.pem`, lalu isi `MYSQL_ATTR_SSL_CA=/etc/secrets/ca.pem`. Penyedia bersertifikat publik (misalnya TiDB): `/etc/ssl/certs/ca-certificates.crt`.
5. Deploy. Bila alamat layanan berbeda dari `APP_URL`, perbarui `APP_URL` lalu deploy ulang.

| Gejala (Render) | Penyebab umum | Solusi |
|---|---|---|
| `SSL connection is required` | `MYSQL_ATTR_SSL_CA` kosong | Isi path sertifikat CA. |
| `certificate verify failed` | CA Aiven belum diunggah atau salah | Unggah ulang CA sebagai Secret File `ca.pem`. |
| Perubahan environment tidak berpengaruh | Config masih ter-cache | Manual Deploy ulang. |
