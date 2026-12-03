<script setup lang="ts">
import { ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatRupiah } from '@/utils/format';
import { useAuth } from '@/composables/useAuth';
import { ArrowLeft, Download, Bell, ChevronDown, ChevronUp, CreditCard } from 'lucide-vue-next';

const props = defineProps<{
    kelas: {
        id: number;
        nama_kelas: string;
        tingkat: string;
        jurusan: string;
        tahun: string;
        semester: string;
        wali_nama: string;
        wali_kontak: string | null;
        total_tagihan: number;
        total_terbayar: number;
        total_kurang: number;
        persen_lunas: number;
        jumlah_siswa: number;
    };
    komponenBreakdown: Array<{
        kode: string;
        nama: string;
        total: number;
        terbayar: number;
        kurang: number;
    }>;
    siswaRows: Array<{
        id: number;
        nis: string;
        nama: string;
        status_siswa: string;
        total_tagihan: number;
        total_terbayar: number;
        total_kurang: number;
        jumlah_menunggak: number;
        status_bayar: string;
        spp_matrix: Record<number, { id?: number; status: string; nominal?: number; sisa?: number }>;
        rincian_kurang: Array<{
            id: number;
            komponen: string;
            keterangan: string;
            nominal: number;
            terbayar: number;
            sisa: number;
            jatuh_tempo: string;
            hari_terlambat: number;
        }>;
    }>;
    bulanHeaders: Record<number, { nama: string; singkat: string }>;
}>();

const { can } = useAuth();
const expandedSiswaId = ref<number | null>(null);
const showRemindModal = ref(false);

const remindForm = useForm({
    kanal: 'BOTH',
    template: 'Yth. Orang Tua/Wali {nama_siswa} ({kelas}), terdapat tunggakan pembayaran ({tagihan}) sebesar {nominal}. Mohon segera diselesaikan.',
});

const toggleExpand = (id: number) => {
    expandedSiswaId.value = expandedSiswaId.value === id ? null : id;
};

const matrixCellClass = (status: string) => {
    switch (status) {
        case 'LUNAS':
            return 'bg-emerald-500 text-white';
        case 'SEBAGIAN':
            return 'bg-amber-400 text-amber-950';
        case 'MENUNGGAK':
            return 'bg-red-500 text-white';
        case 'GRATIS':
            return 'bg-blue-500 text-white';
        case 'BELUM_JATUH_TEMPO':
            return 'bg-gray-200 text-gray-600';
        default:
            return 'bg-gray-100 text-gray-400';
    }
};

const matrixCellShort = (status: string) => {
    switch (status) {
        case 'LUNAS': return 'L';
        case 'SEBAGIAN': return 'S';
        case 'MENUNGGAK': return 'T';
        case 'GRATIS': return 'G';
        case 'BELUM_JATUH_TEMPO': return '•';
        default: return '-';
    }
};

const sendReminder = () => {
    remindForm.post(`/kelas/${props.kelas.id}/ingatkan`, {
        onSuccess: () => {
            showRemindModal.value = false;
        },
    });
};
</script>

