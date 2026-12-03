<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    LayoutDashboard,
    School,
    Users,
    Receipt,
    CreditCard,
    Wallet,
    AlertTriangle,
    BarChart3,
    Settings,
    ShieldCheck,
    Bell,
    LogOut,
    Menu,
    X,
    CheckCircle2,
    AlertCircle,
    Tag,
    Printer,
    UserCheck,
    KeyRound,
    Wifi,
    WifiOff,
    RefreshCw,
    Download,
    Upload,
    Trash2,
    Database,
} from 'lucide-vue-next';
import { useAuth } from '@/composables/useAuth';
import { useOfflineSync } from '@/composables/useOfflineSync';
import OfflineReceiptModal from '@/Components/OfflineReceiptModal.vue';
import type { OfflinePaymentItem } from '@/services/offlineDb';
import { formatRupiah, roleLabel } from '@/utils/format';

defineProps<{
    title?: string;
    subtitle?: string;
}>();

const { user, appInfo, flash, can } = useAuth();
const page = usePage();
const sidebarOpen = ref(false);
const showQueueModal = ref(false);
const previewTempReceipt = ref<OfflinePaymentItem | null>(null);
const offlineGuardAlert = ref<string | null>(null);
const importInputRef = ref<HTMLInputElement | null>(null);

const {
    isOnline,
    queueItems,
    pendingCount,
    conflictCount,
    unsyncedCount,
    isSyncing,
    cachedSekolahNama,
    syncBannerMessage,
    authRequiredForSync,
    syncQueueNow,
    retryConflictItem,
    deleteOfflineQueueItem,
    clearReadCache,
    exportOfflineQueueJson,
    importOfflineQueueJson,
    reloadOfflineState,
} = useOfflineSync();

let removeInertiaBeforeListener: (() => void) | null = null;

onMounted(() => {
    reloadOfflineState().catch(() => null);
    if (isOnline.value && pendingCount.value > 0) {
        syncQueueNow().catch(() => null);
    }

    removeInertiaBeforeListener = router.on('before', (event) => {
        if (!navigator.onLine && event.detail.visit.method !== 'get' && event.detail.visit.url.pathname !== '/logout') {
            event.preventDefault();
            offlineGuardAlert.value =
                'Tindakan simpan/ubah data ke server membutuhkan koneksi jaringan. Saat offline, gunakan Kasir Pembayaran (TUNAI) untuk menyimpan ke antrean offline.';
        }
    });
});

onUnmounted(() => {
    if (removeInertiaBeforeListener) {
        removeInertiaBeforeListener();
    }
});

const handleExportQueue = async () => {
    const count = await exportOfflineQueueJson();
    syncBannerMessage.value = count > 0
        ? `Berhasil mengekspor ${count} antrean transaksi offline ke file cadangan JSON.`
        : 'Tidak ada antrean tertunda yang perlu diekspor.';
};

const handleImportFile = async (e: Event) => {
    const target = e.target as HTMLInputElement;
    const file = target.files?.[0];
    if (!file) return;
    try {
        const res = await importOfflineQueueJson(file);
        await reloadOfflineState();
        syncBannerMessage.value = `Impor selesai: ${res.imported} transaksi ditambahkan, ${res.skipped} duplikat/dilewati.`;
        if (isOnline.value && res.imported > 0) {
            await syncQueueNow();
        }
    } catch (err: unknown) {
        offlineGuardAlert.value = (err as Error)?.message || 'Gagal mengimpor file antrean offline.';
    } finally {
        target.value = '';
    }
};

const removeConflict = async (localId?: number) => {
    if (!localId) return;
    if (!confirm('Hapus transaksi konflik ini dari antrean browser? Pastikan pembayaran sudah diselesaikan secara manual jika uang memang diterima.')) {
        return;
    }
    await deleteOfflineQueueItem(localId);
};

const currentPath = computed(() => page.url.split('?')[0]);

interface NavItem {
    label: string;
    href: string;
    icon: unknown;
    show: boolean;
    badge?: number;
    exact?: boolean;
}

