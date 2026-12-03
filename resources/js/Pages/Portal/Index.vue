<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import RupiahInput from '@/Components/RupiahInput.vue';
import { useAuth } from '@/composables/useAuth';
import { useOfflineSync } from '@/composables/useOfflineSync';
import { savePortalCache } from '@/services/offlineDb';
import { formatRupiah, statusBadgeClass } from '@/utils/format';
import { Upload, Printer, Wallet, AlertCircle, Bell, WifiOff } from 'lucide-vue-next';

const props = defineProps<{
    children: Array<{ id: number; nis: string; nama: string; kelas: string; jurusan: string; saldo: number }>;
    activeChild: {
        id: number;
        nis: string;
        nama: string;
        kelas: string;
        jurusan: string;
        saldo: number;
        total_kurang: number;
        total_tunggakan: number;
    } | null;
    tagihan: Array<{
        id: number;
        komponen: string;
        keterangan: string;
        nominal_awal: number;
        potongan: number;
        is_gratis: boolean;
        nominal_tagihan: number;
        terbayar: number;
        sisa: number;
        jatuh_tempo: string;
        hari_terlambat: number;
        status: string;
    }>;
    pembayaran: Array<{
        id: number;
        nomor_kuitansi: string;
        tanggal: string;
        metode: string;
        total: number;
        status: string;
        alasan_tolak: string | null;
        rekening: string | null;
        rincian: string;
    }>;
    orangTuaList: Array<{
        id: number;
        hubungan: string;
        nama: string;
        kontak: string;
        terima_notifikasi: boolean;
    }>;
    rekeningList: Array<{ id: number; bank: string; no_rekening: string; atas_nama: string }>;
    notifikasi: Array<{ id: number; judul: string; pesan: string; read_at: string | null; waktu: string }>;
}>();

const { user } = useAuth();
const { isOnline } = useOfflineSync();

const selectedBills = ref<number[]>([]);
const showTransferModal = ref(false);

onMounted(() => {
    if (isOnline.value && user.value?.id) {
        savePortalCache(user.value.id, {
            children: props.children,
            activeChild: props.activeChild,
            tagihan: props.tagihan,
            pembayaran: props.pembayaran,
            rekeningList: props.rekeningList,
        }).catch(() => null);
    }
});

const transferForm = useForm({
    siswa_id: props.activeChild?.id ?? 0,
    tagihan_ids: [] as number[],
    rekening_id: props.rekeningList[0]?.id ?? '',
    tanggal_transfer: new Date().toISOString().slice(0, 10),
    no_referensi: '',
    nominal_transfer: 0,
    bukti: null as File | null,
    catatan: '',
});

const selectedTotal = computed(() =>
    props.tagihan.filter((t) => selectedBills.value.includes(t.id)).reduce((acc, t) => acc + t.sisa, 0)
);

const switchChild = (id: number) => {
    router.get('/portal', { siswa_id: id });
};

const openTransfer = () => {
    if (!props.activeChild || selectedBills.value.length === 0) return;
    transferForm.siswa_id = props.activeChild.id;
    transferForm.tagihan_ids = [...selectedBills.value];
    transferForm.nominal_transfer = selectedTotal.value;
    showTransferModal.value = true;
};

const submitTransfer = () => {
    transferForm.post('/portal/transfer', {
        forceFormData: true,
        onSuccess: () => {
            showTransferModal.value = false;
            selectedBills.value = [];
        },
    });
};

const toggleNotifPref = (id: number, current: boolean) => {
    router.patch(`/portal/preferensi/${id}`, { terima_notifikasi: !current });
};
</script>