<template>
    <AppLayout :title="`Kelas ${kelas.nama_kelas}`" :subtitle="`${kelas.jurusan} · Wali Kelas: ${kelas.wali_nama} · ${kelas.tahun}`">
        <!-- Top Actions -->
        <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
            <Link href="/kelas" class="inline-flex items-center gap-1.5 text-sm font-medium text-gray-600 hover:text-gray-900">
                <ArrowLeft class="w-4 h-4" /> Kembali ke Daftar Kelas
            </Link>
            <div class="flex flex-wrap gap-2">
                <a
                    :href="`/kelas/${kelas.id}/export?format=excel`"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-gray-200 bg-white text-xs font-semibold text-gray-700 hover:bg-gray-50"
                >
                    <Download class="w-3.5 h-3.5" /> Ekspor Excel
                </a>
                <a
                    :href="`/kelas/${kelas.id}/export?format=pdf`"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-gray-200 bg-white text-xs font-semibold text-gray-700 hover:bg-gray-50"
                >
                    <Download class="w-3.5 h-3.5" /> Ekspor PDF
                </a>
                <button
                    v-if="can('notifikasi.kirim')"
                    type="button"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold cursor-pointer"
                    @click="showRemindModal = true"
                >
                    <Bell class="w-3.5 h-3.5" /> Ingatkan Orang Tua Menunggak
                </button>
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Total Tagihan Kelas</p>
                <p class="text-xl font-extrabold text-blue-600 mt-1">{{ formatRupiah(kelas.total_tagihan) }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Total Terbayar</p>
                <p class="text-xl font-extrabold text-emerald-600 mt-1">{{ formatRupiah(kelas.total_terbayar) }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Total Kurang (Persis)</p>
                <p class="text-xl font-extrabold text-red-600 mt-1">{{ formatRupiah(kelas.total_kurang) }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <p class="text-xs text-gray-500">Persentase Pelunasan</p>
                <p class="text-xl font-extrabold text-gray-900 mt-1">{{ kelas.persen_lunas }}% <span class="text-xs font-normal text-gray-500">({{ kelas.jumlah_siswa }} siswa)</span></p>
            </div>
        </div>

        <!-- Rincian Kurang per Komponen -->
        <div class="bg-white rounded-2xl border border-gray-200 p-5 mb-6">
            <h2 class="text-sm font-bold text-gray-900 mb-3">Rincian Kekurangan per Komponen Biaya</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div v-for="c in komponenBreakdown" :key="c.kode" class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                    <p class="text-xs font-bold text-gray-800">{{ c.nama }}</p>
                    <div class="mt-2 space-y-0.5 text-xs">
                        <div class="flex justify-between"><span class="text-gray-500">Tagihan:</span><span>{{ formatRupiah(c.total) }}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Terbayar:</span><span class="text-emerald-600 font-medium">{{ formatRupiah(c.terbayar) }}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Kurang:</span><span class="text-red-600 font-bold">{{ formatRupiah(c.kurang) }}</span></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Legend -->
        <div class="flex flex-wrap items-center gap-3 text-xs text-gray-600 mb-3">
            <span class="font-semibold">Legenda Matriks SPP 12 Bulan:</span>
            <span class="inline-flex items-center gap-1"><span class="w-4 h-4 rounded bg-emerald-500 text-white text-[10px] font-bold flex items-center justify-center">L</span> Lunas</span>
            <span class="inline-flex items-center gap-1"><span class="w-4 h-4 rounded bg-amber-400 text-amber-950 text-[10px] font-bold flex items-center justify-center">S</span> Sebagian</span>
            <span class="inline-flex items-center gap-1"><span class="w-4 h-4 rounded bg-red-500 text-white text-[10px] font-bold flex items-center justify-center">T</span> Menunggak</span>
            <span class="inline-flex items-center gap-1"><span class="w-4 h-4 rounded bg-blue-500 text-white text-[10px] font-bold flex items-center justify-center">G</span> Gratis</span>
            <span class="inline-flex items-center gap-1"><span class="w-4 h-4 rounded bg-gray-200 text-gray-600 text-[10px] font-bold flex items-center justify-center">•</span> Belum Jatuh Tempo</span>
        </div>

        <!-- Student Table + 12-Month SPP Matrix + Drill-down -->
        <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-600 uppercase">
                        <tr>
                            <th class="py-3 px-4 font-semibold">Siswa</th>
                            <th class="py-3 px-2 font-semibold text-center" colspan="12">Matriks SPP (Jul–Jun)</th>
                            <th class="py-3 px-3 font-semibold text-right">Terbayar</th>
                            <th class="py-3 px-3 font-semibold text-right">Kurang</th>
                            <th class="py-3 px-4 font-semibold text-right">Aksi</th>
                        </tr>
                        <tr class="bg-gray-50/70 border-b border-gray-200 text-[10px] text-gray-500">
                            <th class="pb-2 px-4"></th>
                            <th v-for="(h, m) in bulanHeaders" :key="m" class="pb-2 px-0.5 text-center">{{ h.singkat }}</th>
                            <th colspan="3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template v-for="s in siswaRows" :key="s.id">
                            <tr class="hover:bg-gray-50/60">
                                <td class="py-3 px-4">
                                    <Link :href="`/siswa/${s.id}`" class="font-bold text-gray-900 hover:text-blue-600 text-sm">
                                        {{ s.nama }}
                                    </Link>
                                    <div class="text-[11px] text-gray-500">NIS: {{ s.nis }}</div>
                                </td>
                                <td v-for="m in 12" :key="m" class="py-3 px-0.5 text-center">
                                    <span
                                        :class="['inline-flex items-center justify-center w-6 h-6 rounded-md text-[10px] font-bold', matrixCellClass(s.spp_matrix[m]?.status)]"
                                        :title="`Bulan ${m}: ${s.spp_matrix[m]?.status}`"
                                    >
                                        {{ matrixCellShort(s.spp_matrix[m]?.status) }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 text-right font-semibold text-emerald-600">{{ formatRupiah(s.total_terbayar) }}</td>
                                <td class="py-3 px-3 text-right font-bold" :class="s.total_kurang > 0 ? 'text-red-600' : 'text-gray-500'">
                                    {{ formatRupiah(s.total_kurang) }}
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                                    <button
                                        v-if="s.rincian_kurang.length > 0"
                                        type="button"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-100 font-semibold cursor-pointer"
                                        @click="toggleExpand(s.id)"
                                    >
                                        Rincian
                                        <ChevronUp v-if="expandedSiswaId === s.id" class="w-3.5 h-3.5" />
                                        <ChevronDown v-else class="w-3.5 h-3.5" />
                                    </button>
                                    <Link
                                        v-if="can('pembayaran.buat') && s.total_kurang > 0"
                                        :href="`/pembayaran/kasir?siswa_id=${s.id}`"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-600 text-white font-semibold hover:bg-blue-700"
                                    >
                                        <CreditCard class="w-3 h-3" /> Bayar
                                    </Link>
                                </td>
                            </tr>
                            <!-- Drill-down rincian kurang (FR-KLS-05) -->
                            <tr v-if="expandedSiswaId === s.id" class="bg-blue-50/40">
                                <td colspan="16" class="px-6 py-4">
                                    <p class="text-xs font-bold text-gray-800 mb-2">Rincian Tagihan Belum Lunas — {{ s.nama }}</p>
                                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2">
                                        <div
                                            v-for="r in s.rincian_kurang"
                                            :key="r.id"
                                            class="bg-white rounded-xl border border-gray-200 px-3 py-2 flex items-center justify-between"
                                        >
                                            <div>
                                                <p class="font-semibold text-gray-900">{{ r.keterangan }}</p>
                                                <p class="text-[11px] text-gray-500">
                                                    Jatuh tempo: {{ r.jatuh_tempo }}
                                                    <span v-if="r.hari_terlambat > 0" class="text-red-600 font-semibold">
                                                        (Terlambat {{ r.hari_terlambat }} hari)
                                                    </span>
                                                </p>
                                            </div>
                                            <span class="font-bold text-red-600">{{ formatRupiah(r.sisa) }}</span>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Bulk Reminder Modal -->
        <div v-if="showRemindModal" class="fixed inset-0 z-50 bg-gray-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
                <h3 class="text-base font-bold text-gray-900">Kirim Pengingat Massal — {{ kelas.nama_kelas }}</h3>
                <p class="text-xs text-gray-500 mt-1">Pesan dikirim ke orang tua siswa yang memiliki tunggakan lewat jatuh tempo.</p>
                <form class="mt-4 space-y-3" @submit.prevent="sendReminder">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Kanal Pengiriman</label>
                        <select v-model="remindForm.kanal" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm">
                            <option value="BOTH">In-App + WhatsApp</option>
                            <option value="IN_APP">In-App Portal Saja</option>
                            <option value="WHATSAPP">WhatsApp Saja</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Template Pesan</label>
                        <textarea v-model="remindForm.template" rows="4" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-xs" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold cursor-pointer" @click="showRemindModal = false">Batal</button>
                        <button type="submit" :disabled="remindForm.processing" class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold cursor-pointer">
                            Kirim Pengingat
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
