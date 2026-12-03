# PRD — Aplikasi Pembayaran Sekolah SMK Abdi Negara Tuban

| | |
|---|---|
| **Nama Produk** | SIPAY SMKAN (nama sementara) — Sistem Pembayaran Sekolah |
| **Versi Dokumen** | 1.4 (Draft — parsial semua komponen, kuitansi format nota) |
| **Stack** | Laravel 13 + Vue 3 + MySQL |
| **Tanggal** | 30 November 2026 |
| **Sumber Data Master** | E-Rapor SMKAN (`https://km.smkan.sch.id/api/v1`) |
| **Status** | Draft untuk review |

---

## 1. Ringkasan

Aplikasi web untuk mengelola seluruh pembayaran siswa di SMK Abdi Negara Tuban: **SPP bulanan**, **Kunjungan Industri (KI)**, **Ujian**, **Daftar Ulang**, **Seragam**, **LKS**, dan **tagihan custom**. Data master (sekolah, periode, jurusan, kelas, siswa, wali kelas, orang tua) **tidak diinput manual**, melainkan disinkronkan dari E-Rapor.

### 1.1 Masalah yang Diselesaikan
- Tarif SPP berbeda per jurusan, per kelas/tingkat, dan kadang per siswa (potongan/keringanan), sehingga sulit dihitung manual.
- Sulit mengetahui kelas mana dan siswa mana yang masih menunggak dan untuk komponen apa.
- Pembayaran sering gabungan (misal: 3 bulan SPP + daftar ulang + seragam sekaligus) dan sulit dicatat rapi.
- Tunggakan siswa yang sudah lulus hilang dari pantauan.
- Rekap harian/mingguan/bulanan dan kuitansi masih manual.

### 1.2 Tujuan
1. Satu sumber kebenaran untuk tagihan, pembayaran, dan tunggakan.
2. Tarif fleksibel (jurusan → kelas → siswa) dengan riwayat perubahan.
3. Pembayaran fleksibel (parsial, multi-bulan, multi-komponen) dengan kuitansi otomatis.
4. Transparansi bagi orang tua dan siswa (lihat tagihan, bayar, unduh kuitansi).
5. Laporan lengkap dan audit trail yang bisa dipertanggungjawabkan.

### 1.3 Metrik Keberhasilan
- ≥ 95% data siswa/kelas tersinkron otomatis tanpa input manual.
- Waktu pencatatan satu pembayaran tunai oleh bendahara < 1 menit.
- Rekap harian bendahara tersedia dalam < 5 detik.
- Selisih kas sistem vs. fisik = 0 pada penutupan harian.
- ≥ 70% orang tua menerima notifikasi tagihan/jatuh tempo.

---

## 2. Pengguna & Hak Akses (RBAC)

| Role | Deskripsi | Hak Akses Utama |
|---|---|---|
| **Admin** | Pengelola sistem (TU/IT) | Semua pengaturan, sinkronisasi, tarif, user, backup/restore, laporan, audit log |
| **Bendahara** | Petugas keuangan | Generate tagihan, **beri gratis/potongan pada tagihan**, input pembayaran, verifikasi transfer, kuitansi, refund saldo, laporan keuangan, tunggakan |
| **Siswa** | Siswa aktif | Lihat tagihan sendiri, riwayat bayar, unggah bukti transfer, unduh kuitansi |
| **Orang Tua** | Wali murid | Sama dengan siswa untuk anak-anaknya (mendukung > 1 anak), terima notifikasi |
| **Waka Kesiswaan** | Wakil Kepala Sekolah bidang Kesiswaan | Dashboard & laporan (read-only), melihat tunggakan dan daftar tagihan bergratis/berpotongan seluruh siswa |
| **Kepala Sekolah** | Pimpinan | Dashboard & laporan (read-only), persetujuan write-off tunggakan |
| *(Opsional)* **Wali Kelas** | Wali kelas | Read-only tunggakan kelas yang diampu |

**Prinsip RBAC:**
- Akses berbasis permission per modul (lihat, buat, ubah, hapus, ekspor), bukan sekadar nama role.
- Siswa/orang tua hanya dapat mengakses data milik sendiri (row-level check di server).
- Bendahara dapat memberi gratis/potongan pada tagihan, tetapi tidak dapat mengubah tarif dasar (master), pengaturan sistem, atau melakukan restore.
- Semua aksi sensitif (void pembayaran, ubah tarif, restore) dicatat di **audit log**.

---

## 3. Aturan Bisnis Inti

### 3.1 Kalender Tahun Pelajaran
- **Bulan ke-1 = Juli**, bulan ke-12 = Juni.
- Semester Ganjil = bulan 1–6 (Juli–Desember); Semester Genap = bulan 7–12 (Januari–Juni).
- Tahun pelajaran mengikuti format E-Rapor (contoh `2026/2027`, `id_tahun = 5`).

| Bulan ke- | 1 | 2 | 3 | 4 | 5 | 6 | 7 | 8 | 9 | 10 | 11 | 12 |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Bulan | Jul | Agu | Sep | Okt | Nov | Des | Jan | Feb | Mar | Apr | Mei | Jun |
| Semester | Ganjil | Ganjil | Ganjil | Ganjil | Ganjil | Ganjil | Genap | Genap | Genap | Genap | Genap | Genap |

### 3.2 Jenis Tagihan (Komponen Biaya)
| Kode | Komponen | Sifat | Catatan |
|---|---|---|---|
| `SPP` | SPP | **Satu-satunya komponen berulang**: 12 tagihan/tahun (Juli–Juni) | **Jatuh tempo tanggal 10** tiap bulan |
| `KI` | Kunjungan Industri | Sekali, digenerate manual saat dibutuhkan | Nominal & jatuh tempo ditentukan saat generate |
| `UJIAN` | Ujian | Digenerate manual per kegiatan | Misal PTS, PAS, UKK |
| `DU` | Daftar Ulang | Sekali per tahun pelajaran, digenerate manual | Siswa naik kelas / baru |
| `SERAGAM` | Seragam | Sekali, bisa berupa paket/item | Bisa dicicil |
| `LKS` | LKS | Digenerate manual saat dibutuhkan | |
| `CUSTOM` | Tagihan Custom | Bebas | Dibuat bendahara untuk siswa/kelas/jurusan/seluruh sekolah |

Tagihan selain SPP **dibuat manual oleh Bendahara/Admin kapan pun diperlukan** (tidak ada penjadwalan otomatis).
SPP bulan ke-N jatuh tempo pada **tanggal 10 bulan kalender yang bersangkutan** (contoh: SPP Juli 2026 jatuh tempo 10 Juli 2026; SPP Januari 2027 jatuh tempo 10 Januari 2027). Tidak ada masa tenggang tambahan.

Komponen dapat ditambah oleh Admin tanpa perubahan kode (master `jenis_tagihan`).

### 3.3 Prioritas Penentuan Tarif
Tarif efektif sebuah siswa untuk suatu komponen ditentukan dengan prioritas (spesifik mengalahkan umum):

1. **Tarif per kelas** (rombel)
2. **Tarif per tingkat + jurusan**
3. **Tarif per jurusan**
4. **Tarif default komponen**

Tarif **tidak diatur per siswa**. Perbedaan nominal untuk siswa tertentu ditangani lewat **gratis/potongan pada tagihan** (lihat §3.9), bukan lewat master tarif.