<template>
    <AppLayout title="Portal Pembayaran Siswa & Orang Tua" subtitle="Pantau tagihan, unggah bukti transfer, dan unduh kuitansi resmi">
        <!-- Offline Portal Banner -->
        <div v-if="!isOnline" class="mb-4 p-3.5 rounded-2xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-center gap-2">
            <WifiOff class="w-4 h-4 text-amber-700 shrink-0" />
            <span>
                <strong>Mode Offline (Baca Saja):</strong> Menampilkan data tagihan &amp; riwayat pembayaran terakhir yang tersimpan di perangkat ini. Pengajuan bukti transfer membutuhkan koneksi internet.
            </span>
        </div>

        <!-- Multi-Child Switcher for Orang Tua (FR-ACC-02, FR-DB-04) -->
        <div v-if="children.length > 1" class="mb-5 flex flex-wrap items-center gap-2">
            <span class="text-xs font-semibold text-gray-500 mr-1">Pilih Anak:</span>
            <button
                v-for="c in children"
                :key="c.id"
                type="button"
                :class="[
                    'px-4 py-2 rounded-xl text-xs font-semibold transition-colors cursor-pointer',
                    activeChild?.id === c.id ? 'bg-blue-600 text-white shadow-xs' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50',
                ]"
                @click="switchChild(c.id)"
            >
                {{ c.nama }} ({{ c.kelas }})
            </button>
        </div>

        <template v-if="activeChild">
            <!-- Summary Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
                <div class="bg-white rounded-2xl border border-gray-200 p-5">
                    <p class="text-xs text-gray-500">Total Tagihan Belum Lunas</p>
                    <p class="text-2xl font-extrabold text-gray-900 mt-1">{{ formatRupiah(activeChild.total_kurang) }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ activeChild.nama }} &middot; {{ activeChild.kelas }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-gray-200 p-5">
                    <p class="text-xs text-gray-500">Lewat Jatuh Tempo</p>
                    <p class="text-2xl font-extrabold mt-1" :class="activeChild.total_tunggakan > 0 ? 'text-red-600' : 'text-emerald-600'">
                        {{ formatRupiah(activeChild.total_tunggakan) }}
                    </p>
                    <p class="text-xs text-gray-500 mt-1">Tanpa denda keterlambatan</p>
                </div>
                <div class="bg-white rounded-2xl border border-gray-200 p-5">
                    <p class="text-xs text-gray-500 flex items-center gap-1"><Wallet class="w-3.5 h-3.5 text-blue-600" /> Saldo Siswa</p>
                    <p class="text-2xl font-extrabold text-blue-600 mt-1">{{ formatRupiah(activeChild.saldo) }}</p>
                    <p class="text-xs text-gray-500 mt-1">Hasil kelebihan bayar / penyesuaian</p>
                </div>
            </div>

            <!-- Action Bar when bills selected -->
            <div v-if="selectedBills.length > 0" class="mb-4 bg-blue-50 border border-blue-200 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
                <div class="text-xs text-blue-900">
                    <strong>{{ selectedBills.length }} tagihan</strong> dipilih &middot; Total sisa: <strong class="text-sm">{{ formatRupiah(selectedTotal) }}</strong>
                </div>
                <button
                    type="button"
                    :disabled="!isOnline"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white text-xs font-semibold cursor-pointer"
                    @click="openTransfer"
                >
                    <Upload class="w-4 h-4" /> Bayar via Transfer &amp; Unggah Bukti
                </button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Left 2 Cols: Bills & History -->
                <div class="lg:col-span-2 space-y-6">
                    <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs">
                        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                            <div>
                                <h2 class="text-sm font-bold text-gray-900">Daftar Tagihan</h2>
                                <p class="text-xs text-gray-500">Centang tagihan yang ingin dibayar via transfer</p>
                            </div>
                        </div>
                        <div class="divide-y divide-gray-100">
                            <div v-for="t in tagihan" :key="t.id" class="px-5 py-3.5 flex flex-wrap items-center justify-between gap-3 hover:bg-gray-50/70">
                                <label class="flex items-start gap-3 cursor-pointer flex-1">
                                    <input
                                        v-if="t.sisa > 0"
                                        v-model="selectedBills"
                                        type="checkbox"
                                        :value="t.id"
                                        class="mt-1 rounded border-gray-300 text-blue-600 w-4 h-4"
                                    />
                                    <div>
                                        <p class="text-sm font-bold text-gray-900">{{ t.keterangan }}</p>
                                        <p class="text-xs text-gray-500">
                                            Jatuh tempo: {{ t.jatuh_tempo }}
                                            <span v-if="t.hari_terlambat > 0" class="text-red-600 font-semibold">(Terlambat {{ t.hari_terlambat }} hari)</span>
                                            <span v-if="t.is_gratis" class="text-blue-600 font-semibold ml-1">&middot; GRATIS</span>
                                            <span v-else-if="t.potongan > 0" class="text-blue-600 ml-1">&middot; Potongan {{ formatRupiah(t.potongan) }}</span>
                                        </p>
                                    </div>
                                </label>
                                <div class="text-right">
                                    <div class="text-sm font-extrabold" :class="t.sisa > 0 ? 'text-gray-900' : 'text-emerald-600'">
                                        {{ t.sisa > 0 ? formatRupiah(t.sisa) : 'Rp 0' }}
                                    </div>
                                    <span :class="['inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-semibold', statusBadgeClass(t.status)]">
                                        {{ t.status }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Payment History & Receipts -->
                    <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs">
                        <div class="px-5 py-4 border-b border-gray-100">
                            <h2 class="text-sm font-bold text-gray-900">Riwayat Pembayaran &amp; Kuitansi</h2>
                        </div>
                        <div class="divide-y divide-gray-100">
                            <div v-for="p in pembayaran" :key="p.id" class="px-5 py-3.5 flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p class="text-xs font-bold text-gray-900">{{ p.nomor_kuitansi }} &middot; {{ p.metode }}</p>
                                    <p class="text-xs text-gray-500">{{ p.tanggal }} &middot; {{ p.rincian }}</p>
                                    <p v-if="p.alasan_tolak" class="text-xs text-red-600 mt-1 flex items-center gap-1">
                                        <AlertCircle class="w-3.5 h-3.5" /> Ditolak: {{ p.alasan_tolak }}
                                    </p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <div class="text-right">
                                        <p class="text-sm font-extrabold text-gray-900">{{ formatRupiah(p.total) }}</p>
                                        <span :class="['px-2 py-0.5 rounded-full text-[10px] font-semibold', statusBadgeClass(p.status)]">{{ p.status }}</span>
                                    </div>
                                    <a
                                        v-if="p.status === 'DISETUJUI'"
                                        :href="`/pembayaran/${p.id}/kuitansi?download=1`"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-blue-50 text-blue-700 text-xs font-semibold hover:bg-blue-100"
                                    >
                                        <Printer class="w-3.5 h-3.5" /> Kuitansi
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Col: Rekening Sekolah, Preferensi, Notifikasi -->
                <div class="space-y-6">
                    <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                        <h3 class="text-sm font-bold text-gray-900 mb-3">Rekening Resmi Sekolah</h3>
                        <div class="space-y-2.5 text-xs">
                            <div v-for="r in rekeningList" :key="r.id" class="p-3 rounded-xl bg-gray-50 border border-gray-100">
                                <p class="font-bold text-gray-900">{{ r.bank }}</p>
                                <p class="font-mono text-sm font-bold text-blue-700 mt-0.5">{{ r.no_rekening }}</p>
                                <p class="text-gray-500">a.n. {{ r.atas_nama }}</p>
                            </div>
                        </div>
                    </div>

                    <div v-if="orangTuaList.length > 0" class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                        <h3 class="text-sm font-bold text-gray-900 mb-2">Preferensi Pengingat</h3>
                        <div class="space-y-2 text-xs">
                            <label v-for="o in orangTuaList" :key="o.id" class="flex items-center justify-between p-2.5 rounded-xl bg-gray-50 cursor-pointer">
                                <div>
                                    <p class="font-semibold text-gray-900">{{ o.hubungan }}: {{ o.nama }}</p>
                                    <p class="text-[11px] text-gray-500">{{ o.kontak }}</p>
                                </div>
                                <input type="checkbox" :checked="o.terima_notifikasi" class="rounded text-blue-600" @change="toggleNotifPref(o.id, o.terima_notifikasi)" />
                            </label>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                        <h3 class="text-sm font-bold text-gray-900 mb-3 flex items-center gap-1.5">
                            <Bell class="w-4 h-4 text-blue-600" /> Notifikasi Terbaru
                        </h3>
                        <div class="space-y-2.5 text-xs">
                            <div v-for="n in notifikasi" :key="n.id" class="p-2.5 rounded-xl bg-gray-50 border border-gray-100">
                                <p class="font-bold text-gray-900">{{ n.judul }}</p>
                                <p class="text-gray-600 mt-0.5">{{ n.pesan }}</p>
                                <p class="text-[10px] text-gray-400 mt-1">{{ n.waktu }}</p>
                            </div>
                            <p v-if="notifikasi.length === 0" class="text-gray-400">Belum ada notifikasi.</p>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <!-- Modal Upload Transfer -->
        <div v-if="showTransferModal" class="fixed inset-0 z-50 bg-gray-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
                <h3 class="text-base font-bold text-gray-900">Ajukan Pembayaran Transfer</h3>
                <p class="text-xs text-gray-500 mt-1">Transfer ke salah satu rekening resmi sekolah, lalu unggah bukti transfer.</p>
                <form class="mt-4 space-y-3 text-xs" @submit.prevent="submitTransfer">
                    <div>
                        <label class="block font-semibold mb-1">Rekening Tujuan</label>
                        <select v-model="transferForm.rekening_id" required class="w-full px-3 py-2 rounded-xl border border-gray-200">
                            <option v-for="r in rekeningList" :key="r.id" :value="r.id">{{ r.bank }} — {{ r.no_rekening }}</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-semibold mb-1">Tanggal Transfer</label>
                            <input v-model="transferForm.tanggal_transfer" type="date" required class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Nominal Transfer (Rp)</label>
                            <RupiahInput
                                v-model="transferForm.nominal_transfer"
                                :min="1000"
                                input-class="w-full px-3 py-2 rounded-xl border border-gray-200 text-right font-bold"
                            />
                        </div>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Nomor Referensi (Opsional)</label>
                        <input v-model="transferForm.no_referensi" type="text" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Unggah Bukti Transfer (JPG/PNG/PDF, maks 5MB) *</label>
                        <input type="file" accept=".jpg,.jpeg,.png,.pdf" required class="w-full" @change="(e: any) => (transferForm.bukti = e.target.files?.[0] ?? null)" />
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Catatan</label>
                        <input v-model="transferForm.catatan" type="text" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="px-4 py-2 rounded-xl border border-gray-200 font-semibold cursor-pointer" @click="showTransferModal = false">Batal</button>
                        <button type="submit" :disabled="transferForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-semibold cursor-pointer">
                            Kirim Bukti Transfer
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
