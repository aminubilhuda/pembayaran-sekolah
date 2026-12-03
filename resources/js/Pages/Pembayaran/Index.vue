<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import RupiahInput from '@/Components/RupiahInput.vue';
import { formatRupiah, statusBadgeClass } from '@/utils/format';
import { useAuth } from '@/composables/useAuth';
import { useOfflineSync } from '@/composables/useOfflineSync';
import { Printer, Check, X, Ban, Eye, Calculator, AlertTriangle } from 'lucide-vue-next';

const props = defineProps<{
    payments: {
        data: Array<{
            id: number;
            nomor_kuitansi: string;
            siswa_id: number;
            siswa_nama: string;
            nis: string;
            tanggal: string;
            metode: string;
            total: number;
            rekening: string | null;
            no_referensi: string | null;
            has_bukti: boolean;
            status: string;
            alasan_tolak: string | null;
            alasan_void: string | null;
            petugas: string;
            rincian: Array<{ tagihan: string; nominal: number }>;
        }>;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    filters: { status: string; metode: string; search: string; dari: string; sampai: string };
    pendingCount: number;
    todaySummary: { tanggal: string; tunai: number; transfer: number; saldo: number; jumlah: number };
    closings: Array<{
        id: number;
        tanggal: string;
        petugas: string;
        tunai_sistem: number;
        tunai_fisik: number;
        selisih: number;
        transfer: number;
        jumlah_transaksi: number;
        catatan: string | null;
    }>;
}>();

const { can } = useAuth();
const { unsyncedCount } = useOfflineSync();
const filterForm = reactive({ ...props.filters });
const showCloseCashModal = ref(false);
const buktiPreviewId = ref<number | null>(null);

const closeForm = useForm({
    tanggal: props.todaySummary.tanggal,
    total_tunai_fisik: props.todaySummary.tunai,
    catatan: '',
});

const applyFilter = () => {
    router.get('/pembayaran', filterForm, { preserveState: true, replace: true });
};

const approve = (id: number) => {
    if (!confirm('Setujui bukti transfer ini dan lunasi tagihan terkait?')) return;
    router.post(`/pembayaran/${id}/setujui`);
};

const reject = (id: number) => {
    const alasan = prompt('Masukkan alasan penolakan transfer:');
    if (!alasan) return;
    router.post(`/pembayaran/${id}/tolak`, { alasan });
};

const voidPayment = (id: number) => {
    const alasan = prompt('Masukkan alasan VOID / pembatalan transaksi ini (wajib):');
    if (!alasan) return;
    router.post(`/pembayaran/${id}/void`, { alasan });
};
</script>

<template>
    <AppLayout title="Riwayat Pembayaran & Verifikasi" subtitle="Verifikasi transfer masuk, cetak ulang kuitansi, void terkontrol, dan penutupan kas harian">
        <!-- Pending Alert + Penutupan Kas Bar -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
            <div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold text-amber-800 uppercase">Antrean Verifikasi Transfer</p>
                    <p class="text-lg font-extrabold text-amber-950 mt-0.5">{{ pendingCount }} Menunggu Verifikasi</p>
                </div>
                <button
                    type="button"
                    class="px-3.5 py-2 rounded-xl bg-amber-600 text-white text-xs font-semibold cursor-pointer"
                    @click="filterForm.status = 'MENUNGGU_VERIFIKASI'; applyFilter()"
                >
                    Filter Antrean
                </button>
            </div>

            <div class="bg-white border border-gray-200 rounded-2xl p-4 flex flex-col justify-between gap-2">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-semibold text-gray-500 uppercase">Kas Tunai Sistem Hari Ini ({{ todaySummary.jumlah }} trx)</p>
                        <p class="text-lg font-extrabold text-emerald-600 mt-0.5">{{ formatRupiah(todaySummary.tunai) }}</p>
                    </div>
                    <button
                        v-if="can('kas.tutup')"
                        type="button"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-gray-900 hover:bg-black text-white text-xs font-semibold cursor-pointer"
                        @click="showCloseCashModal = true"
                    >
                        <Calculator class="w-3.5 h-3.5" /> Tutup Kas Harian
                    </button>
                </div>
                <p v-if="unsyncedCount > 0" class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5 flex items-center gap-1.5">
                    <AlertTriangle class="w-3.5 h-3.5 text-amber-600 shrink-0" />
                    <span>Masih ada <strong>{{ unsyncedCount }} transaksi offline</strong> belum disinkronkan di browser ini!</span>
                </p>
            </div>
        </div>

        <!-- Filters -->
        <div class="bg-white rounded-2xl border border-gray-200 p-4 mb-5 flex flex-wrap items-end gap-3 text-xs">
            <div>
                <label class="block font-semibold text-gray-500 mb-1">Cari Kuitansi / Siswa</label>
                <input v-model="filterForm.search" type="text" placeholder="No. Kuitansi / Nama / NIS" class="px-3 py-2 rounded-xl border border-gray-200" @keyup.enter="applyFilter" />
            </div>
            <div>
                <label class="block font-semibold text-gray-500 mb-1">Status</label>
                <select v-model="filterForm.status" class="px-3 py-2 rounded-xl border border-gray-200" @change="applyFilter">
                    <option value="">Semua Status</option>
                    <option value="MENUNGGU_VERIFIKASI">MENUNGGU_VERIFIKASI</option>
                    <option value="DISETUJUI">DISETUJUI</option>
                    <option value="DITOLAK">DITOLAK</option>
                    <option value="VOID">VOID</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold text-gray-500 mb-1">Metode</label>
                <select v-model="filterForm.metode" class="px-3 py-2 rounded-xl border border-gray-200" @change="applyFilter">
                    <option value="">Semua</option>
                    <option value="TUNAI">TUNAI</option>
                    <option value="TRANSFER">TRANSFER</option>
                    <option value="SALDO">SALDO</option>
                    <option value="CAMPURAN">CAMPURAN</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold text-gray-500 mb-1">Dari</label>
                <input v-model="filterForm.dari" type="date" class="px-3 py-2 rounded-xl border border-gray-200" @change="applyFilter" />
            </div>
            <div>
                <label class="block font-semibold text-gray-500 mb-1">Sampai</label>
                <input v-model="filterForm.sampai" type="date" class="px-3 py-2 rounded-xl border border-gray-200" @change="applyFilter" />
            </div>
            <button type="button" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-semibold cursor-pointer" @click="applyFilter">Terapkan</button>
        </div>

        <!-- Payments Table -->
        <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs mb-6">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase">
                        <tr>
                            <th class="py-3 px-4">Kuitansi &amp; Tanggal</th>
                            <th class="py-3 px-4">Siswa</th>
                            <th class="py-3 px-4">Rincian Item</th>
                            <th class="py-3 px-4">Metode</th>
                            <th class="py-3 px-4 text-right">Total</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="p in payments.data" :key="p.id" class="hover:bg-gray-50/70">
                            <td class="py-3 px-4">
                                <div class="font-bold text-gray-900">{{ p.nomor_kuitansi }}</div>
                                <div class="text-[11px] text-gray-500">{{ p.tanggal }} &middot; {{ p.petugas }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <Link :href="`/siswa/${p.siswa_id}`" class="font-semibold text-gray-900 hover:text-blue-600">{{ p.siswa_nama }}</Link>
                                <div class="text-[11px] text-gray-500">NIS: {{ p.nis }}</div>
                            </td>
                            <td class="py-3 px-4 max-w-xs">
                                <div v-for="(r, idx) in p.rincian" :key="idx" class="truncate text-gray-700">
                                    &bull; {{ r.tagihan }} ({{ formatRupiah(r.nominal) }})
                                </div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-semibold">{{ p.metode }}</div>
                                <div v-if="p.rekening" class="text-[11px] text-gray-500">{{ p.rekening }}</div>
                                <button
                                    v-if="p.has_bukti"
                                    type="button"
                                    class="mt-1 inline-flex items-center gap-1 text-blue-600 font-semibold hover:underline cursor-pointer"
                                    @click="buktiPreviewId = p.id"
                                >
                                    <Eye class="w-3 h-3" /> Lihat Bukti
                                </button>
                            </td>
                            <td class="py-3 px-4 text-right font-extrabold text-gray-900 text-sm">{{ formatRupiah(p.total) }}</td>
                            <td class="py-3 px-4">
                                <span :class="['px-2.5 py-0.5 rounded-full text-[10px] font-semibold', statusBadgeClass(p.status)]">{{ p.status }}</span>
                                <div v-if="p.alasan_tolak" class="text-[10px] text-red-600 mt-1">{{ p.alasan_tolak }}</div>
                                <div v-if="p.alasan_void" class="text-[10px] text-red-600 mt-1">Void: {{ p.alasan_void }}</div>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                                <template v-if="p.status === 'MENUNGGU_VERIFIKASI' && can('pembayaran.verifikasi')">
                                    <button type="button" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-semibold cursor-pointer" @click="approve(p.id)">
                                        <Check class="w-3 h-3" /> Setujui
                                    </button>
                                    <button type="button" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-red-600 text-white font-semibold cursor-pointer" @click="reject(p.id)">
                                        <X class="w-3 h-3" /> Tolak
                                    </button>
                                </template>
                                <a
                                    v-if="p.status === 'DISETUJUI' || p.status === 'VOID'"
                                    :href="`/pembayaran/${p.id}/kuitansi`"
                                    target="_blank"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-gray-200 font-semibold text-gray-800"
                                >
                                    <Printer class="w-3 h-3" /> Kuitansi
                                </a>
                                <button
                                    v-if="p.status === 'DISETUJUI' && can('pembayaran.void')"
                                    type="button"
                                    title="Void Transaksi"
                                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 cursor-pointer"
                                    @click="voidPayment(p.id)"
                                >
                                    <Ban class="w-3 h-3" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-gray-100 flex flex-wrap gap-1 justify-end">
                <template v-for="(link, idx) in payments.links" :key="idx">
                    <Link v-if="link.url" :href="link.url" :class="['px-3 py-1 rounded-lg text-xs font-semibold', link.active ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700']" v-html="link.label" />
                </template>
            </div>
        </div>

        <!-- Riwayat Penutupan Kas Harian -->
        <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
            <h3 class="text-sm font-bold text-gray-900 mb-3">Riwayat Penutupan Kas Harian</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 text-gray-500 uppercase">
                        <tr>
                            <th class="py-2 px-3">Tanggal</th>
                            <th class="py-2 px-3">Petugas</th>
                            <th class="py-2 px-3 text-right">Tunai Sistem</th>
                            <th class="py-2 px-3 text-right">Tunai Fisik</th>
                            <th class="py-2 px-3 text-right">Selisih</th>
                            <th class="py-2 px-3 text-right">Transfer</th>
                            <th class="py-2 px-3">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="c in closings" :key="c.id">
                            <td class="py-2 px-3 font-semibold">{{ c.tanggal }}</td>
                            <td class="py-2 px-3">{{ c.petugas }}</td>
                            <td class="py-2 px-3 text-right">{{ formatRupiah(c.tunai_sistem) }}</td>
                            <td class="py-2 px-3 text-right">{{ formatRupiah(c.tunai_fisik) }}</td>
                            <td class="py-2 px-3 text-right font-bold" :class="c.selisih === 0 ? 'text-emerald-600' : 'text-red-600'">{{ formatRupiah(c.selisih) }}</td>
                            <td class="py-2 px-3 text-right">{{ formatRupiah(c.transfer) }}</td>
                            <td class="py-2 px-3 text-gray-500">{{ c.catatan || '-' }}</td>
                        </tr>
                        <tr v-if="closings.length === 0">
                            <td colspan="7" class="py-6 text-center text-gray-400">Belum ada riwayat penutupan kas.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Modal Bukti Transfer -->
        <div v-if="buktiPreviewId" class="fixed inset-0 z-50 bg-gray-900/60 flex items-center justify-center p-4" @click.self="buktiPreviewId = null">
            <div class="bg-white rounded-2xl max-w-lg w-full p-4 shadow-xl">
                <div class="flex justify-between items-center mb-3">
                    <h4 class="text-sm font-bold text-gray-900">Bukti Transfer</h4>
                    <button type="button" class="text-xs font-semibold text-gray-500 hover:text-gray-800 cursor-pointer" @click="buktiPreviewId = null">Tutup</button>
                </div>
                <img :src="`/pembayaran/${buktiPreviewId}/bukti`" alt="Bukti Transfer" class="w-full rounded-xl border border-gray-200 max-h-[70vh] object-contain" />
            </div>
        </div>

        <!-- Modal Tutup Kas Harian -->
        <div v-if="showCloseCashModal" class="fixed inset-0 z-50 bg-gray-900/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
                <h3 class="text-base font-bold text-gray-900">Penutupan Kas Harian</h3>
                <p class="text-xs text-gray-500 mt-1">Tunai tercatat sistem hari ini: <strong>{{ formatRupiah(todaySummary.tunai) }}</strong></p>
                <div v-if="unsyncedCount > 0" class="mt-3 p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-start gap-2">
                    <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                    <span>
                        Peringatan: Browser ini masih memiliki <strong>{{ unsyncedCount }} transaksi tunai offline</strong> yang belum tersinkron ke server. Sinkronkan terlebih dahulu sebelum Tutup Kas agar Tunai Sistem sesuai dengan uang fisik di laci.
                    </span>
                </div>
                <form class="mt-4 space-y-3" @submit.prevent="closeForm.post('/pembayaran/tutup-kas', { onSuccess: () => (showCloseCashModal = false) })">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Tanggal</label>
                        <input v-model="closeForm.tanggal" type="date" required class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Total Uang Tunai Fisik di Laci (Rp)</label>
                        <RupiahInput
                            v-model="closeForm.total_tunai_fisik"
                            :min="0"
                            input-class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm font-bold text-right"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Catatan Rekonsiliasi</label>
                        <textarea v-model="closeForm.catatan" rows="2" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-xs" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold cursor-pointer" @click="showCloseCashModal = false">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-gray-900 text-white text-xs font-semibold cursor-pointer">Simpan Tutup Kas</button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
