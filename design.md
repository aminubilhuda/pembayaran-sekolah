# DESIGN.md
# SIPAY SMKAN — Sistem Informasi Pembayaran Sekolah

| Informasi | Detail |
|---|---|
| Produk | SIPAY SMKAN |
| Versi desain | 3.0 |
| Status | Siap menjadi acuan prototype dan implementasi |
| Platform | Web Application |
| Frontend | Vue 3 + TypeScript |
| Backend | Laravel 13 |
| Database | MySQL |
| Referensi visual | Dashboard PELIO |
| Bahasa UI | Indonesia |

---

# 1. Tujuan Desain

SIPAY SMKAN merupakan aplikasi administrasi pembayaran sekolah untuk mengelola tagihan, pembayaran, tunggakan, laporan keuangan, dan transparansi pembayaran kepada siswa serta orang tua.

Desain harus memprioritaskan pengalaman pengguna admin dan bendahara karena kedua role tersebut paling sering menggunakan aplikasi.

Tujuan desain:

1. Mempermudah bendahara mengelola pembayaran siswa.
2. Mempermudah pemantauan kekurangan pembayaran setiap kelas.
3. Mempermudah pencarian tagihan setiap siswa.
4. Memungkinkan pembuatan tagihan secara massal maupun custom.
5. Mendukung pembayaran sebagian dan pembayaran gabungan.
6. Memudahkan monitoring tunggakan siswa aktif maupun alumni.
7. Mempermudah pembuatan laporan keuangan.
8. Menyediakan portal khusus siswa dan orang tua.
9. Menampilkan data akademik yang disinkronkan dari E-Rapor.
10. Menyediakan sistem hak akses yang aman.

# 2. Referensi Visual dan Konsep Desain

Gunakan gambar dashboard PELIO yang diberikan sebagai referensi utama.

Konsep:

**Modern SaaS Financial Dashboard**

Karakter visual:

- Bersih.
- Modern.
- Profesional.
- Minimalis.
- Dominan putih.
- Aksen biru.
- Kartu statistik berwarna.
- Grafik keuangan.
- Tabel modern.
- Rounded corners.
- Whitespace yang cukup.

Jangan menyalin logo atau identitas PELIO.

Gunakan identitas SIPAY SMKAN.

## 2.1 Referensi Dashboard

Komposisi dashboard:

1. Sidebar di sebelah kiri.
2. Header di bagian atas.
3. Empat kartu statistik utama.
4. Tabel transaksi terbaru.
5. Grafik pemasukan.
6. Ringkasan pembayaran berdasarkan jenis biaya.
7. Aktivitas terbaru.
8. Informasi tagihan yang menunggu verifikasi.

Dashboard tidak boleh hanya berupa kumpulan angka. Gunakan visualisasi yang membantu pengguna memahami kondisi keuangan sekolah.

# 3. Design System

## 3.1 Warna Utama

| Token | Warna | Kode |
|---|---|---|
| Primary | Biru | #2563EB |
| Primary Hover | Biru gelap | #1D4ED8 |
| Primary Soft | Biru muda | #EFF6FF |
| Success | Hijau | #16A34A |
| Warning | Kuning | #F59E0B |
| Danger | Merah | #EF4444 |
| Info | Cyan | #0EA5E9 |
| Background | Abu muda | #F5F7FA |
| Surface | Putih | #FFFFFF |
| Text Primary | Gelap | #111827 |
| Text Secondary | Abu | #6B7280 |
| Border | Abu muda | #E5E7EB |

## 3.2 Penggunaan Warna Statistik

- Hijau: uang pembayaran diterima.
- Biru: total tagihan.
- Kuning: belum lunas atau menunggu verifikasi.
- Merah: tunggakan terlambat.
- Abu-abu: informasi netral.

## 3.3 Tipografi

Gunakan font Inter.

| Komponen | Ukuran |
|---|---|
| Judul halaman | 24–28 px |
| Judul panel | 16–18 px |
| Angka statistik | 26–32 px |
| Isi tabel | 13–14 px |
| Label | 12