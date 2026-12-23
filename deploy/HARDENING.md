# Pengamanan server

Perbaikan di kode aktif otomatis setelah deploy. Langkah di bawah dikerjakan di server, berurutan.
Buka dua sesi SSH sebelum mengubah SSH, firewall, atau Nginx, supaya tidak terkunci di luar.

## 1. Akun

```bash
php artisan user:audit                                      # lihat dulu, tidak mengubah apa pun
php artisan user:audit --lock --email=EMAIL_LAIN    # kunci + keluarkan semua sesi
php artisan user:password EMAIL_ADMIN                       # password baru untuk akun yang dipakai
```

Setelah itu hapus akun template dan akun yang tidak dipakai lewat menu Administration > Users,
lalu hapus juga user SSH yang tidak dipakai: `sudo deluser NAMA_USER`.
Jalankan perintah artisan dengan `sudo -u www-data` agar file sesi bisa dihapus.

## 2. API key

Tanpa key, API hanya menerima request dari server itu sendiri. Kalau key diisi, SEMUA pengirim
wajib memakainya, termasuk subscriber. Jadi pasang di subscriber dulu, baru di `.env`:

1. `openssl rand -hex 32`
2. Pastikan subscriber mengirim header `X-API-Key` dengan nilai itu.
3. Isi `INGEST_API_KEY` di `.env`, `php artisan config:clear`, restart subscriber, cek data masuk.

## 3. HTTPS

Butuh domain yang mengarah ke server. Contoh konfigurasi: `deploy/nginx/iot-monitoring.conf`
(jalur `127.0.0.1` untuk subscriber sudah disediakan). Setelah aktif, di `.env`:

    APP_URL=https://DOMAIN
    SESSION_SECURE_COOKIE=true

## 4. SSH dan brute-force

```bash
sudo apt install fail2ban
sudo cp deploy/fail2ban/sshd.local /etc/fail2ban/jail.d/sshd.local
sudo systemctl restart fail2ban && sudo fail2ban-client status sshd
```

Kalau semua admin sudah memakai SSH key: `PasswordAuthentication no` dan `PermitRootLogin no`,
cek dengan `sudo sshd -t`, lalu `sudo systemctl reload ssh`.

## 5. Broker MQTT

Broker sebaiknya tidak menerima koneksi anonim. Perlu koordinasi dengan vendor alat karena tiap device harus diberi
username dan password:

1. `sudo mosquitto_passwd -c /etc/mosquitto/passwd NAMA_USER`
2. Pasang user/password di semua device dan subscriber.
3. `allow_anonymous false` dan `password_file /etc/mosquitto/passwd`, lalu restart Mosquitto.

Sementara itu batasi port 1883 di firewall hanya untuk IP jaringan device.

## 6. Scheduler dan notifikasi

```bash
sudo crontab -u www-data -l                          # harus ada baris schedule:run
sudo -u www-data php artisan iot:watchdog            # status sekarang
```

Isi `IOT_ALERT_WEBHOOK_URL` di `.env` supaya masalah sistem dan percobaan login berulang terkirim
ke chat. Tanpa ini hanya tercatat di log.

## 7. Patch sistem

```bash
sudo apt update && apt list --upgradable
sudo apt upgrade
```

## Deploy berikutnya

Pakai `bash deploy/deploy.sh` sebagai pemilik folder aplikasi. Script menolak dijalankan sebagai root.