### 3.4 Snapshot Tarif
- Saat tagihan digenerate, **nominal tagihan disimpan permanen (snapshot)** beserta referensi tarif yang dipakai.
- Perubahan tarif **tidak mengubah tagihan yang sudah terbit**, kecuali Admin secara eksplisit menjalankan "Terapkan ulang ke tagihan belum dibayar".
- Setiap perubahan tarif tercatat di **riwayat perubahan tarif** (siapa, kapan, nilai lama → baru, alasan).

### 3.5 Alokasi Pembayaran
- Satu **Transaksi Pembayaran** dapat dialokasikan ke **banyak tagihan** (multi-bulan, multi-komponen).
- Mendukung **pembayaran parsial** (cicilan) pada **semua komponen** tagihan (SPP, KI, Ujian, DU, Seragam, LKS, Custom); nominal bebas selama tidak melebihi sisa tagihan (kelebihan dari total pembayaran masuk saldo).
- **Urutan alokasi otomatis** (bisa diubah manual oleh bendahara): tagihan tertua lebih dulu → komponen lain sesuai pilihan.
- **Pelunasan di muka**: bayar SPP N bulan ke depan sekaligus (misal 12 bulan langsung) → sistem menandai bulan-bulan tersebut lunas.
- **Kelebihan bayar (overpayment) disimpan sebagai saldo siswa** (keputusan sekolah). Setiap penambahan/pemakaian saldo dicatat sebagai mutasi saldo (buku besar saldo) dan muncul di kuitansi.
- Saldo dapat dipakai sebagai **metode pembayaran "Saldo"** untuk tagihan siswa tersebut (sebagian atau penuh, bisa digabung dengan tunai/transfer). Pemotongan otomatis saldo ke tagihan baru adalah pengaturan (default **nonaktif**).
- Saldo milik siswa yang sudah lulus tetap tersimpan dan dapat dipakai melunasi tunggakannya; **pengembalian saldo (refund) diperbolehkan**, termasuk untuk siswa lulus, dicatat sebagai mutasi `REFUND` (tunai/transfer, alasan, bukti/tanda terima, penginput) dan masuk audit log.
- Pembayaran **tidak dihapus**, hanya **void/koreksi** dengan alasan wajib dan jejak audit.

### 3.6 Status Tagihan
`BELUM_BAYAR` → `SEBAGIAN` → `LUNAS` · `JATUH_TEMPO` (turunan: belum lunas & lewat due date) · `GRATIS` (tagihan digratiskan, nominal harus dibayar = 0) · `DIBATALKAN`.

### 3.7 Tunggakan
- Tunggakan = total tagihan berstatus belum lunas yang **sudah lewat jatuh tempo**.
- Tunggakan tetap dilacak untuk siswa **aktif**, **lulus**, **pindah/keluar**.
- Dapat dilihat per siswa, per kelas, per jurusan, per tahun pelajaran, dan per komponen.
- Tunggakan siswa lulus dapat dilunasi (pembayaran tetap diterima) dan muncul di laporan khusus alumni.

### 3.8 Metode Pembayaran
| Metode | Alur |
|---|---|
| **Saldo** | Memakai saldo siswa hasil kelebihan bayar; langsung mengurangi saldo dan melunasi tagihan |
| **Tunai** | Bendahara input → langsung `LUNAS`/`SEBAGIAN` → kuitansi tercetak |
| **Transfer** | Input bendahara **atau** unggah mandiri oleh siswa/orang tua → bukti transfer (gambar/PDF) → status `MENUNGGU_VERIFIKASI` → bendahara verifikasi (setujui/tolak + alasan) → kuitansi terbit setelah disetujui |

Transfer ke rekening sekolah yang dikonfigurasi (lihat modul Pengaturan Rekening).

### 3.9 Gratis & Potongan pada Tagihan (Tanpa Alur Persetujuan)
Keringanan sudah dipetakan sejak awal oleh sekolah, sehingga **tidak ada alur persetujuan, tidak ada master keringanan, dan tidak perlu impor data keringanan**. Keringanan diberikan **langsung pada tagihan yang sudah digenerate**:

| Aksi di tagihan | Hasil |
|---|---|
| **Centang "Gratis"** | Siswa tidak membayar tagihan tersebut: nominal yang harus dibayar = Rp 0, status `GRATIS`, tidak masuk tunggakan |
| **Isi "Potongan"** (nominal) | Yang harus dibayar siswa = `nominal tagihan − potongan` |

Aturan:
- Pemberi gratis/potongan: **Bendahara** atau **Admin**; langsung berlaku tanpa persetujuan.
- Dapat dilakukan **per tagihan** atau **massal** (centang beberapa tagihan/bulan, misal SPP Juli–Juni seorang siswa, lalu "Gratis" atau "Potongan Rp X per tagihan").
- Potongan tidak boleh melebihi nominal tagihan (potongan sama dengan nominal ≈ gratis).
- Isian **alasan** (yatim, prestasi, kurang mampu, dll.) **bersifat opsional** (boleh dikosongkan); bila diisi tercatat bersama penginput dan waktu.
- Nominal asli tagihan (`nominal_awal`) tetap disimpan agar laporan dapat menampilkan **nilai yang digratiskan/dipotong**.
- Gratis/potongan dapat **dibatalkan atau diubah** (tagihan kembali ke nominal awal atau nominal baru) dengan jejak audit.
- Jika gratis/potongan diberikan pada tagihan yang **sudah dibayar sebagian/penuh** dan menyebabkan nominal baru lebih kecil dari yang sudah dibayar, **selisihnya otomatis masuk saldo siswa**.
- Seluruh perubahan tercatat di **audit log** (sebelum/sesudah, pengguna, waktu).
- **Tidak ada denda keterlambatan** pada sistem ini; tunggakan hanya berupa pokok tagihan.

---

## 4. Integrasi dengan E-Rapor

### 4.1 Prinsip
- **E-Rapor = sumber data master**; aplikasi pembayaran **read-only** terhadap E-Rapor.
- Pola **sinkronisasi ke database lokal** (bukan query live) sesuai rekomendasi dokumentasi API.
- API Key `X-API-KEY` (role `tu_admin`) disimpan di environment variable server, **tidak pernah** dikirim ke frontend.
- Simpan ID E-Rapor sebagai kunci unik (`erapor_*_id`) untuk **UPSERT**.

### 4.2 Pemetaan Endpoint → Data Lokal
| Kebutuhan | Endpoint E-Rapor | Disimpan di |
|---|---|---|
| Profil sekolah, kepala sekolah | `GET /sekolah` | `sekolah_profil` |
| Periode aktif & daftar tahun/semester | `GET /periode` | `tahun_pelajaran`, `semester` |
| Jurusan | `GET /jurusan` | `jurusan` |
| Kelas/rombel + wali kelas | `GET /rombel` | `kelas`, `wali_kelas` |
| Siswa aktif + kelas aktif | `GET /siswa?page&limit=100` (loop `totalPages`) | `siswa`, `siswa_kelas` |
| Orang tua & wali, riwayat kelas | `GET /siswa/{id_siswa}` | `orang_tua`, `siswa_kelas` |
| Kontak wali kelas | `GET /guru?limit=100` | `wali_kelas.kontak` |

### 4.3 Urutan Sinkronisasi
1. `/periode` → catat periode aktif.
2. `/sekolah` → perbarui profil sekolah.
3. `/jurusan` → UPSERT jurusan.
4. `/rombel` → UPSERT kelas + wali kelas.
5. `/siswa` (paginasi, 100/halaman) → UPSERT siswa + `kelas_aktif`.
6. `/siswa/{id}` → ambil data orang tua/wali (lihat 4.5).
7. `/guru` (opsional) → lengkapi kontak wali kelas.

