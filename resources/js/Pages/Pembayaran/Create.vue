<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import RupiahInput from '@/Components/RupiahInput.vue';
import OfflineReceiptModal from '@/Components/OfflineReceiptModal.vue';
import { useAuth } from '@/composables/useAuth';
import { useOfflineSync } from '@/composables/useOfflineSync';
import {
    enqueueOfflinePayment,
    getOfflineStudent,
    searchOfflineStudents,
    type CachedStudentRecord,
    type OfflinePaymentItem,
} from '@/services/offlineDb';
import { formatRupiah } from '@/utils/format';
import { Search, CheckSquare, Wallet, CreditCard, Sparkles, RefreshCw, WifiOff, AlertTriangle } from 'lucide-vue-next';

interface BillItem {
    id: number;
    kode_komponen: string;
    komponen: string;
    berulang: boolean;
    tahun: string;
    bulan_ke: number | null;
    keterangan: string;
    nominal_awal: number;
    potongan: number;
    nominal_tagihan: number;
    terbayar: number;
    sisa: number;
    jatuh_tempo: string;
    is_jatuh_tempo: boolean;
    hari_terlambat: number;
}

interface StudentPayload {
    id: number;
    nis: string;
    nama: string;
    status: string;
    kelas: string;
    jurusan: string;
    saldo: number;
    bills: BillItem[];
}

const props = defineProps<{
    selectedSiswa: StudentPayload | null;
    rekeningList: Array<{ id: number; bank: string; no_rekening: string; atas_nama: string; is_default: boolean }>;
}>();

const { user, appInfo } = useAuth();
const {
    isOnline,
    isSecureSwSupported,
    isRefreshingSnapshot,
    cachedStudentCount,
    cachedSekolahNama,
    snapshotAgeLabel,
    isSnapshotStale,
    refreshOfflineSnapshotNow,
    reloadOfflineState,
} = useOfflineSync();

const searchQ = ref('');
const searchResults = ref<Array<{ id: number; nis: string; nama: string; status: string; kelas: string; saldo: number; total_kurang: number }>>([]);
const siswa = ref<StudentPayload | null>(props.selectedSiswa);

// Selected bills map: tagihan_id => nominal_dibayar
const selectedAlloc = ref<Record<number, number>>({});
const sppQuickCount = ref(12);

const metode = ref<'TUNAI' | 'TRANSFER' | 'SALDO'>('TUNAI');
const pakaiSaldo = ref(false);
const nominalSaldoInput = ref(0);
const uangDiterima = ref(0);
const simpanKelebihanKeSaldo = ref(false);
const rekeningId = ref<number | string>(props.rekeningList[0]?.id ?? '');
const tanggalTransfer = ref(new Date().toISOString().slice(0, 10));
const noReferensi = ref('');
const langsungSetujui = ref(true);
const catatan = ref('');
const buktiFile = ref<File | null>(null);
const submitting = ref(false);
const kasirNotice = ref<string | null>(null);
const tempReceiptModalItem = ref<OfflinePaymentItem | null>(null);

onMounted(() => {
    reloadOfflineState().catch(() => null);
    if (isOnline.value) {
        refreshOfflineSnapshotNow().catch(() => null);
    }
});

watch(isOnline, (online) => {
    if (!online) {
        metode.value = 'TUNAI';
        pakaiSaldo.value = false;
        nominalSaldoInput.value = 0;
        syncDefaults();
    } else {
        refreshOfflineSnapshotNow().catch(() => null);
    }
});

const doSearch = async () => {
    kasirNotice.value = null;
    if (isOnline.value) {
        try {
            const res = await axios.get('/pembayaran/cari-siswa', { params: { q: searchQ.value } });
            searchResults.value = res.data;
            return;
        } catch (_) {
            // Fall through to IndexedDB offline search
        }
    }
    searchResults.value = await searchOfflineStudents(searchQ.value);
};

const selectStudent = async (id: number) => {
    searchResults.value = [];
    kasirNotice.value = null;
    if (isOnline.value) {
        try {
            const res = await axios.get(`/pembayaran/siswa/${id}/tagihan`);
            siswa.value = res.data;
            selectedAlloc.value = {};
            pakaiSaldo.value = false;
            nominalSaldoInput.value = 0;
            uangDiterima.value = 0;
            return;
        } catch (_) {
            // Fall through to IndexedDB offline snapshot
        }
    }
    const offlineStudent = await getOfflineStudent(id);
    if (offlineStudent) {
        siswa.value = offlineStudent;
        selectedAlloc.value = {};
        pakaiSaldo.value = false;
        nominalSaldoInput.value = 0;
        uangDiterima.value = 0;
    } else {
        kasirNotice.value = 'Data tagihan siswa ini belum tersimpan di snapshot offline perangkat.';
    }
};

