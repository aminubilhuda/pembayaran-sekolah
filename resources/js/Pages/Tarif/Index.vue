<script setup lang="ts">
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatRupiah } from '@/utils/format';
import { useAuth } from '@/composables/useAuth';
import { Plus, Copy, Search, RefreshCw, History, Pencil } from 'lucide-vue-next';

const props = defineProps<{
    tarifs: Array<{
        id: number;
        jenis_tagihan_id: number;
        jenis_kode: string;
        jenis_nama: string;
        tahun_id: number;
        scope: string;
        sumber_label: string;
        nominal: number;
        berlaku_mulai: string | null;
        is_aktif: boolean;
    }>;
    jenisTagihan: Array<{ id: number; kode: string; nama: string; berulang: boolean; is_aktif: boolean; deskripsi: string | null }>;
    tahunList: Array<{ id: number; label: string; is_aktif: boolean; is_ditutup: boolean }>;
    jurusanList: Array<{ id: number; kode: string | null; nama: string }>;
    kelasList: Array<{ id: number; nama_kelas: string; tingkat: string; jurusan_id: number | null }>;
    selectedTahunId: number | null;
    riwayatTerbaru: Array<{
        id: number;
        komponen: string;
        sumber: string;
        nilai_lama: number;
        nilai_baru: number;
        alasan: string;
        pengubah: string;
        waktu: string;
    }>;
}>();

const { can } = useAuth();
const tahunFilter = ref(props.selectedTahunId ?? '');
const showJenisModal = ref(false);
const editingJenis = ref<(typeof props.jenisTagihan)[number] | null>(null);
const showTarifModal = ref(false);
const editingTarif = ref<(typeof props.tarifs)[number] | null>(null);
const reapplyPreview = ref<{ tarif: (typeof props.tarifs)[number]; data: { jumlah_terdampak: number; selisih_total: number } } | null>(null);

// Simulasi tarif efektif siswa
const simForm = ref({
    siswa_q: '',
    siswa_id: null as number | null,
    jenis_tagihan_id: props.jenisTagihan[0]?.id ?? 1,
});
const simResults = ref<Array<{ id: number; nis: string; nama: string; kelas: string }>>([]);
const simOutput = ref<{ siswa: string; kelas: string; resolved: { nominal: number; scope: string; sumber_label: string } } | null>(null);

const jenisForm = useForm({
    kode: '',
    nama: '',
    deskripsi: '',
    berulang: false,
    is_aktif: true,
});

const openCreateJenisModal = () => {
    editingJenis.value = null;
    jenisForm.kode = '';
    jenisForm.nama = '';
    jenisForm.deskripsi = '';
    jenisForm.berulang = false;
    jenisForm.is_aktif = true;
    showJenisModal.value = true;
};

const openEditJenisModal = (j: (typeof props.jenisTagihan)[number]) => {
    editingJenis.value = j;
    jenisForm.kode = j.kode;
    jenisForm.nama = j.nama;
    jenisForm.deskripsi = j.deskripsi ?? '';
    jenisForm.berulang = j.berulang;
    jenisForm.is_aktif = j.is_aktif;
    showJenisModal.value = true;
};

const submitJenis = () => {
    if (editingJenis.value) {
        jenisForm.patch(`/tarif/jenis/${editingJenis.value.id}`, {
            onSuccess: () => {
                showJenisModal.value = false;
                editingJenis.value = null;
            },
        });
    } else {
        jenisForm.post('/tarif/jenis', {
            onSuccess: () => {
                showJenisModal.value = false;
                jenisForm.reset();
            },
        });
    }
};

const tarifForm = useForm({
    jenis_tagihan_id: props.jenisTagihan[0]?.id ?? 1,
    tahun_id: (props.selectedTahunId ?? props.tahunList[0]?.id ?? '') as number | string,
    scope: 'DEFAULT',
    jurusan_id: '' as number | string,
    tingkat: '10',
    kelas_id: '' as number | string,
    nominal: '' as number | string,
    berlaku_mulai: new Date().toISOString().slice(0, 10),
    alasan: '',
});

const openTarifModal = () => {
    tarifForm.tahun_id = tahunFilter.value || props.tahunList[0]?.id;
    tarifForm.nominal = '';
    tarifForm.alasan = '';
    showTarifModal.value = true;
};

const editForm = useForm({
    nominal: 0,
    alasan: '',
});

const copyForm = useForm({
    source_tahun_id: props.tahunList.find((t) => !t.is_aktif)?.id ?? props.tahunList[0]?.id,
    target_tahun_id: props.selectedTahunId ?? props.tahunList[0]?.id,
});