const navGroups = computed<{ heading: string; items: NavItem[] }[]>(() => {
    const isPortal = user.value && !user.value.is_staff;
    if (isPortal) {
        return [
            {
                heading: 'Portal Wali & Siswa',
                items: [
                    { label: 'Tagihan & Pembayaran', href: '/portal', icon: Wallet, show: true, exact: true },
                    { label: 'Notifikasi', href: '/notifikasi', icon: Bell, show: true, badge: appInfo.value.unread_notif_count },
                    { label: 'Ganti Password', href: '/ganti-password', icon: KeyRound, show: true },
                ],
            },
        ];
    }

    return [
        {
            heading: 'Ringkasan',
            items: [
                { label: 'Dashboard', href: '/', icon: LayoutDashboard, show: can('dashboard.lihat'), exact: true },
            ],
        },
        {
            heading: 'Akademik & Siswa',
            items: [
                { label: 'Kelas & Tunggakan', href: '/kelas', icon: School, show: can('kelas.lihat') },
                { label: 'Daftar Siswa', href: '/siswa', icon: Users, show: can('siswa.lihat') },
            ],
        },
        {
            heading: 'Keuangan & Transaksi',
            items: [
                { label: 'Kasir Pembayaran', href: '/pembayaran/kasir', icon: CreditCard, show: can('pembayaran.buat'), exact: true },
                { label: 'Riwayat & Verifikasi', href: '/pembayaran', icon: Wallet, show: can('pembayaran.lihat'), badge: appInfo.value.pending_verifikasi_count, exact: true },
                { label: 'Tagihan & Keringanan', href: '/tagihan', icon: Receipt, show: can('tagihan.lihat') },
                { label: 'Pengaturan Tarif', href: '/tarif', icon: Tag, show: can('tarif.lihat') },
            ],
        },
        {
            heading: 'Monitoring & Laporan',
            items: [
                { label: 'Tunggakan', href: '/tunggakan', icon: AlertTriangle, show: can('tunggakan.lihat') },
                { label: 'Laporan Keuangan', href: '/laporan', icon: BarChart3, show: can('laporan.lihat') },
                { label: 'Notifikasi', href: '/notifikasi', icon: Bell, show: can('notifikasi.lihat'), badge: appInfo.value.unread_notif_count },
            ],
        },
        {
            heading: 'Sistem & Keamanan',
            items: [
                { label: 'Pengaturan & E-Rapor', href: '/pengaturan', icon: Settings, show: can('pengaturan.lihat') },
                { label: 'Audit Log', href: '/audit-log', icon: ShieldCheck, show: can('audit.lihat') },
            ],
        },
    ];
});

const isActive = (item: NavItem): boolean => {
    if (item.exact) {
        return currentPath.value === item.href;
    }
    return currentPath.value === item.href || currentPath.value.startsWith(item.href + '/');
};

const logout = async () => {
    await reloadOfflineState();
    if (unsyncedCount.value > 0) {
        showQueueModal.value = true;
        offlineGuardAlert.value =
            `Tidak dapat keluar (Logout) karena masih ada ${unsyncedCount.value} transaksi pembayaran offline yang belum disinkronkan ke server. Sinkronkan atau ekspor cadangan JSON terlebih dahulu agar data kas tidak hilang.`;
        return;
    }
    await clearReadCache().catch(() => null);
    router.post('/logout');
};
</script>