const isChecked = (billId: number): boolean => Object.prototype.hasOwnProperty.call(selectedAlloc.value, billId);

const toggleBill = (bill: BillItem) => {
    if (isChecked(bill.id)) {
        const copy = { ...selectedAlloc.value };
        delete copy[bill.id];
        selectedAlloc.value = copy;
    } else {
        selectedAlloc.value = { ...selectedAlloc.value, [bill.id]: bill.sisa };
    }
    syncDefaults();
};

const selectAllBills = () => {
    if (!siswa.value) return;
    const next: Record<number, number> = {};
    for (const b of siswa.value.bills) {
        next[b.id] = b.sisa;
    }
    selectedAlloc.value = next;
    syncDefaults();
};

const selectNextSppMonths = (count: number) => {
    if (!siswa.value) return;
    const sppBills = siswa.value.bills.filter((b) => b.berulang || b.kode_komponen === 'SPP').slice(0, count);
    const next = { ...selectedAlloc.value };
    for (const b of sppBills) {
        next[b.id] = b.sisa;
    }
    selectedAlloc.value = next;
    syncDefaults();
};

const totalDialokasikan = computed(() =>
    Object.values(selectedAlloc.value).reduce((sum, v) => sum + (Number(v) || 0), 0)
);

const effectiveSaldoDipakai = computed(() => {
    if (!siswa.value) return 0;
    if (metode.value === 'SALDO') {
        return Math.min(totalDialokasikan.value, siswa.value.saldo);
    }
    if (pakaiSaldo.value) {
        return Math.min(nominalSaldoInput.value || 0, totalDialokasikan.value, siswa.value.saldo);
    }
    return 0;
});

const sisaHarusDibayar = computed(() => Math.max(0, totalDialokasikan.value - effectiveSaldoDipakai.value));

const selisihUang = computed(() => {
    if (metode.value === 'SALDO') return 0;
    return (uangDiterima.value || 0) - sisaHarusDibayar.value;
});

const syncDefaults = () => {
    if (metode.value === 'TUNAI') {
        uangDiterima.value = sisaHarusDibayar.value;
    } else if (metode.value === 'TRANSFER') {
        uangDiterima.value = sisaHarusDibayar.value;
    }
};

const togglePakaiSaldo = () => {
    if (!siswa.value) return;
    if (pakaiSaldo.value) {
        nominalSaldoInput.value = Math.min(siswa.value.saldo, totalDialokasikan.value);
    } else {
        nominalSaldoInput.value = 0;
    }
    syncDefaults();
};

