<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatRupiah, statusBadgeClass } from '@/utils/format';
import { useAuth } from '@/composables/useAuth';
import { Plus, Gift, Search, Ban, Pencil, Loader2 } from 'lucide-vue-next';

const props = defineProps<{
    tagihan: {
        data: Array<{
            id: number;
            siswa_id: number;
            siswa_nama: string;
            nis: string;
            kelas: string;
            komponen: string;
            keterangan: string;
            nominal_awal: number;
            is_gratis: boolean;
            potongan: number;
            alasan_potongan: string | null;
            nominal_tagihan: number;
            terbayar: number;
            sisa: number;
            jatuh_tempo: string;
            hari_terlambat: number;
            status: string;
        }>;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    filters: {
        tahun_id: number | null;
        jenis_tagihan_id: number | null;
        kelas_id: number | null;
        status: string;
        search: string;
        hanya_keringanan: boolean;
    };
    tahunList: Array<{ id: number; label: string; is_aktif: boolean; is_ditutup: boolean }>;
    jenisList: Array<{ id: number; kode: string; nama: string; berulang: boolean }>;
    jurusanList: Array<{ id: number; nama: string }>;
    kelasList: Array<{ id: number; nama_kelas: string }>;
    siswaAktifList: Array<{ id: number; nis: string; nama: string }>;
    batches: Array<{
        id: number;
        judul: string;
        komponen: string;
        jumlah_dibuat: number;
        jumlah_dilewati: number;
        total_nominal: number;
        bisa_dibatalkan_count: number;
        pembuat: string;
        waktu: string;
    }>;
}>();

const { can } = useAuth();
const filterForm = reactive({ ...props.filters });
const selectedIds = ref<number[]>([]);
const showGenerateModal = ref(false);
const showKeringananModal = ref(false);
const targetTagihanId = ref<number | null>(null);
const previewData = ref<{ jumlah_siswa: number; akan_dibuat: number; sudah_ada: number; tanpa_tarif: number; total_nominal: number } | null>(null);
const isPreviewing = ref(false);
const previewError = ref<string | null>(null);

const genForm = useForm({
    tahun_id: props.filters.tahun_id ?? props.tahunList[0]?.id,
    jenis_tagihan_id: props.jenisList[0]?.id ?? 1,
    target_type: 'SEMUA',
    jurusan_ids: [] as number[],
    tingkat: '10',
    kelas_id: '' as number | string,
    siswa_ids: [] as number[],
    bulan_list: [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
    keterangan: '',
    nominal_custom: '' as number | string,
    jatuh_tempo: new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10),
});

const selectedJenis = computed(() => props.jenisList.find((j) => j.id === genForm.jenis_tagihan_id));
const isSppSelected = computed(() => selectedJenis.value?.berulang || selectedJenis.value?.kode === 'SPP');

const keringananForm = useForm({
    is_gratis: false,
    potongan: 0,
    alasan: '',
});

const applyFilter = () => {
    router.get('/tagihan', filterForm, { preserveState: true, replace: true });
};

const runPreview = async () => {
    if (isPreviewing.value || genForm.processing) return;
    isPreviewing.value = true;
    previewError.value = null;
    try {
        const res = await axios.post('/tagihan/preview', genForm.data());
        previewData.value = res.data;
    } catch (e: any) {
        previewData.value = null;
        previewError.value = e.response?.data?.message || 'Gagal menghitung preview tagihan. Periksa kembali isian form.';
    } finally {
        isPreviewing.value = false;
    }
};

const submitGenerate = () => {
    if (genForm.processing) return;
    previewError.value = null;
    genForm.post('/tagihan/generate', {
        onSuccess: () => {
            showGenerateModal.value = false;
            previewData.value = null;
        },
    });
};

const openSingleKeringanan = (t: (typeof props.tagihan.data)[number]) => {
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
            .transform((d) => ({ ...d, tagihan_ids: selectedIds.value }))
            .post('/tagihan/keringanan-massal', {
                onSuccess: () => {
                    showKeringananModal.value = false;
                    selectedIds.value = [];
                },
            });
    }
};

