# Dokumentasi API E-Rapor SMK Abdi Negara Tuban (`/api/v1`)

Dokumen ini disiapkan sebagai referensi integrasi untuk aplikasi eksternal (misalnya **Aplikasi Pembayaran / SPP**) yang membutuhkan data master **Sekolah, Periode Aktif, Jurusan, Kelas/Rombel, Wali Kelas, Guru, dan Siswa** dari sistem E-Rapor.

---

## 1. Informasi Dasar

- **Base URL (Produksi)**: `https://km.smkan.sch.id/api/v1`
- **Format Data**: `application/json` (UTF-8)
- **CORS**: Diaktifkan (`Access-Control-Allow-Origin: *`, mendukung header `Content-Type`, `Authorization`, `X-API-KEY`)
- **Cache**: `Cache-Control: no-store`

---

## 2. Autentikasi

API mendukung dua metode autentikasi (pilih salah satu):

### A. API Key (Direkomendasikan untuk sinkronisasi server-to-server)
Buat API Key dari dashboard TU E-Rapor pada menu **Integrasi & Panduan API** (`/tu/integrasi-api`), pilih role **`tu_admin`** (atau `super_admin` / `guru`).

Kirim pada header setiap request:
```http
X-API-KEY: <API_KEY_ANDA>
```

> **Penting (Keamanan):** Panggil API ini dari **backend/server** aplikasi SPP dan simpan `X-API-KEY` di environment variable (`.env`), **jangan** mengekspos API Key di kode frontend/browser.

### B. Bearer JWT (Opsional, untuk SSO Login Siswa/Guru/Admin)
Login melalui `POST /api/v1/auth/login` untuk mendapatkan token JWT (masa berlaku 7 hari), lalu kirim pada header:
```http
Authorization: Bearer <JWT_TOKEN>
```

---

## 3. Format Response Standar

### Sukses (`200 OK`)
```json
{
  "success": true,
  "statusCode": 200,
  "message": "Pesan deskriptif",
  "data": {},
  "meta": {
    "page": 1,
    "perPage": 100,
    "total": 450,
    "totalPages": 5,
    "tahun": 5,
    "semester": 1
  }
}
```
*(Field `meta` opsional, muncul pada endpoint yang memiliki paginasi atau konteks periode.)*

### Error (`400`, `401`, `403`, `404`, `429`, `500`)
```json
{
  "success": false,
  "statusCode": 401,
  "message": "API Key yang diberikan tidak valid atau telah dinonaktifkan.",
  "error": "INVALID_API_KEY"
}
```

Kode error umum:
- `400` (`BAD_REQUEST`): Parameter/ID tidak valid.
- `401` (`INVALID_API_KEY` / `UNAUTHORIZED` / `INVALID_CREDENTIALS`): API Key atau JWT tidak valid/kedaluwarsa.
- `403` (`FORBIDDEN`): Role tidak diizinkan mengakses endpoint (endpoint master membutuhkan `STAFF_ROLES`: `super_admin`, `tu_admin`, atau `guru`).
- `404` (`NOT_FOUND`): Data tidak ditemukan.
- `429`: Rate limit login terlampaui (maks. 5 percobaan/menit per IP pada `/api/v1/auth/login`).

---

## 4. Daftar Endpoint

### 4.1. Profil Sekolah
- **Endpoint**: `GET /api/v1/sekolah`
- **Akses**: Semua role (`ALL_ROLES`)
- **Fungsi**: Mengambil identitas sekolah, kepala sekolah, dan periode aktif.

**Contoh Response `data`:**
```json
{
  "id_sekolah": 1,
  "npsn": "205050xx",
  "nss": "...",
  "nama_sekolah": "SMK Abdi Negara Tuban",
  "status_sekolah": "Swasta",
  "yayasan": "...",
  "alamat": {
    "jalan": "...",
    "rt": "...",
    "rw": "...",
    "desa": "...",
    "kecamatan": "...",
    "kabupaten": "Tuban",
    "provinsi": "Jawa Timur",
    "kode_pos": "..."
  },
  "kontak": {
    "email": "...",
    "telepon": "...",
    "fax": "...",
    "website": "..."
  },
  "periode_aktif": {
    "id_tahun": 5,
    "tahun_pelajaran": "2026/2027",
    "id_semester": 1,
    "nama_semester": "Ganjil"
  },
  "kepala_sekolah": {
    "nama": "...",
    "nip": "..."
  },
  "logo": "/api/sekolah-logo"
}
```