const submitPayment = async () => {
    if (!siswa.value) return;
    kasirNotice.value = null;
    const alokasi = Object.entries(selectedAlloc.value)
        .filter(([, nom]) => Number(nom) > 0)
        .map(([id, nom]) => ({ tagihan_id: Number(id), nominal: Number(nom) }));

    if (alokasi.length === 0) return;

    if (!isOnline.value) {
        if (uangDiterima.value < totalDialokasikan.value) {
            kasirNotice.value = 'Uang diterima tunai lebih kecil dari total tagihan yang dibayar.';
            return;
        }
        submitting.value = true;
        try {
            const billMap = new Map(siswa.value.bills.map((b) => [b.id, b.keterangan]));
            const studentRecord: CachedStudentRecord = {
                id: siswa.value.id,
                nis: siswa.value.nis,
                nisn: '',
                nama: siswa.value.nama,
                nama_lower: siswa.value.nama.toLowerCase(),
                status: siswa.value.status,
                kelas: siswa.value.kelas,
                jurusan: siswa.value.jurusan,
                saldo: siswa.value.saldo,
                total_kurang: siswa.value.bills.reduce((sum, b) => sum + b.sisa, 0),
                bills: siswa.value.bills,
            };

            const saved = await enqueueOfflinePayment({
                siswa: studentRecord,
                alokasi: alokasi.map((a) => ({
                    tagihan_id: a.tagihan_id,
                    keterangan: billMap.get(a.tagihan_id) || `Tagihan #${a.tagihan_id}`,
                    nominal: a.nominal,
                })),
                uang_diterima: uangDiterima.value,
                simpan_kelebihan_ke_saldo: simpanKelebihanKeSaldo.value,
                catatan: catatan.value,
                recorded_by_user_id: user.value?.id ?? 0,
                recorded_by_name: user.value?.name ?? 'Kasir',
            });

            await reloadOfflineState();
            const refreshedLocal = await getOfflineStudent(siswa.value.id);
            if (refreshedLocal) {
                siswa.value = refreshedLocal;
            }
            selectedAlloc.value = {};
            uangDiterima.value = 0;
            simpanKelebihanKeSaldo.value = false;
            catatan.value = '';
            tempReceiptModalItem.value = saved;
        } catch (err: unknown) {
            kasirNotice.value = (err as Error)?.message || 'Gagal menyimpan transaksi offline.';
        } finally {
            submitting.value = false;
        }
        return;
    }

    submitting.value = true;
    const payload = useForm({
        siswa_id: siswa.value.id,
        metode: effectiveSaldoDipakai.value > 0 && sisaHarusDibayar.value > 0 ? 'CAMPURAN' : metode.value,
        alokasi,
        nominal_saldo: effectiveSaldoDipakai.value,
        uang_diterima: metode.value === 'SALDO' ? 0 : uangDiterima.value,
        simpan_kelebihan_ke_saldo: simpanKelebihanKeSaldo.value,
        rekening_id: metode.value === 'TRANSFER' ? rekeningId.value : null,
        tanggal_transfer: metode.value === 'TRANSFER' ? tanggalTransfer.value : null,
        no_referensi: metode.value === 'TRANSFER' ? noReferensi.value : null,
        bukti: buktiFile.value,
        langsung_setujui: metode.value === 'TRANSFER' ? langsungSetujui.value : true,
        catatan: catatan.value,
    });

    payload.post('/pembayaran', {
        forceFormData: true,
        onFinish: () => {
            submitting.value = false;
        },
        onSuccess: () => {
            if (siswa.value) {
                selectStudent(siswa.value.id);
                refreshOfflineSnapshotNow().catch(() => null);
            }
        },
    });
};
</script>