### 4.4 Jenis Sinkronisasi
- **Manual**: tombol "Sinkronkan Sekarang" (Admin), tampilkan progres & ringkasan (baru/diubah/tidak berubah/gagal).
- **Terjadwal**: harian (default 02:00 WIB), dapat diatur.
- **Log sinkronisasi**: waktu mulai/selesai, jumlah data, error, pemicu (manual/jadwal/user).
- Retry dengan backoff untuk error jaringan/`5xx`; hormati batas `limit=100`.

### 4.5 Catatan Penting & Mitigasi Risiko
| Isu | Dampak | Penanganan |
|---|---|---|
| `GET /siswa` hanya mengembalikan **siswa aktif** | Siswa lulus/keluar hilang dari respons | **Jangan hapus** data lokal. Siswa yang sebelumnya ada lalu tidak muncul → ditandai `status = TIDAK_AKTIF` (kandidat lulus/keluar). Admin mengonfirmasi `LULUS`/`PINDAH`/`KELUAR`. Tagihan & tunggakan tetap tersimpan. |
| Data orang tua hanya ada di detail siswa (N+1 request) | Sinkron awal lambat (±450 request) | Ambil detail **hanya untuk siswa baru/berubah** atau terjadwal bertahap (antrean/batch), dengan jeda antar request |
| Rombel berubah tiap tahun/semester | Riwayat kelas terhimpit | Simpan `siswa_kelas` per (tahun, semester); tagihan menyimpan **snapshot kelas** saat terbit |
| Kenaikan kelas / mutasi antar kelas | Tarif bisa berubah | Tagihan lama tetap; tagihan baru memakai kelas/tarif baru |
| Perbedaan data (NIS/nama berubah di E-Rapor) | Inkonsistensi | UPSERT berdasar `id_siswa`; perubahan dicatat di log sinkronisasi |
| API Key tidak valid / 401 / 403 | Sinkron gagal | Tampilkan error jelas; notifikasi Admin; data lama tetap dipakai |
| Rate limit / downtime E-Rapor | Sinkron tertunda | Aplikasi tetap berjalan dengan data lokal; retry terjadwal |
| Tanpa status "lulus" eksplisit di API | Kelulusan tak terdeteksi otomatis | Gunakan deteksi "hilang dari daftar" + konfirmasi manual; opsi tandai massal per angkatan |

### 4.6 Penyimpanan Kredensial
- `ERAPOR_API_URL`, `ERAPOR_API_KEY` di `.env`; dapat diganti lewat halaman pengaturan (disimpan terenkripsi, ditampilkan masked).
- Tombol **Tes Koneksi** (memanggil `/periode`).

---

## 5. Kebutuhan Fungsional

Prioritas: **P0** = wajib MVP · **P1** = penting, rilis berikutnya · **P2** = nice-to-have.

### 5.1 Dashboard (per Role)

| ID | Kebutuhan | Role | Prioritas |
|---|---|---|---|
| FR-DB-01 | **Dashboard Admin**: status sinkron terakhir, jumlah siswa/kelas, total penerimaan bulan ini, total tunggakan, pembayaran menunggu verifikasi, status backup terakhir | Admin | P0 |
| FR-DB-02 | **Dashboard Bendahara**: penerimaan hari ini (tunai/transfer), antrean verifikasi transfer, tagihan jatuh tempo, kelas dengan tunggakan terbesar, grafik penerimaan | Bendahara | P0 |
| FR-DB-03 | **Dashboard Siswa**: tagihan aktif, total kurang, jatuh tempo terdekat, riwayat pembayaran, tombol unggah bukti | Siswa | P0 |
| FR-DB-04 | **Dashboard Orang Tua**: ringkasan per anak (pilih anak), total kurang, jatuh tempo, riwayat, kuitansi | Orang Tua | P0 |
| FR-DB-05 | **Dashboard Waka Kesiswaan & Kepala Sekolah**: ringkasan penerimaan & tunggakan per jurusan/kelas, rekap tagihan gratis/berpotongan, grafik tren | Waka Kesiswaan, Kepala Sekolah | P0 |

### 5.2 Kelas & Tunggakan Kelas (Kebutuhan #1, #2, #3)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-KLS-01 | **Daftar kelas** per tahun pelajaran/semester dengan filter jurusan & tingkat, menampilkan wali kelas dan jumlah siswa | P0 |
| FR-KLS-02 | Per kelas tampilkan **ringkasan keuangan**: total tagihan, total terbayar, **total kurang**, persentase lunas, jumlah siswa menunggak | P0 |
| FR-KLS-03 | Rincian **kurang per komponen** di kelas (SPP, KI, Ujian, DU, Seragam, LKS, Custom) | P0 |
| FR-KLS-04 | **Daftar siswa dalam kelas** dengan kolom: nama, NIS, total tagihan, terbayar, kurang, status | P0 |
| FR-KLS-05 | Drill-down per siswa: **rincian apa saja yang kurang** (komponen, bulan, nominal, jatuh tempo, hari terlambat) | P0 |
| FR-KLS-06 | Matriks **SPP 12 bulan** per siswa (Jul–Jun) berwarna: lunas / sebagian / belum / belum jatuh tempo / gratis | P0 |
| FR-KLS-07 | Ekspor daftar kurang kelas ke Excel/PDF (bisa dibagikan ke wali kelas) | P1 |
| FR-KLS-08 | Aksi massal dari halaman kelas: kirim pengingat ke orang tua yang menunggak | P1 |

### 5.3 Pengaturan Tarif (Kebutuhan: SPP berbeda per jurusan/kelas/siswa)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-TRF-01 | CRUD **master komponen biaya** (jenis tagihan) | P0 |
| FR-TRF-02 | Tarif per **jurusan**, per **tingkat+jurusan**, atau per **kelas** sesuai prioritas §3.3 (tidak ada tarif per siswa) | P0 |
| FR-TRF-03 | *(Dipindahkan ke §5.4: gratis/potongan dilakukan pada tagihan, lihat FR-TGH-11 s.d. FR-TGH-14)* | – |
| FR-TRF-04 | Tarif memiliki **tanggal berlaku (effective date)** dan terikat tahun pelajaran | P0 |
| FR-TRF-05 | **Riwayat perubahan tarif**: nilai lama → baru, pengguna, waktu, alasan; tidak dapat dihapus | P0 |
| FR-TRF-06 | **Simulasi/preview**: tampilkan tarif efektif siswa dan asal tarifnya (mis. "dari tarif kelas X TKJ 1") | P0 |
| FR-TRF-07 | Opsi **"Terapkan ke tagihan belum dibayar"** dengan preview dampak dan konfirmasi | P1 |
| FR-TRF-08 | Impor tarif massal via Excel | P2 |
| FR-TRF-09 | Salin tarif dari tahun pelajaran sebelumnya sebagai dasar tarif tahun baru | P1 |