const cancelTagihan = (id: number) => {
    const alasan = prompt('Masukkan alasan pembatalan tagihan:');
    if (!alasan) return;
    router.post(`/tagihan/${id}/batal`, { alasan });
};

const cancelSelected = () => {
    if (selectedIds.value.length === 0) return;
    const alasan = prompt(`Batalkan ${selectedIds.value.length} tagihan yang dipilih? Masukkan alasan pembatalan:`);
    if (!alasan) return;
    router.post('/tagihan/batal-massal', {
        tagihan_ids: selectedIds.value,
        alasan,
    }, {
        onSuccess: () => {
            selectedIds.value = [];
        },
    });
};

const cancelBatch = (id: number, judul: string) => {
    const alasan = prompt(`Batalkan seluruh tagihan belum dibayar pada batch "${judul}"?\nMasukkan alasan pembatalan:`);
    if (!alasan) return;
    router.post(`/tagihan/batch/${id}/batal`, { alasan });
};

const editNominalTagihan = (t: (typeof props.tagihan.data)[number]) => {
    const input = prompt(`Ubah nominal awal untuk "${t.keterangan}" (${t.siswa_nama}):`, String(t.nominal_awal));
    if (input === null) return;
    const nominal = Number(input);
    if (Number.isNaN(nominal) || nominal < 0) return;
    const alasan = prompt('Masukkan alasan perubahan nominal:') || 'Koreksi nominal tagihan';
    router.patch(`/tagihan/${t.id}/nominal`, { nominal_awal: nominal, alasan });
};
</script>

