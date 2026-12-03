<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { statusBadgeClass } from '@/utils/format';
import { useAuth } from '@/composables/useAuth';
import { Bell, CheckCheck, Send, RefreshCw } from 'lucide-vue-next';

defineProps<{
    logs: {
        data: Array<{
            id: number;
            judul: string;
            pesan: string;
            kanal: string;
            kontak: string | null;
            siswa_nama: string | null;
            status: string;
            error: string | null;
            read_at: string | null;
            waktu: string;
        }>;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    failedWaCount?: number;
}>();

const { can } = useAuth();
</script>

<template>
    <AppLayout title="Notifikasi & Log Pengingat" subtitle="Riwayat notifikasi in-app dan pengiriman pengingat jatuh tempo">
        <div class="flex flex-wrap justify-end gap-2 mb-5">
            <button
                type="button"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-gray-200 bg-white text-xs font-semibold hover:bg-gray-50 cursor-pointer"
                @click="router.post('/notifikasi/baca-semua')"
            >
                <CheckCheck class="w-4 h-4 text-blue-600" /> Tandai Semua Dibaca
            </button>
            <button
                v-if="can('notifikasi.kirim')"
                type="button"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-amber-200 bg-amber-50 text-amber-800 text-xs font-semibold hover:bg-amber-100 cursor-pointer"
                @click="router.post('/notifikasi/retry-wa')"
            >
                <RefreshCw class="w-4 h-4" />
                <span>Kirim Ulang WA Tertunda/Gagal</span>
                <span v-if="failedWaCount && failedWaCount > 0" class="px-1.5 py-0.5 rounded-full bg-amber-600 text-white text-[10px] font-bold">
                    {{ failedWaCount }}
                </span>
            </button>
            <button
                v-if="can('notifikasi.kirim')"
                type="button"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-600 text-white text-xs font-semibold hover:bg-blue-700 cursor-pointer"
                @click="router.post('/notifikasi/jalankan-pengingat')"
            >
                <Send class="w-4 h-4" /> Jalankan Pengingat Jatuh Tempo Sekarang
            </button>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 divide-y divide-gray-100 shadow-xs">
            <div v-for="n in logs.data" :key="n.id" class="p-4 flex flex-wrap items-start justify-between gap-3">
                <div class="flex items-start gap-3">
                    <div class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0 mt-0.5">
                        <Bell class="w-4 h-4" />
                    </div>
                    <div>
                        <p class="text-sm font-bold text-gray-900">{{ n.judul }}</p>
                        <p class="text-xs text-gray-600 mt-0.5">{{ n.pesan }}</p>
                        <p class="text-[11px] text-gray-400 mt-1">
                            Kanal: {{ n.kanal }}
                            <span v-if="n.siswa_nama"> &middot; Siswa: {{ n.siswa_nama }}</span>
                            &middot; {{ n.waktu }}
                        </p>
                        <p v-if="n.error" class="text-[11px] text-amber-700 mt-0.5">{{ n.error }}</p>
                    </div>
                </div>
                <span :class="['px-2.5 py-0.5 rounded-full text-[10px] font-semibold', statusBadgeClass(n.status)]">{{ n.status }}</span>
            </div>
            <div v-if="logs.data.length === 0" class="p-10 text-center text-sm text-gray-400">Belum ada notifikasi.</div>
        </div>

        <div class="mt-4 flex flex-wrap gap-1 justify-end">
            <template v-for="(link, idx) in logs.links" :key="idx">
                <Link v-if="link.url" :href="link.url" :class="['px-3 py-1 rounded-lg text-xs font-semibold', link.active ? 'bg-blue-600 text-white' : 'bg-white border border-gray-200 text-gray-700']" v-html="link.label" />
            </template>
        </div>
    </AppLayout>
</template>