### 5.4 Generate Tagihan

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-TGH-01 | **Generate SPP 12 bulan** (Jul–Jun) satu tahun pelajaran untuk seluruh siswa aktif/jurusan/kelas/siswa tertentu | P0 |
| FR-TGH-02 | Generate komponen lain (KI, Ujian, DU, Seragam, LKS) per sasaran: seluruh sekolah / tingkat / jurusan / kelas / siswa terpilih | P0 |
| FR-TGH-03 | **Tagihan custom**: nama, deskripsi, nominal, jatuh tempo, sasaran (satu/beberapa siswa, kelas, jurusan, semua) | P0 |
| FR-TGH-04 | **Preview sebelum terbit**: jumlah siswa, total nominal, siswa yang sudah punya tagihan sama | P0 |
| FR-TGH-05 | **Idempoten**: generate ulang tidak membuat duplikat (kunci unik: siswa + komponen + periode/bulan + tahun pelajaran) | P0 |
| FR-TGH-06 | Generate otomatis tagihan SPP bulan berikutnya (terjadwal) | P1 |
| FR-TGH-07 | Generate untuk **siswa baru** yang masuk di tengah tahun (prorata/mulai bulan tertentu, dapat dipilih) | P1 |
| FR-TGH-08 | Batalkan tagihan (dengan alasan & audit) | P0 |
| FR-TGH-09 | Edit nominal awal tagihan individual (dengan alasan & audit) | P1 |
| FR-TGH-10 | Riwayat "batch generate" (siapa, kapan, parameter, hasil) | P1 |
| FR-TGH-11 | **Checkbox "Gratis"** pada tagihan (per tagihan) → nominal harus dibayar = 0, status `GRATIS` | P0 |
| FR-TGH-12 | **Isian "Potongan"** (nominal) pada tagihan → harus dibayar = nominal − potongan; validasi potongan ≤ nominal | P0 |
| FR-TGH-13 | **Aksi massal gratis/potongan**: centang banyak tagihan (mis. SPP 12 bulan satu siswa, atau SPP satu bulan beberapa siswa) lalu terapkan gratis/potongan sekaligus | P0 |
| FR-TGH-14 | Batalkan/ubah gratis & potongan (alasan, audit); selisih terhadap pembayaran yang sudah masuk otomatis ke saldo siswa | P0 |

### 5.5 Pembayaran

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-PAY-01 | Cari siswa cepat (nama/NIS/NISN/kelas) → tampilkan semua tagihan belum lunas | P0 |
| FR-PAY-02 | **Keranjang pembayaran**: centang tagihan yang dibayar (campuran bebas), contoh: *3 bulan SPP + Daftar Ulang + LKS* | P0 |
| FR-PAY-03 | **Pelunasan cepat SPP**: pilih "Lunasi N bulan ke depan" / "Lunasi 12 bulan" → sistem memilih bulan terurut otomatis | P0 |
| FR-PAY-04 | **Pembayaran parsial** per tagihan untuk **semua komponen** (nominal bebas ≤ sisa) | P0 |
| FR-PAY-05 | Metode **Tunai**: input nominal diterima, hitung kembalian, kuitansi langsung | P0 |
| FR-PAY-06 | Metode **Transfer**: pilih rekening tujuan, tanggal transfer, nominal, **unggah bukti** (JPG/PNG/PDF, maks. 5 MB) | P0 |
| FR-PAY-07 | **Verifikasi transfer** oleh bendahara: setujui / tolak (alasan) → notifikasi ke pengirim | P0 |
| FR-PAY-08 | Siswa/orang tua dapat **mengajukan pembayaran transfer** sendiri + bukti (status menunggu verifikasi) | P0 |
| FR-PAY-09 | **Void/koreksi** pembayaran (alasan wajib, hanya Bendahara senior/Admin, audit log, kuitansi ditandai batal) | P0 |
| FR-PAY-10 | Pencegahan pembayaran ganda (cek duplikat nominal+siswa+waktu singkat, nomor referensi transfer unik) | P1 |
| FR-PAY-11 | **Saldo siswa**: kelebihan bayar otomatis masuk saldo; mutasi saldo (masuk/pakai/refund) tercatat lengkap; saldo tampil di profil siswa & dashboard orang tua | P0 |
| FR-PAY-14 | Metode pembayaran **"Saldo"**: pakai saldo untuk membayar tagihan (penuh/sebagian, dapat digabung dengan tunai/transfer) | P0 |
| FR-PAY-15 | Pengaturan pemotongan otomatis saldo ke tagihan baru (default nonaktif) | P1 |
| FR-PAY-16 | **Refund saldo** (termasuk siswa lulus): pilih tunai/transfer, nominal ≤ saldo, alasan, bukti/tanda terima refund, tercatat sebagai mutasi `REFUND` | P0 |
| FR-PAY-12 | Riwayat pembayaran per siswa dengan filter tanggal/komponen/metode | P0 |
| FR-PAY-13 | **Penutupan kas harian** (rekap tunai vs sistem, selisih, catatan) | P1 |

### 5.6 Tunggakan (Kebutuhan #11)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-TNG-01 | Daftar tunggakan **siswa aktif** (per siswa, komponen, bulan, umur tunggakan/aging 0–30, 31–60, 61–90, >90 hari) | P0 |
| FR-TNG-02 | Daftar tunggakan **siswa lulus/pindah/keluar** (status dikonfirmasi Admin), tetap bisa dibayar | P0 |
| FR-TNG-03 | Filter: tahun pelajaran, semester, jurusan, kelas, komponen, rentang nominal, status siswa | P0 |
| FR-TNG-04 | Kebijakan tunggakan (opsional, dapat diaktifkan): tidak bisa cetak kartu ujian jika menunggak > N bulan — hanya sebagai **penanda/flag**, bukan blokir otomatis di E-Rapor | P2 |
| FR-TNG-05 | Penghapusan/pembebasan tunggakan (write-off) dengan persetujuan Admin & alasan | P1 |
| FR-TNG-06 | Ekspor tunggakan ke Excel/PDF | P0 |

### 5.7 Laporan (Kebutuhan #4, #20)

| ID | Laporan | Filter | Format | Prioritas |
|---|---|---|---|---|
| FR-LAP-01 | **Laporan Harian** | tanggal, metode, komponen, petugas | Layar, PDF, Excel | P0 |
| FR-LAP-02 | **Laporan Mingguan** | minggu (Senin–Minggu) | Layar, PDF, Excel | P0 |
| FR-LAP-03 | **Laporan Bulanan** | bulan kalender / bulan ke-N tahun pelajaran | Layar, PDF, Excel | P0 |
| FR-LAP-04 | **Laporan per Kelas** | kelas, tahun, semester | PDF, Excel | P0 |
| FR-LAP-05 | **Laporan per Jurusan** | jurusan, tahun, semester | PDF, Excel | P0 |
| FR-LAP-06 | **Laporan per Tahun Pelajaran** | tahun pelajaran | PDF, Excel | P0 |
| FR-LAP-07 | **Laporan per Semester** | tahun + semester (Ganjil/Genap) | PDF, Excel | P0 |
| FR-LAP-08 | **Laporan Tunggakan** (aktif & alumni) | lihat §5.6 | PDF, Excel | P0 |
| FR-LAP-09 | **Rekap per Komponen** (SPP/KI/Ujian/DU/Seragam/LKS/Custom) | periode | PDF, Excel | P1 |
| FR-LAP-10 | **Rekap per Metode** (tunai vs transfer) & per rekening | periode | PDF, Excel | P1 |
| FR-LAP-11 | **Laporan Tagihan Gratis/Potongan** (siswa, komponen/bulan, nominal asli, potongan, alasan, penginput) | periode | PDF, Excel | P1 |
| FR-LAP-12 | **Laporan Piutang** (total tagihan − terbayar) | periode | PDF, Excel | P1 |
| FR-LAP-13 | Setiap laporan menampilkan: total tagihan, total diterima, total kurang, jumlah transaksi | – | – | P0 |

