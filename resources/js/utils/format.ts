export function formatRupiah(amount: number | null | undefined): string {
    const val = Math.round(amount ?? 0);
    const sign = val < 0 ? '-Rp ' : 'Rp ';
    return sign + Math.abs(val).toLocaleString('id-ID');
}

export function statusBadgeClass(status: string): string {
    switch (status) {
        case 'LUNAS':
        case 'DISETUJUI':
        case 'BERHASIL':
            return 'bg-emerald-50 text-emerald-700 border border-emerald-200';
        case 'SEBAGIAN':
        case 'MENUNGGU_VERIFIKASI':
        case 'BERJALAN':
            return 'bg-amber-50 text-amber-700 border border-amber-200';
        case 'JATUH_TEMPO':
        case 'MENUNGGAK':
        case 'DITOLAK':
        case 'VOID':
        case 'GAGAL':
            return 'bg-red-50 text-red-700 border border-red-200';
        case 'GRATIS':
        case 'AKTIF':
            return 'bg-blue-50 text-blue-700 border border-blue-200';
        default:
            return 'bg-gray-100 text-gray-700 border border-gray-200';
    }
}

export function roleLabel(role: string): string {
    const map: Record<string, string> = {
        admin: 'Administrator TU',
        bendahara: 'Bendahara Sekolah',
        waka_kesiswaan: 'Waka Kesiswaan',
        kepala_sekolah: 'Kepala Sekolah',
        wali_kelas: 'Wali Kelas',
        siswa: 'Siswa',
        orang_tua: 'Orang Tua / Wali',
    };
    return map[role] ?? role;
}
