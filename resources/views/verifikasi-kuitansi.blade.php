<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verifikasi Kuitansi {{ $pembayaran->nomor_kuitansi }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-[#F5F7FA] min-h-screen flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm max-w-lg w-full p-6">
        <div class="flex items-center justify-between border-b border-gray-100 pb-4 mb-4">
            <div>
                <p class="text-xs font-semibold text-blue-600 uppercase tracking-wider">SIPAY SMKAN</p>
                <h1 class="text-lg font-bold text-gray-900">Verifikasi Keaslian Kuitansi</h1>
            </div>
            @if($pembayaran->status === 'DISETUJUI')
                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-green-50 text-green-700 border border-green-200">SAH / VALID</span>
            @elseif($pembayaran->status === 'VOID')
                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-red-50 text-red-700 border border-red-200">DIBATALKAN (VOID)</span>
            @else
                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">{{ $pembayaran->status }}</span>
            @endif
        </div>

        <dl class="space-y-2 text-sm">
            <div class="flex justify-between">
                <dt class="text-gray-500">Nomor Kuitansi</dt>
                <dd class="font-semibold text-gray-900">{{ $pembayaran->nomor_kuitansi }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-gray-500">Sekolah</dt>
                <dd class="font-medium text-gray-900">{{ $sekolah?->nama_sekolah ?? 'SMK Abdi Negara Tuban' }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-gray-500">Siswa</dt>
                <dd class="font-medium text-gray-900">{{ $pembayaran->siswa->nama }} ({{ $pembayaran->siswa->nis }})</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-gray-500">Tanggal Bayar</dt>
                <dd class="text-gray-900">{{ \App\Services\Support\FormatHelper::tanggal($pembayaran->tanggal, true) }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-gray-500">Metode</dt>
                <dd class="text-gray-900">{{ $pembayaran->metode }}</dd>
            </div>
            <div class="flex justify-between border-t border-gray-100 pt-2">
                <dt class="text-gray-700 font-semibold">Total Pembayaran</dt>
                <dd class="font-bold text-blue-600 text-base">{{ \App\Services\Support\FormatHelper::rupiah($pembayaran->total) }}</dd>
            </div>
        </dl>

        <div class="mt-4 pt-4 border-t border-gray-100">
            <p class="text-xs font-semibold text-gray-500 uppercase mb-2">Rincian Item</p>
            <ul class="space-y-1 text-sm">
                @foreach($pembayaran->alokasi as $a)
                    <li class="flex justify-between text-gray-700">
                        <span>{{ $a->tagihan?->keterangan }}</span>
                        <span class="font-medium">{{ \App\Services\Support\FormatHelper::rupiah($a->nominal) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</body>
</html>