const changeTahun = () => {
    router.get('/tarif', { tahun_id: tahunFilter.value }, { preserveState: true, replace: true });
};

const searchSimSiswa = async () => {
    if (simForm.value.siswa_q.length < 2) return;
    const res = await axios.get('/pembayaran/cari-siswa', { params: { q: simForm.value.siswa_q } });
    simResults.value = res.data;
};

const runSimulation = async (siswaId: number) => {
    simForm.value.siswa_id = siswaId;
    simResults.value = [];
    const res = await axios.get('/tarif/simulasi', {
        params: {
            siswa_id: siswaId,
            jenis_tagihan_id: simForm.value.jenis_tagihan_id,
            tahun_id: tahunFilter.value,
        },
    });
    simOutput.value = res.data;
};

const openEdit = (t: (typeof props.tarifs)[number]) => {
    editingTarif.value = t;
    editForm.nominal = t.nominal;
    editForm.alasan = '';
};

const submitEdit = () => {
    if (!editingTarif.value) return;
    editForm.patch(`/tarif/${editingTarif.value.id}`, {
        onSuccess: () => (editingTarif.value = null),
    });
};

const openReapplyPreview = async (t: (typeof props.tarifs)[number]) => {
    const res = await axios.get(`/tarif/${t.id}/preview-reapply`);
    reapplyPreview.value = { tarif: t, data: res.data };
};

const confirmReapply = () => {
    if (!reapplyPreview.value) return;
    router.post(`/tarif/${reapplyPreview.value.tarif.id}/reapply`, {}, {
        onSuccess: () => (reapplyPreview.value = null),
    });
};
</script>

