<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Struk {{ $pembayaran->nomor_kuitansi }}</title>
    <style>
        @page { margin: 4mm; }
        body { font-family: DejaVu Sans, monospace; font-size: 8pt; color: #111827; margin: 0; }
        .center { text-align: center; }
        .line { border-top: 1px dashed #6B7280; margin: 5px 0; }
        table { width: 100%; border-collapse: collapse; font-size: 7.5pt; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .void { text-align: center; font-size: 13pt; font-weight: bold; color: #DC2626; border: 2px solid #DC2626; padding: 3px; margin: 4px 0; }
    </style>
</head>
<body>
    <div class="center">
        <div class="bold" style="font-size: 9pt;">{{ $sekolah?->nama_sekolah ?? 'SMK ABDI NEGARA TUBAN' }}</div>
        <div style="font-size: 7pt;">{{ $sekolah?->alamat_lengkap ?? 'Tuban, Jawa Timur' }}</div>
    </div>
    <div class="line"></div>
    @if($isVoid)
        <div class="void">DIBATALKAN</div>
    @endif
    @if($isSalinan)
        <div class="center bold" style="font-size: 7.5pt;">*** SALINAN (Cetak ke-{{ $pembayaran->print_count }}) ***</div>
    @endif
    <div>No: {{ $pembayaran->nomor_kuitansi }}</div>
    <div>Tgl: {{ \App\Services\Support\FormatHelper::tanggal($pembayaran->tanggal) }} {{ $pembayaran->tanggal->format('H:i') }}</div>
    <div>Siswa: {{ $pembayaran->siswa->nama }} ({{ $pembayaran->siswa->nis }})</div>
    <div>Kelas: {{ $kelasNama }}</div>
    <div>Metode: {{ $pembayaran->metode }}</div>
    <div class="line"></div>
    <table>
        @foreach($pembayaran->alokasi as $alloc)
            <tr>
                <td>{{ $alloc->tagihan?->keterangan ?? '-' }}</td>
                <td class="right">{{ \App\Services\Support\FormatHelper::rupiah($alloc->nominal) }}</td>
            </tr>
        @endforeach
        @if($pembayaran->kelebihan_ke_saldo > 0)
            <tr>
                <td>Simpan ke Saldo</td>
                <td class="right">{{ \App\Services\Support\FormatHelper::rupiah($pembayaran->kelebihan_ke_saldo) }}</td>
            </tr>
        @endif
    </table>
    <div class="line"></div>
    <table>
        <tr class="bold">
            <td>TOTAL</td>
            <td class="right">{{ \App\Services\Support\FormatHelper::rupiah($pembayaran->total) }}</td>
        </tr>
        @if($pembayaran->kembalian > 0)
            <tr>
                <td>Kembalian</td>
                <td class="right">{{ \App\Services\Support\FormatHelper::rupiah($pembayaran->kembalian) }}</td>
            </tr>
        @endif
    </table>
    <div class="line"></div>
    <div class="center" style="font-size: 7pt;">
        Petugas: {{ $pembayaran->penginput?->name ?? '-' }}<br>
        @if($qrDataUri)
            <img src="{{ $qrDataUri }}" alt="QR" style="width: 52px; height: 52px; margin: 4px 0;"><br>
        @endif
        Terima kasih
    </div>
</body>
</html>
