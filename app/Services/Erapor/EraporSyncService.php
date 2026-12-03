<?php

namespace App\Services\Erapor;

use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\OrangTua;
use App\Models\SekolahProfil;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\SiswaKelas;
use App\Models\SyncLog;
use App\Models\TahunPelajaran;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Notifikasi\NotifikasiService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class EraporSyncService
{
    public function __construct(
        private EraporClient $client,
        private AuditService $audit,
        private NotifikasiService $notifikasi
    ) {}

    /**
     * Full idempotent sync strictly following PRD §4.3 & dokumen-api.md §5:
     * 1. /periode -> tahun_pelajaran & semester
     * 2. /sekolah -> sekolah_profil
     * 3. /jurusan -> jurusan
     * 4. /rombel  -> kelas + wali kelas
     * 5. /siswa (paginated limit=100) -> siswa + siswa_kelas; missing -> TIDAK_AKTIF (never delete)
     * 6. /siswa/{id} (incremental for new/changed) -> orang_tua + riwayat_kelas + auto accounts
     * 7. /guru (limit=100) -> enrich wali_kontak
     */
    public function syncAll(
        string $pemicu = 'MANUAL',
        ?int $userId = null,
        bool $syncOrangTuaDetail = true,
        ?SyncLog $existingLog = null
    ): SyncLog {
        @set_time_limit(0);

        $log = $existingLog ?: SyncLog::create([
            'tipe' => 'FULL',
            'pemicu' => $pemicu,
            'user_id' => $userId ?? Auth::id(),
            'mulai' => now(),
            'status' => 'BERJALAN',
            'ringkasan_json' => [
                'persen' => 5,
                'tahap' => 'PERIODE',
                'pesan' => 'Mengambil data periode & profil sekolah...',
            ],
        ]);

        if ($existingLog) {
            $log->update([
                'status' => 'BERJALAN',
                'ringkasan_json' => [
                    'persen' => 5,
                    'tahap' => 'PERIODE',
                    'pesan' => 'Mengambil data periode & profil sekolah...',
                ],
            ]);
        }

        $summary = [
            'tahun_pelajaran' => 0,
            'semester' => 0,
            'jurusan' => 0,
            'kelas' => 0,
            'siswa_baru' => 0,
            'siswa_diperbarui' => 0,
            'siswa_tidak_aktif' => 0,
            'orang_tua_disinkron' => 0,
            'akun_dibuat' => 0,
            'akun_wali_kelas' => 0,
            'guru_kontak' => 0,
            'persen' => 5,
            'tahap' => 'PERIODE',
            'pesan' => 'Mengambil data periode & profil sekolah...',
        ];

        $reportProgress = function (int $persen, string $tahap, string $pesan) use ($log, &$summary): void {
            $summary['persen'] = $persen;
            $summary['tahap'] = $tahap;
            $summary['pesan'] = $pesan;
            $log->update(['ringkasan_json' => $summary]);
        };

        try {
            // 1. /periode
            $periodeRes = $this->client->get('/periode');
            $periodeData = $periodeRes['data'] ?? [];
            $activeTahunEraporId = $periodeData['periode_aktif']['id_tahun'] ?? null;
            $activeSemesterEraporId = $periodeData['periode_aktif']['id_semester'] ?? null;

            foreach ($periodeData['tahun_pelajaran'] ?? [] as $tp) {
                TahunPelajaran::updateOrCreate(
                    ['erapor_id' => $tp['id_tahun_pelajaran']],
                    [
                        'label' => $tp['tahun_pelajaran'],
                        'is_aktif' => (bool) ($tp['is_aktif'] ?? ($tp['id_tahun_pelajaran'] == $activeTahunEraporId)),
                    ]
                );
                $summary['tahun_pelajaran']++;
            }

            foreach ($periodeData['semester'] ?? [] as $sem) {
                Semester::updateOrCreate(
                    ['erapor_id' => $sem['id_semester']],
                    [
                        'nama' => $sem['nama_semester'],
                        'is_aktif' => (bool) ($sem['is_aktif'] ?? ($sem['id_semester'] == $activeSemesterEraporId)),
                    ]
                );
                $summary['semester']++;
            }

            $tahunAktif = TahunPelajaran::where('erapor_id', $activeTahunEraporId)->first() ?? TahunPelajaran::aktif();
            $semesterAktif = Semester::where('erapor_id', $activeSemesterEraporId)->first() ?? Semester::aktif();

            // 2. /sekolah
            $sekolahRes = $this->client->get('/sekolah');
            $s = $sekolahRes['data'] ?? [];
            if (! empty($s)) {
                SekolahProfil::updateOrCreate(
                    ['erapor_id' => $s['id_sekolah'] ?? 1],
                    [
                        'npsn' => $s['npsn'] ?? null,
                        'nss' => $s['nss'] ?? null,
                        'nama_sekolah' => $s['nama_sekolah'] ?? 'SMK Abdi Negara Tuban',
                        'status_sekolah' => $s['status_sekolah'] ?? null,
                        'yayasan' => $s['yayasan'] ?? null,
                        'alamat_json' => $s['alamat'] ?? null,
                        'kontak_json' => $s['kontak'] ?? null,
                        'kepala_sekolah_nama' => $s['kepala_sekolah']['nama'] ?? null,
                        'kepala_sekolah_nip' => $s['kepala_sekolah']['nip'] ?? null,
                        'logo_path' => $s['logo'] ?? null,
                        'synced_at' => now(),
                    ]
                );
            }

            // 3. /jurusan
            $reportProgress(25, 'JURUSAN_ROMBEL', 'Menyinkronkan jurusan dan rombel...');
            $jurusanRes = $this->client->get('/jurusan');
            $jurusanMap = [];
            foreach ($jurusanRes['data'] ?? [] as $j) {
                $model = Jurusan::withTrashed()->updateOrCreate(
                    ['erapor_id' => $j['id_jurusan']],
                    [
                        'nama' => $j['nama_jurusan'],
                        'deskripsi' => $j['deskripsi'] ?? null,
                        'deleted_at' => null,
                    ]
                );
                $jurusanMap[$j['id_jurusan']] = $model->id;
                $summary['jurusan']++;
            }

            // 4. /rombel
            $rombelRes = $this->client->get('/rombel', array_filter([
                'tahun' => $activeTahunEraporId,
                'semester' => $activeSemesterEraporId,
            ]));
            $kelasMap = [];
            foreach ($rombelRes['data'] ?? [] as $r) {
                $jurusanLocalId = isset($r['jurusan']['id_jurusan'])
                    ? ($jurusanMap[$r['jurusan']['id_jurusan']] ?? null)
                    : null;

                $kelas = Kelas::withTrashed()->updateOrCreate(
                    [
                        'erapor_kelas_id' => $r['id_kelas'],
                        'tahun_id' => $tahunAktif->id,
                        'semester_id' => $semesterAktif->id,
                    ],
                    [
                        'nama_kelas' => $r['nama_kelas'],
                        'tingkat' => (string) ($r['tingkat']['tingkat'] ?? ''),
                        'tingkat_abjad' => $r['tingkat']['tabjad'] ?? null,
                        'jurusan_id' => $jurusanLocalId,
                        'wali_user_id_erapor' => $r['wali_kelas']['id_user'] ?? null,
                        'wali_nama' => $r['wali_kelas']['nama'] ?? null,
                        'wali_nip' => $r['wali_kelas']['nip'] ?? null,
                        'deleted_at' => null,
                    ]
                );
                $kelasMap[$r['id_kelas']] = $kelas->id;
                $summary['kelas']++;
            }

            // 5. /siswa (paginated, limit=100)
            $reportProgress(40, 'SISWA', 'Menyinkronkan data siswa aktif...');
            $seenEraporSiswaIds = [];
            $needsDetailSync = [];
            $page = 1;
            $totalPages = 1;

            do {
                $res = $this->client->get('/siswa', array_filter([
                    'page' => $page,
                    'limit' => 100,
                    'tahun' => $activeTahunEraporId,
                    'semester' => $activeSemesterEraporId,
                ]));

                $totalPages = (int) ($res['meta']['totalPages'] ?? 1);

                foreach ($res['data'] ?? [] as $row) {
                    $eraporId = (int) $row['id_siswa'];
                    $seenEraporSiswaIds[] = $eraporId;

                    $existing = Siswa::withTrashed()->where('erapor_siswa_id', $eraporId)->first();
                    $isNew = $existing === null;

                    $jurusanLocalId = isset($row['jurusan']['id_jurusan'])
                        ? ($jurusanMap[$row['jurusan']['id_jurusan']] ?? null)
                        : null;

                    $siswa = Siswa::withTrashed()->updateOrCreate(
                        ['erapor_siswa_id' => $eraporId],
                        [
                            'nis' => $row['nis'] ?? null,
                            'nisn' => $row['nisn'] ?? null,
                            'nik' => $row['nik'] ?? null,
                            'nama' => $row['nama_siswa'] ?? 'Tanpa Nama',
                            'jenis_kelamin' => $row['jenis_kelamin'] ?? null,
                            'agama' => $row['agama'] ?? null,
                            'tempat_lahir' => $row['tempat_lahir'] ?? null,
                            'tanggal_lahir' => ! empty($row['tanggal_lahir']) ? $row['tanggal_lahir'] : null,
                            'kontak' => $row['kontak'] ?? null,
                            'alamat' => $row['alamat'] ?? null,
                            'jurusan_id' => $jurusanLocalId,
                            'foto_path' => $row['foto'] ?? null,
                            'status' => 'AKTIF',
                            'last_synced_at' => now(),
                            'deleted_at' => null,
                        ]
                    );

                    if ($isNew) {
                        $summary['siswa_baru']++;
                        $needsDetailSync[] = $siswa;
                    } else {
                        $summary['siswa_diperbarui']++;
                        if (! $siswa->orangTua()->exists()) {
                            $needsDetailSync[] = $siswa;
                        }
                    }

                    // Link active class in siswa_kelas
                    if (! empty($row['kelas_aktif']['id_kelas'])) {
                        $kelasLocalId = $kelasMap[$row['kelas_aktif']['id_kelas']] ?? null;
                        if ($kelasLocalId) {
                            SiswaKelas::updateOrCreate(
                                [
                                    'siswa_id' => $siswa->id,
                                    'tahun_id' => $tahunAktif->id,
                                    'semester_id' => $semesterAktif->id,
                                ],
                                ['kelas_id' => $kelasLocalId]
                            );
                        }
                    }

                    // Provision student account if not exists (FR-ACC-01)
                    if ($this->ensureSiswaAccount($siswa)) {
                        $summary['akun_dibuat']++;
                    }
                }

                $reportProgress(
                    min(75, 40 + (int) round(($page / max(1, $totalPages)) * 35)),
                    'SISWA',
                    "Menyinkronkan siswa halaman {$page} dari {$totalPages}..."
                );

                $page++;
            } while ($page <= $totalPages);

            // Detect missing previously active students -> mark TIDAK_AKTIF (NEVER delete! PRD §4.5)
            if (! empty($seenEraporSiswaIds)) {
                $missingCount = Siswa::whereNotNull('erapor_siswa_id')
                    ->where('status', 'AKTIF')
                    ->whereNotIn('erapor_siswa_id', $seenEraporSiswaIds)
                    ->update(['status' => 'TIDAK_AKTIF']);
                $summary['siswa_tidak_aktif'] = $missingCount;
            }

            // 6. /siswa/{id} for new students or students without orang_tua data
            if ($syncOrangTuaDetail) {
                $detailBatch = array_slice($needsDetailSync, 0, 500);
                $detailTotal = count($detailBatch);
                if ($detailTotal > 0) {
                    $reportProgress(78, 'ORANG_TUA', "Mengambil detail orang tua (0/{$detailTotal} siswa)...");
                }
                foreach ($detailBatch as $idx => $siswa) {
                    try {
                        $detailRes = $this->client->get('/siswa/' . $siswa->erapor_siswa_id);
                        $detail = $detailRes['data'] ?? [];
                        $this->upsertOrangTuaFromDetail($siswa, $detail);
                        $summary['orang_tua_disinkron']++;
                        if (($idx + 1) % 10 === 0 || ($idx + 1) === $detailTotal) {
                            $reportProgress(
                                78 + (int) round((($idx + 1) / $detailTotal) * 14),
                                'ORANG_TUA',
                                "Mengambil detail orang tua (" . ($idx + 1) . "/{$detailTotal} siswa)..."
                            );
                        }
                    } catch (Throwable) {
                        // Continue gracefully if individual student detail fails
                    }
                }
            }

            // 7. /guru to enrich wali_kontak & provision wali_kelas login accounts
            $reportProgress(94, 'GURU', 'Melengkapi kontak & akun wali kelas...');
            $waliUserIds = Kelas::whereNotNull('wali_user_id_erapor')
                ->pluck('wali_user_id_erapor')
                ->map(fn ($v) => (int) $v)
                ->unique()
                ->all();
            $guruById = [];

            try {
                $guruPage = 1;
                $guruTotalPages = 1;
                do {
                    $gRes = $this->client->get('/guru', ['page' => $guruPage, 'limit' => 100]);
                    $guruTotalPages = (int) ($gRes['meta']['totalPages'] ?? 1);
                    foreach ($gRes['data'] ?? [] as $guru) {
                        if (empty($guru['id_user'])) {
                            continue;
                        }
                        $guruId = (int) $guru['id_user'];
                        $guruById[$guruId] = $guru;

                        if (! empty($guru['kontak'])) {
                            $updated = Kelas::where('wali_user_id_erapor', $guruId)
                                ->update(['wali_kontak' => $guru['kontak']]);
                            if ($updated > 0) {
                                $summary['guru_kontak']++;
                            }
                        }

                        if (in_array($guruId, $waliUserIds, true)) {
                            if ($this->ensureWaliKelasAccount(
                                eraporUserId: $guruId,
                                nama: $guru['nama'] ?? 'Wali Kelas',
                                preferredUsername: $guru['username'] ?? null,
                                nip: $guru['nip'] ?? null,
                                kontak: $guru['kontak'] ?? null
                            )) {
                                $summary['akun_wali_kelas']++;
                            }
                        }
                    }
                    $guruPage++;
                } while ($guruPage <= $guruTotalPages);
            } catch (Throwable) {
                // Optional enrichment step
            }

            // Fallback: provision wali_kelas accounts for any rombel wali not returned in /guru
            $rombelWalis = Kelas::whereNotNull('wali_user_id_erapor')
                ->select('wali_user_id_erapor', 'wali_nama', 'wali_nip', 'wali_kontak')
                ->get()
                ->unique('wali_user_id_erapor');

            foreach ($rombelWalis as $rw) {
                $wid = (int) $rw->wali_user_id_erapor;
                if (isset($guruById[$wid])) {
                    continue;
                }
                if ($this->ensureWaliKelasAccount(
                    eraporUserId: $wid,
                    nama: $rw->wali_nama ?? 'Wali Kelas',
                    preferredUsername: null,
                    nip: $rw->wali_nip,
                    kontak: $rw->wali_kontak
                )) {
                    $summary['akun_wali_kelas']++;
                }
            }

            $summary['persen'] = 100;
            $summary['tahap'] = 'SELESAI';
            $summary['pesan'] = 'Sinkronisasi E-Rapor selesai.';

            $log->update([
                'selesai' => now(),
                'ringkasan_json' => $summary,
                'status' => 'BERHASIL',
            ]);

            $this->audit->log('ERAPOR_SYNC', 'sync_log', $log->id, null, $summary, $userId);

            return $log->fresh();
        } catch (Throwable $e) {
            $log->update([
                'selesai' => now(),
                'ringkasan_json' => $summary,
                'status' => 'GAGAL',
                'error' => $e->getMessage(),
            ]);

            $this->notifikasi->notifyRole(
                'admin',
                'Sinkronisasi E-Rapor Gagal',
                'Sinkronisasi data dari E-Rapor gagal: ' . $e->getMessage(),
                null,
                ['sync_log_id' => $log->id]
            );

            $this->audit->log('ERAPOR_SYNC_GAGAL', 'sync_log', $log->id, null, ['error' => $e->getMessage()], $userId);

            return $log->fresh();
        }
    }

    private function upsertOrangTuaFromDetail(Siswa $siswa, array $detail): void
    {
        $ortu = $detail['orang_tua'] ?? [];
        $entries = [
            'AYAH' => $ortu['ayah'] ?? null,
            'IBU' => $ortu['ibu'] ?? null,
            'WALI' => $ortu['wali'] ?? ($detail['wali'] ?? null),
        ];

        $cleanVal = static function (mixed $v): ?string {
            $s = trim((string) ($v ?? ''));
            return ($s === '' || $s === '0' || $s === '-') ? null : $s;
        };

        foreach ($entries as $hubungan => $info) {
            $nama = is_array($info) ? $cleanVal($info['nama'] ?? null) : null;
            if (! $nama) {
                continue;
            }
            $kontak = $cleanVal($info['kontak'] ?? null);
            $kodeKeluarga = $kontak ? preg_replace('/[^0-9]/', '', $kontak) : null;
            if ($kodeKeluarga && strlen($kodeKeluarga) < 8) {
                $kodeKeluarga = null;
            }

            OrangTua::updateOrCreate(
                ['siswa_id' => $siswa->id, 'hubungan' => $hubungan],
                [
                    'nama' => $nama,
                    'nik' => $cleanVal($info['nik'] ?? null),
                    'tahun_lahir' => $cleanVal($info['tahun_lahir'] ?? null),
                    'pendidikan' => $cleanVal($info['pendidikan'] ?? null),
                    'pekerjaan' => $cleanVal($info['pekerjaan'] ?? null),
                    'kontak' => $kontak,
                    'kode_keluarga' => $kodeKeluarga,
                ]
            );

            // Auto-create/link orang_tua user account keyed by phone (FR-ACC-02: supports siblings!)
            if ($kodeKeluarga) {
                $username = 'ortu_' . $kodeKeluarga;
                $parentUser = User::firstOrCreate(
                    ['username' => $username],
                    [
                        'name' => $nama,
                        'password' => Hash::make(substr($kodeKeluarga, -6)),
                        'is_active' => true,
                        'must_change_password' => true,
                        'kontak' => $kontak,
                    ]
                );
                if (! $parentUser->hasRole('orang_tua')) {
                    $parentUser->assignRole('orang_tua');
                }
                $parentUser->anak()->syncWithoutDetaching([$siswa->id => ['hubungan' => $hubungan]]);
            }
        }
    }

    private function ensureSiswaAccount(Siswa $siswa): bool
    {
        $username = $siswa->nis ?: ('siswa_' . $siswa->erapor_siswa_id);
        if (User::where('siswa_id', $siswa->id)->orWhere('username', $username)->exists()) {
            return false;
        }

        $user = User::create([
            'name' => $siswa->nama,
            'username' => $username,
            'password' => Hash::make($siswa->nis ?: Str::random(8)),
            'is_active' => true,
            'must_change_password' => true,
            'siswa_id' => $siswa->id,
            'kontak' => $siswa->kontak,
        ]);
        $user->assignRole('siswa');

        return true;
    }

    private function ensureWaliKelasAccount(
        int $eraporUserId,
        string $nama,
        ?string $preferredUsername = null,
        ?string $nip = null,
        ?string $kontak = null
    ): bool {
        $existing = User::where('erapor_user_id', $eraporUserId)->first();
        if ($existing) {
            if (! $existing->hasRole('wali_kelas') && ! $existing->hasAnyRole(['admin', 'bendahara', 'kepala_sekolah', 'waka_kesiswaan'])) {
                $existing->assignRole('wali_kelas');
            }
            if ($kontak && ! $existing->kontak) {
                $existing->update(['kontak' => $kontak]);
            }

            return false;
        }

        $baseUsername = trim((string) $preferredUsername) ?: ('wali_' . ($nip ? preg_replace('/[^a-zA-Z0-9_]/', '', $nip) : $eraporUserId));
        $username = $baseUsername;
        if (User::where('username', $username)->exists()) {
            $username = $baseUsername . '_' . $eraporUserId;
        }

        $digits = $kontak ? preg_replace('/[^0-9]/', '', $kontak) : '';
        $initialPassword = strlen($digits) >= 6
            ? substr($digits, -6)
            : ($nip && strlen($nip) >= 6 ? $nip : 'Smkan@2026!');

        $user = User::create([
            'name' => $nama,
            'username' => $username,
            'password' => Hash::make($initialPassword),
            'is_active' => true,
            'must_change_password' => true,
            'erapor_user_id' => $eraporUserId,
            'kontak' => $kontak,
        ]);
        $user->assignRole('wali_kelas');

        return true;
    }
}
