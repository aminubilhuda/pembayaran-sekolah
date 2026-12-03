import { computed, ref } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import {
    clearReadCache,
    exportOfflineQueueJson,
    getStaffSnapshotMeta,
    importOfflineQueueJson,
    offlineDb,
    refreshStaffSnapshot,
    type OfflinePaymentItem,
} from '@/services/offlineDb';

const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);
const queueItems = ref<OfflinePaymentItem[]>([]);
const isSyncing = ref(false);
const isRefreshingSnapshot = ref(false);
const snapshotAt = ref<string | null>(null);
const cachedStudentCount = ref(0);
const cachedSekolahNama = ref('SMK Abdi Negara Tuban');
const syncBannerMessage = ref<string | null>(null);
const authRequiredForSync = ref<string | null>(null);

let listenersInitialized = false;

function formatRelativeAge(isoDate: string | null): { label: string; isStale: boolean } {
    if (!isoDate) {
        return { label: 'Belum pernah diunduh', isStale: true };
    }
    const diffMs = Date.now() - new Date(isoDate).getTime();
    if (Number.isNaN(diffMs) || diffMs < 0) {
        return { label: 'Baru saja', isStale: false };
    }
    const mins = Math.floor(diffMs / 60000);
    const hours = Math.floor(mins / 60);
    const isStale = hours >= 24;

    if (mins < 1) return { label: 'Baru saja', isStale: false };
    if (mins < 60) return { label: `${mins} menit lalu`, isStale: false };
    if (hours < 24) return { label: `${hours} jam lalu`, isStale: false };
    const days = Math.floor(hours / 24);
    return { label: `${days} hari lalu (perlu pembaruan)`, isStale };
}

export async function reloadOfflineState(): Promise<void> {
    const [items, meta] = await Promise.all([
        offlineDb.offlinePayments.orderBy('local_id').reverse().toArray(),
        getStaffSnapshotMeta(),
    ]);
    queueItems.value = items;
    snapshotAt.value = meta.snapshotAt;
    cachedStudentCount.value = meta.studentCount;
    cachedSekolahNama.value = meta.sekolahNama;
}

export async function refreshOfflineSnapshotNow(): Promise<void> {
    if (!isOnline.value || isRefreshingSnapshot.value) return;
    isRefreshingSnapshot.value = true;
    try {
        await refreshStaffSnapshot();
        await reloadOfflineState();
    } finally {
        isRefreshingSnapshot.value = false;
    }
}

