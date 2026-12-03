<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatRupiah, statusBadgeClass } from '@/utils/format';
import { useAuth } from '@/composables/useAuth';
import {
    Wallet,
    TrendingUp,
    AlertTriangle,
    Clock,
    ArrowRight,
    CheckCircle2,
    Database,
    RefreshCw,
    Gift,
} from 'lucide-vue-next';
import {
    Chart as ChartJS,
    CategoryScale,
    LinearScale,
    BarElement,
    Title,
    Tooltip,
    Legend,
} from 'chart.js';
import { Bar } from 'vue-chartjs';

ChartJS.register(CategoryScale, LinearScale, BarElement, Title, Tooltip, Legend);

const props = defineProps<{
    kpis: {
        penerimaan_hari_ini: number;
        tunai_hari_ini: number;
        transfer_hari_ini: number;
        penerimaan_bulan_ini: number;
        total_tagihan_aktif: number;
        total_tunggakan: number;
        jumlah_siswa_menunggak: number;
        menunggu_verifikasi: number;
        menunggu_verifikasi_nominal: number;
        total_siswa_aktif: number;
        total_kelas: number;
        keringanan_jumlah: number;
        keringanan_nilai: number;
    };
    chart: {
        labels: string[];
        tunai: number[];
        transfer: number[];
    };
    komponenSummary: Array<{
        kode: string;
        nama: string;
        total: number;
        terbayar: number;
        kurang: number;
        persen: number;
    }>;
    recentPayments: Array<{
        id: number;
        nomor_kuitansi: string;
        siswa_id: number;
        siswa_nama: string;
        nis: string;
        tanggal: string;
        metode: string;
        total: number;
        status: string;
        ringkasan: string;
    }>;
    topArrearsClasses: Array<{
        id: number;
        nama_kelas: string;
        jurusan: string;
        wali_nama: string;
        jumlah_siswa: number;
        siswa_menunggak: number;
        total_kurang: number;
    }>;
    pendingTransfers: Array<{
        id: number;
        nomor_kuitansi: string;
        siswa_nama: string;
        total: number;
        bank: string;
        tanggal: string;
    }>;
    recentActivities: Array<{
        id: number;
        aksi: string;
        entitas: string;
        user: string;
        waktu: string;
    }>;
    systemHealth: {
        last_sync: { status: string; waktu: string } | null;
        last_backup: { status: string; waktu: string; file: string | null } | null;
    };
}>();

const { can, hasRole } = useAuth();

const chartData = computed(() => ({
    labels: props.chart.labels,
    datasets: [
        {
            label: 'Tunai',
            backgroundColor: '#2563EB',
            borderRadius: 6,
            data: props.chart.tunai,
        },
        {
            label: 'Transfer',
            backgroundColor: '#16A34A',
            borderRadius: 6,
            data: props.chart.transfer,
        },
    ],
}));

const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { position: 'top' as const, labels: { boxWidth: 10, usePointStyle: true } },
    },
    scales: {
        y: {
            ticks: {
                callback: (val: unknown) => 'Rp ' + Number(val).toLocaleString('id-ID'),
            },
            grid: { color: '#F3F4F6' },
        },
        x: { grid: { display: false } },
    },
};
</script>

