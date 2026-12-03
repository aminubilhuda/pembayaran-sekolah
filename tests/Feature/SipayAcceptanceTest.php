<?php

namespace Tests\Feature;

use App\Models\JenisTagihan;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\Pembayaran;
use App\Models\RekeningSekolah;
use App\Models\SaldoMutasi;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\SiswaKelas;
use App\Models\Tagihan;
use App\Models\TahunPelajaran;
use App\Models\Tarif;
use App\Models\TarifRiwayat;
use App\Models\User;
use App\Services\Erapor\EraporSyncService;
use App\Services\Laporan\LaporanService;
use App\Services\Pembayaran\PembayaranService;
use App\Services\Saldo\SaldoService;
use App\Services\Tagihan\KeringananService;
use App\Services\Tagihan\TagihanGeneratorService;
use App\Services\Tarif\TarifResolverService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class SipayAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    private TahunPelajaran $tahun;

    private Semester $semGanjil;

    private Jurusan $jurusan;

    private Kelas $kelas;

    private Siswa $siswa;

    private JenisTagihan $jenisSpp;

    private JenisTagihan $jenisDu;

    private JenisTagihan $jenisLks;

    private User $admin;

    private User $bendahara;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->tahun = TahunPelajaran::create(['erapor_id' => 5, 'label' => '2026/2027', 'is_aktif' => true]);
        $this->semGanjil = Semester::create(['erapor_id' => 1, 'nama' => 'Ganjil', 'is_aktif' => true]);
        Semester::create(['erapor_id' => 2, 'nama' => 'Genap', 'is_aktif' => false]);

        $this->jurusan = Jurusan::create(['erapor_id' => 1, 'kode' => 'TKJ', 'nama' => 'Teknik Komputer dan Jaringan']);
        $this->kelas = Kelas::create([
            'erapor_kelas_id' => 12,
            'nama_kelas' => 'X TKJ 1',
            'tingkat' => '10',
            'tingkat_abjad' => 'X',
            'jurusan_id' => $this->jurusan->id,
            'tahun_id' => $this->tahun->id,
            'semester_id' => $this->semGanjil->id,
        ]);

        $this->siswa = Siswa::create([
            'erapor_siswa_id' => 101,
            'nis' => '26001',
            'nama' => 'Ahmad Fauzi',
            'jurusan_id' => $this->jurusan->id,
            'status' => 'AKTIF',
        ]);

        SiswaKelas::create([
            'siswa_id' => $this->siswa->id,
            'kelas_id' => $this->kelas->id,
            'tahun_id' => $this->tahun->id,
            'semester_id' => $this->semGanjil->id,
        ]);

        $this->jenisSpp = JenisTagihan::create(['kode' => 'SPP', 'nama' => 'SPP Bulanan', 'berulang' => true, 'is_aktif' => true]);
        $this->jenisDu = JenisTagihan::create(['kode' => 'DU', 'nama' => 'Daftar Ulang', 'berulang' => false, 'is_aktif' => true]);
        $this->jenisLks = JenisTagihan::create(['kode' => 'LKS', 'nama' => 'LKS', 'berulang' => false, 'is_aktif' => true]);

        $this->admin = User::create([
            'name' => 'Admin',
            'username' => 'admin_test',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        $this->admin->assignRole('admin');

        $this->bendahara = User::create([
            'name' => 'Bendahara',
            'username' => 'bendahara_test',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        $this->bendahara->assignRole('bendahara');
    }

    public function test_tarif_priority_snapshot_and_history(): void
    {
        Tarif::create(['jenis_tagihan_id' => $this->jenisSpp->id, 'tahun_id' => $this->tahun->id, 'scope' => 'DEFAULT', 'nominal' => 250000]);
        Tarif::create(['jenis_tagihan_id' => $this->jenisSpp->id, 'tahun_id' => $this->tahun->id, 'scope' => 'JURUSAN', 'jurusan_id' => $this->jurusan->id, 'nominal' => 300000]);
        $tarifKelas = Tarif::create(['jenis_tagihan_id' => $this->jenisSpp->id, 'tahun_id' => $this->tahun->id, 'scope' => 'KELAS', 'kelas_id' => $this->kelas->id, 'nominal' => 350000]);

        $resolver = app(TarifResolverService::class);
        $resolved = $resolver->resolveForSiswa($this->siswa, $this->jenisSpp->id, $this->tahun->id, $this->kelas);

        $this->assertEquals(350000, $resolved['nominal']);
        $this->assertEquals('KELAS', $resolved['scope']);

        $generator = app(TagihanGeneratorService::class);
        $generator->generate([
            'tahun_id' => $this->tahun->id,
            'jenis_tagihan_id' => $this->jenisSpp->id,
            'target_type' => 'SEMUA',
            'bulan_list' => [1],
        ], $this->admin->id);

        $bill = Tagihan::firstOrFail();
        $this->assertEquals(350000, $bill->nominal_awal);

        // Update tarif -> old bill remains 350000, history recorded
        $resolver->updateNominal($tarifKelas, 400000, 'Penyesuaian tahun berjalan', $this->admin->id);
        $this->assertEquals(350000, $bill->fresh()->nominal_awal);
        $this->assertDatabaseHas('tarif_riwayat', [
            'tarif_id' => $tarifKelas->id,
            'nilai_lama' => 350000,
            'nilai_baru' => 400000,
        ]);
        $this->assertEquals(1, TarifRiwayat::where('tarif_id', $tarifKelas->id)->count());
    }

    public function test_spp_12_months_due_date_and_idempotent_generate(): void
    {
        Tarif::create(['jenis_tagihan_id' => $this->jenisSpp->id, 'tahun_id' => $this->tahun->id, 'scope' => 'DEFAULT', 'nominal' => 300000]);

        $generator = app(TagihanGeneratorService::class);
        $b1 = $generator->generate([
            'tahun_id' => $this->tahun->id,
            'jenis_tagihan_id' => $this->jenisSpp->id,
            'target_type' => 'SEMUA',
            'bulan_list' => range(1, 12),
        ], $this->admin->id);

        $this->assertEquals(12, $b1->jumlah_dibuat);

        $first = Tagihan::where('bulan_ke', 1)->firstOrFail();
        $last = Tagihan::where('bulan_ke', 12)->firstOrFail();
        $this->assertEquals('SPP Juli 2026', $first->keterangan);
        $this->assertEquals('2026-07-10', $first->jatuh_tempo->toDateString());
        $this->assertEquals('SPP Juni 2027', $last->keterangan);
        $this->assertEquals('2027-06-10', $last->jatuh_tempo->toDateString());

        // Idempotent second run
        $b2 = $generator->generate([
            'tahun_id' => $this->tahun->id,
            'jenis_tagihan_id' => $this->jenisSpp->id,
            'target_type' => 'SEMUA',
            'bulan_list' => range(1, 12),
        ], $this->admin->id);

        $this->assertEquals(0, $b2->jumlah_dibuat);
        $this->assertEquals(12, $b2->jumlah_dilewati);
        $this->assertEquals(12, Tagihan::count());
    }

    public function test_combined_partial_overpayment_saldo_and_refund(): void
    {
        Tarif::create(['jenis_tagihan_id' => $this->jenisSpp->id, 'tahun_id' => $this->tahun->id, 'scope' => 'DEFAULT', 'nominal' => 300000]);
        Tarif::create(['jenis_tagihan_id' => $this->jenisDu->id, 'tahun_id' => $this->tahun->id, 'scope' => 'DEFAULT', 'nominal' => 500000]);
        Tarif::create(['jenis_tagihan_id' => $this->jenisLks->id, 'tahun_id' => $this->tahun->id, 'scope' => 'DEFAULT', 'nominal' => 150000]);

        $gen = app(TagihanGeneratorService::class);
        $gen->generate(['tahun_id' => $this->tahun->id, 'jenis_tagihan_id' => $this->jenisSpp->id, 'target_type' => 'SEMUA', 'bulan_list' => [1, 2, 3]], $this->bendahara->id);
        $gen->generate(['tahun_id' => $this->tahun->id, 'jenis_tagihan_id' => $this->jenisDu->id, 'target_type' => 'SEMUA', 'keterangan' => 'DU 2026'], $this->bendahara->id);
        $gen->generate(['tahun_id' => $this->tahun->id, 'jenis_tagihan_id' => $this->jenisLks->id, 'target_type' => 'SEMUA', 'keterangan' => 'LKS 2026'], $this->bendahara->id);

        $spp1 = Tagihan::where('bulan_ke', 1)->firstOrFail();
        $spp2 = Tagihan::where('bulan_ke', 2)->firstOrFail();
        $spp3 = Tagihan::where('bulan_ke', 3)->firstOrFail();
        $du = Tagihan::where('jenis_tagihan_id', $this->jenisDu->id)->firstOrFail();
        $lks = Tagihan::where('jenis_tagihan_id', $this->jenisLks->id)->firstOrFail();

        $payService = app(PembayaranService::class);

        // Partial Rp 100.000 on SPP1 (300.000) -> SEBAGIAN, sisa 200.000
        $p1 = $payService->create([
            'siswa_id' => $this->siswa->id,
            'metode' => 'TUNAI',
            'alokasi' => [['tagihan_id' => $spp1->id, 'nominal' => 100000]],
            'uang_diterima' => 100000,
        ], $this->bendahara->id);

        $this->assertEquals('SEBAGIAN', $spp1->fresh()->status);
        $this->assertEquals(200000, $spp1->fresh()->sisa);

        // Combined 5 items (remaining spp1=200k + spp2=300k + spp3=300k + du=500k + lks=150k = 1.450.000)
        // Pay 1.550.000 with simpan_kelebihan_ke_saldo = true -> saldo becomes 100.000
        $p2 = $payService->create([
            'siswa_id' => $this->siswa->id,
            'metode' => 'TUNAI',
            'alokasi' => [
                ['tagihan_id' => $spp1->id, 'nominal' => 200000],
                ['tagihan_id' => $spp2->id, 'nominal' => 300000],
                ['tagihan_id' => $spp3->id, 'nominal' => 300000],
                ['tagihan_id' => $du->id, 'nominal' => 500000],
                ['tagihan_id' => $lks->id, 'nominal' => 150000],
            ],
            'uang_diterima' => 1550000,
            'simpan_kelebihan_ke_saldo' => true,
        ], $this->bendahara->id);

        $this->assertEquals(5, $p2->alokasi()->count());
        $this->assertEquals('LUNAS', $du->fresh()->status);
        $this->assertEquals(100000, app(SaldoService::class)->getSaldo($this->siswa->id));

        // Refund Rp 40.000 -> saldo becomes 60.000, mutasi REFUND recorded
        app(SaldoService::class)->refund($this->siswa->id, 40000, 'TUNAI', 'Refund sebagian', null, $this->bendahara->id);
        $this->assertEquals(60000, app(SaldoService::class)->getSaldo($this->siswa->id));
        $this->assertEquals(1, SaldoMutasi::where('siswa_id', $this->siswa->id)->where('tipe', 'REFUND')->count());

        // Void p1 -> spp1 goes back
        $payService->voidPayment($p1, 'Salah input', $this->bendahara->id);
        $this->assertEquals('VOID', $p1->fresh()->status);
        $this->assertEquals('SEBAGIAN', $spp1->fresh()->status);
        $this->assertEquals(100000, $spp1->fresh()->sisa);

        // Daily report excludes VOID receipts (only p2 counts)
        $report = app(LaporanService::class)->buildReport('harian', ['tanggal' => now()->toDateString()]);
        $this->assertEquals(1, $report['summary']['jumlah_transaksi']);
        $this->assertEquals(1550000, $report['summary']['total_diterima']);
    }

    public function test_gratis_potongan_and_discount_after_payment_credits_saldo(): void
    {
        Tarif::create(['jenis_tagihan_id' => $this->jenisSpp->id, 'tahun_id' => $this->tahun->id, 'scope' => 'DEFAULT', 'nominal' => 300000]);
        app(TagihanGeneratorService::class)->generate([
            'tahun_id' => $this->tahun->id,
            'jenis_tagihan_id' => $this->jenisSpp->id,
            'target_type' => 'SEMUA',
            'bulan_list' => [1, 2],
        ], $this->bendahara->id);

        $b1 = Tagihan::where('bulan_ke', 1)->firstOrFail();
        $b2 = Tagihan::where('bulan_ke', 2)->firstOrFail();

        $keringanan = app(KeringananService::class);

        // Gratis on b1
        $keringanan->apply($b1, true, 0, 'Yatim', $this->bendahara->id);
        $this->assertEquals(0, $b1->fresh()->nominal_tagihan);
        $this->assertEquals('GRATIS', $b1->fresh()->status);
        $this->assertEquals(300000, $b1->fresh()->nominal_awal);

        // Potongan > nominal rejected
        $this->expectException(InvalidArgumentException::class);
        $keringanan->apply($b2, false, 350000, null, $this->bendahara->id);
    }

    public function test_discount_after_full_payment_credits_surplus_to_saldo(): void
    {
        Tarif::create(['jenis_tagihan_id' => $this->jenisSpp->id, 'tahun_id' => $this->tahun->id, 'scope' => 'DEFAULT', 'nominal' => 300000]);
        app(TagihanGeneratorService::class)->generate([
            'tahun_id' => $this->tahun->id,
            'jenis_tagihan_id' => $this->jenisSpp->id,
            'target_type' => 'SEMUA',
            'bulan_list' => [1],
        ], $this->bendahara->id);

        $bill = Tagihan::firstOrFail();
        app(PembayaranService::class)->create([
            'siswa_id' => $this->siswa->id,
            'metode' => 'TUNAI',
            'alokasi' => [['tagihan_id' => $bill->id, 'nominal' => 300000]],
            'uang_diterima' => 300000,
        ], $this->bendahara->id);

        // Apply Rp 100.000 discount after already paid Rp 300.000 -> Rp 100.000 goes to saldo
        $res = app(KeringananService::class)->apply($bill->fresh(), false, 100000, 'Koreksi keringanan', $this->bendahara->id);
        $this->assertEquals(100000, $res['selisih_ke_saldo']);
        $this->assertEquals(100000, app(SaldoService::class)->getSaldo($this->siswa->id));
        $this->assertEquals('LUNAS', $bill->fresh()->status);
    }

    public function test_transfer_requires_bukti_and_rejected_transfer_keeps_bill_unpaid(): void
    {
        $rek = RekeningSekolah::create(['bank' => 'BSI', 'no_rekening' => '12345', 'atas_nama' => 'SMKAN', 'is_aktif' => true]);
        Tarif::create(['jenis_tagihan_id' => $this->jenisSpp->id, 'tahun_id' => $this->tahun->id, 'scope' => 'DEFAULT', 'nominal' => 300000]);
        app(TagihanGeneratorService::class)->generate([
            'tahun_id' => $this->tahun->id,
            'jenis_tagihan_id' => $this->jenisSpp->id,
            'target_type' => 'SEMUA',
            'bulan_list' => [1],
        ], $this->bendahara->id);

        $bill = Tagihan::firstOrFail();
        $payService = app(PembayaranService::class);

        $caught = false;
        try {
            $payService->create([
                'siswa_id' => $this->siswa->id,
                'metode' => 'TRANSFER',
                'alokasi' => [['tagihan_id' => $bill->id, 'nominal' => 300000]],
                'rekening_id' => $rek->id,
            ]);
        } catch (InvalidArgumentException) {
            $caught = true;
        }
        $this->assertTrue($caught);

        $pending = $payService->create([
            'siswa_id' => $this->siswa->id,
            'metode' => 'TRANSFER',
            'alokasi' => [['tagihan_id' => $bill->id, 'nominal' => 300000]],
            'rekening_id' => $rek->id,
            'bukti_path' => 'bukti/test.png',
            'langsung_setujui' => false,
        ], $this->bendahara->id);

        $this->assertEquals('MENUNGGU_VERIFIKASI', $pending->status);
        $this->assertEquals('BELUM_BAYAR', $bill->fresh()->status);

        $payService->rejectTransfer($pending, 'Mutasi tidak ditemukan', $this->bendahara->id);
        $this->assertEquals('DITOLAK', $pending->fresh()->status);
        $this->assertEquals('BELUM_BAYAR', $bill->fresh()->status);
        $this->assertEquals(300000, $bill->fresh()->sisa);
    }

    public function test_erapor_sync_idempotent_and_missing_student_retained_as_tidak_aktif(): void
    {
        config(['sipay.erapor.url' => 'https://erapor.test/api/v1', 'sipay.erapor.api_key' => 'test-key']);

        Http::fake([
            'https://erapor.test/api/v1/periode' => Http::response([
                'success' => true,
                'data' => [
                    'periode_aktif' => ['id_tahun' => 5, 'id_semester' => 1],
                    'tahun_pelajaran' => [['id_tahun_pelajaran' => 5, 'tahun_pelajaran' => '2026/2027', 'is_aktif' => true]],
                    'semester' => [['id_semester' => 1, 'nama_semester' => 'Ganjil', 'is_aktif' => true]],
                ],
            ]),
            'https://erapor.test/api/v1/sekolah' => Http::response([
                'success' => true,
                'data' => ['id_sekolah' => 1, 'npsn' => '20505024', 'nama_sekolah' => 'SMK Abdi Negara Tuban'],
            ]),
            'https://erapor.test/api/v1/jurusan' => Http::response([
                'success' => true,
                'data' => [['id_jurusan' => 1, 'nama_jurusan' => 'Teknik Komputer dan Jaringan']],
            ]),
            'https://erapor.test/api/v1/rombel*' => Http::response([
                'success' => true,
                'data' => [[
                    'id_kelas' => 12,
                    'nama_kelas' => 'X TKJ 1',
                    'tingkat' => ['id_tingkat' => 1, 'tingkat' => '10', 'tabjad' => 'X'],
                    'jurusan' => ['id_jurusan' => 1, 'nama_jurusan' => 'Teknik Komputer dan Jaringan'],
                    'wali_kelas' => ['id_user' => 15, 'nama' => 'Budi Santoso, S.Pd', 'nip' => '1985'],
                ]],
            ]),
            'https://erapor.test/api/v1/siswa?*' => Http::sequence()
                ->push([
                    'success' => true,
                    'data' => [
                        ['id_siswa' => 101, 'nama_siswa' => 'Ahmad Fauzi', 'nis' => '26001', 'jurusan' => ['id_jurusan' => 1], 'kelas_aktif' => ['id_kelas' => 12]],
                        ['id_siswa' => 202, 'nama_siswa' => 'Siswa Lulus Nanti', 'nis' => '23999', 'jurusan' => ['id_jurusan' => 1], 'kelas_aktif' => ['id_kelas' => 12]],
                    ],
                    'meta' => ['page' => 1, 'totalPages' => 1],
                ])
                ->push([
                    'success' => true,
                    'data' => [
                        ['id_siswa' => 101, 'nama_siswa' => 'Ahmad Fauzi', 'nis' => '26001', 'jurusan' => ['id_jurusan' => 1], 'kelas_aktif' => ['id_kelas' => 12]],
                    ],
                    'meta' => ['page' => 1, 'totalPages' => 1],
                ])
                ->push([
                    'success' => true,
                    'data' => [
                        ['id_siswa' => 101, 'nama_siswa' => 'Ahmad Fauzi', 'nis' => '26001', 'jurusan' => ['id_jurusan' => 1], 'kelas_aktif' => ['id_kelas' => 12]],
                    ],
                    'meta' => ['page' => 1, 'totalPages' => 1],
                ]),
            'https://erapor.test/api/v1/siswa/*' => Http::response([
                'success' => true,
                'data' => ['id_siswa' => 101, 'orang_tua' => []],
            ]),
            'https://erapor.test/api/v1/guru*' => Http::response([
                'success' => true,
                'data' => [[
                    'id_user' => 15,
                    'username' => 'budi',
                    'nama' => 'Budi Santoso, S.Pd',
                    'nip' => '1985',
                    'kontak' => '081234567890',
                ]],
                'meta' => ['totalPages' => 1],
            ]),
        ]);

        $sync = app(EraporSyncService::class);
        $log1 = $sync->syncAll('MANUAL', $this->admin->id, false);
        $this->assertEquals('BERHASIL', $log1->status, (string) $log1->error);
        $this->assertEquals(2, Siswa::count());

        $waliUser = User::where('erapor_user_id', 15)->first();
        $this->assertNotNull($waliUser);
        $this->assertEquals('budi', $waliUser->username);
        $this->assertTrue($waliUser->hasRole('wali_kelas'));

        // Second sync omits id_siswa 202 -> retained locally and marked TIDAK_AKTIF
        $log2 = $sync->syncAll('MANUAL', $this->admin->id, false);
        $this->assertEquals('BERHASIL', $log2->status);
        $this->assertEquals(2, Siswa::count());
        $this->assertEquals('TIDAK_AKTIF', Siswa::where('erapor_siswa_id', 202)->firstOrFail()->status);

        // Verify HTTP controller endpoints POST /pengaturan/erapor/sync & GET /pengaturan/erapor/sync-status
        $this->actingAs($this->admin)
            ->postJson('/pengaturan/erapor/sync')
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => 'BERHASIL']);

        $this->actingAs($this->admin)
            ->getJson('/pengaturan/erapor/sync-status')
            ->assertOk()
            ->assertJson(['status' => 'BERHASIL']);
    }

    public function test_rbac_portal_row_level_isolation_and_bendahara_tarif_guard(): void
    {
        $siswaLain = Siswa::create([
            'erapor_siswa_id' => 999,
            'nis' => '26999',
            'nama' => 'Siswa Lain',
            'jurusan_id' => $this->jurusan->id,
            'status' => 'AKTIF',
        ]);

        $ortu = User::create([
            'name' => 'Ortu Ahmad',
            'username' => 'ortu_test',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        $ortu->assignRole('orang_tua');
        $ortu->anak()->attach($this->siswa->id, ['hubungan' => 'AYAH']);

        // Orang tua cannot access another student's URL
        $this->actingAs($ortu)->get("/siswa/{$siswaLain->id}")->assertForbidden();
        $this->actingAs($ortu)->get("/portal?siswa_id={$this->siswa->id}")->assertOk();

        // Bendahara cannot mutate master tarif (Admin only)
        $this->actingAs($this->bendahara)->post('/tarif', [
            'jenis_tagihan_id' => $this->jenisSpp->id,
            'tahun_id' => $this->tahun->id,
            'scope' => 'DEFAULT',
            'nominal' => 999999,
        ])->assertForbidden();
    }

    public function test_cancel_batch_allows_regeneration_and_skips_paid_bills(): void
    {
        $tarif = Tarif::create(['jenis_tagihan_id' => $this->jenisSpp->id, 'tahun_id' => $this->tahun->id, 'scope' => 'DEFAULT', 'nominal' => 250000]);

        $gen = app(TagihanGeneratorService::class);
        $batch = $gen->generate([
            'tahun_id' => $this->tahun->id,
            'jenis_tagihan_id' => $this->jenisSpp->id,
            'target_type' => 'SEMUA',
            'bulan_list' => [1, 2],
        ], $this->bendahara->id);

        // Pay month 1 partially
        $bill1 = Tagihan::where('bulan_ke', 1)->firstOrFail();
        app(PembayaranService::class)->create([
            'siswa_id' => $this->siswa->id,
            'metode' => 'TUNAI',
            'alokasi' => [['tagihan_id' => $bill1->id, 'nominal' => 50000]],
            'uang_diterima' => 50000,
        ], $this->bendahara->id);

        // Cancel batch -> month 2 (unpaid) cancelled, month 1 (paid) skipped
        $this->actingAs($this->bendahara)->post("/tagihan/batch/{$batch->id}/batal", [
            'alasan' => 'Salah generate nominal',
        ])->assertRedirect();

        $this->assertEquals('SEBAGIAN', $bill1->fresh()->status);
        $bill2Cancelled = Tagihan::where('bulan_ke', 2)->where('status', 'DIBATALKAN')->first();
        $this->assertNotNull($bill2Cancelled);

        // Fix tarif to 300.000 and re-generate months 1 & 2 -> month 2 can now be generated fresh!
        app(TarifResolverService::class)->updateNominal($tarif, 300000, 'Koreksi', $this->admin->id);
        $batch2 = $gen->generate([
            'tahun_id' => $this->tahun->id,
            'jenis_tagihan_id' => $this->jenisSpp->id,
            'target_type' => 'SEMUA',
            'bulan_list' => [1, 2],
        ], $this->bendahara->id);

        $this->assertEquals(1, $batch2->jumlah_dibuat);
        $this->assertEquals(1, $batch2->jumlah_dilewati);
        $newBill2 = Tagihan::where('bulan_ke', 2)->where('status', 'BELUM_BAYAR')->firstOrFail();
        $this->assertEquals(300000, $newBill2->nominal_awal);
    }
}
