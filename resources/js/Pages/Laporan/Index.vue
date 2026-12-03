<script setup lang="ts">
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatRupiah } from '@/utils/format';
import { useAuth } from '@/composables/useAuth';
import { Download } from 'lucide-vue-next';

const props = defineProps<{
    tipe: string;
    filters: Record<string, any>;
    report: {
        judul: string;
        periode: string;
        summary: {
            total_tagihan: number;
            total_diterima: number;
            total_kurang: number;
            jumlah_transaksi: number;
        };
        columns: string[];
        keys: string[];
        money_keys: string[];
        rows: Array<Record<string, any>>;
    };
    tahunList: Array<{ id: number; label: string }>;
    semesterList: Array<{ id: number; nama: string }>;
    jurusanList: Array<{ id: number; nama: string }>;
    kelasList: Array<{ id: number; nama_kelas: string }>;
    jenisList: Array<{ id: number; nama: string }>;
    petugasList: Array<{ id: number; name: string }>;
}>();

const { can } = useAuth();
const form = reactive<Record<string, any>>({
    tipe: props.tipe,
    ...props.filters,
});

const reportTypes = [
    { key: 'harian', label: 'Harian' },
    { key: 'mingguan', label: 'Mingguan' },
    { key: 'bulanan', label: 'Bulanan' },
    { key: 'per_kelas', label: 'Per Kelas' },
    { key: 'per_jurusan', label: 'Per Jurusan' },
    { key: 'per_tahun', label: 'Per Tahun' },
    { key: 'per_semester', label: 'Per Semester' },
    { key: 'tunggakan', label: 'Tunggakan' },
    { key: 'komponen', label: 'Per Komponen' },
    { key: 'metode', label: 'Per Metode' },
    { key: 'gratis_potongan', label: 'Gratis / Potongan' },
    { key: 'piutang', label: 'Piutang' },
];

const reload = () => {
    router.get('/laporan', form, { preserveState: true, replace: true });
};

const exportUrl = (fmt: 'pdf' | 'excel') => {
    const params = new URLSearchParams();
    params.set('format', fmt);
    Object.entries(form).forEach(([k, v]) => {
        if (v !== null && v !== '') params.set(k, String(v));
    });
    return `/laporan/export?${params.toString()}`;
};
</script>