Semua laporan menggunakan **identitas sekolah** (nama, alamat, logo, kepala sekolah) dari hasil sinkronisasi E-Rapor, dan menyertakan tanda tangan bendahara/kepala sekolah (opsional).

### 5.8 Kuitansi (Kebutuhan #14)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-KWT-01 | Nomor kuitansi otomatis dengan **format yang dapat diatur** (contoh: `KWT/{TAHUN}/{BULAN}/{URUT}`) | P0 |
| FR-KWT-02 | Template kuitansi: logo, kop (dari profil sekolah), tanggal, nama siswa, NIS, kelas, rincian item (komponen/bulan/nominal), total, **terbilang**, metode, nama bendahara/petugas, tanda tangan | P0 |
| FR-KWT-03 | Pengaturan: ukuran kertas — **default kertas nota (A5/setengah A4, lanskap)**, pilihan lain A4 dan struk 80 mm, tampil/sembunyi elemen, teks catatan kaki, posisi tanda tangan | P0 |
| FR-KWT-04 | Cetak ulang (ditandai "SALINAN"), unduh PDF, **QR/URL verifikasi keaslian** | P1 |
| FR-KWT-05 | Kuitansi pembayaran gabungan memuat seluruh item dalam satu dokumen | P0 |
| FR-KWT-06 | Kirim kuitansi ke orang tua (WhatsApp/email/portal) | P1 |
| FR-KWT-07 | Kuitansi pembayaran yang di-void ditandai **DIBATALKAN**, nomor tidak dipakai ulang | P0 |

### 5.9 Notifikasi & Pengingat (Kebutuhan #13, #19)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-NTF-01 | Notifikasi **in-app** untuk siswa/orang tua (tagihan baru, pembayaran diterima, transfer ditolak/disetujui) | P0 |
| FR-NTF-02 | Notifikasi **WhatsApp** ke kontak orang tua (data dari E-Rapor `orang_tua.ayah/ibu.kontak`) via gateway WA (pilihan provider diputuskan kemudian) | P1 |
| FR-NTF-03 | **Pengingat jatuh tempo**: H-7, H-3, H-1, hari-H, dan berkala setelah lewat (aturan dapat diatur: hari, jam kirim, frekuensi maksimum) | P0 |
| FR-NTF-04 | Template pesan dengan variabel (`{nama_siswa}`, `{kelas}`, `{tagihan}`, `{nominal}`, `{jatuh_tempo}`, `{link}`) | P1 |
| FR-NTF-05 | Log pengiriman (terkirim/gagal/dibaca bila didukung), retry otomatis | P1 |
| FR-NTF-06 | Preferensi: orang tua dapat memilih kontak tujuan (ayah/ibu/wali); opsi berhenti menerima pengingat | P1 |
| FR-NTF-07 | Notifikasi ke bendahara untuk bukti transfer baru dan ke Admin untuk kegagalan sinkron/backup | P0 |
| FR-NTF-08 | Pengiriman massal kepada kelas/jurusan yang menunggak, dengan preview jumlah penerima | P1 |

### 5.10 Pengaturan (Kebutuhan #16, #17, #18)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-SET-01 | **Profil sekolah**: tampil hasil sinkron E-Rapor (read-only); tombol sinkron ulang; field tambahan lokal (kop surat, teks footer) | P0 |
| FR-SET-02 | **Tahun pelajaran**: sinkron dari E-Rapor, pilih tahun pelajaran kerja, status aktif/ditutup; **tutup tahun** (kunci perubahan tagihan lama) | P0 |
| FR-SET-03 | Pengaturan kalender SPP: tanggal jatuh tempo SPP bulanan = **tanggal 10** (nilai default, dapat diubah Admin), bulan ke-1 = Juli (tidak dapat diubah di MVP) | P0 |
| FR-SET-04 | **Rekening sekolah**: nama bank, nomor rekening, atas nama, status aktif, rekening default per komponen (opsional), QRIS (opsional) | P0 |
| FR-SET-05 | Pengaturan kuitansi (lihat §5.8) | P0 |
| FR-SET-06 | Pengaturan notifikasi & template pesan | P1 |
| FR-SET-07 | Pengaturan integrasi E-Rapor: URL, API Key (masked), jadwal sinkron, tes koneksi | P0 |
| FR-SET-08 | Manajemen pengguna & role (Admin/Bendahara/Kepala Sekolah/Wali Kelas) | P0 |
| FR-SET-09 | Pengaturan kebijakan: izinkan parsial, pemotongan otomatis saldo (tanpa denda, tanpa masa tenggang) | P1 |

### 5.11 Manajemen Akun Siswa & Orang Tua

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-ACC-01 | Akun siswa dibuat otomatis dari data sinkron (username = NIS; password awal acak/dapat direset) | P0 |
| FR-ACC-02 | Akun orang tua dibuat dari data orang tua E-Rapor (identifier: nomor HP/kode keluarga); satu akun dapat menaungi beberapa anak (kakak-adik) | P0 |
| FR-ACC-03 | Reset password oleh Admin/Bendahara; ganti password mandiri; wajib ganti saat login pertama | P0 |
| FR-ACC-04 | Opsi login memakai OTP WhatsApp untuk orang tua | P2 |
| FR-ACC-05 | Login SSO via E-Rapor (`POST /auth/login`) — opsional, diputuskan kemudian | P2 |

### 5.12 Backup & Restore (Kebutuhan #12)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-BCK-01 | **Backup otomatis terjadwal** (default harian 01:00 WIB) database + file unggahan (bukti transfer, logo) | P0 |
| FR-BCK-02 | Retensi dapat diatur (contoh: 7 harian, 4 mingguan, 12 bulanan); pembersihan otomatis | P0 |
| FR-BCK-03 | Backup manual on-demand + unduh file backup (terenkripsi) | P0 |
| FR-BCK-04 | **Restore** dari daftar backup (Admin saja): konfirmasi ganda, otomatis membuat backup keamanan sebelum restore, mode maintenance saat proses | P0 |
| FR-BCK-05 | Salin backup ke lokasi eksternal (cloud storage/server lain) | P1 |
| FR-BCK-06 | Verifikasi integritas backup (checksum) & uji restore berkala | P1 |
| FR-BCK-07 | Notifikasi hasil backup (sukses/gagal) ke Admin | P0 |

### 5.13 Audit Log & Keamanan Aplikasi

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-AUD-01 | Audit log (siapa, kapan, aksi, data sebelum/sesudah, IP) untuk: tarif, tagihan, pembayaran, void, gratis/potongan, refund saldo, restore, login, sinkron | P0 |
| FR-AUD-02 | Audit log tidak dapat diubah/dihapus dari UI | P0 |
| FR-AUD-03 | Filter & ekspor audit log | P1 |

---

## 6. Alur Pengguna Utama

### 6.1 Pembayaran Tunai Gabungan (Bendahara)
1. Cari siswa → sistem tampilkan semua tagihan belum lunas.
2. Centang: SPP Juli, Agustus, September + Daftar Ulang + LKS.
3. Pilih metode **Tunai**, masukkan uang diterima → sistem hitung kembalian.
4. Simpan → status tagihan diperbarui → kuitansi gabungan tercetak/terkirim.
5. Notifikasi pembayaran diterima ke orang tua.