---

### 4.2. Periode (Tahun Pelajaran & Semester)
- **Endpoint**: `GET /api/v1/periode`
- **Akses**: Semua role (`ALL_ROLES`)
- **Fungsi**: Mengambil ID tahun pelajaran dan semester yang aktif beserta daftar seluruh periode.

**Contoh Response `data`:**
```json
{
  "periode_aktif": {
    "id_tahun": 5,
    "id_semester": 1
  },
  "tahun_pelajaran": [
    {
      "id_tahun_pelajaran": 5,
      "tahun_pelajaran": "2026/2027",
      "is_aktif": true
    }
  ],
  "semester": [
    {
      "id_semester": 1,
      "nama_semester": "Ganjil",
      "is_aktif": true
    },
    {
      "id_semester": 2,
      "nama_semester": "Genap",
      "is_aktif": false
    }
  ]
}
```

---

### 4.3. Daftar Jurusan / Kompetensi Keahlian
- **Endpoint**: `GET /api/v1/jurusan`
- **Akses**: Semua role (`ALL_ROLES`)

**Contoh Response `data`:**
```json
[
  {
    "id_jurusan": 1,
    "nama_jurusan": "Teknik Komputer dan Jaringan",
    "deskripsi": "",
    "banner": null,
    "total_siswa": 120
  }
]
```

---

### 4.4. Daftar Kelas / Rombel beserta Wali Kelas
- **Endpoint**: `GET /api/v1/rombel`
- **Akses**: `STAFF_ROLES` (`super_admin`, `tu_admin`, `guru`)
- **Query Parameter (opsional)**:
  - `tahun`: ID tahun pelajaran (default: tahun aktif di tabel `sekolah`)
  - `semester`: ID semester (default: semester aktif di tabel `sekolah`)
  - `id_jurusan`: Filter berdasarkan ID jurusan
  - `id_tingkat`: Filter berdasarkan ID tingkat

**Contoh Response `data`:**
```json
[
  {
    "id_kelas": 12,
    "nama_kelas": "X TKJ 1",
    "tingkat": {
      "id_tingkat": 1,
      "tingkat": "10",
      "tabjad": "X"
    },
    "jurusan": {
      "id_jurusan": 1,
      "nama_jurusan": "Teknik Komputer dan Jaringan"
    },
    "wali_kelas": {
      "id_user": 15,
      "nama": "Budi Santoso, S.Pd",
      "nip": "198501012010011001"
    },
    "jumlah_siswa": 34,
    "tahun": 5,
    "semester": 1
  }
]
```
*(Jika kelas belum memiliki wali kelas pada periode tersebut, `wali_kelas` bernilai `null`.)*

---

### 4.5. Daftar Siswa per Kelas
- **Endpoint**: `GET /api/v1/rombel/{id_kelas}/siswa`
- **Akses**: `STAFF_ROLES`
- **Query Parameter (opsional)**:
  - `tahun`: ID tahun pelajaran (default: aktif)
  - `semester`: ID semester (default: aktif)

**Contoh Response `data`:**
```json
{
  "kelas": {
    "id_kelas": 12,
    "nama_kelas": "X TKJ 1",
    "tingkat": "10",
    "jurusan": "Teknik Komputer dan Jaringan",
    "tahun": 5,
    "semester": 1
  },
  "total_siswa": 34,
  "siswa": [
    {
      "id_siswa": 101,
      "nama_siswa": "Ahmad Fauzi",
      "nis": "24001",
      "nisn": "0081234567",
      "nik": "352301...",
      "jenis_kelamin": "Laki-laki",
      "agama": "Islam",
      "kontak": "08123456789",
      "alamat": "Tuban"
    }
  ]
}
```

