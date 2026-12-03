import Dexie, { type Table } from 'dexie';
import axios from 'axios';

export interface CachedBillItem {
    id: number;
    kode_komponen: string;
    komponen: string;
    berulang: boolean;
    tahun: string;
    bulan_ke: number | null;
    keterangan: string;
    nominal_awal: number;
    potongan: number;
    nominal_tagihan: number;
    terbayar: number;
    sisa: number;
    jatuh_tempo: string;
    is_jatuh_tempo: boolean;
    hari_terlambat: number;
}

export interface CachedStudentRecord {
    id: number;
    nis: string;
    nisn: string;
    nama: string;
    nama_lower: string;
    status: string;
    kelas: string;
    jurusan: string;
    saldo: number;
    total_kurang: number;
    bills: CachedBillItem[];
}

export interface OfflineAllocationItem {
    tagihan_id: number;
    keterangan: string;
    nominal: number;
}

export interface OfflinePaymentItem {
    local_id?: number;
    client_uuid: string;
    temp_receipt_no: string;
    siswa_id: number;
    siswa_nis: string;
    siswa_nama: string;
    siswa_kelas: string;
    alokasi: OfflineAllocationItem[];
    total_dialokasikan: number;
    uang_diterima: number;
    kembalian: number;
    kelebihan_ke_saldo: number;
    simpan_kelebihan_ke_saldo: boolean;
    catatan: string;
    paid_at_client: string;
    recorded_by_user_id: number;
    recorded_by_name: string;
    status: 'PENDING' | 'SYNCING' | 'BERHASIL' | 'KONFLIK';
    conflict_message?: string | null;
    server_pembayaran_id?: number | null;
    server_nomor_kuitansi?: string | null;
    synced_at?: string | null;
}

export interface MetaEntry {
    key: string;
    value: unknown;
}

export interface PortalCacheRecord {
    user_id: number;
    snapshot_at: string;
    payload: unknown;
}

class SipayOfflineDatabase extends Dexie {
    students!: Table<CachedStudentRecord, number>;
    offlinePayments!: Table<OfflinePaymentItem, number>;
    meta!: Table<MetaEntry, string>;
    portalCache!: Table<PortalCacheRecord, number>;

    constructor() {
        super('sipay_smkan_offline_v1');
        this.version(1).stores({
            students: 'id, nis, nisn, nama_lower, kelas',
            offlinePayments: '++local_id, &client_uuid, status, siswa_id, recorded_by_user_id, paid_at_client',
            meta: 'key',
            portalCache: 'user_id',
        });
    }
}

export const offlineDb = new SipayOfflineDatabase();

export function generateClientUuid(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        const v = c === 'x' ? r : (r & 0x3) | 0x8;
        return v.toString(16);
    });
}

function buildTempReceiptNo(uuid: string, date = new Date()): string {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    const shortHex = uuid.replace(/-/g, '').slice(0, 4).toUpperCase();
    return `OFF-${y}${m}${d}-${shortHex}`;
}

async function computeChecksum(payloadString: string): Promise<string> {
    if (typeof crypto !== 'undefined' && crypto.subtle && typeof TextEncoder !== 'undefined') {
        const bytes = new TextEncoder().encode(payloadString);
        const digest = await crypto.subtle.digest('SHA-256', bytes);
        return Array.from(new Uint8Array(digest))
            .map((b) => b.toString(16).padStart(2, '0'))
            .join('');
    }
    // Fallback deterministic FNV-1a hex if running on non-HTTPS LAN context
    let hash = 0x811c9dc5;
    for (let i = 0; i < payloadString.length; i++) {
        hash ^= payloadString.charCodeAt(i);
        hash = Math.imul(hash, 0x01000193);
    }
    return `fnv1a_${(hash >>> 0).toString(16).padStart(8, '0')}`;
}