### 6.2 Pelunasan SPP 12 Bulan
1. Pilih siswa → "Lunasi SPP" → pilih "Seluruh sisa bulan tahun pelajaran" (maks. 12).
2. Sistem menghitung total berdasarkan tarif efektif (termasuk gratis/potongan yang sudah diberikan) tiap bulan.
3. Konfirmasi → seluruh tagihan SPP ditandai lunas, satu kuitansi.

### 6.3 Pembayaran Transfer oleh Orang Tua
1. Orang tua login → pilih anak → pilih tagihan → "Bayar via Transfer".
2. Lihat rekening tujuan dan nominal → transfer → unggah bukti.
3. Status `MENUNGGU_VERIFIKASI` → bendahara menerima notifikasi.
4. Bendahara memeriksa bukti & mutasi rekening → **Setujui** → kuitansi terbit & notifikasi; atau **Tolak** + alasan.

### 6.3 Pengecekan Tunggakan Kelas
1. Menu **Kelas** → pilih kelas → lihat total kurang & rincian per komponen.
2. Buka daftar siswa → pilih siswa → lihat rincian yang kurang.
3. (Opsional) Kirim pengingat massal ke orang tua yang menunggak.

### 6.4 Awal Tahun Pelajaran (Admin/Bendahara)
1. Sinkron E-Rapor (periode baru, rombel baru, siswa baru).
2. Konfirmasi siswa lulus/keluar (yang hilang dari daftar aktif).
3. Siapkan tarif tahun baru (salin dari tahun sebelumnya, ubah seperlunya).
4. Generate tagihan DU, Seragam, LKS, dan SPP 12 bulan.
5. Aktifkan pengingat jatuh tempo.

---

## 7. Model Data (Garis Besar)

```
sekolah_profil(id, erapor_id, npsn, nama, alamat..., kepala_sekolah, logo_path, synced_at)
tahun_pelajaran(id, erapor_id, label, is_aktif, is_ditutup)
semester(id, erapor_id, nama, is_aktif)
jurusan(id, erapor_id, nama)
kelas(id, erapor_kelas_id, nama_kelas, tingkat, jurusan_id, tahun_id, semester_id,
      wali_user_id_erapor, wali_nama, wali_nip, wali_kontak)
siswa(id, erapor_siswa_id, nis, nisn, nama, jenis_kelamin, kontak, jurusan_id,
      status[AKTIF|LULUS|PINDAH|KELUAR|TIDAK_AKTIF], tahun_lulus, last_synced_at)
siswa_kelas(id, siswa_id, kelas_id, tahun_id, semester_id)
orang_tua(id, siswa_id, hubungan[AYAH|IBU|WALI], nama, kontak, pekerjaan, ...)

user(id, username, password_hash, role, siswa_id?, orang_tua_id?, is_active)
role / permission / role_permission

jenis_tagihan(id, kode, nama, berulang, is_aktif)
tarif(id, jenis_tagihan_id, tahun_id, scope[DEFAULT|JURUSAN|TINGKAT_JURUSAN|KELAS],
      jurusan_id?, tingkat?, kelas_id?, nominal, berlaku_mulai, berlaku_sampai)
tarif_riwayat(id, tarif_id, nilai_lama, nilai_baru, diubah_oleh, alasan, waktu)

tagihan(id, siswa_id, jenis_tagihan_id, tahun_id, semester_id, bulan_ke?, keterangan,
        nominal_awal, is_gratis, potongan, alasan_potongan?, potongan_oleh?, potongan_waktu?,
        nominal_tagihan /* = 0 jika gratis, else nominal_awal − potongan */, terbayar, sisa, jatuh_tempo, status[..|GRATIS],
        kelas_snapshot_id, tarif_ref_id, batch_id, UNIQUE(siswa,jenis,tahun,bulan_ke,keterangan_key))
batch_generate(id, parameter_json, dibuat_oleh, waktu, jumlah)

pembayaran(id, nomor_kuitansi, siswa_id, tanggal, metode[TUNAI|TRANSFER], total,
           rekening_id?, no_referensi?, bukti_path?, status[MENUNGGU|DISETUJUI|DITOLAK|VOID],
           diinput_oleh, diverifikasi_oleh?, catatan)
pembayaran_alokasi(id, pembayaran_id, tagihan_id, nominal)
saldo_siswa(id, siswa_id, saldo)
saldo_mutasi(id, siswa_id, tipe[MASUK|PAKAI|REFUND|KOREKSI], nominal, saldo_setelah,
             pembayaran_id?, metode_refund[TUNAI|TRANSFER]?, bukti_path?, keterangan, dibuat_oleh, waktu)

rekening_sekolah(id, bank, no_rekening, atas_nama, is_aktif, is_default)
pengaturan_kuitansi(id, format_nomor, ukuran_kertas, opsi_json, footer)
notifikasi(id, penerima_type, penerima_id, kanal, template, payload, status, sent_at)
aturan_pengingat(id, offset_hari, kanal, template_id, is_aktif)
sync_log(id, tipe, pemicu, mulai, selesai, ringkasan_json, status, error)
backup_log(id, tipe, file_path, ukuran, checksum, status, waktu)
audit_log(id, user_id, aksi, entitas, entitas_id, sebelum_json, sesudah_json, ip, waktu)
```

**Catatan desain data (MySQL/InnoDB):**
- Engine **InnoDB**, charset `utf8mb4`, zona waktu aplikasi `Asia/Jakarta`.
- Nominal rupiah disimpan sebagai `BIGINT` (tanpa desimal), bukan `FLOAT`.
- Unique index pada `siswa.erapor_siswa_id`, `kelas.erapor_kelas_id`, `pembayaran.nomor_kuitansi`, dan kunci anti-duplikat tagihan; gunakan transaksi + `lockForUpdate()` saat alokasi pembayaran dan mutasi saldo.
- Tagihan terikat **siswa** (bukan kelas) agar tunggakan tetap ada saat siswa pindah kelas/lulus.
- Nominal uang disimpan sebagai **integer rupiah** (bukan float).
- Pembayaran dan alokasi **immutable**; koreksi lewat void + entri baru.
- Soft delete untuk data master; tidak ada hard delete pada data keuangan.

---

## 8. Kebutuhan Non-Fungsional

| Kategori | Kebutuhan |
|---|---|
| **Keamanan** | HTTPS wajib; password di-hash (bcrypt/argon2); rate limiting login; proteksi CSRF/XSS/SQL injection; validasi & pembatasan tipe/ukuran unggahan; API Key E-Rapor hanya di server; sesi dengan masa berlaku & logout otomatis |
| **Privasi** | Data siswa/orang tua hanya untuk keperluan pembayaran; akses dibatasi RBAC; masking nomor HP/NIK di tampilan yang tak perlu |
| **Kinerja** | Halaman daftar < 2 dtk untuk ±1.500 siswa; paginasi server-side; indeks pada siswa/kelas/tagihan/status/jatuh tempo; laporan besar diproses async bila > 10 dtk |
| **Integritas Data** | Transaksi database atomik untuk pembayaran + alokasi; kunci unik anti duplikat; penguncian saat dua kasir membayar tagihan yang sama |
| **Ketersediaan** | Target 99% pada jam kerja; aplikasi tetap berfungsi bila E-Rapor down (data lokal) |
| **Keandalan** | Backup otomatis + uji restore; log error terpusat; job terjadwal dengan retry |
| **Responsif** | Desain mobile-first (orang tua mayoritas via HP); bendahara optimal di desktop |
| **Kegunaan** | Bahasa Indonesia; format rupiah `Rp 1.250.000`; tanggal `dd MMM yyyy`; zona waktu WIB (Asia/Jakarta) |
| **Aksesibilitas** | Kontras memadai, ukuran tombol nyaman untuk layar sentuh |
| **Auditabilitas** | Seluruh perubahan finansial terekam dan dapat ditelusuri |
| **Skalabilitas** | Mendukung ≥ 2.000 siswa & ±30.000 tagihan per tahun pelajaran tanpa penurunan berarti |
| **Pemeliharaan** | Migrasi database terversi; konfigurasi via environment variable; dokumentasi deploy |

