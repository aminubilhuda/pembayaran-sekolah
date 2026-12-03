<script setup lang="ts">
import { computed } from 'vue';
import { formatRupiah } from '@/utils/format';
import type { OfflinePaymentItem } from '@/services/offlineDb';
import { Printer, X, CheckCircle2, WifiOff } from 'lucide-vue-next';

const props = defineProps<{
    item: OfflinePaymentItem | null;
    sekolahNama?: string;
}>();

const emit = defineEmits<{
    close: [];
}>();

const shortHash = computed(() =>
    props.item ? props.item.client_uuid.replace(/-/g, '').slice(0, 8).toUpperCase() : ''
);

const formattedTime = computed(() => {
    if (!props.item?.paid_at_client) return '-';
    return new Date(props.item.paid_at_client).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
});

const printReceipt = () => {
    window.print();
};
</script>

<template>
    <div
        v-if="item"
        class="fixed inset-0 z-50 bg-gray-900/60 flex items-center justify-center p-4 overflow-y-auto print:bg-white print:p-0 print:static"
        @click.self="emit('close')"
    >
        <div
            id="offline-temp-receipt"
            class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-gray-200 print:shadow-none print:border-0 print:max-w-full"
        >
            <!-- Top screen controls -->
            <div class="flex items-center justify-between pb-3 mb-4 border-b border-gray-100 print:hidden">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold">
                    <WifiOff class="w-3.5 h-3.5" /> Bukti Sementara (Offline)
                </span>
                <button
                    type="button"
                    class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 cursor-pointer"
                    @click="emit('close')"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>

            <!-- Synced notice if already on server -->
            <div
                v-if="item.status === 'BERHASIL' && item.server_pembayaran_id"
                class="mb-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs flex items-center justify-between gap-2 print:hidden"
            >
                <div class="flex items-center gap-2">
                    <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0" />
                    <span>Sudah sinkron: <strong>{{ item.server_nomor_kuitansi }}</strong></span>
                </div>
                <a
                    :href="`/pembayaran/${item.server_pembayaran_id}/kuitansi`"
                    target="_blank"
                    class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700 shrink-0"
                >
                    Kuitansi Resmi
                </a>
            </div>

            <!-- Printable Body -->
            <div class="text-xs text-gray-800 space-y-3">
                <div class="text-center border-b border-dashed border-gray-300 pb-3">
                    <p class="font-extrabold text-sm text-gray-900 uppercase tracking-tight">
                        {{ sekolahNama || 'SMK Abdi Negara Tuban' }}
                    </p>
                    <p class="font-bold text-[11px] text-amber-800 mt-1 uppercase tracking-wide">
                        BUKTI PENERIMAAN SEMENTARA (OFFLINE)
                    </p>
                    <p class="font-mono text-[11px] text-gray-600 mt-0.5">
                        {{ item.temp_receipt_no }} &middot; REF #{{ shortHash }}
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-y-1 text-[11px]">
                    <span class="text-gray-500">Waktu Bayar:</span>
                    <span class="text-right font-semibold">{{ formattedTime }}</span>
                    <span class="text-gray-500">Siswa:</span>
                    <span class="text-right font-bold">{{ item.siswa_nama }}</span>
                    <span class="text-gray-500">NIS / Kelas:</span>
                    <span class="text-right">{{ item.siswa_nis }} &middot; {{ item.siswa_kelas }}</span>
                    <span class="text-gray-500">Metode:</span>
                    <span class="text-right font-semibold">TUNAI (Antrean Offline)</span>
                </div>

                <div class="border-t border-b border-dashed border-gray-300 py-2.5 space-y-1.5">
                    <div v-for="a in item.alokasi" :key="a.tagihan_id" class="flex justify-between gap-2">
                        <span class="text-gray-700">{{ a.keterangan }}</span>
                        <span class="font-semibold text-right shrink-0">{{ formatRupiah(a.nominal) }}</span>
                    </div>
                </div>

                <div class="space-y-1 text-xs">
                    <div class="flex justify-between font-bold text-gray-900 text-sm">
                        <span>Total Tagihan Dibayar</span>
                        <span>{{ formatRupiah(item.total_dialokasikan) }}</span>
                    </div>
                    <div class="flex justify-between text-gray-600">
                        <span>Uang Tunai Diterima</span>
                        <span class="font-semibold">{{ formatRupiah(item.uang_diterima) }}</span>
                    </div>
                    <div v-if="item.kelebihan_ke_saldo > 0" class="flex justify-between text-blue-700 font-semibold">
                        <span>Kelebihan Disimpan ke Saldo</span>
                        <span>{{ formatRupiah(item.kelebihan_ke_saldo) }}</span>
                    </div>
                    <div v-else class="flex justify-between text-gray-600">
                        <span>Kembalian</span>
                        <span class="font-semibold">{{ formatRupiah(item.kembalian) }}</span>
                    </div>
                </div>

                <div class="pt-2 border-t border-gray-100 text-[11px] flex justify-between text-gray-500">
                    <span>Kasir: <strong class="text-gray-800">{{ item.recorded_by_name }}</strong></span>
                    <span>Status: <strong>{{ item.status }}</strong></span>
                </div>

                <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[10px] text-amber-900 leading-relaxed">
                    <strong>Catatan Penting:</strong> Dokumen ini sah sebagai tanda terima tunai sementara saat jaringan offline.
                    Kuitansi resmi bernomor <strong>KWT/...</strong> beserta QR Code verifikasi diterbitkan otomatis saat perangkat tersambung kembali ke server.
                </div>
            </div>

            <div class="mt-5 flex justify-end gap-2 print:hidden">
                <button
                    type="button"
                    class="px-4 py-2 rounded-xl border border-gray-200 text-xs font-semibold text-gray-700 hover:bg-gray-50 cursor-pointer"
                    @click="emit('close')"
                >
                    Tutup
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer"
                    @click="printReceipt"
                >
                    <Printer class="w-4 h-4" /> Cetak Bukti Sementara
                </button>
            </div>
        </div>
    </div>
</template>

<style>
@media print {
    body * {
        visibility: hidden !important;
    }
    #offline-temp-receipt,
    #offline-temp-receipt * {
        visibility: visible !important;
    }
    #offline-temp-receipt {
        position: fixed !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 12px !important;
    }
}
</style>
