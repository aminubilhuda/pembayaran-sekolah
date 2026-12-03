<script setup lang="ts">
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatRupiah } from '@/utils/format';
import { School, Users, ArrowRight } from 'lucide-vue-next';

const props = defineProps<{
    kelasList: Array<{
        id: number;
        nama_kelas: string;
        tingkat: string;
        tingkat_abjad: string | null;
        jurusan: string;
        wali_nama: string;
        wali_kontak: string | null;
        jumlah_siswa: number;
        siswa_menunggak: number;
        total_tagihan: number;
        total_terbayar: number;
        total_kurang: number;
        persen_lunas: number;
    }>;
    filters: {
        tahun_id: number | null;
        semester_id: number | null;
        jurusan_id: number | null;
        tingkat: string | null;
    };
    tahunList: Array<{ id: number; label: string; is_aktif: boolean }>;
    semesterList: Array<{ id: number; nama: string; is_aktif: boolean }>;
    jurusanList: Array<{ id: number; kode: string | null; nama: string }>;
}>();

const filterForm = reactive({
    tahun_id: props.filters.tahun_id ?? '',
    semester_id: props.filters.semester_id ?? '',
    jurusan_id: props.filters.jurusan_id ?? '',
    tingkat: props.filters.tingkat ?? '',
});

const applyFilter = () => {
    router.get('/kelas', filterForm, { preserveState: true, replace: true });
};
</script>

<template>
    <AppLayout title="Kelas & Tunggakan Kelas" subtitle="Pantau kekurangan pembayaran per kelas, wali kelas, dan matriks SPP 12 bulan">
        <!-- Filters -->
        <div class="bg-white rounded-2xl border border-gray-200 p-4 mb-6 flex flex-wrap items-end gap-3">
            <div>
                <label class="block text-[11px] font-semibold text-gray-500 uppercase mb-1">Tahun Pelajaran</label>
                <select v-model="filterForm.tahun_id" class="px-3 py-2 rounded-xl border border-gray-200 text-sm" @change="applyFilter">
                    <option v-for="t in tahunList" :key="t.id" :value="t.id">{{ t.label }}</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-gray-500 uppercase mb-1">Semester</label>
                <select v-model="filterForm.semester_id" class="px-3 py-2 rounded-xl border border-gray-200 text-sm" @change="applyFilter">
                    <option value="">Semua</option>
                    <option v-for="s in semesterList" :key="s.id" :value="s.id">{{ s.nama }}</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-gray-500 uppercase mb-1">Jurusan</label>
                <select v-model="filterForm.jurusan_id" class="px-3 py-2 rounded-xl border border-gray-200 text-sm" @change="applyFilter">
                    <option value="">Semua Jurusan</option>
                    <option v-for="j in jurusanList" :key="j.id" :value="j.id">{{ j.nama }}</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-gray-500 uppercase mb-1">Tingkat</label>
                <select v-model="filterForm.tingkat" class="px-3 py-2 rounded-xl border border-gray-200 text-sm" @change="applyFilter">
                    <option value="">Semua</option>
                    <option value="10">Kelas X (10)</option>
                    <option value="11">Kelas XI (11)</option>
                    <option value="12">Kelas XII (12)</option>
                </select>
            </div>
        </div>

        <!-- Class Cards Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            <div
                v-for="k in kelasList"
                :key="k.id"
                class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs hover:border-blue-300 transition-colors flex flex-col justify-between"
            >
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                                <School class="w-5 h-5" />
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900">{{ k.nama_kelas }}</h3>
                                <p class="text-xs text-gray-500">{{ k.jurusan }}</p>
                            </div>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-700 flex items-center gap-1">
                            <Users class="w-3.5 h-3.5" /> {{ k.jumlah_siswa }}
                        </span>
                    </div>

                    <div class="mt-3 text-xs text-gray-600">
                        Wali Kelas: <span class="font-semibold text-gray-800">{{ k.wali_nama }}</span>
                    </div>

                    <!-- Progress bar -->
                    <div class="mt-4">
                        <div class="flex justify-between text-xs mb-1">
                            <span class="text-gray-500">Persentase Lunas</span>
                            <span class="font-bold text-blue-600">{{ k.persen_lunas }}%</span>
                        </div>
                        <div class="w-full h-2 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-full bg-blue-600 rounded-full" :style="{ width: `${Math.min(100, k.persen_lunas)}%` }" />
                        </div>
                    </div>

                    <!-- Financial grid -->
                    <div class="mt-4 grid grid-cols-3 gap-2 text-xs bg-gray-50 rounded-xl p-3">
                        <div>
                            <p class="text-[11px] text-gray-500">Total Tagihan</p>
                            <p class="font-bold text-gray-900 mt-0.5">{{ formatRupiah(k.total_tagihan) }}</p>
                        </div>
                        <div>
                            <p class="text-[11px] text-gray-500">Terbayar</p>
                            <p class="font-bold text-emerald-600 mt-0.5">{{ formatRupiah(k.total_terbayar) }}</p>
                        </div>
                        <div>
                            <p class="text-[11px] text-gray-500">Total Kurang</p>
                            <p class="font-bold text-red-600 mt-0.5">{{ formatRupiah(k.total_kurang) }}</p>
                        </div>
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-gray-100 flex items-center justify-between">
                    <span class="text-xs font-medium" :class="k.siswa_menunggak > 0 ? 'text-red-600' : 'text-emerald-600'">
                        {{ k.siswa_menunggak > 0 ? `${k.siswa_menunggak} siswa menunggak` : 'Tidak ada tunggakan' }}
                    </span>
                    <Link
                        :href="`/kelas/${k.id}`"
                        class="inline-flex items-center gap-1 text-xs font-semibold text-blue-600 hover:text-blue-800"
                    >
                        Detail &amp; Matriks SPP <ArrowRight class="w-3.5 h-3.5" />
                    </Link>
                </div>
            </div>
        </div>

        <div v-if="kelasList.length === 0" class="bg-white rounded-2xl border border-gray-200 p-10 text-center text-sm text-gray-500">
            Tidak ada data kelas untuk filter yang dipilih.
        </div>
    </AppLayout>
</template>
