<script setup lang="ts">
import { ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatRupiah, statusBadgeClass } from '@/utils/format';
import { useAuth } from '@/composables/useAuth';
import { CreditCard, Printer, Gift, RefreshCw, ArrowLeft } from 'lucide-vue-next';

const props = defineProps<{
    siswa: {
        id: number;
        nis: string;
        nisn: string | null;
        nama: string;
        jenis_kelamin: string | null;
        jurusan: string;
        kelas_aktif: string;
        kontak: string;
        alamat: string | null;
        status: string;
        tahun_lulus: number | null;
        saldo: number;
        total_kurang: number;
        total_tunggakan: number;
    };
    orangTua: Array<{
        id: number;
        hubungan: string;
        nama: string;
        pekerjaan: string | null;
        kontak_masked: string;
        kontak_override: string | null;
        terima_notifikasi: boolean;
    }>;
    tagihan: Array<{
        id: number;
        komponen: string;
        tahun: string;
        keterangan: string;
        nominal_awal: number;
        is_gratis: boolean;
        potongan: number;
        alasan_potongan: string | null;
        nominal_tagihan: number;
        terbayar: number;
        sisa: number;
        jatuh_tempo_label: string;
        hari_terlambat: number;
        status: string;
        tarif_sumber: string | null;
    }>;
    pembayaran: Array<{
        id: number;
        nomor_kuitansi: string;
        tanggal: string;
        metode: string;
        total: number;
        status: string;
        rincian: string;
    }>;
    saldoMutasi: Array<{
        id: number;
        tipe: string;
        nominal: number;
        saldo_setelah: number;
        metode_refund: string | null;
        keterangan: string;
        petugas: string;
        waktu: string;
    }>;
}>();

const { can } = useAuth();
const activeTab = ref<'tagihan' | 'pembayaran' | 'saldo'>('tagihan');
const selectedTagihanIds = ref<number[]>([]);
const showKeringananModal = ref(false);
const targetTagihanId = ref<number | null>(null);
const showRefundModal = ref(false);

const keringananForm = useForm({
    is_gratis: false,
    potongan: 0,
    alasan: '',
});

const refundForm = useForm({
    nominal: props.siswa.saldo,
    metode_refund: 'TUNAI',
    alasan: '',
});

const statusForm = useForm({
    status: props.siswa.status,
    tahun_lulus: props.siswa.tahun_lulus ?? new Date().getFullYear(),
});

const openSingleKeringanan = (t: (typeof props.tagihan)[number]) => {
    targetTagihanId.value = t.id;
    keringananForm.is_gratis = t.is_gratis;
    keringananForm.potongan = t.potongan;
    keringananForm.alasan = t.alasan_potongan ?? '';
    showKeringananModal.value = true;
};

const openBulkKeringanan = () => {
    targetTagihanId.value = null;
    keringananForm.is_gratis = false;
    keringananForm.potongan = 0;
    keringananForm.alasan = '';
    showKeringananModal.value = true;
};

const submitKeringanan = () => {
    if (targetTagihanId.value) {
        keringananForm.post(`/tagihan/${targetTagihanId.value}/keringanan`, {
            onSuccess: () => (showKeringananModal.value = false),
        });
    } else {
        keringananForm
            .transform((d) => ({ ...d, tagihan_ids: selectedTagihanIds.value }))
            .post('/tagihan/keringanan-massal', {
                onSuccess: () => {
                    showKeringananModal.value = false;
                    selectedTagihanIds.value = [];
                },
            });
    }
};

const submitRefund = () => {
    refundForm.post(`/saldo/${props.siswa.id}/refund`, {
        onSuccess: () => (showRefundModal.value = false),
    });
};

const updateStatus = () => {
    statusForm.patch(`/siswa/${props.siswa.id}/status`);
};
</script>