<template>
    <AppLayout title="Kasir Pembayaran" subtitle="Input pembayaran gabungan, parsial semua komponen, pelunasan SPP, tunai/transfer/saldo (mendukung mode offline tunai)">
        <!-- Offline Snapshot Freshness Bar -->
        <div
            :class="[
                'rounded-2xl border px-4 py-3 mb-4 flex flex-wrap items-center justify-between gap-3 text-xs',
                isSnapshotStale ? 'bg-amber-50 border-amber-200 text-amber-900' : 'bg-white border-gray-200 text-gray-700',
            ]"
        >
            <div class="flex flex-wrap items-center gap-2">
                <AlertTriangle v-if="isSnapshotStale" class="w-4 h-4 text-amber-600 shrink-0" />
                <span>
                    Data Lokal Kasir Offline: <strong>{{ cachedStudentCount }} siswa</strong> &middot; Terakhir diperbarui: <strong>{{ snapshotAgeLabel }}</strong>
                </span>
                <span v-if="!isSecureSwSupported" class="text-[11px] text-amber-700">
                    (Tips LAN: gunakan HTTPS/localhost agar reload F5 tetap bekerja offline)
                </span>
            </div>
            <button
                type="button"
                :disabled="!isOnline || isRefreshingSnapshot"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-gray-200 bg-white hover:bg-gray-50 disabled:opacity-50 font-semibold cursor-pointer"
                @click="refreshOfflineSnapshotNow"
            >
                <RefreshCw :class="['w-3.5 h-3.5', isRefreshingSnapshot ? 'animate-spin' : '']" />
                {{ isRefreshingSnapshot ? 'Memperbarui...' : 'Perbarui Data Offline' }}
            </button>
        </div>

        <div v-if="kasirNotice" class="mb-4 p-3 rounded-xl bg-red-50 border border-red-200 text-xs text-red-800 font-medium">
            {{ kasirNotice }}
        </div>

        <!-- Student Quick Search -->
        <div class="bg-white rounded-2xl border border-gray-200 p-4 mb-6 shadow-xs">
            <div class="flex flex-wrap gap-3 items-center">
                <div class="relative flex-1 min-w-[260px]">
                    <Search class="w-4 h-4 text-gray-400 absolute left-3.5 top-3" />
                    <input
                        v-model="searchQ"
                        type="text"
                        placeholder="Cari siswa cepat (Ketik nama, NIS, atau NISN lalu Enter)..."
                        class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-gray-200 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        @input="doSearch"
                        @keyup.enter="doSearch"
                    />
                </div>
                <button type="button" class="px-4 py-2.5 rounded-xl bg-blue-600 text-white text-sm font-semibold cursor-pointer" @click="doSearch">
                    Cari Siswa
                </button>
            </div>

            <div v-if="searchResults.length > 0" class="mt-3 border border-gray-200 rounded-xl divide-y divide-gray-100 max-h-60 overflow-y-auto">
                <button
                    v-for="s in searchResults"
                    :key="s.id"
                    type="button"
                    class="w-full px-4 py-2.5 text-left hover:bg-blue-50 flex items-center justify-between text-xs cursor-pointer"
                    @click="selectStudent(s.id)"
                >
                    <div>
                        <span class="font-bold text-gray-900 text-sm">{{ s.nama }}</span>
                        <span class="ml-2 text-gray-500">NIS: {{ s.nis }} &middot; {{ s.kelas }} ({{ s.status }})</span>
                    </div>
                    <div class="text-right">
                        <span class="font-bold text-red-600">Kurang: {{ formatRupiah(s.total_kurang) }}</span>
                        <span v-if="s.saldo > 0" class="ml-2 text-blue-600 font-semibold">Saldo: {{ formatRupiah(s.saldo) }}</span>
                    </div>
                </button>
            </div>
        </div>

        <!-- POS Split Grid -->
        <div v-if="siswa" class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <!-- Left 2 Cols: Unpaid Bills Cart -->
            <div class="xl:col-span-2 space-y-4">
                <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-gray-100">
                        <div>
                            <h2 class="text-lg font-bold text-gray-900">{{ siswa.nama }}</h2>
                            <p class="text-xs text-gray-500">NIS: {{ siswa.nis }} &middot; {{ siswa.kelas }} &middot; {{ siswa.jurusan }} &middot; Status: {{ siswa.status }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <div class="bg-blue-50 border border-blue-100 rounded-xl px-3.5 py-2 text-right">
                                <p class="text-[10px] font-semibold uppercase text-blue-600">Saldo Siswa</p>
                                <p class="text-sm font-extrabold text-blue-800">{{ formatRupiah(siswa.saldo) }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Actions (Pelunasan cepat SPP & Pilih Semua) -->
                    <div class="py-3 flex flex-wrap items-center gap-2 border-b border-gray-100">
                        <button type="button" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-xs font-semibold cursor-pointer" @click="selectAllBills">
                            <CheckSquare class="w-3.5 h-3.5" /> Pilih Semua ({{ siswa.bills.length }})
                        </button>
                        <div class="inline-flex items-center gap-1 bg-blue-50 border border-blue-100 rounded-lg px-2 py-1">
                            <Sparkles class="w-3.5 h-3.5 text-blue-600" />
                            <span class="text-xs font-medium text-blue-900">Lunasi SPP</span>
                            <input v-model.number="sppQuickCount" type="number" min="1" max="12" class="w-12 px-1.5 py-0.5 rounded border border-blue-200 bg-white text-xs text-center font-bold" />
                            <span class="text-xs text-blue-900">bulan:</span>
                            <button type="button" class="px-2 py-0.5 rounded bg-blue-600 text-white text-xs font-semibold cursor-pointer" @click="selectNextSppMonths(sppQuickCount)">
                                Pilih
                            </button>
                        </div>
                        <button type="button" class="px-3 py-1.5 rounded-lg text-xs text-gray-500 hover:bg-gray-100 cursor-pointer" @click="selectedAlloc = {}; syncDefaults()">
                            Bersihkan
                        </button>
                    </div>

                    <!-- Bills List -->
                    <div class="divide-y divide-gray-100 mt-2">
                        <div
                            v-for="b in siswa.bills"
                            :key="b.id"
                            :class="['py-3 px-2 rounded-xl flex flex-wrap items-center justify-between gap-3 transition-colors', isChecked(b.id) ? 'bg-blue-50/50' : 'hover:bg-gray-50']"
                        >
                            <label class="flex items-start gap-3 cursor-pointer flex-1 min-w-[200px]">
                                <input
                                    type="checkbox"
                                    :checked="isChecked(b.id)"
                                    class="mt-1 rounded border-gray-300 text-blue-600 w-4 h-4"
                                    @change="toggleBill(b)"
                                />
                                <div>
                                    <div class="font-bold text-sm text-gray-900">{{ b.keterangan }}</div>
                                    <div class="text-xs text-gray-500">
                                        {{ b.komponen }} &middot; Jatuh tempo {{ b.jatuh_tempo }}
                                        <span v-if="b.is_jatuh_tempo" class="text-red-600 font-semibold">(Terlambat {{ b.hari_terlambat }} hari)</span>
                                        <span v-if="b.potongan > 0" class="text-blue-600 ml-1">(Potongan {{ formatRupiah(b.potongan) }})</span>
                                    </div>
                                </div>
                            </label>

                            <div class="flex items-center gap-3">
                                <div class="text-right text-xs">
                                    <div class="text-gray-500">Sisa Tagihan</div>
                                    <div class="font-bold text-gray-900">{{ formatRupiah(b.sisa) }}</div>
                                </div>
                                <div v-if="isChecked(b.id)" class="w-36">
                                    <label class="block text-[10px] font-semibold text-blue-700">Bayar (Bisa Parsial)</label>
                                    <RupiahInput
                                        v-model="selectedAlloc[b.id]"
                                        :min="1"
                                        :max="b.sisa"
                                        input-class="w-full px-2.5 py-1.5 rounded-lg border border-blue-300 bg-white text-xs font-bold text-right"
                                        @input="syncDefaults"
                                    />
                                </div>
                            </div>
                        </div>
                        <div v-if="siswa.bills.length === 0" class="py-10 text-center text-sm text-emerald-700 font-medium">
                            Semua tagihan siswa ini sudah lunas!
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Col: Checkout Box -->
            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs h-fit sticky top-20">
                <h3 class="text-base font-bold text-gray-900 mb-4 flex items-center gap-2">
                    <CreditCard class="w-4 h-4 text-blue-600" /> Ringkasan Pembayaran
                </h3>

                <div class="bg-gray-50 rounded-xl p-3.5 space-y-2 text-xs mb-4">
                    <div class="flex justify-between">
                        <span class="text-gray-500">Item Dipilih</span>
                        <span class="font-bold">{{ Object.keys(selectedAlloc).length }} tagihan</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Total Tagihan Dibayar</span>
                        <span class="font-bold text-gray-900">{{ formatRupiah(totalDialokasikan) }}</span>
                    </div>
                    <div v-if="effectiveSaldoDipakai > 0" class="flex justify-between text-blue-700">
                        <span>Dipakai dari Saldo</span>
                        <span class="font-bold">-{{ formatRupiah(effectiveSaldoDipakai) }}</span>
                    </div>
                    <div class="flex justify-between pt-2 border-t border-gray-200 text-sm">
                        <span class="font-bold text-gray-900">Harus Dibayar</span>
                        <span class="font-extrabold text-blue-600">{{ formatRupiah(sisaHarusDibayar) }}</span>
                    </div>
                </div>

                <!-- Metode -->
                <div class="space-y-3 text-xs">
                    <div>
                        <label class="block font-semibold text-gray-700 mb-1.5">Metode Pembayaran</label>
                        <div class="grid grid-cols-3 gap-1.5">
                            <button
                                v-for="m in ['TUNAI', 'TRANSFER', 'SALDO'] as const"
                                :key="m"
                                type="button"
                                :disabled="(m === 'SALDO' && siswa.saldo <= 0) || (!isOnline && m !== 'TUNAI')"
                                :class="[
                                    'py-2 rounded-xl border text-xs font-bold cursor-pointer disabled:opacity-40',
                                    metode === m ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-200',
                                ]"
                                @click="metode = m; syncDefaults()"
                            >
                                {{ m }}
                            </button>
                        </div>
                        <p v-if="!isOnline" class="mt-1.5 inline-flex items-center gap-1 text-[11px] text-amber-700 font-medium">
                            <WifiOff class="w-3 h-3" /> Mode Offline hanya melayani pembayaran TUNAI murni.
                        </p>
                    </div>

                    <!-- Optional partial saldo mix -->
                    <div v-if="isOnline && metode !== 'SALDO' && siswa.saldo > 0" class="p-3 rounded-xl bg-blue-50/70 border border-blue-100 space-y-2">
                        <label class="flex items-center gap-2 font-semibold text-blue-900 cursor-pointer">
                            <input v-model="pakaiSaldo" type="checkbox" class="rounded text-blue-600" @change="togglePakaiSaldo" />
                            <span>Gabung dengan Saldo ({{ formatRupiah(siswa.saldo) }})</span>
                        </label>
                        <RupiahInput
                            v-if="pakaiSaldo"
                            v-model="nominalSaldoInput"
                            :min="0"
                            :max="Math.min(siswa.saldo, totalDialokasikan)"
                            input-class="w-full px-3 py-1.5 rounded-lg border border-blue-200 bg-white text-right font-bold"
                            @input="syncDefaults"
                        />
                    </div>

                    <!-- Tunai fields -->
                    <template v-if="metode === 'TUNAI'">
                        <div>
                            <label class="block font-semibold text-gray-700 mb-1">Uang Diterima (Rp)</label>
                            <RupiahInput
                                v-model="uangDiterima"
                                :min="0"
                                input-class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm font-bold text-right"
                            />
                        </div>
                        <div v-if="selisihUang > 0" class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 space-y-2">
                            <div class="flex justify-between font-bold text-emerald-800">
                                <span>Selisih Lebih:</span>
                                <span>{{ formatRupiah(selisihUang) }}</span>
                            </div>
                            <label class="flex items-center gap-2 text-emerald-900 cursor-pointer">
                                <input v-model="simpanKelebihanKeSaldo" type="checkbox" class="rounded text-emerald-600" />
                                <span>Simpan kelebihan ke Saldo Siswa (tidak dikembalikan tunai)</span>
                            </label>
                        </div>
                    </template>

                    <!-- Transfer fields -->
                    <template v-if="metode === 'TRANSFER'">
                        <div>
                            <label class="block font-semibold text-gray-700 mb-1">Rekening Tujuan</label>
                            <select v-model="rekeningId" class="w-full px-3 py-2 rounded-xl border border-gray-200">
                                <option v-for="r in rekeningList" :key="r.id" :value="r.id">{{ r.bank }} — {{ r.no_rekening }}</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block font-semibold text-gray-700 mb-1">Tgl Transfer</label>
                                <input v-model="tanggalTransfer" type="date" class="w-full px-2.5 py-2 rounded-xl border border-gray-200" />
                            </div>
                            <div>
                                <label class="block font-semibold text-gray-700 mb-1">Nominal Transfer</label>
                                <RupiahInput
                                    v-model="uangDiterima"
                                    :min="0"
                                    input-class="w-full px-2.5 py-2 rounded-xl border border-gray-200 text-right font-bold"
                                />
                            </div>
                        </div>
                        <div>
                            <label class="block font-semibold text-gray-700 mb-1">No. Referensi (Unik)</label>
                            <input v-model="noReferensi" type="text" placeholder="Opsional / kode mutasi bank" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                        </div>
                        <div>
                            <label class="block font-semibold text-gray-700 mb-1">Bukti Transfer (JPG/PNG/PDF, maks 5MB) *</label>
                            <input type="file" accept=".jpg,.jpeg,.png,.pdf" required class="w-full text-xs" @change="(e: any) => (buktiFile = e.target.files?.[0] ?? null)" />
                        </div>
                        <label class="flex items-center gap-2 font-medium text-gray-700 cursor-pointer">
                            <input v-model="langsungSetujui" type="checkbox" class="rounded text-blue-600" />
                            <span>Langsung setujui &amp; terbitkan kuitansi</span>
                        </label>
                    </template>

                    <div>
                        <label class="block font-semibold text-gray-700 mb-1">Catatan (Opsional)</label>
                        <input v-model="catatan" type="text" placeholder="Catatan transaksi..." class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                    </div>

                    <button
                        type="button"
                        :disabled="submitting || totalDialokasikan <= 0"
                        class="w-full py-3 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white font-bold text-sm shadow-sm cursor-pointer"
                        @click="submitPayment"
                    >
                        {{
                            submitting
                                ? 'Menyimpan...'
                                : isOnline
                                    ? 'Simpan Pembayaran & Terbitkan Kuitansi'
                                    : 'Simpan ke Antrean Offline & Cetak Bukti Sementara'
                        }}
                    </button>
                </div>
            </div>
        </div>

        <div v-else class="bg-white rounded-2xl border border-gray-200 p-12 text-center">
            <Wallet class="w-10 h-10 text-blue-500 mx-auto mb-3" />
            <h3 class="text-base font-bold text-gray-900">Cari Siswa Terlebih Dahulu</h3>
            <p class="text-xs text-gray-500 mt-1">Ketik nama atau NIS siswa di kotak pencarian di atas untuk menampilkan tagihan dan memproses pembayaran.</p>
        </div>

        <OfflineReceiptModal
            :item="tempReceiptModalItem"
            :sekolah-nama="cachedSekolahNama || appInfo.sekolah_nama"
            @close="tempReceiptModalItem = null"
        />
    </AppLayout>
</template>
