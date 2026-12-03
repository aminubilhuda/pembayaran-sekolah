import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

export interface AuthUser {
    id: number;
    name: string;
    username: string;
    role: string;
    roles: string[];
    permissions: string[];
    must_change_password: boolean;
    is_staff: boolean;
    siswa_id: number | null;
}

export interface SharedProps {
    auth: { user: AuthUser | null };
    app: {
        name: string;
        sekolah_nama: string;
        tahun_aktif: { id: number; label: string } | null;
        unread_notif_count: number;
        pending_verifikasi_count: number;
    };
    flash: {
        success?: string | null;
        error?: string | null;
        warning?: string | null;
        kuitansi_id?: number | null;
    };
    [key: string]: unknown;
}

export function useAuth() {
    const page = usePage<SharedProps>();
    const user = computed(() => page.props.auth?.user ?? null);
    const appInfo = computed(() => page.props.app);
    const flash = computed(() => page.props.flash ?? {});

    const can = (permission: string): boolean => {
        if (!user.value) return false;
        if (user.value.roles.includes('admin')) return true;
        return user.value.permissions.includes(permission);
    };

    const hasRole = (...roles: string[]): boolean => {
        if (!user.value) return false;
        return roles.some((r) => user.value!.roles.includes(r));
    };

    return { user, appInfo, flash, can, hasRole };
}