<template>
    <AppLayout title="Laporan Keuangan" subtitle="12 jenis laporan keuangan sekolah siap cetak PDF & ekspor Excel">
        <!-- Report Type Selector Pills -->
        <div class="flex flex-wrap gap-1.5 mb-5">
            <button
                v-for="rt in reportTypes"
                :key="rt.key"
                type="button"
                :class="[
                    'px-3.5 py-2 rounded-xl text-xs font-semibold transition-colors cursor-pointer',
                    form.tipe === rt.key ? 'bg-blue-600 text-white shadow-xs' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50',
                ]"
                @click="form.tipe = rt.key; reload()"
            >
                {{ rt.label }}
            </button>
        </div>

        <!-- Dynamic Filter Bar -->
        <div class="bg-white rounded-2xl border border-gray-200 p-4 mb-5 flex flex-wrap items-end justify-between gap-3 text-xs">
            <div class="flex flex-wrap items-end gap-3">
                <div v-if="['harian', 'mingguan'].includes(form.tipe)">
                    <label class="block font-semibold text-gray-500 mb-1">Tanggal</label>
                    <input v-model="form.tanggal" type="date" class="px-3 py-2 rounded-xl border border-gray-200" @change="reload" />
                </div>
                <div v-if="form.tipe === 'bulanan'">
                    <label class="block font-semibold text-gray-500 mb-1">Bulan</label>
                    <input v-model="form.bulan" type="month" class="px-3 py-2 rounded-xl border border-gray-200" @change="reload" />
                </div>
                <template v-if="form.tipe === 'metode'">
                    <div>
                        <label class="block font-semibold text-gray-500 mb-1">Dari Tanggal</label>
                        <input v-model="form.dari" type="date" class="px-3 py-2 rounded-xl border border-gray-200" @change="reload" />
                    </div>
                    <div>
                        <label class="block font-semibold text-gray-500 mb-1">Sampai Tanggal</label>
                        <input v-model="form.sampai" type="date" class="px-3 py-2 rounded-xl border border-gray-200" @change="reload" />
                    </div>
                </template>
                <div v-if="!['harian', 'mingguan', 'bulanan', 'metode'].includes(form.tipe)">
                    <label class="block font-semibold text-gray-500 mb-1">Tahun Pelajaran</label>
                    <select v-model="form.tahun_id" class="px-3 py-2 rounded-xl border border-gray-200" @change="reload">
                        <option v-for="t in tahunList" :key="t.id" :value="t.id">{{ t.label }}</option>
                    </select>
                </div>
                <div v-if="['harian', 'mingguan', 'bulanan'].includes(form.tipe)">
                    <label class="block font-semibold text-gray-500 mb-1">Metode</label>
                    <select v-model="form.metode" class="px-3 py-2 rounded-xl border border-gray-200" @change="reload">
                        <option value="">Semua</option>
                        <option value="TUNAI">TUNAI</option>
                        <option value="TRANSFER">TRANSFER</option>
                        <option value="SALDO">SALDO</option>
                    </select>
                </div>
                <div v-if="['harian', 'mingguan', 'bulanan'].includes(form.tipe)">
                    <label class="block font-semibold text-gray-500 mb-1">Petugas</label>
                    <select v-model="form.petugas_id" class="px-3 py-2 rounded-xl border border-gray-200" @change="reload">
                        <option value="">Semua Petugas</option>
                        <option v-for="u in petugasList" :key="u.id" :value="u.id">{{ u.name }}</option>
                    </select>
                </div>
            </div>

            <div v-if="can('laporan.ekspor')" class="flex gap-2">
                <a :href="exportUrl('excel')" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-gray-200 bg-white font-semibold hover:bg-gray-50">
                    <Download class="w-3.5 h-3.5" /> Ekspor Excel
                </a>
                <a :href="exportUrl('pdf')" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700">
                    <Download class="w-3.5 h-3.5" /> Cetak / Unduh PDF
                </a>
            </div>
        </div>

        <!-- Mandatory 4 Summary Metrics (FR-LAP-13) -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Total Tagihan</p>
                <p class="text-lg font-extrabold text-gray-900 mt-1">{{ formatRupiah(report.summary.total_tagihan) }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">{{ form.tipe === 'gratis_potongan' ? 'Total Keringanan' : 'Total Diterima' }}</p>
                <p class="text-lg font-extrabold text-emerald-600 mt-1">{{ formatRupiah(report.summary.total_diterima) }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Total Kurang / Piutang</p>
                <p class="text-lg font-extrabold text-red-600 mt-1">{{ formatRupiah(report.summary.total_kurang) }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Jumlah Transaksi / Item</p>
                <p class="text-lg font-extrabold text-blue-600 mt-1">{{ report.summary.jumlah_transaksi }}</p>
            </div>
        </div>

        <!-- Report Table -->
        <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs">
            <div class="px-5 py-4 border-b border-gray-100">
                <h2 class="text-base font-bold text-gray-900">{{ report.judul }}</h2>
                <p class="text-xs text-gray-500">Periode: {{ report.periode }}</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase">
                        <tr>
                            <th v-for="col in report.columns" :key="col" class="py-3 px-4 font-semibold">{{ col }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="(row, rIdx) in report.rows" :key="rIdx" class="hover:bg-gray-50/70">
                            <td
                                v-for="key in report.keys"
                                :key="key"
                                :class="['py-3 px-4', report.money_keys.includes(key) ? 'text-right font-bold text-gray-900' : 'text-gray-700']"
                            >
                                {{ report.money_keys.includes(key) ? formatRupiah(row[key]) : (row[key] ?? '-') }}
                            </td>
                        </tr>
                        <tr v-if="report.rows.length === 0">
                            <td :colspan="report.columns.length" class="py-10 text-center text-gray-400">Tidak ada data untuk filter ini.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
