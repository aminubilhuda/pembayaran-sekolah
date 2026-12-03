<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import { statusBadgeClass } from '@/utils/format';
import { useAuth } from '@/composables/useAuth';
import { RefreshCw, Database, Download, RotateCcw, Plus, KeyRound, Loader2, CheckCircle2, AlertCircle } from 'lucide-vue-next';

const props = defineProps<{
    sekolah: {
        nama_sekolah: string;
        npsn: string | null;
        kepala_sekolah_nama: string | null;
        kop_surat: string | null;
        footer_laporan: string | null;
        synced_at: string | null;
    } | null;
    tahunList: Array<{ id: number; label: string; is_aktif: boolean; is_ditutup: boolean }>;
    rekeningList: Array<{ id: number; bank: string; no_rekening: string; atas_nama: string; is_aktif: boolean; is_default: boolean }>;
    kuitansi: {
        format_nomor: string;
        ukuran_kertas: string;
        footer: string | null;
        nama_penandatangan: string | null;
        jabatan_penandatangan: string | null;
        opsi_json: Record<string, any>;
    };
    erapor: { url: string; api_key_masked: string; has_key: boolean; schedule: string };
    policy: {
        spp_due_day: number;
        auto_deduct_saldo: boolean;
        allow_partial_payment: boolean;
        kartu_ujian_tunggakan_bulan_flag: number;
        wa_gateway_url: string;
        wa_gateway_token_masked: string;
        backup_schedule: string;
        backup_retention_count: number;
    };
    syncLogs: Array<{ id: number; pemicu: string; user: string; mulai: string; status: string; ringkasan: Record<string, any> | null; error: string | null }>;
    aturanPengingat: Array<{ id: number; nama: string; offset_hari: number; kanal: string; template_pesan: string; is_aktif: boolean }>;
    backupLogs: Array<{ id: number; tipe: string; file_path: string | null; ukuran_kb: number; checksum: string | null; status: string; pembuat: string; catatan: string | null; waktu: string }>;
    users: Array<{ id: number; name: string; username: string; email: string | null; role: string; erapor_user_id: number | null; kelas_diampu: string[]; is_active: boolean; last_login_at: string | null }>;
    roles: string[];
    waliKelasOptions: Array<{ erapor_user_id: number; nama: string; kelas: string }>;
}>();

const { can } = useAuth();
const activeTab = ref<'erapor' | 'kebijakan' | 'rekening_kuitansi' | 'pengguna' | 'backup'>('erapor');
const testResult = ref<{ ok: boolean; message: string } | null>(null);
const isTesting = ref(false);
const isSyncing = ref(false);
const isBackingUp = ref(false);
const syncElapsed = ref(0);
const syncProgress = ref<{
    status: string;
    persen: number;
    pesan: string;
    tahap?: string;
    ringkasan?: Record<string, any> | null;
    error?: string | null;
} | null>(null);

let syncPollTimer: ReturnType<typeof setInterval> | null = null;
let syncClockTimer: ReturnType<typeof setInterval> | null = null;

const stopSyncTimers = () => {
    if (syncPollTimer) {
        clearInterval(syncPollTimer);
        syncPollTimer = null;
    }
    if (syncClockTimer) {
        clearInterval(syncClockTimer);
        syncClockTimer = null;
    }
};

onUnmounted(() => {
    stopSyncTimers();
});

const eraporForm = useForm({
    erapor_api_url: props.erapor.url,
    erapor_api_key: '',
    erapor_sync_schedule: props.erapor.schedule,
});

const policyForm = useForm({
    spp_due_day: props.policy.spp_due_day,
    auto_deduct_saldo: props.policy.auto_deduct_saldo,
    allow_partial_payment: props.policy.allow_partial_payment,
    kartu_ujian_tunggakan_bulan_flag: props.policy.kartu_ujian_tunggakan_bulan_flag,
    wa_gateway_url: props.policy.wa_gateway_url,
    wa_gateway_token: '',
    backup_retention_count: props.policy.backup_retention_count,
});

const sekolahForm = useForm({
    kop_surat: props.sekolah?.kop_surat ?? '',
    footer_laporan: props.sekolah?.footer_laporan ?? '',
});