<template>
    <AppLayout title="Dashboard Keuangan" subtitle="Ringkasan penerimaan, tagihan, tunggakan, dan aktivitas pembayaran sekolah">
        <!-- 4 Main KPI Cards (PELIO-inspired) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Penerimaan Hari Ini</span>
                    <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                        <Wallet class="w-5 h-5" />
                    </div>
                </div>
                <div class="mt-3 text-2xl font-extrabold text-emerald-600 tracking-tight">
                    {{ formatRupiah(kpis.penerimaan_hari_ini) }}
                </div>
                <div class="mt-2 text-xs text-gray-500 flex items-center justify-between">
                    <span>Tunai: {{ formatRupiah(kpis.tunai_hari_ini) }}</span>
                    <span>Transfer: {{ formatRupiah(kpis.transfer_hari_ini) }}</span>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Penerimaan Bulan Ini</span>
                    <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                        <TrendingUp class="w-5 h-5" />
                    </div>
                </div>
                <div class="mt-3 text-2xl font-extrabold text-blue-600 tracking-tight">
                    {{ formatRupiah(kpis.penerimaan_bulan_ini) }}
                </div>
                <div class="mt-2 text-xs text-gray-500">
                    Total Tagihan Aktif: {{ formatRupiah(kpis.total_tagihan_aktif) }}
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Total Tunggakan</span>
                    <div class="w-9 h-9 rounded-xl bg-red-50 text-red-600 flex items-center justify-center">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                </div>
                <div class="mt-3 text-2xl font-extrabold text-red-600 tracking-tight">
                    {{ formatRupiah(kpis.total_tunggakan) }}
                </div>
                <div class="mt-2 text-xs text-gray-500 flex items-center justify-between">
                    <span>{{ kpis.jumlah_siswa_menunggak }} siswa menunggak</span>
                    <Link href="/tunggakan" class="text-blue-600 font-semibold hover:underline">Detail →</Link>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Menunggu Verifikasi</span>
                    <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                        <Clock class="w-5 h-5" />
                    </div>
                </div>
                <div class="mt-3 text-2xl font-extrabold text-amber-600 tracking-tight">
                    {{ kpis.menunggu_verifikasi }} Transaksi
                </div>
                <div class="mt-2 text-xs text-gray-500 flex items-center justify-between">
                    <span>Senilai {{ formatRupiah(kpis.menunggu_verifikasi_nominal) }}</span>
                    <Link v-if="can('pembayaran.lihat')" href="/pembayaran?status=MENUNGGU_VERIFIKASI" class="text-blue-600 font-semibold hover:underline">Cek →</Link>
                </div>
            </div>
        </div>

        <!-- Secondary Admin / Waka / Kepsek Info Bar -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div class="bg-white rounded-2xl border border-gray-200 px-5 py-4 flex items-center justify-between">
                <div>
                    <p class="text-xs text-gray-500">Siswa Aktif &amp; Rombel</p>
                    <p class="text-base font-bold text-gray-900 mt-0.5">{{ kpis.total_siswa_aktif }} Siswa &middot; {{ kpis.total_kelas }} Kelas</p>
                </div>
                <Link href="/kelas" class="text-xs font-semibold text-blue-600 hover:underline">Lihat Kelas</Link>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 px-5 py-4 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                        <Gift class="w-4 h-4" />
                    </div>
                    <div>
                        <p class="text-xs text-gray-500">Tagihan Gratis / Potongan</p>
                        <p class="text-sm font-bold text-gray-900">{{ kpis.keringanan_jumlah }} tagihan ({{ formatRupiah(kpis.keringanan_nilai) }})</p>
                    </div>
                </div>
                <Link v-if="can('tagihan.lihat')" href="/tagihan?hanya_keringanan=1" class="text-xs font-semibold text-blue-600 hover:underline">Rincian</Link>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 px-5 py-4 flex items-center justify-between">
                <div class="space-y-1 text-xs">
                    <div class="flex items-center gap-1.5 text-gray-600">
                        <RefreshCw class="w-3.5 h-3.5 text-blue-600" />
                        <span>Sinkron E-Rapor: <strong>{{ systemHealth.last_sync ? systemHealth.last_sync.waktu : 'Belum pernah' }}</strong></span>
                    </div>
                    <div class="flex items-center gap-1.5 text-gray-600">
                        <Database class="w-3.5 h-3.5 text-emerald-600" />
                        <span>Backup Terakhir: <strong>{{ systemHealth.last_backup ? systemHealth.last_backup.waktu : 'Belum ada' }}</strong></span>
                    </div>
                </div>
                <Link v-if="hasRole('admin')" href="/pengaturan" class="text-xs font-semibold text-blue-600 hover:underline">Kelola</Link>
            </div>
        </div>

        <!-- Middle Grid: Revenue Chart + Component Summary -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
            <div class="lg:col-span-2 bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h2 class="text-base font-bold text-gray-900">Grafik Pemasukan 6 Bulan Terakhir</h2>
                        <p class="text-xs text-gray-500">Perbandingan penerimaan Tunai dan Transfer</p>
                    </div>
                    <Link href="/laporan?tipe=bulanan" class="text-xs font-semibold text-blue-600 hover:underline flex items-center gap-1">
                        Laporan Bulanan <ArrowRight class="w-3.5 h-3.5" />
                    </Link>
                </div>
                <div class="h-64">
                    <Bar :data="chartData" :options="chartOptions" />
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                <h2 class="text-base font-bold text-gray-900 mb-1">Ringkasan per Komponen</h2>
                <p class="text-xs text-gray-500 mb-4">Realisasi pembayaran tahun pelajaran aktif</p>
                <div class="space-y-3.5">
                    <div v-for="k in komponenSummary" :key="k.kode">
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span class="font-semibold text-gray-800">{{ k.nama }}</span>
                            <span class="text-gray-500">{{ k.persen }}%</span>
                        </div>
                        <div class="w-full h-2 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-full bg-blue-600 rounded-full transition-all" :style="{ width: `${Math.min(100, k.persen)}%` }" />
                        </div>
                        <div class="flex justify-between text-[11px] text-gray-500 mt-1">
                            <span class="text-emerald-700">Masuk: {{ formatRupiah(k.terbayar) }}</span>
                            <span class="text-red-600">Kurang: {{ formatRupiah(k.kurang) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bottom Grid: Recent Transactions + Pending Verifications + Top Arrears Classes + Activity -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Recent Transactions Table -->
            <div class="lg:col-span-2 bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h2 class="text-base font-bold text-gray-900">Transaksi Terbaru</h2>
                        <p class="text-xs text-gray-500">Pembayaran yang baru dicatat atau diajukan</p>
                    </div>
                    <Link v-if="can('pembayaran.lihat')" href="/pembayaran" class="text-xs font-semibold text-blue-600 hover:underline">
                        Lihat Semua →
                    </Link>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 text-xs text-gray-500 uppercase">
                                <th class="pb-2.5 font-semibold">Kuitansi &amp; Siswa</th>
                                <th class="pb-2.5 font-semibold">Metode</th>
                                <th class="pb-2.5 font-semibold text-right">Total</th>
                                <th class="pb-2.5 font-semibold text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="p in recentPayments" :key="p.id" class="hover:bg-gray-50/70">
                                <td class="py-3 pr-3">
                                    <Link :href="`/siswa/${p.siswa_id}`" class="font-semibold text-gray-900 hover:text-blue-600">
                                        {{ p.siswa_nama }}
                                    </Link>
                                    <div class="text-xs text-gray-500">{{ p.nomor_kuitansi }} &middot; {{ p.tanggal }}</div>
                                </td>
                                <td class="py-3 pr-3 text-xs font-medium text-gray-700">{{ p.metode }}</td>
                                <td class="py-3 pr-3 text-right font-bold text-gray-900">{{ formatRupiah(p.total) }}</td>
                                <td class="py-3 text-right">
                                    <span :class="['px-2.5 py-0.5 rounded-full text-[11px] font-semibold', statusBadgeClass(p.status)]">
                                        {{ p.status }}
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="recentPayments.length === 0">
                                <td colspan="4" class="py-8 text-center text-xs text-gray-500">Belum ada transaksi pembayaran.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Right Column: Pending Verification + Top Arrears Classes + Activity -->
            <div class="space-y-6">
                <div v-if="pendingTransfers.length > 0" class="bg-amber-50/60 rounded-2xl border border-amber-200 p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-sm font-bold text-amber-900">Antrean Verifikasi Transfer</h3>
                        <Link href="/pembayaran?status=MENUNGGU_VERIFIKASI" class="text-xs font-semibold text-amber-800 hover:underline">
                            Proses →
                        </Link>
                    </div>
                    <div class="space-y-2.5">
                        <div v-for="t in pendingTransfers" :key="t.id" class="bg-white rounded-xl border border-amber-100 p-3 flex items-center justify-between">
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-gray-900 truncate">{{ t.siswa_nama }}</p>
                                <p class="text-[11px] text-gray-500">{{ t.bank }} &middot; {{ t.tanggal }}</p>
                            </div>
                            <span class="text-xs font-bold text-amber-700 shrink-0 ml-2">{{ formatRupiah(t.total) }}</span>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-sm font-bold text-gray-900">Kelas Tunggakan Terbesar</h3>
                        <Link href="/kelas" class="text-xs font-semibold text-blue-600 hover:underline">Semua Kelas</Link>
                    </div>
                    <div class="space-y-2.5">
                        <Link
                            v-for="k in topArrearsClasses"
                            :key="k.id"
                            :href="`/kelas/${k.id}`"
                            class="flex items-center justify-between p-2.5 rounded-xl hover:bg-gray-50 border border-gray-100 transition-colors"
                        >
                            <div>
                                <p class="text-xs font-bold text-gray-900">{{ k.nama_kelas }}</p>
                                <p class="text-[11px] text-gray-500">{{ k.siswa_menunggak }} siswa menunggak</p>
                            </div>
                            <span class="text-xs font-bold text-red-600">{{ formatRupiah(k.total_kurang) }}</span>
                        </Link>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs">
                    <h3 class="text-sm font-bold text-gray-900 mb-3">Aktivitas Terbaru</h3>
                    <div class="space-y-2.5">
                        <div v-for="a in recentActivities" :key="a.id" class="flex items-start gap-2.5 text-xs">
                            <CheckCircle2 class="w-3.5 h-3.5 text-blue-600 mt-0.5 shrink-0" />
                            <div class="min-w-0">
                                <p class="text-gray-800 font-medium truncate">{{ a.aksi }} <span class="text-gray-400">({{ a.entitas }})</span></p>
                                <p class="text-[11px] text-gray-500">{{ a.user }} &middot; {{ a.waktu }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
