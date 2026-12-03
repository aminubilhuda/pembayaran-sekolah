<?php

namespace App\Http\Middleware;

use App\Models\NotifikasiLog;
use App\Models\Pembayaran;
use App\Models\SekolahProfil;
use App\Models\TahunPelajaran;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $sekolah = SekolahProfil::first();
        $tahunAktif = TahunPelajaran::aktif();

        $authData = null;
        $unreadNotifCount = 0;
        $pendingVerifikasiCount = 0;

        if ($user) {
            $user->loadMissing('roles', 'permissions');
            $authData = [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'role' => $user->primaryRole(),
                'roles' => $user->getRoleNames()->values()->all(),
                'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
                'must_change_password' => (bool) $user->must_change_password,
                'is_staff' => $user->isStaff(),
                'siswa_id' => $user->siswa_id,
            ];

            $unreadNotifCount = NotifikasiLog::where('user_id', $user->id)
                ->where('kanal', 'IN_APP')
                ->whereNull('read_at')
                ->count();

            if ($user->hasPermissionTo('pembayaran.verifikasi')) {
                $pendingVerifikasiCount = Pembayaran::where('status', 'MENUNGGU_VERIFIKASI')->count();
            }
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $authData,
            ],
            'app' => [
                'name' => 'SIPAY SMKAN',
                'sekolah_nama' => $sekolah?->nama_sekolah ?? 'SMK Abdi Negara Tuban',
                'tahun_aktif' => $tahunAktif ? ['id' => $tahunAktif->id, 'label' => $tahunAktif->label] : null,
                'unread_notif_count' => $unreadNotifCount,
                'pending_verifikasi_count' => $pendingVerifikasiCount,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'kuitansi_id' => fn () => $request->session()->get('kuitansi_id'),
            ],
        ];
    }
}