const rekeningForm = useForm({
    bank: '',
    no_rekening: '',
    atas_nama: '',
    is_default: false,
});

const kuitansiForm = useForm({
    format_nomor: props.kuitansi.format_nomor,
    ukuran_kertas: props.kuitansi.ukuran_kertas,
    footer: props.kuitansi.footer ?? '',
    nama_penandatangan: props.kuitansi.nama_penandatangan ?? '',
    jabatan_penandatangan: props.kuitansi.jabatan_penandatangan ?? '',
    opsi_json: props.kuitansi.opsi_json ?? {},
});

const userForm = useForm({
    name: '',
    username: '',
    email: '',
    role: 'bendahara',
    password: '',
    erapor_user_id: '' as number | string,
});

const testEraporConnection = async () => {
    testResult.value = null;
    isTesting.value = true;
    try {
        const res = await axios.post('/pengaturan/erapor/tes');
        testResult.value = res.data;
    } catch (e: any) {
        testResult.value = e.response?.data ?? { ok: false, message: 'Gagal terhubung ke E-Rapor.' };
    } finally {
        isTesting.value = false;
    }
};

const activeSyncLogId = ref<number | null>(null);

const startSyncPolling = (logId?: number | null) => {
    stopSyncTimers();
    if (logId) activeSyncLogId.value = logId;

    syncClockTimer = setInterval(() => {
        syncElapsed.value += 1;
    }, 1000);

    syncPollTimer = setInterval(async () => {
        try {
            const params = activeSyncLogId.value ? { id: activeSyncLogId.value } : {};
            const res = await axios.get('/pengaturan/erapor/sync-status', { params });
            const st = res.data?.status;
            const ring = res.data?.ringkasan ?? null;

            if (st === 'BERJALAN') {
                syncProgress.value = {
                    status: 'BERJALAN',
                    persen: ring?.persen ?? 15,
                    tahap: ring?.tahap ?? 'PROSES',
                    pesan: ring?.pesan ?? 'Menyinkronkan data E-Rapor di latar belakang...',
                    ringkasan: ring,
                };
            } else if (st === 'BERHASIL') {
                syncProgress.value = {
                    status: 'BERHASIL',
                    persen: 100,
                    tahap: 'SELESAI',
                    pesan: ring?.pesan || 'Sinkronisasi E-Rapor berhasil diselesaikan.',
                    ringkasan: ring,
                };
                stopSyncTimers();
                isSyncing.value = false;
                activeSyncLogId.value = null;
                router.reload({ only: ['syncLogs', 'sekolah', 'tahunList', 'users'] });
            } else if (st === 'GAGAL') {
                syncProgress.value = {
                    status: 'GAGAL',
                    persen: 100,
                    tahap: 'GAGAL',
                    pesan: 'Sinkronisasi E-Rapor gagal dijalankan.',
                    error: res.data?.error || 'Terjadi kesalahan pada proses sinkronisasi.',
                    ringkasan: ring,
                };
                stopSyncTimers();
                isSyncing.value = false;
                activeSyncLogId.value = null;
                router.reload({ only: ['syncLogs'] });
            }
        } catch {
            // Abaikan timeout poll sementara
        }
    }, 1500);
};

onMounted(() => {
    const firstLog = props.syncLogs?.[0];
    if (firstLog && firstLog.status === 'BERJALAN') {
        isSyncing.value = true;
        syncElapsed.value = 0;
        syncProgress.value = {
            status: 'BERJALAN',
            persen: firstLog.ringkasan?.persen ?? 15,
            tahap: firstLog.ringkasan?.tahap ?? 'PROSES',
            pesan: firstLog.ringkasan?.pesan ?? 'Melanjutkan pemantauan sinkronisasi E-Rapor...',
            ringkasan: firstLog.ringkasan ?? null,
        };
        startSyncPolling(firstLog.id);
    }
});