---

### 4.6. Daftar Semua Siswa Aktif (Paginasi & Filter)
- **Endpoint**: `GET /api/v1/siswa`
- **Akses**: `STAFF_ROLES`
- **Query Parameter (opsional)**:
  - `page`: Nomor halaman (default: `1`)
  - `limit` atau `per_page`: Jumlah data per halaman (default: `20`, **maksimal `100`**)
  - `search`: Pencarian nama, NIS, NISN, atau username
  - `id_kelas`: Filter berdasarkan `id_kelas`
  - `id_jurusan`: Filter berdasarkan `id_jurusan`
  - `tahun`: ID tahun pelajaran (default: aktif)
  - `semester`: ID semester (default: aktif)

**Contoh Response `data` & `meta`:**
```json
{
  "success": true,
  "statusCode": 200,
  "message": "Daftar siswa berhasil diambil",
  "data": [
    {
      "id_siswa": 101,
      "nama_siswa": "Ahmad Fauzi",
      "nis": "24001",
      "nisn": "0081234567",
      "nik": "352301...",
      "jenis_kelamin": "Laki-laki",
      "agama": "Islam",
      "tempat_lahir": "Tuban",
      "tanggal_lahir": "2009-05-12",
      "kontak": "08123456789",
      "alamat": "Tuban",
      "jurusan": {
        "id_jurusan": 1,
        "nama_jurusan": "Teknik Komputer dan Jaringan"
      },
      "kelas_aktif": {
        "id_kelas": 12,
        "nama_kelas": "X TKJ 1",
        "tahun": 5,
        "semester": 1
      },
      "foto": "/api/uploads/siswa/foto.jpg"
    }
  ],
  "meta": {
    "page": 1,
    "perPage": 100,
    "total": 450,
    "totalPages": 5,
    "tahun": 5,
    "semester": 1
  }
}
```

---

### 4.7. Detail 1 Siswa (Termasuk Data Orang Tua & Riwayat Kelas)
- **Endpoint**: `GET /api/v1/siswa/{id_siswa}`
- **Akses**: `ALL_ROLES` (jika role `siswa`, hanya boleh mengakses `id_siswa` miliknya sendiri)
- **Catatan**: Berguna jika aplikasi SPP membutuhkan **kontak orang tua** (untuk notifikasi WA tagihan SPP) atau **riwayat kelas** per semester.

**Field tambahan di `data`:**
- `orang_tua.ayah`: `{ nama, nik, tahun_lahir, pendidikan, pekerjaan, kontak }`
- `orang_tua.ibu`: `{ nama, nik, tahun_lahir, pendidikan, pekerjaan, kontak }`
- `wali`: data wali siswa (jika ada)
- `riwayat_kelas`: array riwayat kelas per `tahun` dan `semester`

---

### 4.8. Daftar Guru & Pegawai
- **Endpoint**: `GET /api/v1/guru`
- **Akses**: `STAFF_ROLES`
- **Query Parameter (opsional)**:
  - `page`: Nomor halaman (default: `1`)
  - `limit` atau `per_page`: Jumlah per halaman (default: `50`, maks: `100`)
  - `search`: Pencarian nama, NIP, NUPTK, atau username
  - `jabatan`: Filter ID jabatan (`1` = super_admin, `2` = tu_admin, `3` = guru)

**Contoh Response `data`:**
```json
[
  {
    "id_user": 15,
    "username": "budi",
    "nama": "Budi Santoso, S.Pd",
    "nip": "198501012010011001",
    "nuptk": "...",
    "kontak": "08123456789",
    "jabatan": {
      "id_jabatan": 3,
      "nama_jabatan": "Guru"
    },
    "kepegawaian": "GTY",
    "tugas_tambahan": "Wali Kelas",
    "agama": "Islam",
    "jenis_kelamin": "Laki-laki",
    "is_bk": false
  }
]
```

---

### 4.9. Login SSO (Opsional)
- **Endpoint**: `POST /api/v1/auth/login`
- **Body JSON**: `{ "username": "...", "password": "..." }`
- **Response `data`**: `{ token, tokenType: "Bearer", expiresIn: 604800, user: { ... } }`
- **Cek profil token aktif**: `GET /api/v1/auth/me` (dengan header `Authorization: Bearer <token>`)

