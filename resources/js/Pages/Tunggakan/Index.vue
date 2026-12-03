<script setup lang="ts">
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatRupiah, statusBadgeClass } from '@/utils/format';
import { useAuth } from '@/composables/useAuth';
import { Download, AlertTriangle, CreditCard } from 'lucide-vue-next';

const props = defineProps<{
    items: {
        data: Array<{
            id: number;
            siswa_id: number;
            siswa_nama: string;
            nis: string;
            status_siswa: string;
            kelas: string;
            komponen: string;
            tahun: string;
            keterangan: string;
            jatuh_tempo: string;
            hari_terlambat: number;
            sisa: number;
            flag_kartu_ujian: boolean;
            spp_menunggak_count: number;
        }>;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    buckets: Record<string, { label: string; count: number; total: number }>;
    summary: {
        total_tunggakan: number;
        total_item: number;
        total_siswa: number;
        total_alumni: number;
        batas_flag_ujian: number;
    };
    filters: {
        tahun_id: number | null;
        jurusan_id: number | null;
        kelas_id: number | null;
        jenis_tagihan_id: number | null;
        status_siswa: string;
        aging: string;
        search: string;
    };
    tahunList: Array<{ id: number; label: string }>;
    jurusanList: Array<{ id: number; nama: string }>;
    kelasList: Array<{ id: number; nama_kelas: string }>;
    jenisList: Array<{ id: number; nama: string }>;
}>();

const { can } = useAuth();
const form = reactive({ ...props.filters });

const applyFilter = () => {
    router.get('/tunggakan', form, { preserveState: true, replace: true });
};

const exportUrl = (fmt: 'excel' | 'pdf') => {
    const params = new URLSearchParams();
    params.set('format', fmt);
    Object.entries(form).forEach(([k, v]) => {
        if (v !== null && v !== '') params.set(k, String(v));
    });
    return `/tunggakan/export?${params.toString()}`;
};

const writeOff = (id: number) => {
    const alasan = prompt('Masukkan alasan penghapusan tunggakan (Write-off) dengan persetujuan pimpinan:');
    if (!alasan) return;
    router.post(`/tunggakan/${id}/write-off`, { alasan });
};
</script>

<template>
    <AppLayout title="Monitoring Tunggakan" subtitle="Tagihan lewat jatuh tempo tanpa denda keterlambatan (Siswa Aktif & Alumni)">
        <!-- Summary Cards + Aging Buckets -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-5">
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Total Tunggakan</p>
                <p class="text-xl font-extrabold text-red-600 mt-1">{{ formatRupiah(summary.total_tunggakan) }}</p>
                <p class="text-[11px] text-gray-500 mt-0.5">{{ summary.total_item }} tagihan &middot; {{ summary.total_siswa }} siswa</p>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Tunggakan Alumni / Keluar</p>
                <p class="text-xl font-extrabold text-amber-600 mt-1">{{ formatRupiah(summary.total_alumni) }}</p>
                <button type="button" class="text-[11px] text-blue-600 font-semibold mt-0.5 hover:underline cursor-pointer" @click="form.status_siswa = 'ALUMNI'; applyFilter()">
                    Filter Alumni →
                </button>
            </div>
            <div class="md:col-span-2 bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs font-semibold text-gray-500 mb-2">Umur Tunggakan (Aging)</p>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    <button
                        v-for="(b, key) in buckets"
                        :key="key"
                        type="button"
                        :class="['p-2 rounded-xl border text-left transition-colors cursor-pointer', form.aging === key ? 'bg-blue-50 border-blue-400' : 'bg-gray-50 border-gray-100 hover:bg-gray-100']"
                        @click="form.aging = form.aging === key ? '' : key; applyFilter()"
                    >
                        <p class="text-[10px] font-semibold text-gray-500">{{ b.label }}</p>
                        <p class="text-xs font-bold text-gray-900 mt-0.5">{{ formatRupiah(b.total) }}</p>
                        <p class="text-[10px] text-gray-500">{{ b.count }} item</p>
                    </button>
                </div>
            </div>
        </div>

        <!-- Filters & Export -->
        <div class="bg-white rounded-2xl border border-gray-200 p-4 mb-5 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="flex flex-wrap gap-2">
                <input v-model="form.search" type="text" placeholder="Cari siswa / NIS..." class="px-3 py-2 rounded-xl border border-gray-200" @keyup.enter="applyFilter" />
                <select v-model="form.status_siswa" class="px-3 py-2 rounded-xl border border-gray-200" @change="applyFilter">
                    <option value="">Semua Status Siswa</option>
                    <option value="AKTIF">Siswa Aktif</option>
                    <option value="ALUMNI">Alumni (Lulus/Pindah/Keluar)</option>
                </select>
                <select v-model="form.kelas_id" class="px-3 py-2 rounded-xl border border-gray-200" @change="applyFilter">
                    <option value="">Semua Kelas</option>
                    <option v-for="k in kelasList" :key="k.id" :value="k.id">{{ k.nama_kelas }}</option>
                </select>
                <select v-model="form.jenis_tagihan_id" class="px-3 py-2 rounded-xl border border-gray-200" @change="applyFilter">
                    <option value="">Semua Komponen</option>
                    <option v-for="j in jenisList" :key="j.id" :value="j.id">{{ j.nama }}</option>
                </select>
                <button type="button" class="px-3.5 py-2 rounded-xl bg-blue-600 text-white font-semibold cursor-pointer" @click="applyFilter">Filter</button>
            </div>
            <div v-if="can('tunggakan.ekspor')" class="flex gap-2">
                <a :href="exportUrl('excel')" class="inline-flex items-center gap-1 px-3 py-2 rounded-xl border border-gray-200 font-semibold hover:bg-gray-50">
                    <Download class="w-3.5 h-3.5" /> Excel
                </a>
                <a :href="exportUrl('pdf')" class="inline-flex items-center gap-1 px-3 py-2 rounded-xl border border-gray-200 font-semibold hover:bg-gray-50">
                    <Download class="w-3.5 h-3.5" /> PDF
                </a>
            </div>
        </div>

        <!-- Table -->
        <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase">
                        <tr>
                            <th class="py-3 px-4">Siswa &amp; Status</th>
                            <th class="py-3 px-4">Kelas</th>
                            <th class="py-3 px-4">Tagihan</th>
                            <th class="py-3 px-3">Jatuh Tempo</th>
                            <th class="py-3 px-3 text-right">Sisa Tunggakan</th>
                            <th class="py-3 px-3">Penanda</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="item in items.data" :key="item.id" class="hover:bg-gray-50/70">
                            <td class="py-3 px-4">
                                <Link :href="`/siswa/${item.siswa_id}`" class="font-bold text-gray-900 hover:text-blue-600">{{ item.siswa_nama }}</Link>
                                <div class="flex items-center gap-1.5 mt-0.5">
                                    <span class="text-[11px] text-gray-500">NIS: {{ item.nis }}</span>
                                    <span :class="['px-2 py-0.5 rounded-full text-[10px] font-semibold', statusBadgeClass(item.status_siswa)]">{{ item.status_siswa }}</span>
                                </div>
                            </td>
                            <td class="py-3 px-4">{{ item.kelas }}</td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-gray-900">{{ item.keterangan }}</div>
                                <div class="text-[11px] text-gray-500">{{ item.tahun }} &middot; {{ item.komponen }}</div>
                            </td>
                            <td class="py-3 px-3">
                                <div>{{ item.jatuh_tempo }}</div>
                                <div class="text-red-600 font-semibold">{{ item.hari_terlambat }} hari terlambat</div>
                            </td>
                            <td class="py-3 px-3 text-right font-extrabold text-red-600 text-sm">{{ formatRupiah(item.sisa) }}</td>
                            <td class="py-3 px-3">
                                <span v-if="item.flag_kartu_ujian" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-semibold" title="Penanda kebijakan kartu ujian (bukan blokir E-Rapor)">
                                    <AlertTriangle class="w-3 h-3" /> ≥{{ summary.batas_flag_ujian }} bln SPP
                                </span>
                                <span v-else class="text-gray-400">-</span>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                                <Link v-if="can('pembayaran.buat')" :href="`/pembayaran/kasir?siswa_id=${item.siswa_id}`" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-600 text-white font-semibold">
                                    <CreditCard class="w-3 h-3" /> Bayar
                                </Link>
                                <button v-if="can('tunggakan.write_off')" type="button" class="px-2.5 py-1 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-100 font-semibold cursor-pointer" @click="writeOff(item.id)">
                                    Write-Off
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-gray-100 flex flex-wrap gap-1 justify-end">
                <template v-for="(link, idx) in items.links" :key="idx">
                    <Link v-if="link.url" :href="link.url" :class="['px-3 py-1 rounded-lg text-xs font-semibold', link.active ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700']" v-html="link.label" />
                </template>
            </div>
        </div>
    </AppLayout>
</template>