const runSyncNow = async () => {
    if (isSyncing.value) return;

    isSyncing.value = true;
    syncElapsed.value = 0;
    activeSyncLogId.value = null;
    syncProgress.value = {
        status: 'BERJALAN',
        persen: 5,
        tahap: 'MENGHUBUNGI',
        pesan: 'Memulai sinkronisasi E-Rapor di latar belakang...',
        ringkasan: null,
        error: null,
    };

    try {
        const res = await axios.post('/pengaturan/erapor/sync', {}, {
            headers: { Accept: 'application/json' },
        });

        if (res.data?.async || res.data?.status === 'BERJALAN') {
            syncProgress.value = {
                status: 'BERJALAN',
                persen: res.data.ringkasan?.persen ?? 10,
                tahap: res.data.ringkasan?.tahap ?? 'MEMULAI',
                pesan: res.data.ringkasan?.pesan || 'Sinkronisasi E-Rapor sedang berjalan di latar belakang...',
                ringkasan: res.data.ringkasan ?? null,
            };
            startSyncPolling(res.data.sync_log_id ?? null);
            return;
        }

        syncProgress.value = {
            status: 'BERHASIL',
            persen: 100,
            tahap: 'SELESAI',
            pesan: res.data.message || 'Sinkronisasi E-Rapor berhasil diselesaikan.',
            ringkasan: res.data.ringkasan ?? null,
        };
        stopSyncTimers();
        isSyncing.value = false;
        router.reload({ only: ['syncLogs', 'sekolah', 'tahunList', 'users'] });
    } catch (e: any) {
        const errData = e.response?.data;
        syncProgress.value = {
            status: 'GAGAL',
            persen: 100,
            tahap: 'GAGAL',
            pesan: errData?.message || 'Sinkronisasi E-Rapor gagal dijalankan.',
            error: errData?.error || errData?.message || e.message,
            ringkasan: errData?.ringkasan ?? null,
        };
        stopSyncTimers();
        isSyncing.value = false;
        router.reload({ only: ['syncLogs'] });
    }
};

const runBackupNow = () => {
    if (isBackingUp.value) return;
    isBackingUp.value = true;
    router.post('/pengaturan/backup', {}, {
        onFinish: () => {
            isBackingUp.value = false;
        },
    });
};

const restoreBackup = (id: number) => {
    const konfirmasi = prompt('PERINGATAN: Restore akan menimpa database saat ini (backup pre-restore dibuat otomatis). Ketik RESTORE untuk melanjutkan:');
    if (konfirmasi !== 'RESTORE') return;
    router.post(`/pengaturan/backup/${id}/restore`, { konfirmasi });
};

const resetUserPassword = (id: number, name: string) => {
    const password = prompt(`Masukkan password baru untuk ${name} (minimal 6 karakter):`);
    if (!password) return;
    router.post(`/pengaturan/pengguna/${id}/reset-password`, { password });
};
</script>

