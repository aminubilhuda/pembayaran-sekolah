<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatRupiah, statusBadgeClass } from '@/utils/format';
import { useAuth } from '@/composables/useAuth';
import { Search, CreditCard, UserCheck } from 'lucide-vue-next';

const props = defineProps<{
    siswa: {
        data: Array<{
            id: number;
            nis: string;
            nisn: string | null;
            nama: string;
            jurusan: string;
            kelas: string;
            status: string;
            tahun_lulus: number | null;
            saldo: number;
            total_kurang: number;
            total_tunggakan: number;
        }>;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    filters: {
        search: string;
        status: string;
        jurusan_id: number | null;
        kelas_id: number | null;
    };
    jurusanList: Array<{ id: number; nama: string }>;
    kelasList: Array<{ id: number; nama_kelas: string }>;
    kandidatKeluarCount: number;
}>();

const { can } = useAuth();
const form = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
    jurusan_id: props.filters.jurusan_id ?? '',
    kelas_id: props.filters.kelas_id ?? '',
});

const selectedIds = ref<number[]>([]);
const bulkStatus = ref('LULUS');
const bulkTahunLulus = ref(new Date().getFullYear());

const applyFilter = () => {
    router.get('/siswa', form, { preserveState: true, replace: true });
};

const confirmBulk = () => {
    if (selectedIds.value.length === 0) return;
    router.post('/siswa/konfirmasi-massal', {
        siswa_ids: selectedIds.value,
        status: bulkStatus.value,
        tahun_lulus: bulkTahunLulus.value,
    }, {
        onSuccess: () => {
            selectedIds.value = [];
        },
    });
};
</script>

