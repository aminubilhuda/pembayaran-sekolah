<?php

namespace Tests\Feature;

use App\Models\JenisTagihan;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\NotifikasiLog;
use App\Models\Pembayaran;
use App\Models\Pengaturan;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\SiswaKelas;
use App\Models\Tagihan;
use App\Models\TahunPelajaran;
use App\Models\User;
use App\Services\Pembayaran\PembayaranService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineSyncTest extends TestCase
{
    use RefreshDatabase;

    private TahunPelajaran $tahun;

    private Semester $semester;

    private Jurusan $jurusan;

    private Kelas $kelas;

    private Siswa $siswaSatu;

    private Siswa $siswaDua;

    private JenisTagihan $jenisSpp;

    private User $bendahara;

    private User $orangTua;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->tahun = TahunPelajaran::create(['erapor_id' => 10, 'label' => '2026/2027', 'is_aktif' => true]);
        $this->semester = Semester::create(['erapor_id' => 1, 'nama' => 'Ganjil', 'is_aktif' => true]);
        $this->jurusan = Jurusan::create(['erapor_id' => 1, 'kode' => 'TKJ', 'nama' => 'Teknik Komputer dan Jaringan']);
        $this->kelas = Kelas::create([
            'erapor_kelas_id' => 20,
            'nama_kelas' => 'XI TKJ 1',
            'tingkat' => '11',
            'tingkat_abjad' => 'XI',
            'jurusan_id' => $this->jurusan->id,
            'tahun_id' => $this->tahun->id,
            'semester_id' => $this->semester->id,
        ]);

        $this->siswaSatu = Siswa::create([
            'erapor_siswa_id' => 201,
            'nis' => '26101',
            'nama' => 'Budi Santoso',
            'jurusan_id' => $this->jurusan->id,
            'status' => 'AKTIF',
        ]);

        $this->siswaDua = Siswa::create([
            'erapor_siswa_id' => 202,
            'nis' => '26102',
            'nama' => 'Citra Dewi',
            'jurusan_id' => $this->jurusan->id,
            'status' => 'AKTIF',
        ]);

        SiswaKelas::create([
            'siswa_id' => $this->siswaSatu->id,
            'kelas_id' => $this->kelas->id,
            'tahun_id' => $this->tahun->id,
            'semester_id' => $this->semester->id,
        ]);

        $this->jenisSpp = JenisTagihan::create([
            'kode' => 'SPP',
            'nama' => 'SPP Bulanan',
            'kategori' => 'RUTIN_BULANAN',
            'berulang' => true,
            'aktif' => true,
        ]);

        $this->bendahara = User::create([
            'name' => 'Bendahara Offline',
            'username' => 'bendahara_off',
            'email' => 'bendahara_off@smkan.local',
            'password' => Hash::make('secret123'),
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->bendahara->assignRole('bendahara');

        $this->orangTua = User::create([
            'name' => 'Wali Budi',
            'username' => 'wali_budi',
            'email' => 'wali_budi@smkan.local',
            'password' => Hash::make('secret123'),
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $this->orangTua->assignRole('orang_tua');
        $this->orangTua->anak()->attach($this->siswaSatu->id, ['hubungan' => 'AYAH']);
    }

    private function createTagihan(Siswa $siswa, int $nominal = 150000, string $keterangan = 'SPP Juli 2026'): Tagihan
    {
        return Tagihan::create([
            'siswa_id' => $siswa->id,
            'jenis_tagihan_id' => $this->jenisSpp->id,
            'tahun_id' => $this->tahun->id,
            'bulan_ke' => 1,
            'keterangan' => $keterangan,
            'nominal_awal' => $nominal,
            'potongan' => 0,
            'nominal_tagihan' => $nominal,
            'terbayar' => 0,
            'sisa' => $nominal,
            'jatuh_tempo' => now()->addDays(5)->toDateString(),
            'status' => 'BELUM_BAYAR',
            'unique_key' => "SPP-{$siswa->id}-{$keterangan}-" . Str::random(6),
        ]);
    }

    public function test_offline_ping_returns_fresh_csrf_and_user_identity(): void
    {
        $this->get('/api/offline/ping')->assertRedirect('/login');

        $response = $this->actingAs($this->bendahara)->getJson('/api/offline/ping');

        $response->assertOk()
            ->assertJson([
                'authenticated' => true,
                'user_id' => $this->bendahara->id,
                'username' => 'bendahara_off',
                'is_staff' => true,
            ])
            ->assertJsonStructure(['csrf_token', 'server_time']);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_offline_snapshot_enforces_strict_rbac(): void
    {
        $this->createTagihan($this->siswaSatu, 150000, 'SPP Juli Budi');
        $this->createTagihan($this->siswaDua, 150000, 'SPP Juli Citra');

        // Bendahara sees staff snapshot including all students & unpaid bills
        $staffRes = $this->actingAs($this->bendahara)->getJson('/api/offline/snapshot');
        $staffRes->assertOk()->assertJson(['scope' => 'staff']);
        $studentIds = collect($staffRes->json('students'))->pluck('id')->all();
        $this->assertContains($this->siswaSatu->id, $studentIds);
        $this->assertContains($this->siswaDua->id, $studentIds);

        // Orang tua only receives linked child (siswaSatu) and never siswaDua
        $portalRes = $this->actingAs($this->orangTua)->getJson('/api/offline/snapshot');
        $portalRes->assertOk()->assertJson(['scope' => 'portal']);
        $portalChildIds = collect($portalRes->json('children'))->pluck('id')->all();
        $this->assertSame([$this->siswaSatu->id], $portalChildIds);
        $this->assertArrayHasKey((string) $this->siswaSatu->id, $portalRes->json('tagihan_by_siswa'));
        $this->assertArrayNotHasKey((string) $this->siswaDua->id, $portalRes->json('tagihan_by_siswa'));
    }

    public function test_sync_offline_payment_is_strictly_idempotent_by_client_uuid(): void
    {
        $bill = $this->createTagihan($this->siswaSatu, 150000, 'SPP Agustus 2026');
        $uuid = (string) Str::uuid();

        $payload = [
            'client_uuid' => $uuid,
            'siswa_id' => $this->siswaSatu->id,
            'alokasi' => [
                ['tagihan_id' => $bill->id, 'nominal' => 150000],
            ],
            'uang_diterima' => 150000,
            'simpan_kelebihan_ke_saldo' => false,
            'paid_at_client' => now()->subMinutes(10)->toIso8601String(),
            'catatan' => 'Bayar SPP offline',
        ];

        $first = $this->actingAs($this->bendahara)->postJson('/pembayaran/sync-offline', $payload);
        $second = $this->actingAs($this->bendahara)->postJson('/pembayaran/sync-offline', $payload);

        $first->assertOk()->assertJson(['status' => 'BERHASIL', 'client_uuid' => $uuid]);
        $second->assertOk()->assertJson([
            'status' => 'BERHASIL',
            'client_uuid' => $uuid,
            'pembayaran_id' => $first->json('pembayaran_id'),
            'nomor_kuitansi' => $first->json('nomor_kuitansi'),
        ]);

        $this->assertSame(1, Pembayaran::where('client_uuid', $uuid)->count());

        $bill->refresh();
        $this->assertSame('LUNAS', $bill->status);
        $this->assertSame(0, (int) $bill->sisa);
        $this->assertSame(150000, (int) $bill->terbayar);
    }

    public function test_sync_offline_payment_preserves_paid_at_client_date_and_sets_synced_timestamp(): void
    {
        $bill = $this->createTagihan($this->siswaSatu, 150000, 'SPP September 2026');
        $yesterday = now()->subDay()->setTime(10, 15, 0);

        $res = $this->actingAs($this->bendahara)->postJson('/pembayaran/sync-offline', [
            'client_uuid' => (string) Str::uuid(),
            'siswa_id' => $this->siswaSatu->id,
            'alokasi' => [['tagihan_id' => $bill->id, 'nominal' => 150000]],
            'uang_diterima' => 150000,
            'simpan_kelebihan_ke_saldo' => false,
            'paid_at_client' => $yesterday->toIso8601String(),
            'catatan' => 'Transaksi kemarin saat mati lampu',
        ]);

        $res->assertOk()->assertJson(['status' => 'BERHASIL']);

        $pembayaran = Pembayaran::findOrFail($res->json('pembayaran_id'));
        $this->assertSame($yesterday->toDateString(), $pembayaran->tanggal->toDateString());
        $this->assertNotNull($pembayaran->synced_from_offline_at);

        // Future timestamp > 5 minutes must be flagged KONFLIK
        $billTwo = $this->createTagihan($this->siswaDua, 150000, 'SPP Oktober 2026');
        $futureRes = $this->actingAs($this->bendahara)->postJson('/pembayaran/sync-offline', [
            'client_uuid' => (string) Str::uuid(),
            'siswa_id' => $this->siswaDua->id,
            'alokasi' => [['tagihan_id' => $billTwo->id, 'nominal' => 150000]],
            'uang_diterima' => 150000,
            'paid_at_client' => now()->addHour()->toIso8601String(),
        ]);

        $futureRes->assertOk()->assertJson(['status' => 'KONFLIK']);
    }

    public function test_sync_offline_payment_detects_conflict_when_bill_already_paid_online(): void
    {
        $bill = $this->createTagihan($this->siswaSatu, 150000, 'SPP November 2026');

        // Cashier A pays online first
        app(PembayaranService::class)->create([
            'siswa_id' => $this->siswaSatu->id,
            'metode' => 'TUNAI',
            'alokasi' => [['tagihan_id' => $bill->id, 'nominal' => 150000]],
            'uang_diterima' => 150000,
            'langsung_setujui' => true,
        ], $this->bendahara->id);

        // Cashier B later syncs an offline receipt for the same already-paid bill
        $res = $this->actingAs($this->bendahara)->postJson('/pembayaran/sync-offline', [
            'client_uuid' => (string) Str::uuid(),
            'siswa_id' => $this->siswaSatu->id,
            'alokasi' => [['tagihan_id' => $bill->id, 'nominal' => 150000]],
            'uang_diterima' => 150000,
            'paid_at_client' => now()->subMinutes(5)->toIso8601String(),
        ]);

        $res->assertOk()->assertJson(['status' => 'KONFLIK']);
        $this->assertSame(1, Pembayaran::where('siswa_id', $this->siswaSatu->id)->count());
    }

    public function test_whatsapp_retry_command_processes_pending_and_failed_logs(): void
    {
        Pengaturan::setValue('wa_gateway_url', 'http://localhost:3999/send-wa');

        $pending = NotifikasiLog::create([
            'siswa_id' => $this->siswaSatu->id,
            'penerima_kontak' => '081234567890',
            'kanal' => 'WHATSAPP',
            'judul' => 'Pengingat 1',
            'pesan' => 'Tagihan SPP belum lunas.',
            'status' => 'PENDING',
        ]);

        $failed = NotifikasiLog::create([
            'siswa_id' => $this->siswaDua->id,
            'penerima_kontak' => '089876543210',
            'kanal' => 'WHATSAPP',
            'judul' => 'Pengingat 2',
            'pesan' => 'Tagihan DU belum lunas.',
            'status' => 'GAGAL',
            'error_message' => 'Connection timed out',
        ]);

        Http::fake([
            'http://localhost:3999/*' => Http::response(['ok' => true], 200),
        ]);

        $this->artisan('sipay:retry-wa')
            ->assertExitCode(0);

        $pending->refresh();
        $failed->refresh();

        $this->assertSame('TERKIRIM', $pending->status);
        $this->assertNotNull($pending->sent_at);
        $this->assertSame('TERKIRIM', $failed->status);
        $this->assertNull($failed->error_message);
        $this->assertNotNull($failed->sent_at);
    }
}