export async function refreshStaffSnapshot(): Promise<{
    snapshotAt: string;
    studentCount: number;
    sekolahNama: string;
}> {
    const res = await axios.get('/api/offline/snapshot');
    const data = res.data;
    if (data?.scope !== 'staff') {
        throw new Error('Snapshot tidak berada pada cakupan staf.');
    }

    const students: CachedStudentRecord[] = (data.students ?? []).map((s: CachedStudentRecord) => ({
        ...s,
        nama_lower: (s.nama_lower || s.nama || '').toLowerCase(),
    }));

    const snapshotAt: string = data.snapshot_at || new Date().toISOString();
    const sekolahNama: string = data.sekolah?.nama || 'SMK Abdi Negara Tuban';

    await offlineDb.transaction('rw', offlineDb.students, offlineDb.meta, async () => {
        await offlineDb.students.clear();
        if (students.length > 0) {
            await offlineDb.students.bulkPut(students);
        }
        await offlineDb.meta.bulkPut([
            { key: 'snapshot_at', value: snapshotAt },
            { key: 'snapshot_user_id', value: data.user_id ?? null },
            { key: 'sekolah', value: data.sekolah ?? { nama: sekolahNama, alamat: '' } },
            { key: 'rekening_list', value: data.rekening_list ?? [] },
            { key: 'student_count', value: students.length },
        ]);
    });

    return {
        snapshotAt,
        studentCount: students.length,
        sekolahNama,
    };
}

export async function getStaffSnapshotMeta(): Promise<{
    snapshotAt: string | null;
    studentCount: number;
    sekolahNama: string;
}> {
    const [snapEntry, countEntry, sekolahEntry] = await Promise.all([
        offlineDb.meta.get('snapshot_at'),
        offlineDb.meta.get('student_count'),
        offlineDb.meta.get('sekolah'),
    ]);

    return {
        snapshotAt: (snapEntry?.value as string | null) ?? null,
        studentCount: Number(countEntry?.value ?? 0),
        sekolahNama: ((sekolahEntry?.value as { nama?: string } | undefined)?.nama) || 'SMK Abdi Negara Tuban',
    };
}

export async function searchOfflineStudents(query: string): Promise<Array<{
    id: number;
    nis: string;
    nama: string;
    status: string;
    kelas: string;
    saldo: number;
    total_kurang: number;
}>> {
    const q = query.trim().toLowerCase();
    const all = await offlineDb.students.orderBy('nama_lower').toArray();
    const filtered = q === ''
        ? all
        : all.filter((s) =>
            s.nama_lower.includes(q) ||
            (s.nis || '').toLowerCase().includes(q) ||
            (s.nisn || '').toLowerCase().includes(q)
        );

    return filtered.slice(0, 15).map((s) => ({
        id: s.id,
        nis: s.nis,
        nama: s.nama,
        status: s.status,
        kelas: s.kelas,
        saldo: s.saldo,
        total_kurang: s.total_kurang,
    }));
}

export async function getOfflineStudent(id: number): Promise<CachedStudentRecord | null> {
    return (await offlineDb.students.get(id)) ?? null;
}

export async function enqueueOfflinePayment(input: {
    siswa: CachedStudentRecord;
    alokasi: OfflineAllocationItem[];
    uang_diterima: number;
    simpan_kelebihan_ke_saldo: boolean;
    catatan: string;
    recorded_by_user_id: number;
    recorded_by_name: string;
}): Promise<OfflinePaymentItem> {
    const totalDialokasikan = input.alokasi.reduce((sum, a) => sum + a.nominal, 0);
    if (totalDialokasikan <= 0) {
        throw new Error('Nominal pembayaran harus lebih dari Rp 0.');
    }
    if (input.uang_diterima < totalDialokasikan) {
        throw new Error('Uang diterima tunai lebih kecil dari total tagihan yang dibayar.');
    }

    const excess = input.uang_diterima - totalDialokasikan;
    const kelebihanKeSaldo = excess > 0 && input.simpan_kelebihan_ke_saldo ? excess : 0;
    const kembalian = excess > 0 && !input.simpan_kelebihan_ke_saldo ? excess : 0;

    const now = new Date();
    const clientUuid = generateClientUuid();
    const record: OfflinePaymentItem = {
        client_uuid: clientUuid,
        temp_receipt_no: buildTempReceiptNo(clientUuid, now),
        siswa_id: input.siswa.id,
        siswa_nis: input.siswa.nis,
        siswa_nama: input.siswa.nama,
        siswa_kelas: input.siswa.kelas,
        alokasi: input.alokasi,
        total_dialokasikan: totalDialokasikan,
        uang_diterima: input.uang_diterima,
        kembalian,
        kelebihan_ke_saldo: kelebihanKeSaldo,
        simpan_kelebihan_ke_saldo: input.simpan_kelebihan_ke_saldo,
        catatan: input.catatan.trim(),
        paid_at_client: now.toISOString(),
        recorded_by_user_id: input.recorded_by_user_id,
        recorded_by_name: input.recorded_by_name,
        status: 'PENDING',
        conflict_message: null,
        server_pembayaran_id: null,
        server_nomor_kuitansi: null,
        synced_at: null,
    };

    const allocMap = new Map(input.alokasi.map((a) => [a.tagihan_id, a.nominal]));

    await offlineDb.transaction('rw', offlineDb.offlinePayments, offlineDb.students, async () => {
        const localId = await offlineDb.offlinePayments.add(record);
        record.local_id = localId;

        const student = await offlineDb.students.get(input.siswa.id);
        if (student) {
            const updatedBills = student.bills
                .map((b) => {
                    const paid = allocMap.get(b.id) ?? 0;
                    if (paid <= 0) return b;
                    const newSisa = Math.max(0, b.sisa - paid);
                    return {
                        ...b,
                        terbayar: b.terbayar + paid,
                        sisa: newSisa,
                    };
                })
                .filter((b) => b.sisa > 0);

            await offlineDb.students.put({
                ...student,
                saldo: student.saldo + kelebihanKeSaldo,
                total_kurang: updatedBills.reduce((s, b) => s + b.sisa, 0),
                bills: updatedBills,
            });
        }
    });

    return record;
}