<template>
    <AppLayout :title="siswa.nama" :subtitle="`NIS ${siswa.nis} · ${siswa.kelas_aktif} · ${siswa.jurusan}`">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
            <Link href="/siswa" class="inline-flex items-center gap-1.5 text-sm font-medium text-gray-600 hover:text-gray-900">
                <ArrowLeft class="w-4 h-4" /> Kembali ke Daftar Siswa
            </Link>
            <div class="flex flex-wrap gap-2">
                <Link
                    v-if="can('pembayaran.buat')"
                    :href="`/pembayaran/kasir?siswa_id=${siswa.id}`"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold"
                >
                    <CreditCard class="w-4 h-4" /> Input Pembayaran Siswa Ini
                </Link>
                <button
                    v-if="can('saldo.refund') && siswa.saldo > 0"
                    type="button"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-blue-200 bg-blue-50 text-blue-700 text-xs font-semibold hover:bg-blue-100 cursor-pointer"
                    @click="showRefundModal = true"
                >
                    <RefreshCw class="w-3.5 h-3.5" /> Refund Saldo ({{ formatRupiah(siswa.saldo) }})
                </button>
            </div>
        </div>

        <!-- Student Overview Cards -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Status Siswa</p>
                <div class="mt-1.5 flex items-center gap-2">
                    <span :class="['px-2.5 py-0.5 rounded-full text-xs font-semibold', statusBadgeClass(siswa.status)]">
                        {{ siswa.status }}
                    </span>
                    <span v-if="siswa.tahun_lulus" class="text-xs text-gray-500">Angkatan {{ siswa.tahun_lulus }}</span>
                </div>
                <form v-if="can('siswa.ubah_status')" class="mt-3 flex gap-1.5" @submit.prevent="updateStatus">
                    <select v-model="statusForm.status" class="px-2 py-1 rounded-lg border border-gray-200 text-xs">
                        <option value="AKTIF">AKTIF</option>
                        <option value="LULUS">LULUS</option>
                        <option value="PINDAH">PINDAH</option>
                        <option value="KELUAR">KELUAR</option>
                        <option value="TIDAK_AKTIF">TIDAK_AKTIF</option>
                    </select>
                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-gray-800 text-white text-xs font-semibold cursor-pointer">Ubah</button>
                </form>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Total Kurang Tagihan</p>
                <p class="text-xl font-extrabold text-gray-900 mt-1">{{ formatRupiah(siswa.total_kurang) }}</p>
                <p class="text-xs text-red-600 mt-1">Lewat Jatuh Tempo: {{ formatRupiah(siswa.total_tunggakan) }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Saldo Siswa (Kelebihan Bayar)</p>
                <p class="text-xl font-extrabold text-blue-600 mt-1">{{ formatRupiah(siswa.saldo) }}</p>
                <p class="text-xs text-gray-500 mt-1">Dapat dipakai bayar atau di-refund</p>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Kontak Orang Tua / Wali</p>
                <div class="mt-1 space-y-1 text-xs">
                    <div v-for="o in orangTua" :key="o.id" class="flex justify-between">
                        <span class="font-medium text-gray-800">{{ o.hubungan }}: {{ o.nama }}</span>
                        <span class="text-gray-500">{{ o.kontak_masked }}</span>
                    </div>
                    <p v-if="orangTua.length === 0" class="text-gray-400">Belum ada data orang tua</p>
                </div>
            </div>
        </div>

        <!-- Tabs -->
        <div class="flex items-center gap-2 mb-4">
            <button
                v-for="tab in [
                    { key: 'tagihan', label: `Daftar Tagihan (${tagihan.length})` },
                    { key: 'pembayaran', label: `Riwayat Pembayaran (${pembayaran.length})` },
                    { key: 'saldo', label: `Buku Besar Saldo (${saldoMutasi.length})` },
                ]"
                :key="tab.key"
                type="button"
                :class="[
                    'px-4 py-2 rounded-xl text-xs font-semibold transition-colors cursor-pointer',
                    activeTab === tab.key ? 'bg-blue-600 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50',
                ]"
                @click="activeTab = tab.key as any"
            >
                {{ tab.label }}
            </button>
        </div>

        <!-- Tab 1: Tagihan & Gratis/Potongan -->
        <div v-if="activeTab === 'tagihan'" class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs">
            <div v-if="can('tagihan.gratis_potongan') && selectedTagihanIds.length > 0" class="p-3 bg-blue-50 border-b border-blue-100 flex items-center justify-between">
                <span class="text-xs font-bold text-blue-900">{{ selectedTagihanIds.length }} tagihan dipilih</span>
                <button type="button" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-semibold cursor-pointer" @click="openBulkKeringanan">
                    <Gift class="w-3.5 h-3.5" /> Terapkan Gratis / Potongan Massal
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase">
                        <tr>
                            <th v-if="can('tagihan.gratis_potongan')" class="py-3 px-4 w-8"></th>
                            <th class="py-3 px-4 font-semibold">Tagihan &amp; Sumber Tarif</th>
                            <th class="py-3 px-3 font-semibold">Jatuh Tempo</th>
                            <th class="py-3 px-3 font-semibold text-right">Nominal Asli</th>
                            <th class="py-3 px-3 font-semibold text-right">Gratis / Potongan</th>
                            <th class="py-3 px-3 font-semibold text-right">Harus Bayar</th>
                            <th class="py-3 px-3 font-semibold text-right">Terbayar</th>
                            <th class="py-3 px-3 font-semibold text-right">Sisa</th>
                            <th class="py-3 px-3 font-semibold">Status</th>
                            <th v-if="can('tagihan.gratis_potongan')" class="py-3 px-4 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="t in tagihan" :key="t.id" class="hover:bg-gray-50/70">
                            <td v-if="can('tagihan.gratis_potongan')" class="py-3 px-4">
                                <input v-model="selectedTagihanIds" type="checkbox" :value="t.id" class="rounded border-gray-300 text-blue-600" />
                            </td>
                            <td class="py-3 px-4">
                                <p class="font-bold text-gray-900">{{ t.keterangan }}</p>
                                <p class="text-[11px] text-gray-500">{{ t.tahun }} &middot; {{ t.tarif_sumber || t.komponen }}</p>
                            </td>
                            <td class="py-3 px-3">
                                <div>{{ t.jatuh_tempo_label }}</div>
                                <div v-if="t.hari_terlambat > 0" class="text-[11px] font-semibold text-red-600">+{{ t.hari_terlambat }} hari</div>
                            </td>
                            <td class="py-3 px-3 text-right">{{ formatRupiah(t.nominal_awal) }}</td>
                            <td class="py-3 px-3 text-right">
                                <span v-if="t.is_gratis" class="text-blue-600 font-bold">GRATIS</span>
                                <span v-else-if="t.potongan > 0" class="text-blue-600 font-semibold">-{{ formatRupiah(t.potongan) }}</span>
                                <span v-else class="text-gray-400">-</span>
                                <div v-if="t.alasan_potongan" class="text-[10px] text-gray-500">{{ t.alasan_potongan }}</div>
                            </td>
                            <td class="py-3 px-3 text-right font-semibold">{{ formatRupiah(t.nominal_tagihan) }}</td>
                            <td class="py-3 px-3 text-right text-emerald-600 font-semibold">{{ formatRupiah(t.terbayar) }}</td>
                            <td class="py-3 px-3 text-right font-bold" :class="t.sisa > 0 ? 'text-red-600' : 'text-gray-500'">{{ formatRupiah(t.sisa) }}</td>
                            <td class="py-3 px-3">
                                <span :class="['px-2 py-0.5 rounded-full text-[10px] font-semibold', statusBadgeClass(t.status)]">{{ t.status }}</span>
                            </td>
                            <td v-if="can('tagihan.gratis_potongan')" class="py-3 px-4 text-right">
                                <button
                                    type="button"
                                    class="px-2.5 py-1 rounded-lg border border-blue-200 text-blue-700 hover:bg-blue-50 font-semibold cursor-pointer"
                                    @click="openSingleKeringanan(t)"
                                >
                                    Gratis/Potongan
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tab 2: Riwayat Pembayaran -->
        <div v-if="activeTab === 'pembayaran'" class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs">
            <table class="w-full text-left text-xs">
                <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase">
                    <tr>
                        <th class="py-3 px-4">No. Kuitansi</th>
                        <th class="py-3 px-4">Tanggal</th>
                        <th class="py-3 px-4">Rincian</th>
                        <th class="py-3 px-4">Metode</th>
                        <th class="py-3 px-4 text-right">Total</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Kuitansi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="p in pembayaran" :key="p.id">
                        <td class="py-3 px-4 font-bold text-gray-900">{{ p.nomor_kuitansi }}</td>
                        <td class="py-3 px-4 text-gray-600">{{ p.tanggal }}</td>
                        <td class="py-3 px-4 text-gray-700">{{ p.rincian }}</td>
                        <td class="py-3 px-4 font-medium">{{ p.metode }}</td>
                        <td class="py-3 px-4 text-right font-bold">{{ formatRupiah(p.total) }}</td>
                        <td class="py-3 px-4">
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-semibold', statusBadgeClass(p.status)]">{{ p.status }}</span>
                        </td>
                        <td class="py-3 px-4 text-right">
                            <a :href="`/pembayaran/${p.id}/kuitansi`" target="_blank" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 font-semibold">
                                <Printer class="w-3.5 h-3.5" /> PDF
                            </a>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Tab 3: Buku Besar Saldo -->
        <div v-if="activeTab === 'saldo'" class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs">
            <table class="w-full text-left text-xs">
                <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase">
                    <tr>
                        <th class="py-3 px-4">Waktu</th>
                        <th class="py-3 px-4">Tipe</th>
                        <th class="py-3 px-4">Keterangan</th>
                        <th class="py-3 px-4 text-right">Mutasi</th>
                        <th class="py-3 px-4 text-right">Saldo Setelah</th>
                        <th class="py-3 px-4">Petugas</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="m in saldoMutasi" :key="m.id">
                        <td class="py-3 px-4 text-gray-600">{{ m.waktu }}</td>
                        <td class="py-3 px-4 font-bold">{{ m.tipe }} {{ m.metode_refund ? `(${m.metode_refund})` : '' }}</td>
                        <td class="py-3 px-4">{{ m.keterangan }}</td>
                        <td class="py-3 px-4 text-right font-bold" :class="m.nominal >= 0 ? 'text-emerald-600' : 'text-red-600'">
                            {{ m.nominal >= 0 ? '+' : '' }}{{ formatRupiah(m.nominal) }}
                        </td>
                        <td class="py-3 px-4 text-right font-bold text-gray-900">{{ formatRupiah(m.saldo_setelah) }}</td>
                        <td class="py-3 px-4 text-gray-600">{{ m.petugas }}</td>
                    </tr>
                    <tr v-if="saldoMutasi.length === 0">
                        <td colspan="6" class="py-8 text-center text-gray-400">Belum ada mutasi saldo.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Modal Gratis / Potongan -->
        <div v-if="showKeringananModal" class="fixed inset-0 z-50 bg-gray-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
                <h3 class="text-base font-bold text-gray-900">
                    {{ targetTagihanId ? 'Gratis / Potongan Tagihan' : `Gratis / Potongan Massal (${selectedTagihanIds.length} tagihan)` }}
                </h3>
                <p class="text-xs text-gray-500 mt-1">Berlaku langsung tanpa persetujuan. Jika melebihi yang sudah dibayar, selisih otomatis masuk saldo siswa.</p>
                <form class="mt-4 space-y-3" @submit.prevent="submitKeringanan">
                    <label class="flex items-center gap-2 text-sm font-semibold text-gray-800 cursor-pointer">
                        <input v-model="keringananForm.is_gratis" type="checkbox" class="rounded border-gray-300 text-blue-600" />
                        <span>Centang Gratis (Nominal harus dibayar = Rp 0)</span>
                    </label>
                    <div v-if="!keringananForm.is_gratis">
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Potongan Nominal (Rp)</label>
                        <input v-model.number="keringananForm.potongan" type="number" min="0" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Alasan (Opsional)</label>
                        <input v-model="keringananForm.alasan" type="text" placeholder="Contoh: Yatim / Prestasi / Keringanan" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold cursor-pointer" @click="showKeringananModal = false">Batal</button>
                        <button type="submit" :disabled="keringananForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-semibold cursor-pointer">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Refund Saldo -->
        <div v-if="showRefundModal" class="fixed inset-0 z-50 bg-gray-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
                <h3 class="text-base font-bold text-gray-900">Refund Saldo Siswa</h3>
                <p class="text-xs text-gray-500 mt-1">Saldo tersedia: <strong>{{ formatRupiah(siswa.saldo) }}</strong></p>
                <form class="mt-4 space-y-3" @submit.prevent="submitRefund">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Nominal Refund (Rp)</label>
                        <input v-model.number="refundForm.nominal" type="number" :max="siswa.saldo" min="1" required class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Metode Refund</label>
                        <select v-model="refundForm.metode_refund" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm">
                            <option value="TUNAI">Tunai</option>
                            <option value="TRANSFER">Transfer</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Alasan Refund (Wajib)</label>
                        <input v-model="refundForm.alasan" type="text" required placeholder="Contoh: Pengembalian kelebihan bayar siswa lulus" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold cursor-pointer" @click="showRefundModal = false">Batal</button>
                        <button type="submit" :disabled="refundForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-semibold cursor-pointer">
                            Proses Refund
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
