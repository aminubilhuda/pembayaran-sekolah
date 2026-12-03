# Panduan Operasional & Deployment Mode Offline — SIPAY SMKAN

Dokumen ini menjelaskan cara kerja **Mode Offline** di SIPAY SMKAN serta konfigurasi yang disarankan agar kasir dan wali siswa dapat tetap beroperasi secara andal saat jaringan internet atau server terputus.

---

## 1. Dua Skenario Offline yang Didukung

### A. Server Lokal Sekolah Hidup, Internet Mati (LAN-Only Intranet)
- Aplikasi sudah **100% bebas CDN eksternal** (`@fontsource/inter`, Tailwind CSS, Vite bundle lokal).
- Seluruh halaman kasir, master tarif, tagihan, kuitansi PDF, laporan Excel, dan verifikasi pembayaran tetap berjalan normal via jaringan Wi-Fi/LAN lokal sekolah.
- Notifikasi WhatsApp otomatis tersimpan sebagai antrean `PENDING`/`GAGAL` dan dapat dikirim ulang ketika internet pulih melalui:
  - Tombol **Kirim Ulang WA Tertunda/Gagal** di menu **Notifikasi**, atau
  - Perintah CLI: `php artisan sipay:retry-wa` (dapat dijadwalkan via Task Scheduler/cron).
- Sinkronisasi E-Rapor menampilkan pesan informatif tanpa mengganggu transaksi pembayaran lokal.

### B. Komputer Kasir Terputus Total dari Server (Offline Kasir + Sync Otomatis)
1. **Snapshot Otomatis**: Saat menu **Kasir Pembayaran** (`/pembayaran/kasir`) dibuka dalam kondisi online, browser otomatis mengunduh daftar siswa beserta sisa tagihan aktif ke **IndexedDB** (`sipay_smkan_offline_v1`).
2. **Transaksi Tunai Offline**: Ketika koneksi terputus:
   - Pencarian siswa & sisa tagihan tetap berjalan dari IndexedDB.
   - Kasir hanya diperbolehkan menerima **TUNAI murni** (metode Transfer & Saldo dinonaktifkan sementara untuk mencegah saldo minus atau antrean ganda).
   - Transaksi disimpan ke antrean dengan `client_uuid` unik (mencegah dobel data/double-charge) dan `paid_at_client` (menjaga tanggal kas harian tetap akurat sesuai uang fisik di laci).
   - Kasir langsung mencetak **`BUKTI PENERIMAAN SEMENTARA (OFFLINE)`** (`OFF-YYYYMMDD-XXXX`).
3. **Sinkronisasi FIFO & Idempoten**:
   - Begitu jaringan kembali `online`, browser memanggil `/api/offline/ping` untuk menyegarkan token CSRF/sesi, lalu mengirim antrean satu per satu secara berurutan ke `POST /pembayaran/sync-offline`.
   - Tagihan lunas otomatis dan kuitansi resmi (`KWT/...`) diterbitkan di server.
   - Jika ditemukan konflik (misalnya tagihan ternyata sudah dilunasi kasir lain di komputer berbeda), transaksi tersebut ditandai `KONFLIK` dengan pesan jelas tanpa merusak antrean lainnya.

---

## 2. Mengaktifkan HTTPS di LAN Sekolah (Agar `F5` Reload Bekerja Offline)

Browser modern (Chrome/Edge) mewajibkan **Secure Context** (`https://...` atau `http://localhost`) untuk mengaktifkan **Service Worker** (`/sw.js`). Pada alamat HTTP biasa seperti `http://192.168.1.10`, IndexedDB tetap bekerja selama tab tidak di-refresh (`F5`), namun **Service Worker tidak aktif**.

Agar seluruh laptop kasir di LAN sekolah mendukung instalasi PWA & reload `F5` saat offline:

### Opsi Disarankan: `mkcert` + Reverse Proxy (Caddy / Nginx)
1. Di komputer server sekolah, pasang [`mkcert`](https://github.com/FiloSottile/mkcert) lalu buat CA lokal:
   ```powershell
   mkcert -install
   mkcert sipay.smkan.local 192.168.1.10 localhost 127.0.0.1
   ```
2. Arahkan reverse proxy (Caddy/Nginx/FlyEnv) menggunakan sertifikat tersebut ke aplikasi Laravel (`https://sipay.smkan.local`).
3. Salin file root CA (`mkcert -CAROOT` → `rootCA.pem`) dan instal ke *Trusted Root Certification Authorities* di tiap laptop kasir yang memakai LAN.
4. Set `APP_URL=https://sipay.smkan.local` di `.env` dan aktifkan trust proxy bila menggunakan Caddy/Nginx.

---

## 3. Cadangan Darurat Antar-Komputer (Ekspor / Impor `.json`)

Jika laptop kasir rusak atau kehilangan koneksi sebelum sempat sinkron ke server:
1. Klik tombol **Antrean** di header atas aplikasi SIPAY.
2. Klik **Ekspor Cadangan (.json)** — file dilengkapi checksum integritas SHA-256.
3. Salin file `.json` via flashdisk ke komputer lain yang online, login sebagai kasir terkait atau Admin, buka **Antrean**, lalu klik **Impor (.json)** dan **Sinkronkan Sekarang**.

> **Catatan Keamanan Perangkat Bersama:** Tombol **Keluar (Logout)** akan otomatis memblokir logout apabila masih ada antrean pembayaran offline yang belum disinkronkan, dan otomatis membersihkan cache daftar siswa ketika antrean sudah kosong.