---

## 9. Stack Teknologi (Ditetapkan: Laravel 13 + Vue + MySQL)

| Lapisan | Pilihan | Catatan |
|---|---|---|
| Backend | **Laravel 13** | Verifikasi versi PHP minimum & kompatibilitas paket di dokumentasi resmi sebelum mengunci dependensi |
| Frontend | **Vue 3** + Vite + Pinia + Vue Router + Tailwind CSS | Rekomendasi: **Inertia.js + Vue** (auth berbasis sesi, tanpa API terpisah); alternatif SPA dengan Laravel Sanctum |
| Database | **MySQL 8** (InnoDB, utf8mb4) | Transaksi + row lock untuk pembayaran |
| Autentikasi & RBAC | Session/Sanctum + **spatie/laravel-permission** | Role: admin, bendahara, waka_kesiswaan, kepala_sekolah, wali_kelas, siswa, orang_tua |
| Klien E-Rapor | `Http` facade Laravel (`withHeaders(['X-API-KEY'])`, `retry()`, `timeout()`) dalam service class | Command `php artisan erapor:sync` dipanggil manual (tombol Admin → job) dan oleh scheduler |
| Job & jadwal | **Laravel Queue** (database/Redis) + **Scheduler** | Sinkron, generate SPP, pengingat, backup; satu cron `schedule:run`; worker via Supervisor |
| Validasi/Otorisasi | Form Request + Policy/Gate | Row-level check siswa/orang tua |
| PDF (kuitansi/laporan) | `barryvdh/laravel-dompdf` atau Browsershot | Template utama **format nota (A5/setengah A4 lanskap)**; ukuran A4 dan struk 80 mm sebagai opsi |
| Excel | `maatwebsite/excel` | Ekspor laporan & impor tarif/tunggakan awal |
| Backup | `spatie/laravel-backup` (mysqldump + file) + command restore kustom | Server wajib memiliki klien `mysql`/`mysqldump`; salinan ke disk eksternal (S3-compatible/SFTP) |
| Audit log | `spatie/laravel-activitylog` atau tabel kustom | Sebelum/sesudah, IP, pengguna |
| Penyimpanan file | Disk `local` privat (bukti transfer, lampiran) dengan URL bertanda tangan | Bukan folder `public` |
| Notifikasi | Laravel Notifications: kanal `database` + kanal WhatsApp kustom | Provider WA diputuskan terpisah |
| Pengujian | Pest/PHPUnit (fitur & unit), Vitest (komponen penting) | Prioritas uji: tarif, alokasi pembayaran, saldo, sinkron idempoten |
| Deployment | Nginx + PHP-FPM + MySQL (VPS/server sekolah), HTTPS, Supervisor | Atau Docker Compose |

**Struktur modul backend (usulan):** `Erapor` (sync), `Tarif`, `Tagihan`, `Pembayaran`, `Saldo`, `Laporan`, `Kuitansi`, `Notifikasi`, `Backup`, `Pengaturan`, `Audit`.

---

## 10. Ruang Lingkup

### Termasuk (In Scope)
Sinkron E-Rapor, tarif dasar, generate tagihan (gratis/potongan per tagihan), pembayaran tunai/transfer/saldo, refund saldo, verifikasi, kuitansi, tunggakan, laporan, notifikasi/pengingat, RBAC 4 role, backup/restore, pengaturan sekolah/tahun/rekening/kuitansi, audit log.

### Di Luar Lingkup (Out of Scope, Versi Awal)
- Denda keterlambatan (**tidak digunakan** oleh sekolah).
- Payment gateway/Virtual Account otomatis (rekonsiliasi mutasi bank otomatis).
- Integrasi akuntansi/jurnal umum penuh (laporan keuangan GL).
- Penulisan balik data ke E-Rapor.
- Aplikasi mobile native (cukup web responsif/PWA).
- Penggajian dan keuangan non-siswa (BOS, pengeluaran sekolah).

> **Opsi pengembangan lanjut:** Virtual Account / QRIS dinamis dengan rekonsiliasi otomatis, PWA dengan notifikasi push, ekspor ke format akuntansi.

---

## 11. Rencana Rilis (Usulan)

| Fase | Cakupan | Estimasi |
|---|---|---|
| **Fase 0 — Fondasi** | Setup proyek, database, autentikasi, RBAC, audit log, UI dasar | 1–2 minggu |
| **Fase 1 — Data Master** | Sinkron E-Rapor (sekolah, periode, jurusan, kelas, siswa, wali kelas), log sinkron, status siswa | 1–2 minggu |
| **Fase 2 — Tarif & Tagihan** | Master komponen, tarif bertingkat, riwayat tarif, generate SPP/komponen/custom, gratis & potongan pada tagihan | 2–3 minggu |
| **Fase 3 — Pembayaran** | Keranjang gabungan, tunai, transfer + verifikasi, parsial, pelunasan multi-bulan, kuitansi | 2–3 minggu |
| **Fase 4 — Monitoring** | Halaman kelas, kurang per kelas/siswa, tunggakan (aktif & alumni), dashboard 4 role | 2 minggu |
| **Fase 5 — Laporan** | Harian/mingguan/bulanan, per kelas/jurusan/tahun/semester, ekspor PDF/Excel | 2 minggu |
| **Fase 6 — Notifikasi & Operasional** | Pengingat jatuh tempo, WA, backup/restore, pengaturan lengkap | 2 minggu |
| **Fase 7 — UAT & Go-Live** | Uji dengan data nyata, migrasi tunggakan awal, pelatihan bendahara, parallel run | 2 minggu |

**MVP (Fase 0–5)** sudah mencakup poin kebutuhan #1–#11, #14–#18, #20.

---

## 12. Migrasi Data Awal

- Tunggakan dan saldo awal dari pencatatan manual/Excel lama diimpor via template (siswa, komponen, bulan, nominal, terbayar).
- Impor riwayat pembayaran lama bersifat opsional (cukup saldo awal per siswa bila riwayat tidak diperlukan).
- Validasi hasil impor dengan bendahara (rekonsiliasi total sebelum go-live).
- Tanggal cut-over ditetapkan dan dikomunikasikan.

---

## 13. Kriteria Penerimaan (Acceptance Criteria Kunci)