export async function syncQueueNow(): Promise<{ synced: number; conflicts: number; stoppedByAuth: boolean }> {
    if (isSyncing.value || !isOnline.value) {
        return { synced: 0, conflicts: 0, stoppedByAuth: false };
    }

    const pendingItems = await offlineDb.offlinePayments
        .where('status')
        .equals('PENDING')
        .sortBy('local_id');

    if (pendingItems.length === 0) {
        return { synced: 0, conflicts: 0, stoppedByAuth: false };
    }

    isSyncing.value = true;
    authRequiredForSync.value = null;
    let synced = 0;
    let conflicts = 0;
    let stoppedByAuth = false;

    try {
        // 1. Session & CSRF recovery ping before sending sequential payments
        let pingData: {
            authenticated: boolean;
            user_id: number;
            role: string;
            csrf_token: string;
        };

        try {
            const pingRes = await axios.get('/api/offline/ping');
            pingData = pingRes.data;
            if (!pingData?.authenticated || !pingData?.csrf_token) {
                throw new Error('UNAUTHENTICATED');
            }
            const metaTag = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
            if (metaTag) metaTag.content = pingData.csrf_token;
            axios.defaults.headers.common['X-CSRF-TOKEN'] = pingData.csrf_token;
        } catch (err: unknown) {
            const status = (err as { response?: { status?: number } })?.response?.status;
            if (status === 401 || status === 419 || !status) {
                authRequiredForSync.value =
                    'Sesi login telah berakhir. Silakan login kembali dengan akun kasir yang sama untuk menyinkronkan antrean offline (data antrean tetap aman).';
                return { synced: 0, conflicts: 0, stoppedByAuth: true };
            }
            return { synced: 0, conflicts: 0, stoppedByAuth: false };
        }

        // 2. Strict FIFO sequential sync loop
        for (const item of pendingItems) {
            if (!item.local_id) continue;

            if (item.recorded_by_user_id !== pingData.user_id && pingData.role !== 'admin') {
                syncBannerMessage.value =
                    `Antrean ${item.temp_receipt_no} dicatat oleh ${item.recorded_by_name}. Login dengan akun tersebut atau Admin untuk menyinkronkan.`;
                continue;
            }

            await offlineDb.offlinePayments.update(item.local_id, { status: 'SYNCING' });
            await reloadOfflineState();

            try {
                const res = await axios.post('/pembayaran/sync-offline', {
                    client_uuid: item.client_uuid,
                    siswa_id: item.siswa_id,
                    alokasi: item.alokasi.map((a) => ({
                        tagihan_id: a.tagihan_id,
                        nominal: a.nominal,
                    })),
                    uang_diterima: item.uang_diterima,
                    simpan_kelebihan_ke_saldo: item.simpan_kelebihan_ke_saldo,
                    paid_at_client: item.paid_at_client,
                    catatan: item.catatan,
                });

                if (res.data?.status === 'BERHASIL') {
                    await offlineDb.offlinePayments.update(item.local_id, {
                        status: 'BERHASIL',
                        conflict_message: null,
                        server_pembayaran_id: res.data.pembayaran_id,
                        server_nomor_kuitansi: res.data.nomor_kuitansi,
                        synced_at: res.data.synced_at || new Date().toISOString(),
                    });
                    synced++;
                } else if (res.data?.status === 'KONFLIK') {
                    await offlineDb.offlinePayments.update(item.local_id, {
                        status: 'KONFLIK',
                        conflict_message: res.data.message || 'Konflik sinkronisasi terdeteksi di server.',
                    });
                    conflicts++;
                } else {
                    await offlineDb.offlinePayments.update(item.local_id, {
                        status: 'KONFLIK',
                        conflict_message: 'Respons server tidak dikenali saat sinkronisasi.',
                    });
                    conflicts++;
                }
            } catch (err: unknown) {
                const status = (err as { response?: { status?: number } })?.response?.status;
                await offlineDb.offlinePayments.update(item.local_id, { status: 'PENDING' });

                if (status === 401 || status === 419) {
                    authRequiredForSync.value =
                        'Sesi berakhir saat sinkronisasi. Silakan login kembali untuk melanjutkan.';
                    stoppedByAuth = true;
                    break;
                }
                if (status === 422) {
                    const msg =
                        (err as { response?: { data?: { message?: string } } })?.response?.data?.message ||
                        'Validasi payload gagal di server.';
                    await offlineDb.offlinePayments.update(item.local_id, {
                        status: 'KONFLIK',
                        conflict_message: msg,
                    });
                    conflicts++;
                    continue;
                }
                // Network dropped mid-sync: stop loop cleanly until next online event
                break;
            }
        }

        await reloadOfflineState();

        if (synced > 0) {
            syncBannerMessage.value = `${synced} pembayaran offline berhasil disinkronkan ke server dan kuitansi resmi diterbitkan.`;
            refreshOfflineSnapshotNow().catch(() => null);
            try {
                router.reload({ only: ['app'] });
            } catch (_) {
                // Ignore if page reload skipped
            }
        }
        if (conflicts > 0 && synced === 0) {
            syncBannerMessage.value = `${conflicts} transaksi offline memerlukan pemeriksaan (status KONFLIK). Buka Antrean Offline untuk detail.`;
        }
    } finally {
        isSyncing.value = false;
        await reloadOfflineState();
    }

    return { synced, conflicts, stoppedByAuth };
}

export async function retryConflictItem(localId: number): Promise<void> {
    await offlineDb.offlinePayments.update(localId, {
        status: 'PENDING',
        conflict_message: null,
    });
    await reloadOfflineState();
    if (isOnline.value) {
        await syncQueueNow();
    }
}

export async function deleteOfflineQueueItem(localId: number): Promise<void> {
    await offlineDb.offlinePayments.delete(localId);
    await reloadOfflineState();
}

export function initOfflineListeners(): void {
    if (listenersInitialized || typeof window === 'undefined') return;
    listenersInitialized = true;

    isOnline.value = navigator.onLine;
    reloadOfflineState().catch(() => null);

    window.addEventListener('online', () => {
        isOnline.value = true;
        syncQueueNow().catch(() => null);
    });

    window.addEventListener('offline', () => {
        isOnline.value = false;
    });
}

export function useOfflineSync() {
    initOfflineListeners();

    const pendingCount = computed(() =>
        queueItems.value.filter((i) => i.status === 'PENDING' || i.status === 'SYNCING').length
    );
    const conflictCount = computed(() =>
        queueItems.value.filter((i) => i.status === 'KONFLIK').length
    );
    const unsyncedCount = computed(() => pendingCount.value + conflictCount.value);
    const isSecureSwSupported = computed(
        () => typeof window !== 'undefined' && 'serviceWorker' in navigator && window.isSecureContext
    );
    const snapshotMeta = computed(() => formatRelativeAge(snapshotAt.value));

    return {
        isOnline,
        isSecureSwSupported,
        queueItems,
        pendingCount,
        conflictCount,
        unsyncedCount,
        isSyncing,
        isRefreshingSnapshot,
        snapshotAt,
        cachedStudentCount,
        cachedSekolahNama,
        snapshotAgeLabel: computed(() => snapshotMeta.value.label),
        isSnapshotStale: computed(() => snapshotMeta.value.isStale),
        syncBannerMessage,
        authRequiredForSync,
        reloadOfflineState,
        refreshOfflineSnapshotNow,
        syncQueueNow,
        retryConflictItem,
        deleteOfflineQueueItem,
        clearReadCache,
        exportOfflineQueueJson,
        importOfflineQueueJson,
    };
}