export async function clearReadCache(): Promise<void> {
    await offlineDb.transaction('rw', offlineDb.students, offlineDb.portalCache, offlineDb.meta, async () => {
        await offlineDb.students.clear();
        await offlineDb.portalCache.clear();
        await offlineDb.meta.bulkDelete([
            'snapshot_at',
            'snapshot_user_id',
            'sekolah',
            'rekening_list',
            'student_count',
            'portal_snapshot_at',
        ]);
    });
}

export async function savePortalCache(userId: number, payload: unknown): Promise<void> {
    const snapshotAt = new Date().toISOString();
    await offlineDb.portalCache.put({
        user_id: userId,
        snapshot_at: snapshotAt,
        payload,
    });
    await offlineDb.meta.put({ key: 'portal_snapshot_at', value: snapshotAt });
}

export async function getPortalCache(userId: number): Promise<PortalCacheRecord | null> {
    return (await offlineDb.portalCache.get(userId)) ?? null;
}

export async function exportOfflineQueueJson(): Promise<number> {
    const items = await offlineDb.offlinePayments
        .where('status')
        .anyOf(['PENDING', 'KONFLIK', 'SYNCING'])
        .toArray();

    const body = {
        app: 'SIPAY_SMKAN_OFFLINE_QUEUE',
        version: 1,
        exported_at: new Date().toISOString(),
        count: items.length,
        items,
    };
    const checksum = await computeChecksum(JSON.stringify(body.items));
    const envelope = { ...body, checksum_sha256: checksum };

    const blob = new Blob([JSON.stringify(envelope, null, 2)], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    const stamp = new Date().toISOString().slice(0, 16).replace(/[:T]/g, '-');
    a.href = url;
    a.download = `sipay-antrean-offline-${stamp}.json`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);

    return items.length;
}

export async function importOfflineQueueJson(file: File): Promise<{ imported: number; skipped: number }> {
    const raw = await file.text();
    const parsed = JSON.parse(raw);

    if (parsed?.app !== 'SIPAY_SMKAN_OFFLINE_QUEUE' || !Array.isArray(parsed.items)) {
        throw new Error('Format file cadangan antrean SIPAY tidak valid.');
    }

    if (typeof parsed.checksum_sha256 === 'string') {
        const expected = await computeChecksum(JSON.stringify(parsed.items));
        if (parsed.checksum_sha256 !== expected) {
            throw new Error('Checksum file cadangan tidak cocok (file kemungkinan rusak atau dimodifikasi).');
        }
    }

    let imported = 0;
    let skipped = 0;

    for (const row of parsed.items as OfflinePaymentItem[]) {
        if (!row?.client_uuid || !row?.siswa_id || !Array.isArray(row.alokasi)) {
            skipped++;
            continue;
        }
        const existing = await offlineDb.offlinePayments.where('client_uuid').equals(row.client_uuid).first();
        if (existing) {
            skipped++;
            continue;
        }
        const { local_id: _ignored, ...rest } = row;
        await offlineDb.offlinePayments.add({
            ...rest,
            status: 'PENDING',
            conflict_message: null,
        });
        imported++;
    }

    return { imported, skipped };
}
