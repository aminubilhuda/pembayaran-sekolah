<script setup lang="ts">
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { ShieldCheck } from 'lucide-vue-next';

const props = defineProps<{
    logs: {
        data: Array<{
            id: number;
            user: string;
            aksi: string;
            entitas: string;
            entitas_id: number | null;
            sebelum: Record<string, any> | null;
            sesudah: Record<string, any> | null;
            ip: string | null;
            waktu: string;
        }>;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    filters: { aksi: string; entitas: string };
}>();

const form = reactive({ ...props.filters });
const applyFilter = () => router.get('/audit-log', form, { preserveState: true, replace: true });
</script>

<template>
    <AppLayout title="Audit Log Keamanan" subtitle="Catatan permanen seluruh aktivitas sensitif (tidak dapat diubah atau dihapus)">
        <div class="bg-white rounded-2xl border border-gray-200 p-4 mb-5 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="flex flex-wrap gap-2">
                <input v-model="form.aksi" type="text" placeholder="Filter aksi (mis. VOID, TARIF, GRATIS)..." class="px-3 py-2 rounded-xl border border-gray-200 w-60" @keyup.enter="applyFilter" />
                <select v-model="form.entitas" class="px-3 py-2 rounded-xl border border-gray-200" @change="applyFilter">
                    <option value="">Semua Entitas</option>
                    <option value="pembayaran">Pembayaran</option>
                    <option value="tagihan">Tagihan</option>
                    <option value="tarif">Tarif</option>
                    <option value="saldo_siswa">Saldo Siswa</option>
                    <option value="backup_log">Backup/Restore</option>
                    <option value="users">Pengguna</option>
                </select>
                <button type="button" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-semibold cursor-pointer" @click="applyFilter">Filter</button>
            </div>
            <div class="inline-flex items-center gap-1.5 text-emerald-700 font-semibold">
                <ShieldCheck class="w-4 h-4" /> Log bersifat immutable (read-only)
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase">
                        <tr>
                            <th class="py-3 px-4">Waktu &amp; IP</th>
                            <th class="py-3 px-4">Pengguna</th>
                            <th class="py-3 px-4">Aksi &amp; Entitas</th>
                            <th class="py-3 px-4">Sebelum</th>
                            <th class="py-3 px-4">Sesudah</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="l in logs.data" :key="l.id" class="align-top hover:bg-gray-50/70">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="font-semibold text-gray-900">{{ l.waktu }}</div>
                                <div class="text-[11px] text-gray-400">IP: {{ l.ip || '-' }}</div>
                            </td>
                            <td class="py-3 px-4 font-semibold">{{ l.user }}</td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 font-bold">{{ l.aksi }}</span>
                                <div class="text-[11px] text-gray-500 mt-0.5">{{ l.entitas }} #{{ l.entitas_id ?? '-' }}</div>
                            </td>
                            <td class="py-3 px-4 font-mono text-[10px] text-gray-500 max-w-xs break-all">{{ l.sebelum ? JSON.stringify(l.sebelum) : '-' }}</td>
                            <td class="py-3 px-4 font-mono text-[10px] text-gray-700 max-w-xs break-all">{{ l.sesudah ? JSON.stringify(l.sesudah) : '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-gray-100 flex flex-wrap gap-1 justify-end">
                <template v-for="(link, idx) in logs.links" :key="idx">
                    <Link v-if="link.url" :href="link.url" :class="['px-3 py-1 rounded-lg text-xs font-semibold', link.active ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700']" v-html="link.label" />
                </template>
            </div>
        </div>
    </AppLayout>
</template>