<template>
    <AppLayout title="Tagihan & Keringanan" subtitle="Generate tagihan SPP / komponen / custom secara idempoten serta atur gratis & potongan">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative">
                    <Search class="w-4 h-4 text-gray-400 absolute left-3 top-2.5" />
                    <input
                        v-model="filterForm.search"
                        type="text"
                        placeholder="Cari siswa / tagihan..."
                        class="pl-9 pr-3 py-2 rounded-xl border border-gray-200 bg-white text-sm"
                        @keyup.enter="applyFilter"
                    />
                </div>
                <select v-model="filterForm.jenis_tagihan_id" class="px-3 py-2 rounded-xl border border-gray-200 bg-white text-xs" @change="applyFilter">
                    <option value="">Semua Komponen</option>
                    <option v-for="j in jenisList" :key="j.id" :value="j.id">{{ j.nama }}</option>
                </select>
                <select v-model="filterForm.kelas_id" class="px-3 py-2 rounded-xl border border-gray-200 bg-white text-xs" @change="applyFilter">
                    <option value="">Semua Kelas</option>
                    <option v-for="k in kelasList" :key="k.id" :value="k.id">{{ k.nama_kelas }}</option>
                </select>
                <select v-model="filterForm.status" class="px-3 py-2 rounded-xl border border-gray-200 bg-white text-xs" @change="applyFilter">
                    <option value="">Semua Status</option>
                    <option value="BELUM_BAYAR">BELUM_BAYAR</option>
                    <option value="JATUH_TEMPO">JATUH_TEMPO</option>
                    <option value="SEBAGIAN">SEBAGIAN</option>
                    <option value="LUNAS">LUNAS</option>
                    <option value="GRATIS">GRATIS</option>
                </select>
                <label class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-200 px-3 py-2 rounded-xl cursor-pointer">
                    <input v-model="filterForm.hanya_keringanan" type="checkbox" class="rounded border-gray-300 text-blue-600" @change="applyFilter" />
                    <span>Gratis/Potongan saja</span>
                </label>
            </div>

            <button
                v-if="can('tagihan.generate')"
                type="button"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-sm cursor-pointer"
                @click="showGenerateModal = true"
            >
                <Plus class="w-4 h-4" /> Generate Tagihan Baru
            </button>
        </div>

        <!-- Bulk Action Bar -->
        <div v-if="(can('tagihan.gratis_potongan') || can('tagihan.batal')) && selectedIds.length > 0" class="mb-4 bg-blue-50 border border-blue-200 rounded-2xl p-3 flex flex-wrap items-center justify-between gap-2">
            <span class="text-xs font-bold text-blue-900">{{ selectedIds.length }} tagihan dipilih</span>
            <div class="flex flex-wrap gap-2">
                <button v-if="can('tagihan.gratis_potongan')" type="button" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-blue-600 text-white text-xs font-semibold cursor-pointer" @click="openBulkKeringanan">
                    <Gift class="w-3.5 h-3.5" /> Gratis / Potongan Massal
                </button>
                <button v-if="can('tagihan.batal')" type="button" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-red-600 text-white text-xs font-semibold cursor-pointer" @click="cancelSelected">
                    <Ban class="w-3.5 h-3.5" /> Batalkan Massal
                </button>
            </div>
        </div>

        <!-- Table -->
        <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs mb-6">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase">
                        <tr>
                            <th v-if="can('tagihan.gratis_potongan')" class="py-3 px-4 w-8"></th>
                            <th class="py-3 px-4">Siswa &amp; Kelas</th>
                            <th class="py-3 px-4">Tagihan</th>
                            <th class="py-3 px-3">Jatuh Tempo</th>
                            <th class="py-3 px-3 text-right">Asli</th>
                            <th class="py-3 px-3 text-right">Gratis / Potongan</th>
                            <th class="py-3 px-3 text-right">Harus Bayar</th>
                            <th class="py-3 px-3 text-right">Sisa</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="t in tagihan.data" :key="t.id" class="hover:bg-gray-50/70">
                            <td v-if="can('tagihan.gratis_potongan')" class="py-3 px-4">
                                <input v-model="selectedIds" type="checkbox" :value="t.id" class="rounded border-gray-300 text-blue-600" />
                            </td>
                            <td class="py-3 px-4">
                                <Link :href="`/siswa/${t.siswa_id}`" class="font-bold text-gray-900 hover:text-blue-600">{{ t.siswa_nama }}</Link>
                                <div class="text-[11px] text-gray-500">{{ t.nis }} &middot; {{ t.kelas }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-gray-900">{{ t.keterangan }}</div>
                                <div class="text-[11px] text-gray-500">{{ t.komponen }}</div>
                            </td>
                            <td class="py-3 px-3">
                                <div>{{ t.jatuh_tempo }}</div>
                                <div v-if="t.hari_terlambat > 0" class="text-[10px] font-semibold text-red-600">+{{ t.hari_terlambat }} hari</div>
                            </td>
                            <td class="py-3 px-3 text-right">{{ formatRupiah(t.nominal_awal) }}</td>
                            <td class="py-3 px-3 text-right">
                                <span v-if="t.is_gratis" class="text-blue-600 font-bold">GRATIS</span>
                                <span v-else-if="t.potongan > 0" class="text-blue-600 font-semibold">-{{ formatRupiah(t.potongan) }}</span>
                                <span v-else class="text-gray-400">-</span>
                            </td>
                            <td class="py-3 px-3 text-right font-semibold">{{ formatRupiah(t.nominal_tagihan) }}</td>
                            <td class="py-3 px-3 text-right font-bold" :class="t.sisa > 0 ? 'text-red-600' : 'text-gray-500'">{{ formatRupiah(t.sisa) }}</td>
                            <td class="py-3 px-3">
                                <span :class="['px-2 py-0.5 rounded-full text-[10px] font-semibold', statusBadgeClass(t.status)]">{{ t.status }}</span>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                                <button
                                    v-if="can('tagihan.gratis_potongan')"
                                    type="button"
                                    class="px-2 py-1 rounded-lg border border-blue-200 text-blue-700 font-semibold hover:bg-blue-50 cursor-pointer"
                                    @click="openSingleKeringanan(t)"
                                >
                                    Gratis/Potongan
                                </button>
                                <button
                                    v-if="can('tagihan.ubah') && t.terbayar === 0 && t.status !== 'DIBATALKAN'"
                                    type="button"
                                    title="Edit nominal awal"
                                    class="p-1 rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-100 cursor-pointer"
                                    @click="editNominalTagihan(t)"
                                >
                                    <Pencil class="w-3.5 h-3.5" />
                                </button>
                                <button
                                    v-if="can('tagihan.batal') && t.terbayar === 0 && t.status !== 'DIBATALKAN'"
                                    type="button"
                                    title="Batalkan tagihan"
                                    class="p-1 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 cursor-pointer"
                                    @click="cancelTagihan(t.id)"
                                >
                                    <Ban class="w-3.5 h-3.5" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-gray-100 flex flex-wrap gap-1 justify-end">
                <template v-for="(link, idx) in tagihan.links" :key="idx">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        :class="['px-3 py-1 rounded-lg text-xs font-semibold', link.active ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700']"
                        v-html="link.label"
                    />
                </template>
            </div>
        </div>

        <!-- Batch Generate History -->
        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
            <h3 class="text-sm font-bold text-gray-900 mb-3">Riwayat Batch Generate Tagihan</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3 text-xs">
                <div v-for="b in batches" :key="b.id" class="p-3 rounded-xl border border-gray-100 bg-gray-50">
                    <p class="font-bold text-gray-900">{{ b.judul }}</p>
                    <p class="text-[11px] text-gray-500 mt-0.5">{{ b.waktu }} &middot; oleh {{ b.pembuat }}</p>
                    <div class="mt-2 flex items-center justify-between text-[11px]">
                        <span class="text-emerald-700 font-semibold">+{{ b.jumlah_dibuat }} dibuat ({{ b.jumlah_dilewati }} dilewati)</span>
                        <span class="font-bold">{{ formatRupiah(b.total_nominal) }}</span>
                    </div>
                    <div v-if="can('tagihan.batal') && b.bisa_dibatalkan_count > 0" class="mt-2 pt-2 border-t border-gray-200 flex items-center justify-between">
                        <span class="text-[11px] text-gray-500">{{ b.bisa_dibatalkan_count }} belum dibayar</span>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-red-50 text-red-700 border border-red-200 text-[11px] font-semibold hover:bg-red-100 cursor-pointer"
                            @click="cancelBatch(b.id, b.judul)"
                        >
                            <Ban class="w-3 h-3" /> Batalkan Batch
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Generate Tagihan -->
        <div v-if="showGenerateModal" class="fixed inset-0 z-50 bg-gray-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-xl max-h-[90vh] overflow-y-auto">
                <h3 class="text-base font-bold text-gray-900">Generate Tagihan Baru (Idempoten)</h3>
                <p class="text-xs text-gray-500 mt-1">Tagihan yang sudah pernah dibuat untuk siswa &amp; periode yang sama tidak akan diduplikasi.</p>

                <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div>
                        <label class="block font-semibold mb-1">Tahun Pelajaran</label>
                        <select v-model="genForm.tahun_id" class="w-full px-3 py-2 rounded-xl border border-gray-200">
                            <option v-for="t in tahunList.filter((x) => !x.is_ditutup)" :key="t.id" :value="t.id">{{ t.label }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Komponen Biaya</label>
                        <select v-model="genForm.jenis_tagihan_id" class="w-full px-3 py-2 rounded-xl border border-gray-200">
                            <option v-for="j in jenisList" :key="j.id" :value="j.id">{{ j.nama }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Sasaran</label>
                        <select v-model="genForm.target_type" class="w-full px-3 py-2 rounded-xl border border-gray-200">
                            <option value="SEMUA">Seluruh Siswa Aktif</option>
                            <option value="TINGKAT">Per Tingkat (X/XI/XII)</option>
                            <option value="JURUSAN">Per Jurusan</option>
                            <option value="KELAS">Per Kelas</option>
                            <option value="SISWA">Siswa Tertentu</option>
                        </select>
                    </div>

                    <div v-if="genForm.target_type === 'JURUSAN'" class="sm:col-span-2">
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block font-semibold">Pilih Jurusan (Bisa Lebih dari 1)</label>
                            <div class="space-x-2 text-[11px]">
                                <button type="button" class="text-blue-600 font-semibold hover:underline cursor-pointer" @click="genForm.jurusan_ids = jurusanList.map((j) => j.id)">
                                    Pilih Semua
                                </button>
                                <button type="button" class="text-gray-500 hover:underline cursor-pointer" @click="genForm.jurusan_ids = []">
                                    Bersihkan
                                </button>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-36 overflow-y-auto">
                            <label
                                v-for="j in jurusanList"
                                :key="j.id"
                                :class="[
                                    'flex items-center gap-2 px-3 py-2 rounded-xl border cursor-pointer transition-colors',
                                    genForm.jurusan_ids.includes(j.id) ? 'bg-blue-50 border-blue-400 text-blue-900 font-semibold' : 'border-gray-200 hover:bg-gray-50',
                                ]"
                            >
                                <input v-model="genForm.jurusan_ids" type="checkbox" :value="j.id" class="rounded text-blue-600" />
                                <span class="truncate">{{ j.nama }}</span>
                            </label>
                        </div>
                        <p v-if="genForm.jurusan_ids.length === 0" class="text-[11px] text-amber-700 mt-1">Pilih minimal 1 jurusan.</p>
                    </div>
                    <div v-if="genForm.target_type === 'TINGKAT'">
                        <label class="block font-semibold mb-1">Pilih Tingkat</label>
                        <select v-model="genForm.tingkat" class="w-full px-3 py-2 rounded-xl border border-gray-200">
                            <option value="10">Kelas X (10)</option>
                            <option value="11">Kelas XI (11)</option>
                            <option value="12">Kelas XII (12)</option>
                        </select>
                    </div>
                    <div v-if="genForm.target_type === 'KELAS'">
                        <label class="block font-semibold mb-1">Pilih Kelas</label>
                        <select v-model="genForm.kelas_id" class="w-full px-3 py-2 rounded-xl border border-gray-200">
                            <option v-for="k in kelasList" :key="k.id" :value="k.id">{{ k.nama_kelas }}</option>
                        </select>
                    </div>
                    <div v-if="genForm.target_type === 'SISWA'" class="sm:col-span-2">
                        <label class="block font-semibold mb-1">Pilih Siswa</label>
                        <select v-model="genForm.siswa_ids" multiple class="w-full px-3 py-2 rounded-xl border border-gray-200 h-28">
                            <option v-for="s in siswaAktifList" :key="s.id" :value="s.id">{{ s.nama }} ({{ s.nis }})</option>
                        </select>
                    </div>

                    <template v-if="isSppSelected">
                        <div class="sm:col-span-2">
                            <label class="block font-semibold mb-1.5">Pilih Bulan SPP (1=Juli .. 12=Juni)</label>
                            <div class="grid grid-cols-4 sm:grid-cols-6 gap-1.5">
                                <label
                                    v-for="(lbl, idx) in ['Jul','Agu','Sep','Okt','Nov','Des','Jan','Feb','Mar','Apr','Mei','Jun']"
                                    :key="idx"
                                    class="flex items-center gap-1.5 px-2 py-1.5 rounded-lg border border-gray-200 cursor-pointer"
                                >
                                    <input v-model="genForm.bulan_list" type="checkbox" :value="idx + 1" class="rounded text-blue-600" />
                                    <span>{{ lbl }}</span>
                                </label>
                            </div>
                        </div>
                    </template>
                    <template v-else>
                        <div>
                            <label class="block font-semibold mb-1">Judul / Keterangan Tagihan</label>
                            <input v-model="genForm.keterangan" type="text" placeholder="Misal: Kunjungan Industri 2026" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Nominal Custom (Opsional, kosongkan = pakai Tarif)</label>
                            <input v-model="genForm.nominal_custom" type="number" min="1000" placeholder="Otomatis dari master tarif" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Jatuh Tempo</label>
                            <input v-model="genForm.jatuh_tempo" type="date" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
                        </div>
                    </template>
                </div>

                <!-- Validation / Preview Errors -->
                <div v-if="previewError || Object.keys(genForm.errors).length > 0" class="mt-4 bg-red-50 border border-red-200 rounded-xl p-3 text-xs text-red-800 space-y-1">
                    <p v-if="previewError" class="font-semibold">{{ previewError }}</p>
                    <p v-for="(msg, field) in genForm.errors" :key="field">{{ msg }}</p>
                </div>

                <!-- Preview Result -->
                <div v-if="previewData" class="mt-4 bg-blue-50 border border-blue-200 rounded-xl p-4 text-xs space-y-1">
                    <p class="font-bold text-blue-900">Hasil Preview Sebelum Terbit:</p>
                    <p>Siswa sasaran: <strong>{{ previewData.jumlah_siswa }}</strong> &middot; Tagihan baru akan diterbitkan: <strong class="text-emerald-700">{{ previewData.akan_dibuat }}</strong></p>
                    <p>Sudah ada (dilewati): <strong>{{ previewData.sudah_ada }}</strong> &middot; Tanpa tarif: <strong>{{ previewData.tanpa_tarif }}</strong></p>
                    <p class="text-sm font-extrabold text-blue-700 pt-1">Total Estimasi Tagihan: {{ formatRupiah(previewData.total_nominal) }}</p>
                </div>

                <!-- Active Generate Progress Animation -->
                <div v-if="genForm.processing" class="mt-4 bg-blue-50 border border-blue-200 rounded-xl p-4 text-xs text-blue-900 space-y-2.5">
                    <div class="flex items-center gap-2 font-bold">
                        <Loader2 class="w-4 h-4 animate-spin text-blue-600 shrink-0" />
                        <span>Sedang menerbitkan tagihan siswa...</span>
                    </div>
                    <p class="text-[11px] text-blue-700">Mohon tunggu hingga proses selesai dan jangan menutup jendela ini.</p>
                    <div class="w-full h-2 bg-blue-100 rounded-full overflow-hidden">
                        <div class="h-full w-2/3 bg-blue-600 rounded-full animate-pulse" />
                    </div>
                </div>

                <div class="flex justify-end gap-2 mt-5">
                    <button
                        type="button"
                        :disabled="genForm.processing"
                        class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                        @click="showGenerateModal = false"
                    >
                        Tutup
                    </button>
                    <button
                        type="button"
                        :disabled="isPreviewing || genForm.processing"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-blue-200 bg-blue-50 text-blue-700 text-xs font-semibold cursor-pointer hover:bg-blue-100 disabled:opacity-60 disabled:cursor-not-allowed"
                        @click="runPreview"
                    >
                        <Loader2 v-if="isPreviewing" class="w-3.5 h-3.5 animate-spin" />
                        {{ isPreviewing ? 'Menghitung Preview...' : 'Preview Dampak' }}
                    </button>
                    <button
                        type="button"
                        :disabled="genForm.processing || isPreviewing"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                        @click="submitGenerate"
                    >
                        <Loader2 v-if="genForm.processing" class="w-3.5 h-3.5 animate-spin" />
                        {{ genForm.processing ? 'Menerbitkan Tagihan...' : 'Terbitkan Tagihan' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Modal Gratis / Potongan -->
        <div v-if="showKeringananModal" class="fixed inset-0 z-50 bg-gray-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
                <h3 class="text-base font-bold text-gray-900">
                    {{ targetTagihanId ? 'Gratis / Potongan Tagihan' : `Gratis / Potongan Massal (${selectedIds.length} tagihan)` }}
                </h3>
                <form class="mt-4 space-y-3" @submit.prevent="submitKeringanan">
                    <label class="flex items-center gap-2 text-sm font-semibold text-gray-800 cursor-pointer">
                        <input v-model="keringananForm.is_gratis" type="checkbox" class="rounded border-gray-300 text-blue-600" />
                        <span>Centang Gratis (Bayar = Rp 0)</span>
                    </label>
                    <div v-if="!keringananForm.is_gratis">
                        <label class="block text-xs font-semibold mb-1">Potongan Nominal (Rp)</label>
                        <input v-model.number="keringananForm.potongan" type="number" min="0" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Alasan (Opsional)</label>
                        <input v-model="keringananForm.alasan" type="text" placeholder="Contoh: Yatim / Kurang mampu / Prestasi" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold cursor-pointer" @click="showKeringananModal = false">Batal</button>
                        <button type="submit" :disabled="keringananForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-semibold cursor-pointer">
                            Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