<template>
    <AppLayout title="Daftar Siswa" subtitle="Siswa aktif, kandidat lulus/keluar dari sinkron E-Rapor, dan alumni">
        <div v-if="kandidatKeluarCount > 0" class="mb-4 bg-amber-50 border border-amber-200 text-amber-900 rounded-2xl px-4 py-3 text-xs flex flex-wrap items-center justify-between gap-2">
            <span>
                Terdapat <strong>{{ kandidatKeluarCount }} siswa</strong> berstatus <strong>TIDAK_AKTIF</strong> (tidak lagi muncul di daftar aktif E-Rapor). Konfirmasikan status LULUS/PINDAH/KELUAR agar riwayat tunggakan alumni terklasifikasi rapi.
            </span>
            <button
                type="button"
                class="px-3 py-1 rounded-lg bg-amber-600 text-white font-semibold cursor-pointer"
                @click="form.status = 'TIDAK_AKTIF'; applyFilter()"
            >
                Tampilkan Kandidat
            </button>
        </div>

        <!-- Filters -->
        <div class="bg-white rounded-2xl border border-gray-200 p-4 mb-5 flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-[200px]">
                <label class="block text-[11px] font-semibold text-gray-500 uppercase mb-1">Cari Nama / NIS / NISN</label>
                <div class="relative">
                    <Search class="w-4 h-4 text-gray-400 absolute left-3 top-2.5" />
                    <input
                        v-model="form.search"
                        type="text"
                        placeholder="Ketik nama atau NIS..."
                        class="w-full pl-9 pr-3 py-2 rounded-xl border border-gray-200 text-sm"
                        @keyup.enter="applyFilter"
                    />
                </div>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-gray-500 uppercase mb-1">Status</label>
                <select v-model="form.status" class="px-3 py-2 rounded-xl border border-gray-200 text-sm" @change="applyFilter">
                    <option value="">Semua Status</option>
                    <option value="AKTIF">AKTIF</option>
                    <option value="TIDAK_AKTIF">TIDAK_AKTIF (Kandidat)</option>
                    <option value="LULUS">LULUS (Alumni)</option>
                    <option value="PINDAH">PINDAH</option>
                    <option value="KELUAR">KELUAR</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-gray-500 uppercase mb-1">Jurusan</label>
                <select v-model="form.jurusan_id" class="px-3 py-2 rounded-xl border border-gray-200 text-sm" @change="applyFilter">
                    <option value="">Semua</option>
                    <option v-for="j in jurusanList" :key="j.id" :value="j.id">{{ j.nama }}</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-gray-500 uppercase mb-1">Kelas</label>
                <select v-model="form.kelas_id" class="px-3 py-2 rounded-xl border border-gray-200 text-sm" @change="applyFilter">
                    <option value="">Semua</option>
                    <option v-for="k in kelasList" :key="k.id" :value="k.id">{{ k.nama_kelas }}</option>
                </select>
            </div>
            <button type="button" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-sm font-semibold cursor-pointer" @click="applyFilter">
                Cari
            </button>
        </div>

        <!-- Bulk Status Action Bar -->
        <div v-if="can('siswa.ubah_status') && selectedIds.length > 0" class="mb-4 bg-blue-50 border border-blue-200 rounded-2xl p-3 flex flex-wrap items-center gap-3 text-xs">
            <span class="font-bold text-blue-900">{{ selectedIds.length }} siswa dipilih</span>
            <select v-model="bulkStatus" class="px-2.5 py-1.5 rounded-lg border border-blue-200 bg-white">
                <option value="LULUS">Tandai LULUS</option>
                <option value="PINDAH">Tandai PINDAH</option>
                <option value="KELUAR">Tandai KELUAR</option>
            </select>
            <input v-if="bulkStatus === 'LULUS'" v-model="bulkTahunLulus" type="number" class="w-24 px-2.5 py-1.5 rounded-lg border border-blue-200 bg-white" />
            <button type="button" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white font-semibold flex items-center gap-1 cursor-pointer" @click="confirmBulk">
                <UserCheck class="w-3.5 h-3.5" /> Konfirmasi Status
            </button>
        </div>

        <!-- Table -->
        <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 border-b border-gray-200 text-xs text-gray-500 uppercase">
                        <tr>
                            <th v-if="can('siswa.ubah_status')" class="py-3 px-4 w-8"></th>
                            <th class="py-3 px-4 font-semibold">Siswa</th>
                            <th class="py-3 px-4 font-semibold">Kelas / Jurusan</th>
                            <th class="py-3 px-4 font-semibold">Status</th>
                            <th class="py-3 px-4 font-semibold text-right">Saldo</th>
                            <th class="py-3 px-4 font-semibold text-right">Total Kurang</th>
                            <th class="py-3 px-4 font-semibold text-right">Tunggakan</th>
                            <th class="py-3 px-4 font-semibold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="s in siswa.data" :key="s.id" class="hover:bg-gray-50/70">
                            <td v-if="can('siswa.ubah_status')" class="py-3 px-4">
                                <input v-model="selectedIds" type="checkbox" :value="s.id" class="rounded border-gray-300 text-blue-600" />
                            </td>
                            <td class="py-3 px-4">
                                <Link :href="`/siswa/${s.id}`" class="font-bold text-gray-900 hover:text-blue-600">{{ s.nama }}</Link>
                                <div class="text-xs text-gray-500">NIS: {{ s.nis }} &middot; NISN: {{ s.nisn || '-' }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-medium text-gray-900">{{ s.kelas }}</div>
                                <div class="text-xs text-gray-500">{{ s.jurusan }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <span :class="['px-2.5 py-0.5 rounded-full text-[11px] font-semibold', statusBadgeClass(s.status)]">
                                    {{ s.status }} {{ s.tahun_lulus ? `(${s.tahun_lulus})` : '' }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right font-semibold text-blue-600">{{ formatRupiah(s.saldo) }}</td>
                            <td class="py-3 px-4 text-right font-semibold text-gray-800">{{ formatRupiah(s.total_kurang) }}</td>
                            <td class="py-3 px-4 text-right font-bold" :class="s.total_tunggakan > 0 ? 'text-red-600' : 'text-emerald-600'">
                                {{ formatRupiah(s.total_tunggakan) }}
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                                <Link :href="`/siswa/${s.id}`" class="px-2.5 py-1 rounded-lg border border-gray-200 text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                    Profil
                                </Link>
                                <Link
                                    v-if="can('pembayaran.buat') && s.total_kurang > 0"
                                    :href="`/pembayaran/kasir?siswa_id=${s.id}`"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-600 text-white text-xs font-semibold hover:bg-blue-700"
                                >
                                    <CreditCard class="w-3 h-3" /> Bayar
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <!-- Pagination -->
            <div class="px-4 py-3 border-t border-gray-100 flex flex-wrap gap-1 justify-end">
                <template v-for="(link, idx) in siswa.links" :key="idx">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        :class="['px-3 py-1 rounded-lg text-xs font-semibold', link.active ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200']"
                        v-html="link.label"
                    />
                </template>
            </div>
        </div>
    </AppLayout>
</template>