<template>
    <div class="min-h-screen bg-[#F5F7FA] flex">
        <!-- Mobile backdrop -->
        <div
            v-if="sidebarOpen"
            class="fixed inset-0 z-30 bg-gray-900/40 lg:hidden"
            @click="sidebarOpen = false"
        />

        <!-- Left Sidebar (PELIO-inspired clean white sidebar) -->
        <aside
            :class="[
                'fixed inset-y-0 left-0 z-40 w-64 bg-white border-r border-gray-200 flex flex-col transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:shrink-0 lg:translate-x-0',
                sidebarOpen ? 'translate-x-0' : '-translate-x-full',
            ]"
        >
            <!-- Brand Header -->
            <div class="h-16 px-5 flex items-center justify-between border-b border-gray-100 shrink-0">
                <Link :href="user?.is_staff ? '/' : '/portal'" class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-blue-600 text-white flex items-center justify-center font-bold text-base shadow-sm">
                        S
                    </div>
                    <div>
                        <div class="font-bold text-gray-900 leading-tight text-sm tracking-tight">SIPAY SMKAN</div>
                        <div class="text-[11px] text-gray-500 truncate max-w-[140px]">{{ appInfo.sekolah_nama }}</div>
                    </div>
                </Link>
                <button class="lg:hidden p-1.5 text-gray-500 hover:text-gray-800" @click="sidebarOpen = false">
                    <X class="w-5 h-5" />
                </button>
            </div>

            <!-- Active Academic Year Pill -->
            <div v-if="appInfo.tahun_aktif" class="px-4 pt-3 pb-1">
                <div class="bg-blue-50 border border-blue-100 rounded-xl px-3 py-2 flex items-center justify-between">
                    <span class="text-[11px] font-medium text-blue-700">Tahun Pelajaran</span>
                    <span class="text-xs font-bold text-blue-800">{{ appInfo.tahun_aktif.label }}</span>
                </div>
            </div>

            <!-- Navigation -->
            <nav class="flex-1 overflow-y-auto px-3 py-3 space-y-5">
                <div v-for="group in navGroups" :key="group.heading">
                    <template v-if="group.items.some((i) => i.show)">
                        <p class="px-3 mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-gray-400">
                            {{ group.heading }}
                        </p>
                        <div class="space-y-0.5">
                            <template v-for="item in group.items" :key="item.href">
                                <Link
                                    v-if="item.show"
                                    :href="item.href"
                                    :class="[
                                        'flex items-center justify-between px-3 py-2 rounded-xl text-sm font-medium transition-colors',
                                        isActive(item)
                                            ? 'bg-blue-50 text-blue-700 font-semibold'
                                            : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900',
                                    ]"
                                    @click="sidebarOpen = false"
                                >
                                    <span class="flex items-center gap-2.5">
                                        <component
                                            :is="item.icon"
                                            :class="['w-4 h-4 shrink-0', isActive(item) ? 'text-blue-600' : 'text-gray-400']"
                                        />
                                        <span>{{ item.label }}</span>
                                    </span>
                                    <span
                                        v-if="item.badge && item.badge > 0"
                                        class="px-2 py-0.5 text-[11px] font-bold rounded-full bg-amber-100 text-amber-800"
                                    >
                                        {{ item.badge }}
                                    </span>
                                </Link>
                            </template>
                        </div>
                    </template>
                </div>
            </nav>

            <!-- User footer -->
            <div class="p-3 border-t border-gray-100 shrink-0">
                <div class="flex items-center gap-2.5 p-2 rounded-xl bg-gray-50">
                    <div class="w-8 h-8 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-semibold text-xs shrink-0">
                        {{ user?.name?.charAt(0).toUpperCase() }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold text-gray-900 truncate">{{ user?.name }}</p>
                        <p class="text-[11px] text-gray-500 truncate">{{ user ? roleLabel(user.role) : '' }}</p>
                    </div>
                    <button
                        type="button"
                        title="Keluar"
                        class="p-1.5 rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50 transition-colors"
                        @click="logout"
                    >
                        <LogOut class="w-4 h-4" />
                    </button>
                </div>
            </div>
        </aside>

        <!-- Main Content Area -->
        <div class="flex-1 flex flex-col min-w-0">
            <!-- Top Header -->
            <header class="h-16 bg-white border-b border-gray-200 px-4 lg:px-8 flex items-center justify-between sticky top-0 z-20">
                <div class="flex items-center gap-3 min-w-0">
                    <button
                        type="button"
                        class="lg:hidden p-2 rounded-xl border border-gray-200 text-gray-600 hover:bg-gray-50"
                        @click="sidebarOpen = true"
                    >
                        <Menu class="w-5 h-5" />
                    </button>
                    <div class="min-w-0">
                        <h1 class="text-lg lg:text-xl font-bold text-gray-900 truncate">
                            {{ title || 'SIPAY SMKAN' }}
                        </h1>
                        <p v-if="subtitle" class="text-xs text-gray-500 truncate hidden sm:block">
                            {{ subtitle }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2.5">
                    <!-- Online / Offline Status Pill -->
                    <span
                        :class="[
                            'inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-xs font-semibold border',
                            isOnline
                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                : 'bg-amber-100 text-amber-900 border-amber-300 animate-pulse',
                        ]"
                        :title="isOnline ? 'Terhubung ke server SIPAY' : 'Sedang bekerja pada Mode Offline'"
                    >
                        <Wifi v-if="isOnline" class="w-3.5 h-3.5" />
                        <WifiOff v-else class="w-3.5 h-3.5" />
                        <span class="hidden sm:inline">{{ isOnline ? 'Online' : 'Mode Offline' }}</span>
                    </span>

                    <!-- Offline Queue Drawer Trigger -->
                    <button
                        v-if="can('pembayaran.buat') || queueItems.length > 0"
                        type="button"
                        :class="[
                            'relative inline-flex items-center gap-1.5 px-2.5 py-2 rounded-xl border text-xs font-semibold cursor-pointer transition-colors',
                            unsyncedCount > 0
                                ? 'bg-amber-50 border-amber-300 text-amber-900 hover:bg-amber-100'
                                : 'bg-white border-gray-200 text-gray-600 hover:bg-gray-50',
                        ]"
                        title="Antrean Pembayaran Offline"
                        @click="showQueueModal = true"
                    >
                        <Database class="w-3.5 h-3.5" />
                        <span class="hidden md:inline">Antrean</span>
                        <span
                            v-if="unsyncedCount > 0"
                            class="px-1.5 py-0.5 rounded-full bg-red-600 text-white text-[10px] font-bold leading-none"
                        >
                            {{ unsyncedCount }}
                        </span>
                    </button>

                    <Link
                        v-if="can('pembayaran.buat')"
                        href="/pembayaran/kasir"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs sm:text-sm font-semibold shadow-sm transition-colors"
                    >
                        <CreditCard class="w-4 h-4" />
                        <span class="hidden sm:inline">Input Pembayaran</span>
                        <span class="sm:hidden">Kasir</span>
                    </Link>

                    <Link
                        href="/notifikasi"
                        class="relative p-2 rounded-xl border border-gray-200 text-gray-600 hover:bg-gray-50 transition-colors"
                        title="Notifikasi"
                    >
                        <Bell class="w-4 h-4" />
                        <span
                            v-if="appInfo.unread_notif_count > 0"
                            class="absolute -top-1 -right-1 w-4 h-4 rounded-full bg-red-500 text-white text-[10px] font-bold flex items-center justify-center"
                        >
                            {{ appInfo.unread_notif_count > 9 ? '9+' : appInfo.unread_notif_count }}
                        </span>
                    </Link>

                    <Link
                        href="/ganti-password"
                        class="hidden md:inline-flex items-center gap-1.5 px-2.5 py-2 rounded-xl border border-gray-200 text-xs font-medium text-gray-600 hover:bg-gray-50"
                    >
                        <UserCheck class="w-3.5 h-3.5 text-blue-600" />
                        <span>{{ user?.username }}</span>
                    </Link>
                </div>
            </header>

            <!-- Offline & Sync Banners -->
            <div
                v-if="!isOnline || authRequiredForSync || syncBannerMessage || offlineGuardAlert"
                class="px-4 lg:px-8 pt-4 space-y-2"
            >
                <div
                    v-if="!isOnline"
                    class="flex flex-wrap items-center justify-between gap-2 bg-amber-50 border border-amber-300 text-amber-900 px-4 py-2.5 rounded-xl text-xs"
                >
                    <div class="flex items-center gap-2">
                        <WifiOff class="w-4 h-4 text-amber-700 shrink-0" />
                        <span>
                            <strong>Mode Offline Aktif:</strong> Jaringan ke server terputus. Pencarian data siswa tersimpan &amp; pembayaran <strong>TUNAI</strong> tetap berjalan di Kasir dan akan disinkronkan otomatis saat kembali online.
                        </span>
                    </div>
                </div>

                <div
                    v-if="authRequiredForSync"
                    class="flex flex-wrap items-center justify-between gap-2 bg-red-50 border border-red-200 text-red-900 px-4 py-2.5 rounded-xl text-xs"
                >
                    <div class="flex items-center gap-2">
                        <AlertCircle class="w-4 h-4 text-red-600 shrink-0" />
                        <span>{{ authRequiredForSync }}</span>
                    </div>
                    <a href="/login" class="px-3 py-1 rounded-lg bg-red-600 text-white font-semibold hover:bg-red-700">
                        Login Kembali
                    </a>
                </div>

                <div
                    v-if="syncBannerMessage"
                    class="flex items-center justify-between gap-2 bg-blue-50 border border-blue-200 text-blue-900 px-4 py-2.5 rounded-xl text-xs"
                >
                    <div class="flex items-center gap-2">
                        <CheckCircle2 class="w-4 h-4 text-blue-600 shrink-0" />
                        <span>{{ syncBannerMessage }}</span>
                    </div>
                    <button type="button" class="text-blue-700 font-semibold cursor-pointer" @click="syncBannerMessage = null">
                        Tutup
                    </button>
                </div>

                <div
                    v-if="offlineGuardAlert"
                    class="flex items-center justify-between gap-2 bg-red-50 border border-red-200 text-red-900 px-4 py-2.5 rounded-xl text-xs"
                >
                    <div class="flex items-center gap-2">
                        <AlertTriangle class="w-4 h-4 text-red-600 shrink-0" />
                        <span>{{ offlineGuardAlert }}</span>
                    </div>
                    <button type="button" class="text-red-700 font-semibold cursor-pointer" @click="offlineGuardAlert = null">
                        Tutup
                    </button>
                </div>
            </div>

            <!-- Flash Banners -->
            <div class="px-4 lg:px-8 pt-4 space-y-2" v-if="flash.success || flash.error || flash.warning">
                <div
                    v-if="flash.success"
                    class="flex flex-wrap items-center justify-between gap-3 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm"
                >
                    <div class="flex items-center gap-2">
                        <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0" />
                        <span>{{ flash.success }}</span>
                    </div>
                    <a
                        v-if="flash.kuitansi_id"
                        :href="`/pembayaran/${flash.kuitansi_id}/kuitansi`"
                        target="_blank"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-emerald-600 text-white text-xs font-semibold hover:bg-emerald-700"
                    >
                        <Printer class="w-3.5 h-3.5" />
                        Cetak Kuitansi (PDF)
                    </a>
                </div>

                <div
                    v-if="flash.error"
                    class="flex items-center gap-2 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm"
                >
                    <AlertCircle class="w-4 h-4 text-red-600 shrink-0" />
                    <span>{{ flash.error }}</span>
                </div>

                <div
                    v-if="flash.warning"
                    class="flex items-center gap-2 bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm"
                >
                    <AlertCircle class="w-4 h-4 text-amber-600 shrink-0" />
                    <span>{{ flash.warning }}</span>
                </div>
            </div>

            <!-- Page Body -->
            <main class="flex-1 p-4 lg:p-8 max-w-[1440px] w-full mx-auto">
                <slot />
            </main>
        </div>

        <!-- Modal Antrean Transaksi Offline -->
        <div
            v-if="showQueueModal"
            class="fixed inset-0 z-50 bg-gray-900/60 flex items-center justify-center p-4"
            @click.self="showQueueModal = false"
        >
            <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[85vh] flex flex-col shadow-xl border border-gray-200">
                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-base font-bold text-gray-900">Antrean Pembayaran Offline (IndexedDB)</h3>
                        <p class="text-xs text-gray-500">
                            Tertunda: <strong>{{ pendingCount }}</strong> &middot; Konflik: <strong class="text-red-600">{{ conflictCount }}</strong>
                        </p>
                    </div>
                    <button type="button" class="p-1.5 rounded-lg text-gray-400 hover:bg-gray-100 cursor-pointer" @click="showQueueModal = false">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <div class="px-5 py-3 bg-gray-50 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            :disabled="!isOnline || isSyncing || pendingCount === 0"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white font-semibold cursor-pointer"
                            @click="syncQueueNow()"
                        >
                            <RefreshCw :class="['w-3.5 h-3.5', isSyncing ? 'animate-spin' : '']" />
                            {{ isSyncing ? 'Menyinkronkan...' : 'Sinkronkan Sekarang' }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-gray-200 bg-white hover:bg-gray-100 text-gray-700 font-semibold cursor-pointer"
                            @click="handleExportQueue"
                        >
                            <Download class="w-3.5 h-3.5" /> Ekspor Cadangan (.json)
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-gray-200 bg-white hover:bg-gray-100 text-gray-700 font-semibold cursor-pointer"
                            @click="importInputRef?.click()"
                        >
                            <Upload class="w-3.5 h-3.5" /> Impor (.json)
                        </button>
                        <input ref="importInputRef" type="file" accept=".json" class="hidden" @change="handleImportFile" />
                    </div>
                </div>

                <div class="flex-1 overflow-y-auto divide-y divide-gray-100 px-5 py-2">
                    <div v-for="item in queueItems" :key="item.client_uuid" class="py-3 flex flex-wrap items-start justify-between gap-3 text-xs">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-bold text-gray-900">{{ item.siswa_nama }}</span>
                                <span class="text-gray-500">({{ item.siswa_nis }} &middot; {{ item.siswa_kelas }})</span>
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold',
                                        item.status === 'BERHASIL'
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : item.status === 'KONFLIK'
                                                ? 'bg-red-100 text-red-800'
                                                : 'bg-amber-100 text-amber-800',
                                    ]"
                                >
                                    {{ item.status }}
                                </span>
                            </div>
                            <p class="text-[11px] text-gray-500 mt-0.5">
                                {{ item.temp_receipt_no }} &middot; {{ new Date(item.paid_at_client).toLocaleString('id-ID') }} &middot; Kasir: {{ item.recorded_by_name }}
                            </p>
                            <p class="text-[11px] text-gray-700 mt-0.5">
                                Total: <strong>{{ formatRupiah(item.total_dialokasikan) }}</strong> ({{ item.alokasi.length }} item)
                                <span v-if="item.server_nomor_kuitansi" class="ml-1 text-emerald-700 font-semibold">
                                    &rarr; Kuitansi: {{ item.server_nomor_kuitansi }}
                                </span>
                            </p>
                            <p v-if="item.conflict_message" class="mt-1 p-2 rounded-lg bg-red-50 border border-red-200 text-red-800 text-[11px]">
                                Konflik: {{ item.conflict_message }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-800 font-semibold cursor-pointer"
                                @click="previewTempReceipt = item"
                            >
                                <Printer class="w-3.5 h-3.5" /> Bukti Sementara
                            </button>
                            <a
                                v-if="item.status === 'BERHASIL' && item.server_pembayaran_id"
                                :href="`/pembayaran/${item.server_pembayaran_id}/kuitansi`"
                                target="_blank"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700"
                            >
                                Kuitansi Resmi
                            </a>
                            <button
                                v-if="item.status === 'KONFLIK' && item.local_id"
                                type="button"
                                class="px-2.5 py-1.5 rounded-lg bg-blue-50 text-blue-700 font-semibold hover:bg-blue-100 cursor-pointer"
                                @click="retryConflictItem(item.local_id)"
                            >
                                Coba Lagi
                            </button>
                            <button
                                v-if="item.status === 'KONFLIK' && item.local_id"
                                type="button"
                                title="Hapus item konflik"
                                class="p-1.5 rounded-lg text-red-600 hover:bg-red-50 cursor-pointer"
                                @click="removeConflict(item.local_id)"
                            >
                                <Trash2 class="w-3.5 h-3.5" />
                            </button>
                        </div>
                    </div>

                    <div v-if="queueItems.length === 0" class="py-10 text-center text-xs text-gray-400">
                        Belum ada transaksi di antrean offline browser ini.
                    </div>
                </div>
            </div>
        </div>

        <OfflineReceiptModal
            :item="previewTempReceipt"
            :sekolah-nama="cachedSekolahNama || appInfo.sekolah_nama"
            @close="previewTempReceipt = null"
        />
    </div>
</template>