---

## 5. Panduan Implementasi untuk Aplikasi SPP (Rekomendasi Arsitektur)

Untuk aplikasi pembayaran/SPP, **jangan** melakukan query live ke API E-Rapor setiap kali membuka halaman transaksi. Gunakan pola **Sinkronisasi (Sync) ke database lokal aplikasi SPP**:

### Pemetaan Kunci Relasi (External ID)
Simpan ID asli dari E-Rapor sebagai kunci unik (`external_id` / `erapor_id`) di database SPP agar `UPSERT` (insert/update) tidak membuat duplikat:
- Tabel `kelas` di SPP → simpan `erapor_kelas_id` (`id_kelas`), `nama_kelas`, `tingkat`, `jurusan`, `wali_kelas_id` (`wali_kelas.id_user`), `wali_kelas_nama` (`wali_kelas.nama`), `wali_kelas_nip` (`wali_kelas.nip`).
- Tabel `siswa` di SPP → simpan `erapor_siswa_id` (`id_siswa`), `nis`, `nisn`, `nama_siswa`, `kontak`, `erapor_kelas_id` (`kelas_aktif.id_kelas`), `aktif`.

### Urutan Sinkronisasi (Backend Service)
1. Panggil `GET /api/v1/periode` untuk mencatat periode aktif (`id_tahun`, `id_semester`).
2. Panggil `GET /api/v1/rombel` untuk melakukan `UPSERT` seluruh **kelas dan wali kelas**.
3. Panggil `GET /api/v1/siswa?page=1&limit=100`, lalu loop `page = 2 .. meta.totalPages` untuk melakukan `UPSERT` seluruh **siswa aktif beserta `kelas_aktif`**.
4. *(Opsional)* Jika butuh kontak wali kelas (`kontak` / no HP), panggil `GET /api/v1/guru?limit=100` dan cocokan dengan `wali_kelas.id_user`.

### Contoh Kode Client Sinkronisasi (TypeScript / Node.js)

```ts
const ERAPOR_BASE_URL = process.env.ERAPOR_API_URL || 'https://km.smkan.sch.id/api/v1';
const ERAPOR_API_KEY = process.env.ERAPOR_API_KEY!;

async function eraporFetch<T>(path: string): Promise<{ data: T; meta?: Record<string, any> }> {
  const res = await fetch(`${ERAPOR_BASE_URL}${path}`, {
    headers: {
      'X-API-KEY': ERAPOR_API_KEY,
      'Accept': 'application/json',
    },
    cache: 'no-store',
  });

  const json = await res.json();
  if (!res.ok || !json.success) {
    throw new Error(json.message || `Gagal memanggil E-Rapor API (${res.status})`);
  }
  return json;
}

// 1. Ambil semua kelas + wali kelas
export async function fetchAllRombel() {
  const { data } = await eraporFetch<any[]>('/rombel');
  return data;
}

// 2. Ambil semua siswa aktif (otomatis loop seluruh halaman)
export async function fetchAllSiswa() {
  const allSiswa: any[] = [];
  let page = 1;
  let totalPages = 1;

  do {
    const res = await eraporFetch<any[]>(`/siswa?page=${page}&limit=100`);
    allSiswa.push(...res.data);
    totalPages = res.meta?.totalPages || 1;
    page++;
  } while (page <= totalPages);

  return allSiswa;
}
```

### Contoh Tes Koneksi Cepat (`curl`)
```bash
# Cek periode aktif
curl -H "X-API-KEY: ISI_API_KEY" https://km.smkan.sch.id/api/v1/periode

# Cek daftar kelas + wali kelas
curl -H "X-API-KEY: ISI_API_KEY" https://km.smkan.sch.id/api/v1/rombel

# Cek siswa halaman 1 (maks 100 per request)
curl -H "X-API-KEY: ISI_API_KEY" "https://km.smkan.sch.id/api/v1/siswa?page=1&limit=100"
```