<template>
    <AppLayout title="Pengaturan Tarif & Komponen Biaya" subtitle="Prioritas: Kelas → Tingkat+Jurusan → Jurusan → Default (Snapshot saat generate tagihan)">
        <!-- Top Bar -->
        <div class="bg-white rounded-2xl border border-gray-200 p-4 mb-6 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <label class="text-xs font-semibold text-gray-500 uppercase">Tahun Pelajaran:</label>
                <select v-model="tahunFilter" class="px-3 py-2 rounded-xl border border-gray-200 text-sm font-semibold" @change="changeTahun">
                    <option v-for="t in tahunList" :key="t.id" :value="t.id">{{ t.label }} {{ t.is_aktif ? '(Aktif)' : '' }}</option>
                </select>
            </div>
            <div v-if="can('tarif.kelola')" class="flex flex-wrap gap-2">
                <button type="button" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-gray-200 bg-white text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer" @click="openCreateJenisModal">
                    <Plus class="w-3.5 h-3.5" /> Tambah Komponen
                </button>
                <button type="button" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer" @click="openTarifModal">
                    <Plus class="w-3.5 h-3.5" /> Atur Tarif Baru
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <!-- Left 2 Cols: Tariff Table -->
            <div class="xl:col-span-2 space-y-6">
                <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs">
                    <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                        <h2 class="text-sm font-bold text-gray-900">Daftar Tarif Aktif (Tanpa Tarif Per Siswa)</h2>
                        <span class="text-[11px] text-gray-500">Keringanan individu diatur di Tagihan (Gratis/Potongan)</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase">
                                <tr>
                                    <th class="py-3 px-4">Komponen</th>
                                    <th class="py-3 px-4">Prioritas / Lingkup</th>
                                    <th class="py-3 px-4">Berlaku Mulai</th>
                                    <th class="py-3 px-4 text-right">Nominal</th>
                                    <th v-if="can('tarif.kelola')" class="py-3 px-4 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="t in tarifs" :key="t.id" class="hover:bg-gray-50/70">
                                    <td class="py-3 px-4">
                                        <span class="font-bold text-gray-900">{{ t.jenis_nama }}</span>
                                        <span class="ml-1.5 px-1.5 py-0.5 rounded bg-gray-100 text-[10px] font-mono">{{ t.jenis_kode }}</span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-50 text-blue-700 mr-1.5">{{ t.scope }}</span>
                                        <span class="text-gray-700">{{ t.sumber_label }}</span>
                                    </td>
                                    <td class="py-3 px-4 text-gray-500">{{ t.berlaku_mulai || '-' }}</td>
                                    <td class="py-3 px-4 text-right font-extrabold text-gray-900 text-sm">{{ formatRupiah(t.nominal) }}</td>
                                    <td v-if="can('tarif.kelola')" class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                                        <button type="button" class="px-2.5 py-1 rounded-lg border border-gray-200 font-semibold hover:bg-gray-100 cursor-pointer" @click="openEdit(t)">
                                            Ubah
                                        </button>
                                        <button
                                            v-if="can('tarif.terapkan_ulang')"
                                            type="button"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-50 text-amber-800 border border-amber-200 font-semibold hover:bg-amber-100 cursor-pointer"
                                            @click="openReapplyPreview(t)"
                                        >
                                            <RefreshCw class="w-3 h-3" /> Terapkan Ulang
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Riwayat Perubahan Tarif -->
                <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                    <div class="flex items-center gap-2 mb-3">
                        <History class="w-4 h-4 text-blue-600" />
                        <h3 class="text-sm font-bold text-gray-900">Riwayat Perubahan Tarif (Audit Permanen)</h3>
                    </div>
                    <div class="space-y-2 text-xs">
                        <div v-for="r in riwayatTerbaru" :key="r.id" class="flex flex-wrap items-center justify-between gap-2 p-2.5 rounded-xl bg-gray-50 border border-gray-100">
                            <div>
                                <span class="font-bold text-gray-900">{{ r.komponen }}</span> ({{ r.sumber }})
                                <p class="text-[11px] text-gray-500">{{ r.alasan }} &middot; oleh {{ r.pengubah }} &middot; {{ r.waktu }}</p>
                            </div>
                            <div class="font-semibold">
                                <span class="text-gray-400">{{ formatRupiah(r.nilai_lama) }}</span>
                                <span class="mx-1">→</span>
                                <span class="text-blue-600">{{ formatRupiah(r.nilai_baru) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Col: Simulation & Copy Year -->
            <div class="space-y-6">
                <!-- Simulasi Tarif Efektif Siswa (FR-TRF-06) -->
                <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                    <h3 class="text-sm font-bold text-gray-900 mb-1">Simulasi Tarif Efektif Siswa</h3>
                    <p class="text-xs text-gray-500 mb-3">Cek nominal dan asal prioritas tarif untuk siswa tertentu.</p>
                    <div class="space-y-2.5">
                        <select v-model="simForm.jenis_tagihan_id" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-xs">
                            <option v-for="j in jenisTagihan" :key="j.id" :value="j.id">{{ j.nama }}</option>
                        </select>
                        <div class="flex gap-2">
                            <input
                                v-model="simForm.siswa_q"
                                type="text"
                                placeholder="Cari nama / NIS siswa..."
                                class="flex-1 px-3 py-2 rounded-xl border border-gray-200 text-xs"
                                @keyup.enter="searchSimSiswa"
                            />
                            <button type="button" class="px-3 py-2 rounded-xl bg-blue-600 text-white text-xs font-semibold cursor-pointer" @click="searchSimSiswa">
                                <Search class="w-3.5 h-3.5" />
                            </button>
                        </div>
                        <div v-if="simResults.length > 0" class="border border-gray-200 rounded-xl divide-y divide-gray-100 max-h-40 overflow-y-auto">
                            <button
                                v-for="s in simResults"
                                :key="s.id"
                                type="button"
                                class="w-full text-left px-3 py-2 text-xs hover:bg-blue-50 cursor-pointer"
                                @click="runSimulation(s.id)"
                            >
                                <strong>{{ s.nama }}</strong> ({{ s.nis }}) — {{ s.kelas }}
                            </button>
                        </div>
                        <div v-if="simOutput" class="bg-blue-50 border border-blue-200 rounded-xl p-3 text-xs">
                            <p class="font-bold text-blue-900">{{ simOutput.siswa }} ({{ simOutput.kelas }})</p>
                            <p class="text-lg font-extrabold text-blue-700 mt-1">{{ formatRupiah(simOutput.resolved.nominal) }}</p>
                            <p class="text-[11px] text-blue-800 mt-0.5">Sumber: <strong>{{ simOutput.resolved.sumber_label }}</strong></p>
                        </div>
                    </div>
                </div>

                <!-- Master Komponen Biaya -->
                <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-sm font-bold text-gray-900">Master Komponen Biaya</h3>
                        <button
                            v-if="can('jenis_tagihan.kelola')"
                            type="button"
                            class="text-xs font-semibold text-blue-600 hover:underline cursor-pointer"
                            @click="openCreateJenisModal"
                        >
                            + Tambah
                        </button>
                    </div>
                    <div class="space-y-2 text-xs">
                        <div
                            v-for="j in jenisTagihan"
                            :key="j.id"
                            class="p-2.5 rounded-xl border border-gray-100 bg-gray-50 flex items-start justify-between gap-2"
                        >
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-bold text-gray-900">{{ j.nama }}</span>
                                    <span class="px-1.5 py-0.5 rounded bg-white border border-gray-200 font-mono text-[10px]">{{ j.kode }}</span>
                                    <span v-if="j.berulang" class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-semibold">Bulanan</span>
                                    <span v-if="!j.is_aktif" class="px-1.5 py-0.5 rounded bg-gray-200 text-gray-600 text-[10px] font-semibold">Nonaktif</span>
                                </div>
                                <p v-if="j.deskripsi" class="text-[11px] text-gray-500 mt-0.5 truncate">{{ j.deskripsi }}</p>
                            </div>
                            <button
                                v-if="can('jenis_tagihan.kelola')"
                                type="button"
                                class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-gray-200 bg-white text-gray-700 font-semibold hover:bg-gray-100 shrink-0 cursor-pointer"
                                @click="openEditJenisModal(j)"
                            >
                                <Pencil class="w-3 h-3" /> Edit
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Salin Tarif Tahun Sebelumnya (FR-TRF-09) -->
                <div v-if="can('tarif.kelola')" class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                    <h3 class="text-sm font-bold text-gray-900 mb-1">Salin Tarif dari Tahun Lain</h3>
                    <p class="text-xs text-gray-500 mb-3">Salin dasar tarif tahun pelajaran sebelumnya ke tahun baru.</p>
                    <form class="space-y-3" @submit.prevent="copyForm.post('/tarif/salin-tahun')">
                        <div>
                            <label class="block text-[11px] font-semibold text-gray-500 mb-1">Dari Tahun</label>
                            <select v-model="copyForm.source_tahun_id" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-xs">
                                <option v-for="t in tahunList" :key="t.id" :value="t.id">{{ t.label }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-gray-500 mb-1">Ke Tahun</label>
                            <select v-model="copyForm.target_tahun_id" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-xs">
                                <option v-for="t in tahunList" :key="t.id" :value="t.id">{{ t.label }}</option>
                            </select>
                        </div>
                        <button type="submit" :disabled="copyForm.processing" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl border border-blue-200 bg-blue-50 text-blue-700 text-xs font-semibold hover:bg-blue-100 cursor-pointer">
                            <Copy class="w-3.5 h-3.5" /> Salin Tarif
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Modal Tambah / Edit Komponen -->
        <div v-if="showJenisModal" class="fixed inset-0 z-50 bg-gray-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
                <h3 class="text-base font-bold text-gray-900">
                    {{ editingJenis ? `Edit Komponen — ${editingJenis.nama}` : 'Tambah Komponen Biaya' }}
                </h3>
                <form class="mt-4 space-y-3" @submit.prevent="submitJenis">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Kode Unik</label>
                        <input
                            v-model="jenisForm.kode"
                            type="text"
                            required
                            :disabled="editingJenis?.kode === 'SPP'"
                            placeholder="Contoh: PRAKERIN"
                            class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm uppercase disabled:bg-gray-100 disabled:text-gray-500"
                        />
                        <p v-if="editingJenis?.kode === 'SPP'" class="text-[11px] text-gray-500 mt-0.5">Kode SPP dikunci agar tagihan bulanan tetap konsisten.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Nama Komponen</label>
                        <input v-model="jenisForm.nama" type="text" required placeholder="Contoh: Biaya Prakerin" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Deskripsi</label>
                        <input v-model="jenisForm.deskripsi" type="text" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                    </div>
                    <label class="flex items-center gap-2 text-xs font-semibold text-gray-800 cursor-pointer pt-1">
                        <input
                            v-model="jenisForm.berulang"
                            type="checkbox"
                            :disabled="editingJenis?.kode === 'SPP'"
                            class="rounded border-gray-300 text-blue-600"
                        />
                        <span>Tagihan Berulang Bulanan (12 bulan: Juli–Juni, seperti SPP)</span>
                    </label>
                    <label v-if="editingJenis" class="flex items-center gap-2 text-xs font-semibold text-gray-800 cursor-pointer">
                        <input v-model="jenisForm.is_aktif" type="checkbox" class="rounded border-gray-300 text-blue-600" />
                        <span>Komponen Aktif (tampil saat generate tagihan)</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold cursor-pointer" @click="showJenisModal = false">Batal</button>
                        <button type="submit" :disabled="jenisForm.processing" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-semibold cursor-pointer">
                            {{ editingJenis ? 'Simpan Perubahan' : 'Simpan' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Tambah Tarif -->
        <div v-if="showTarifModal" class="fixed inset-0 z-50 bg-gray-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
                <h3 class="text-base font-bold text-gray-900">Atur Tarif Komponen</h3>
                <form class="mt-4 space-y-3" @submit.prevent="tarifForm.post('/tarif', { onSuccess: () => (showTarifModal = false) })">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Komponen Biaya</label>
                        <select v-model="tarifForm.jenis_tagihan_id" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm">
                            <option v-for="j in jenisTagihan.filter((x) => x.is_aktif)" :key="j.id" :value="j.id">{{ j.nama }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Lingkup Prioritas</label>
                        <select v-model="tarifForm.scope" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm">
                            <option value="DEFAULT">4. Default Komponen</option>
                            <option value="JURUSAN">3. Per Jurusan</option>
                            <option value="TINGKAT_JURUSAN">2. Per Tingkat + Jurusan</option>
                            <option value="KELAS">1. Per Kelas (Rombel)</option>
                        </select>
                    </div>
                    <div v-if="tarifForm.scope === 'JURUSAN' || tarifForm.scope === 'TINGKAT_JURUSAN'">
                        <label class="block text-xs font-semibold mb-1">Jurusan</label>
                        <select v-model="tarifForm.jurusan_id" required class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm">
                            <option v-for="j in jurusanList" :key="j.id" :value="j.id">{{ j.nama }}</option>
                        </select>
                    </div>
                    <div v-if="tarifForm.scope === 'TINGKAT_JURUSAN'">
                        <label class="block text-xs font-semibold mb-1">Tingkat</label>
                        <select v-model="tarifForm.tingkat" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm">
                            <option value="10">Kelas X (10)</option>
                            <option value="11">Kelas XI (11)</option>
                            <option value="12">Kelas XII (12)</option>
                        </select>
                    </div>
                    <div v-if="tarifForm.scope === 'KELAS'">
                        <label class="block text-xs font-semibold mb-1">Kelas</label>
                        <select v-model="tarifForm.kelas_id" required class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm">
                            <option v-for="k in kelasList" :key="k.id" :value="k.id">{{ k.nama_kelas }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Nominal (Rp)</label>
                        <input v-model.number="tarifForm.nominal" type="number" min="0" required placeholder="Contoh: 300000" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                        <p v-if="tarifForm.nominal !== '' && Number(tarifForm.nominal) >= 0" class="text-[11px] font-semibold text-blue-600 mt-1">
                            Terbaca: {{ formatRupiah(Number(tarifForm.nominal)) }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Alasan / Catatan</label>
                        <input v-model="tarifForm.alasan" type="text" placeholder="SK Tarif 2026/2027" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold cursor-pointer" @click="showTarifModal = false">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-semibold cursor-pointer">Simpan Tarif</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Edit Nominal Tarif -->
        <div v-if="editingTarif" class="fixed inset-0 z-50 bg-gray-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
                <h3 class="text-base font-bold text-gray-900">Ubah Tarif — {{ editingTarif.jenis_nama }}</h3>
                <p class="text-xs text-gray-500 mt-1">{{ editingTarif.sumber_label }}. Tagihan yang sudah terbit tetap memakai nominal snapshot lama.</p>
                <form class="mt-4 space-y-3" @submit.prevent="submitEdit">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Nominal Baru (Rp)</label>
                        <input v-model.number="editForm.nominal" type="number" min="0" required class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                        <p v-if="Number(editForm.nominal) >= 0" class="text-[11px] font-semibold text-blue-600 mt-1">
                            Terbaca: {{ formatRupiah(Number(editForm.nominal)) }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Alasan Perubahan (Wajib)</label>
                        <input v-model="editForm.alasan" type="text" required class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold cursor-pointer" @click="editingTarif = null">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-semibold cursor-pointer">Simpan</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Confirm Reapply -->
        <div v-if="reapplyPreview" class="fixed inset-0 z-50 bg-gray-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
                <h3 class="text-base font-bold text-gray-900">Terapkan Ulang Tarif ke Tagihan Belum Dibayar</h3>
                <p class="text-xs text-gray-600 mt-2">
                    Terdapat <strong>{{ reapplyPreview.data.jumlah_terdampak }}</strong> tagihan berstatus BELUM_BAYAR (terbayar Rp 0) yang akan diperbarui ke nominal <strong>{{ formatRupiah(reapplyPreview.tarif.nominal) }}</strong>.
                </p>
                <div class="flex justify-end gap-2 mt-5">
                    <button type="button" class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold cursor-pointer" @click="reapplyPreview = null">Batal</button>
                    <button type="button" class="px-4 py-2 rounded-xl bg-amber-500 text-white text-xs font-semibold cursor-pointer" @click="confirmReapply">
                        Ya, Terapkan Sekarang
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