1. **Tarif**: siswa di kelas bertarif SPP Rp 300.000 menerima tagihan SPP Rp 300.000 per bulan; sumber tarif (kelas/tingkat+jurusan/jurusan/default) tampil jelas.
2. **Bulan ke-1**: tagihan SPP pertama tahun pelajaran 2026/2027 bernama "SPP Juli 2026" (bulan ke-1), terakhir "SPP Juni 2027" (bulan ke-12).
3. **Gabungan**: pembayaran 3 bulan SPP + Daftar Ulang + LKS menghasilkan **satu** transaksi, **satu** kuitansi, dan memperbarui lima tagihan.
4. **Lunas 12 bulan**: satu aksi melunasi seluruh SPP tersisa sesuai tarif efektif tiap bulan.
5. **Parsial**: pembayaran Rp 100.000 pada tagihan Rp 300.000 → status `SEBAGIAN`, sisa Rp 200.000.
6. **Transfer**: tanpa bukti, pembayaran transfer tidak dapat diajukan; setelah ditolak, tagihan kembali ke status sebelumnya.
7. **Kelas**: halaman kelas menampilkan total kurang yang **sama persis** dengan jumlah kurang seluruh siswanya.
8. **Tunggakan alumni**: siswa yang hilang dari daftar aktif E-Rapor tetap tampil di laporan tunggakan setelah ditandai lulus.
9. **Sinkron idempoten**: menjalankan sinkron dua kali berturut-turut tidak membuat duplikat siswa/kelas.
10. **Riwayat tarif**: setiap perubahan tarif tercatat dan tagihan lama tidak berubah.
11. **RBAC**: orang tua tidak dapat membuka data siswa lain (uji akses langsung via URL/ID → ditolak).
12. **Backup/Restore**: backup harian berjalan otomatis; restore ke backup kemarin mengembalikan data pembayaran persis.
13. **Laporan**: total laporan harian = jumlah seluruh kuitansi aktif pada hari tersebut (tanpa yang void).
14. **Saldo**: pembayaran Rp 700.000 untuk tagihan Rp 600.000 menghasilkan saldo siswa Rp 100.000 dengan satu mutasi `MASUK`; saldo tersebut dapat dipakai pada pembayaran berikutnya dan mutasinya tercatat.
15. **Gratis**: mencentang "Gratis" pada tagihan SPP Agustus menjadikan yang harus dibayar Rp 0, status `GRATIS`, tidak muncul di tunggakan, dan nominal asli tetap tampil di laporan gratis/potongan.
16. **Potongan**: tagihan Rp 300.000 dengan potongan Rp 100.000 → siswa membayar Rp 200.000; potongan > nominal ditolak; aksi massal pada 12 tagihan SPP bekerja dalam satu langkah.
17. **Perubahan setelah dibayar**: tagihan yang sudah terbayar Rp 300.000 lalu diberi potongan Rp 100.000 → selisih Rp 100.000 otomatis masuk saldo siswa.
18. **Jatuh tempo**: SPP bulan ke-N berjatuh tempo tanggal 10 bulan kalender terkait; siswa yang belum lunas setelah tanggal 10 masuk tunggakan tanpa tambahan denda.
19. **Refund saldo**: saldo Rp 100.000 siswa lulus dapat di-refund; saldo berkurang, mutasi `REFUND` tercatat dengan penginput dan bukti.
20. **Tanpa denda**: tagihan yang terlambat tidak pernah bertambah nominalnya.

---

## 14. Risiko & Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Data siswa lulus tidak tersedia dari API | Tunggakan alumni hilang | Retensi lokal + status manual (lihat §4.5) |
| Aturan tarif kompleks → salah hitung | Kerugian/komplain | Preview, tarif efektif transparan, snapshot, uji dengan kasus nyata |
| Kesalahan input bendahara | Selisih kas | Konfirmasi sebelum simpan, void terkontrol, penutupan kas harian |
| Bukti transfer palsu/duplikat | Kerugian | Verifikasi dengan mutasi rekening, nomor referensi unik, deteksi duplikat |
| Ketergantungan pada E-Rapor | Sinkron gagal | Mode data lokal, retry, notifikasi Admin |
| Nomor HP orang tua berubah/tidak aktif | Notifikasi gagal | Log kegagalan kirim, laporan kontak gagal, kontak override lokal (data E-Rapor dinyatakan sudah lengkap) |
| Kehilangan data | Fatal | Backup berlapis, salinan eksternal, uji restore rutin |
| Adopsi rendah oleh orang tua | Manfaat portal berkurang | UI sederhana, sosialisasi, tetap ada jalur tunai |

---

## 15. Keputusan & Pertanyaan Terbuka

### 15.1 Keputusan yang Sudah Ditetapkan
| # | Keputusan |
|---|---|
| 1 | Stack: **Laravel 13 + Vue + MySQL** |
| 2 | **Tidak ada denda** keterlambatan |
| 3 | Data kontak orang tua di E-Rapor **sudah lengkap** (dipakai untuk notifikasi WhatsApp) |
| 4 | **Kelebihan bayar disimpan sebagai saldo siswa**; saldo dipakai **manual** oleh bendahara (pemotongan otomatis ke tagihan baru hanya pengaturan opsional, default nonaktif) |
| 5 | **Keringanan tidak memerlukan persetujuan dan tidak perlu impor data awal**: diberikan langsung pada tagihan yang sudah digenerate oleh Bendahara/Admin — centang **Gratis** (bayar Rp 0) atau isi **Potongan** (bayar = nominal − potongan) |
| 6 | **Jatuh tempo SPP tanggal 10** setiap bulan |
| 7 | **Refund saldo diperbolehkan**, termasuk untuk siswa lulus |
| 8 | **SPP adalah satu-satunya komponen berulang**; KI, Ujian, Daftar Ulang, Seragam, LKS, dan Custom digenerate manual saat dibutuhkan |
| 9 | **Pembayaran parsial berlaku untuk semua komponen** |
| 10 | **Alasan gratis/potongan opsional** |
| 11 | **Potongan hanya dalam nominal** (tanpa persen) |
| 12 | **Kuitansi memakai format kertas nota** (default A5/setengah A4 lanskap; ukuran lain tersedia sebagai opsi) |

### 15.2 Pertanyaan yang Masih Terbuka
1. **Penentuan lulus**: Admin mengonfirmasi manual per angkatan saat kelulusan?
2. **Kunjungan Industri**: tingkat mana yang kena, dan boleh dicicil? (parsial sudah berlaku untuk semua komponen, jadi tinggal tingkat sasarannya)
3. **Seragam**: tarif paket tetap atau per item (batik, olahraga, PDH, ukuran)?
4. **Nota**: ukuran pastinya A5/setengah A4 (lanskap) atau 1/3 A4 / rangkap NCR? Perlu pencetakan ke printer dot-matrix/continuous form?
5. **Format nomor kuitansi** (usulan: `KWT/{TAHUN}/{BULAN}/{URUT}`) — apakah cocok?
6. **Provider WhatsApp** dan anggaran bulanan.
7. **Hosting & domain** (server sekolah/VPS/cloud, mis. `bayar.smkan.sch.id`) — termasuk ketersediaan akses shell untuk queue worker, cron, dan `mysqldump`.
8. **Rekonsiliasi bank**: cek mutasi manual (MVP) atau integrasi otomatis di masa depan?
9. **Login orang tua**: identifier yang diinginkan (NIS anak, nomor HP, atau OTP WhatsApp)?
10. **Migrasi data lama**: bentuk data tunggakan/saldo awal (Excel/buku) dan sejak tahun pelajaran berapa?

---

## 16. Glosarium

| Istilah | Arti |
|---|---|
| **SPP** | Sumbangan Pembinaan Pendidikan (iuran bulanan) |
| **KI** | Kunjungan Industri |
| **DU** | Daftar Ulang |
| **LKS** | Lembar Kerja Siswa |
| **Rombel** | Rombongan belajar (kelas) |
| **Tunggakan** | Tagihan jatuh tempo yang belum lunas |
| **Snapshot tarif** | Nominal tagihan yang dibekukan saat terbit |
| **Void** | Pembatalan transaksi dengan jejak audit |
| **UPSERT** | Insert jika baru, update jika sudah ada |
| **RBAC** | Role-Based Access Control |