<template>
    <AppLayout title="Pengaturan Sistem & Integrasi E-Rapor" subtitle="Sinkron E-Rapor, tahun pelajaran, rekening, kuitansi, pengguna, dan backup/restore">
        <!-- Tabs -->
        <div class="flex flex-wrap gap-2 mb-6">
            <button
                v-for="t in [
                    { key: 'erapor', label: 'Integrasi E-Rapor & Sync' },
                    { key: 'kebijakan', label: 'Tahun, Kebijakan & Pengingat' },
                    { key: 'rekening_kuitansi', label: 'Rekening, Kuitansi & Kop' },
                    { key: 'pengguna', label: 'Pengguna & RBAC' },
                    { key: 'backup', label: 'Backup & Restore' },
                ]"
                :key="t.key"
                type="button"
                :class="[
                    'px-4 py-2 rounded-xl text-xs font-semibold cursor-pointer',
                    activeTab === t.key ? 'bg-blue-600 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50',
                ]"
                @click="activeTab = t.key as any"
            >
                {{ t.label }}
            </button>
        </div>

        <!-- Tab 1: E-Rapor -->
        <div v-if="activeTab === 'erapor'" class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
            <div class="bg-white rounded-2xl border border-gray-200 p-5 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-gray-900">Kredensial &amp; Jadwal Sinkronisasi E-Rapor</h2>
                    <button
                        v-if="can('erapor.sync')"
                        type="button"
                        :disabled="isSyncing"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 disabled:cursor-not-allowed text-white text-xs font-semibold cursor-pointer"
                        @click="runSyncNow"
                    >
                        <RefreshCw :class="['w-3.5 h-3.5', isSyncing ? 'animate-spin' : '']" />
                        {{ isSyncing ? `Menyinkronkan (${syncElapsed}d)...` : 'Sinkronkan Sekarang' }}
                    </button>
                </div>

                <!-- Live Sync Progress / Result Card -->
                <div
                    v-if="syncProgress"
                    :class="[
                        'p-4 rounded-xl border text-xs space-y-2.5',
                        syncProgress.status === 'BERJALAN'
                            ? 'bg-blue-50 border-blue-200 text-blue-900'
                            : syncProgress.status === 'BERHASIL'
                                ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                                : 'bg-red-50 border-red-200 text-red-900',
                    ]"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 font-bold">
                            <Loader2 v-if="syncProgress.status === 'BERJALAN'" class="w-4 h-4 animate-spin text-blue-600 shrink-0" />
                            <CheckCircle2 v-else-if="syncProgress.status === 'BERHASIL'" class="w-4 h-4 text-emerald-600 shrink-0" />
                            <AlertCircle v-else class="w-4 h-4 text-red-600 shrink-0" />
                            <span>
                                {{
                                    syncProgress.status === 'BERJALAN'
                                        ? 'Sinkronisasi Sedang Berjalan...'
                                        : syncProgress.status === 'BERHASIL'
                                            ? 'Sinkronisasi Selesai'
                                            : 'Sinkronisasi Gagal'
                                }}
                            </span>
                        </div>
                        <span class="font-mono text-[11px]">
                            {{ syncProgress.status === 'BERJALAN' ? `${syncElapsed} dtk` : `${syncProgress.persen}%` }}
                        </span>
                    </div>

                    <p class="text-xs">{{ syncProgress.pesan }}</p>

                    <div v-if="syncProgress.status === 'BERJALAN'" class="w-full h-2 bg-blue-100 rounded-full overflow-hidden">
                        <div
                            class="h-full bg-blue-600 rounded-full transition-all duration-500"
                            :style="{ width: `${Math.max(10, syncProgress.persen)}%` }"
                        />
                    </div>

                    <div v-if="syncProgress.ringkasan && syncProgress.status === 'BERHASIL'" class="grid grid-cols-2 sm:grid-cols-3 gap-1.5 pt-1 text-[11px]">
                        <div class="bg-white/80 rounded-lg px-2.5 py-1.5">Kelas/Rombel: <strong>{{ syncProgress.ringkasan.kelas ?? 0 }}</strong></div>
                        <div class="bg-white/80 rounded-lg px-2.5 py-1.5">Siswa Baru: <strong>{{ syncProgress.ringkasan.siswa_baru ?? 0 }}</strong></div>
                        <div class="bg-white/80 rounded-lg px-2.5 py-1.5">Siswa Update: <strong>{{ syncProgress.ringkasan.siswa_diperbarui ?? 0 }}</strong></div>
                        <div class="bg-white/80 rounded-lg px-2.5 py-1.5">Tidak Aktif: <strong>{{ syncProgress.ringkasan.siswa_tidak_aktif ?? 0 }}</strong></div>
                        <div class="bg-white/80 rounded-lg px-2.5 py-1.5">Ortu Disinkron: <strong>{{ syncProgress.ringkasan.orang_tua_disinkron ?? 0 }}</strong></div>
                        <div class="bg-white/80 rounded-lg px-2.5 py-1.5">Akun Wali Kelas: <strong>{{ syncProgress.ringkasan.akun_wali_kelas ?? 0 }}</strong></div>
                    </div>

                    <p v-if="syncProgress.error && syncProgress.status === 'GAGAL'" class="text-[11px] font-medium">
                        Detail: {{ syncProgress.error }}
                    </p>
                </div>

                <form class="space-y-3 text-xs" @submit.prevent="eraporForm.patch('/pengaturan/erapor')">
                    <div>
                        <label class="block font-semibold mb-1">Base URL E-Rapor</label>
                        <input v-model="eraporForm.erapor_api_url" type="url" required class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">API Key (`X-API-KEY`) — Tersimpan Terenkripsi</label>
                        <input
                            v-model="eraporForm.erapor_api_key"
                            type="password"
                            :placeholder="erapor.has_key ? `Saat ini: ${erapor.api_key_masked} (kosongkan jika tidak diubah)` : 'Masukkan API Key E-Rapor'"
                            class="w-full px-3 py-2 rounded-xl border border-gray-200"
                        />
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Jadwal Sinkron Harian (WIB)</label>
                        <input v-model="eraporForm.erapor_sync_schedule" type="text" class="w-32 px-3 py-2 rounded-xl border border-gray-200" />
                    </div>
                    <div class="flex gap-2 pt-1">
                        <button type="submit" :disabled="eraporForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-semibold cursor-pointer disabled:opacity-60">
                            {{ eraporForm.processing ? 'Menyimpan...' : 'Simpan Kredensial' }}
                        </button>
                        <button type="button" :disabled="isTesting" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-gray-200 font-semibold hover:bg-gray-50 cursor-pointer disabled:opacity-60" @click="testEraporConnection">
                            <Loader2 v-if="isTesting" class="w-3.5 h-3.5 animate-spin" />
                            {{ isTesting ? 'Menguji...' : 'Tes Koneksi (/periode)' }}
                        </button>
                    </div>
                </form>

                <div v-if="testResult" :class="['p-3 rounded-xl text-xs border', testResult.ok ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-800']">
                    {{ testResult.message }}
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-5">
                <h2 class="text-sm font-bold text-gray-900 mb-3">Log Sinkronisasi E-Rapor</h2>
                <div class="space-y-2.5 text-xs max-h-[460px] overflow-y-auto pr-1">
                    <div v-for="l in syncLogs" :key="l.id" class="p-3 rounded-xl bg-gray-50 border border-gray-100">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-gray-900">{{ l.pemicu }} &middot; {{ l.user }}</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-semibold', statusBadgeClass(l.status)]">{{ l.status }}</span>
                        </div>
                        <p class="text-[11px] text-gray-500 mt-0.5">{{ l.mulai }}</p>
                        <p v-if="l.error" class="text-red-600 mt-1">{{ l.error }}</p>
                        <p v-if="l.ringkasan" class="text-[11px] text-gray-700 mt-1">
                            Baru: {{ l.ringkasan.siswa_baru ?? 0 }}, Update: {{ l.ringkasan.siswa_diperbarui ?? 0 }}, Tidak Aktif: {{ l.ringkasan.siswa_tidak_aktif ?? 0 }}
                        </p>
                    </div>
                    <p v-if="syncLogs.length === 0" class="text-gray-400">Belum ada riwayat sinkronisasi.</p>
                </div>
            </div>
        </div>

        <!-- Tab 2: Tahun, Kebijakan & Pengingat -->
        <div v-if="activeTab === 'kebijakan'" class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
            <div class="bg-white rounded-2xl border border-gray-200 p-5 space-y-5">
                <div>
                    <h2 class="text-sm font-bold text-gray-900 mb-3">Tahun Pelajaran</h2>
                    <div class="space-y-2 text-xs">
                        <div v-for="t in tahunList" :key="t.id" class="p-3 rounded-xl border border-gray-100 bg-gray-50 flex items-center justify-between">
                            <div>
                                <span class="font-bold text-sm text-gray-900">{{ t.label }}</span>
                                <span v-if="t.is_aktif" class="ml-2 px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 text-[10px] font-semibold">AKTIF</span>
                                <span v-if="t.is_ditutup" class="ml-1 px-2 py-0.5 rounded-full bg-gray-200 text-gray-700 text-[10px] font-semibold">DITUTUP</span>
                            </div>
                            <div class="space-x-1">
                                <button v-if="!t.is_aktif && !t.is_ditutup" type="button" class="px-2.5 py-1 rounded-lg bg-blue-600 text-white font-semibold cursor-pointer" @click="router.post(`/pengaturan/tahun/${t.id}/aktifkan`)">
                                    Aktifkan
                                </button>
                                <button v-if="!t.is_ditutup" type="button" class="px-2.5 py-1 rounded-lg border border-red-200 text-red-600 font-semibold cursor-pointer" @click="router.post(`/pengaturan/tahun/${t.id}/tutup`)">
                                    Tutup Tahun
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <form class="space-y-3 text-xs border-t border-gray-100 pt-4" @submit.prevent="policyForm.patch('/pengaturan/kebijakan')">
                    <h2 class="text-sm font-bold text-gray-900">Kebijakan Pembayaran &amp; WhatsApp Gateway</h2>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold mb-1">Tanggal Jatuh Tempo SPP</label>
                            <input v-model.number="policyForm.spp_due_day" type="number" min="1" max="28" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Batas Flag Kartu Ujian (Bln SPP)</label>
                            <input v-model.number="policyForm.kartu_ujian_tunggakan_bulan_flag" type="number" min="1" max="12" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                        </div>
                    </div>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input v-model="policyForm.auto_deduct_saldo" type="checkbox" class="rounded text-blue-600" />
                        <span>Potong otomatis saldo siswa saat tagihan baru digenerate (Default: Nonaktif)</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input v-model="policyForm.allow_partial_payment" type="checkbox" class="rounded text-blue-600" />
                        <span>Izinkan pembayaran parsial pada semua komponen</span>
                    </label>
                    <div>
                        <label class="block font-semibold mb-1">URL Gateway WhatsApp (Opsional)</label>
                        <input v-model="policyForm.wa_gateway_url" type="text" placeholder="https://api.wagateway.id/send" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Token Gateway WA</label>
                        <input v-model="policyForm.wa_gateway_token" type="password" :placeholder="policy.wa_gateway_token_masked || 'Token'" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Retensi Backup Otomatis (jumlah arsip)</label>
                        <input v-model.number="policyForm.backup_retention_count" type="number" min="3" max="90" class="w-32 px-3 py-2 rounded-xl border border-gray-200" />
                    </div>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-semibold cursor-pointer">Simpan Kebijakan</button>
                </form>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-5">
                <h2 class="text-sm font-bold text-gray-900 mb-3">Aturan Pengingat Jatuh Tempo</h2>
                <div class="space-y-2.5 text-xs">
                    <div v-for="a in aturanPengingat" :key="a.id" class="p-3 rounded-xl border border-gray-100 bg-gray-50">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-gray-900">{{ a.nama }} ({{ a.kanal }})</span>
                            <button
                                type="button"
                                :class="['px-2.5 py-0.5 rounded-full text-[10px] font-semibold cursor-pointer', a.is_aktif ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-600']"
                                @click="router.patch(`/pengaturan/pengingat/${a.id}/toggle`)"
                            >
                                {{ a.is_aktif ? 'AKTIF' : 'NONAKTIF' }}
                            </button>
                        </div>
                        <p class="text-[11px] text-gray-600 mt-1">{{ a.template_pesan }}</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 3: Rekening, Kuitansi & Kop -->
        <div v-if="activeTab === 'rekening_kuitansi'" class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
            <div class="bg-white rounded-2xl border border-gray-200 p-5 space-y-5">
                <div>
                    <h2 class="text-sm font-bold text-gray-900 mb-3">Rekening Bank Sekolah</h2>
                    <div class="space-y-2 text-xs mb-4">
                        <div v-for="r in rekeningList" :key="r.id" class="p-3 rounded-xl border border-gray-100 bg-gray-50 flex items-center justify-between">
                            <div>
                                <p class="font-bold text-gray-900">{{ r.bank }} — {{ r.no_rekening }}</p>
                                <p class="text-gray-500">a.n. {{ r.atas_nama }}</p>
                            </div>
                            <button
                                type="button"
                                :class="['px-2.5 py-1 rounded-lg text-[11px] font-semibold cursor-pointer', r.is_aktif ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-600']"
                                @click="router.patch(`/pengaturan/rekening/${r.id}/toggle`)"
                            >
                                {{ r.is_aktif ? 'Aktif' : 'Nonaktif' }}
                            </button>
                        </div>
                    </div>
                    <form class="space-y-2.5 text-xs border-t border-gray-100 pt-3" @submit.prevent="rekeningForm.post('/pengaturan/rekening', { onSuccess: () => rekeningForm.reset() })">
                        <p class="font-bold text-gray-800">Tambah Rekening Baru</p>
                        <input v-model="rekeningForm.bank" type="text" required placeholder="Nama Bank (mis. Bank Jatim)" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                        <input v-model="rekeningForm.no_rekening" type="text" required placeholder="Nomor Rekening" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                        <input v-model="rekeningForm.atas_nama" type="text" required placeholder="Atas Nama" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                        <button type="submit" class="inline-flex items-center gap-1 px-4 py-2 rounded-xl bg-blue-600 text-white font-semibold cursor-pointer">
                            <Plus class="w-3.5 h-3.5" /> Tambah Rekening
                        </button>
                    </form>
                </div>

                <form class="space-y-2.5 text-xs border-t border-gray-100 pt-4" @submit.prevent="sekolahForm.patch('/pengaturan/sekolah')">
                    <h3 class="text-sm font-bold text-gray-900">Kop Surat &amp; Footer Laporan</h3>
                    <input v-model="sekolahForm.kop_surat" type="text" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                    <textarea v-model="sekolahForm.footer_laporan" rows="2" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                    <button type="submit" class="px-4 py-2 rounded-xl bg-gray-800 text-white font-semibold cursor-pointer">Simpan Kop Sekolah</button>
                </form>
            </div>

            <form class="bg-white rounded-2xl border border-gray-200 p-5 space-y-3 text-xs h-fit" @submit.prevent="kuitansiForm.patch('/pengaturan/kuitansi')">
                <h2 class="text-sm font-bold text-gray-900">Pengaturan Kuitansi (Default Format Nota A5 Lanskap)</h2>
                <div>
                    <label class="block font-semibold mb-1">Format Nomor Kuitansi</label>
                    <input v-model="kuitansiForm.format_nomor" type="text" required class="w-full px-3 py-2 rounded-xl border border-gray-200 font-mono" />
                </div>
                <div>
                    <label class="block font-semibold mb-1">Ukuran Kertas Default</label>
                    <select v-model="kuitansiForm.ukuran_kertas" class="w-full px-3 py-2 rounded-xl border border-gray-200">
                        <option value="A5_LANDSCAPE">Kertas Nota (A5 / Setengah A4 Lanskap)</option>
                        <option value="A4">A4 Portrait</option>
                        <option value="THERMAL_80">Struk Thermal 80 mm</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block font-semibold mb-1">Nama Penandatangan</label>
                        <input v-model="kuitansiForm.nama_penandatangan" type="text" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Jabatan</label>
                        <input v-model="kuitansiForm.jabatan_penandatangan" type="text" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                    </div>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Catatan Kaki Kuitansi</label>
                    <textarea v-model="kuitansiForm.footer" rows="3" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                </div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-semibold cursor-pointer">Simpan Pengaturan Kuitansi</button>
            </form>
        </div>

        <!-- Tab 4: Pengguna & RBAC -->
        <div v-if="activeTab === 'pengguna'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-white rounded-2xl border border-gray-200 overflow-hidden">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase">
                        <tr>
                            <th class="py-3 px-4">Nama &amp; Username</th>
                            <th class="py-3 px-4">Role</th>
                            <th class="py-3 px-4">Login Terakhir</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="u in users" :key="u.id">
                            <td class="py-3 px-4">
                                <p class="font-bold text-gray-900">{{ u.name }}</p>
                                <p class="text-[11px] text-gray-500">Username: <strong>{{ u.username }}</strong> &middot; {{ u.email || '-' }}</p>
                            </td>
                            <td class="py-3 px-4">
                                <span class="font-semibold text-blue-700">{{ u.role }}</span>
                                <div v-if="u.kelas_diampu.length > 0" class="text-[11px] text-gray-500 mt-0.5">
                                    Kelas: {{ u.kelas_diampu.join(', ') }}
                                </div>
                            </td>
                            <td class="py-3 px-4 text-gray-500">{{ u.last_login_at || 'Belum pernah' }}</td>
                            <td class="py-3 px-4 text-right">
                                <button
                                    v-if="can('pengguna.kelola')"
                                    type="button"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-gray-200 font-semibold hover:bg-gray-100 cursor-pointer"
                                    @click="resetUserPassword(u.id, u.name)"
                                >
                                    <KeyRound class="w-3 h-3" /> Reset Password
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <form v-if="can('pengguna.kelola')" class="bg-white rounded-2xl border border-gray-200 p-5 space-y-3 text-xs h-fit" @submit.prevent="userForm.post('/pengaturan/pengguna', { onSuccess: () => userForm.reset() })">
                <h3 class="text-sm font-bold text-gray-900">Tambah Akun Staf</h3>
                <input v-model="userForm.name" type="text" required placeholder="Nama Lengkap" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                <input v-model="userForm.username" type="text" required placeholder="Username" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                <input v-model="userForm.email" type="email" placeholder="Email (opsional)" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                <select v-model="userForm.role" class="w-full px-3 py-2 rounded-xl border border-gray-200">
                    <option v-for="r in roles" :key="r" :value="r">{{ r }}</option>
                </select>
                <select v-if="userForm.role === 'wali_kelas' && waliKelasOptions.length > 0" v-model="userForm.erapor_user_id" class="w-full px-3 py-2 rounded-xl border border-gray-200">
                    <option value="">-- Tautkan Wali Kelas E-Rapor (Opsional) --</option>
                    <option v-for="w in waliKelasOptions" :key="w.erapor_user_id" :value="w.erapor_user_id">
                        {{ w.nama }} ({{ w.kelas }})
                    </option>
                </select>
                <input v-model="userForm.password" type="password" required placeholder="Password Awal (min 8)" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                <button type="submit" class="w-full py-2 rounded-xl bg-blue-600 text-white font-semibold cursor-pointer">Tambah Pengguna</button>
            </form>
        </div>

        <!-- Tab 5: Backup & Restore -->
        <div v-if="activeTab === 'backup'" class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-sm font-bold text-gray-900">Backup Database &amp; File Unggahan (Checksum SHA-256)</h2>
                    <p class="text-xs text-gray-500">Restore otomatis membuat backup keamanan pre-restore terlebih dahulu.</p>
                </div>
                <button
                    v-if="can('backup.buat')"
                    type="button"
                    :disabled="isBackingUp"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-60 text-white text-xs font-semibold cursor-pointer"
                    @click="runBackupNow"
                >
                    <Loader2 v-if="isBackingUp" class="w-3.5 h-3.5 animate-spin" />
                    <Database v-else class="w-3.5 h-3.5" />
                    {{ isBackingUp ? 'Membuat Backup...' : 'Buat Backup Sekarang' }}
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase">
                        <tr>
                            <th class="py-3 px-4">Waktu</th>
                            <th class="py-3 px-4">Tipe</th>
                            <th class="py-3 px-4">File</th>
                            <th class="py-3 px-4 text-right">Ukuran</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="b in backupLogs" :key="b.id">
                            <td class="py-3 px-4">{{ b.waktu }}</td>
                            <td class="py-3 px-4 font-semibold">{{ b.tipe }}</td>
                            <td class="py-3 px-4 font-mono text-[11px]">{{ b.file_path || '-' }}</td>
                            <td class="py-3 px-4 text-right">{{ b.ukuran_kb }} KB</td>
                            <td class="py-3 px-4">
                                <span :class="['px-2 py-0.5 rounded-full text-[10px] font-semibold', statusBadgeClass(b.status)]">{{ b.status }}</span>
                            </td>
                            <td class="py-3 px-4 text-right space-x-1">
                                <a v-if="b.status === 'BERHASIL' && b.file_path" :href="`/pengaturan/backup/${b.id}/download`" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-gray-200 font-semibold hover:bg-gray-50">
                                    <Download class="w-3 h-3" /> Unduh
                                </a>
                                <button v-if="b.status === 'BERHASIL' && can('backup.restore')" type="button" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-red-50 text-red-700 border border-red-200 font-semibold cursor-pointer" @click="restoreBackup(b.id)">
                                    <RotateCcw class="w-3 h-3" /> Restore
                                </button>
                            </td>
                        </tr>
                        <tr v-if="backupLogs.length === 0">
                            <td colspan="6" class="py-8 text-center text-gray-400">Belum ada arsip backup. Klik "Buat Backup Sekarang" untuk membuat snapshot pertama.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
