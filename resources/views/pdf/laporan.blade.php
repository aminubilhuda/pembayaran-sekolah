<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $report['judul'] }}</title>
    <style>
        @page { margin: 14mm 12mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 8.5pt; color: #111827; }
        .header { border-bottom: 2px solid #2563EB; padding-bottom: 8px; margin-bottom: 10px; }
        .school { font-size: 13pt; font-weight: bold; color: #1D4ED8; }
        .sub { font-size: 8pt; color: #4B5563; }
        .title { font-size: 11.5pt; font-weight: bold; margin: 8px 0 2px 0; }
        .periode { font-size: 8.5pt; color: #4B5563; margin-bottom: 10px; }
        .summary-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .summary-table td { border: 1px solid #DBEAFE; background: #EFF6FF; padding: 6px 8px; width: 25%; }
        .sum-label { font-size: 7pt; color: #4B5563; text-transform: uppercase; }
        .sum-val { font-size: 10pt; font-weight: bold; color: #111827; margin-top: 2px; }
        .data-table { width: 100%; border-collapse: collapse; }
        .data-table th { background: #2563EB; color: #FFFFFF; padding: 6px 6px; text-align: left; font-size: 8pt; }
        .data-table td { padding: 5px 6px; border-bottom: 1px solid #E5E7EB; font-size: 8pt; }
        .right { text-align: right; }
        .footer { margin-top: 16px; width: 100%; font-size: 8pt; }
    </style>
</head>
<body>
    <div class="header">
        <div class="school">{{ $sekolah?->nama_sekolah ?? 'SMK ABDI NEGARA TUBAN' }}</div>
        <div class="sub">{{ $sekolah?->alamat_lengkap ?? 'Tuban, Jawa Timur' }} &middot; NPSN: {{ $sekolah?->npsn ?? '-' }}</div>
    </div>

    <div class="title">{{ $report['judul'] }}</div>
    <div class="periode">Periode: {{ $report['periode'] }} &middot; Dicetak: {{ $dicetakPada }}</div>

    <table class="summary-table">
        <tr>
            <td>
                <div class="sum-label">Total Tagihan</div>
                <div class="sum-val">{{ \App\Services\Support\FormatHelper::rupiah($report['summary']['total_tagihan'] ?? 0) }}</div>
            </td>
            <td>
                <div class="sum-label">Total Diterima / Keringanan</div>
                <div class="sum-val" style="color: #16A34A;">{{ \App\Services\Support\FormatHelper::rupiah($report['summary']['total_diterima'] ?? 0) }}</div>
            </td>
            <td>
                <div class="sum-label">Total Kurang / Piutang</div>
                <div class="sum-val" style="color: #DC2626;">{{ \App\Services\Support\FormatHelper::rupiah($report['summary']['total_kurang'] ?? 0) }}</div>
            </td>
            <td>
                <div class="sum-label">Jumlah Item / Transaksi</div>
                <div class="sum-val">{{ number_format($report['summary']['jumlah_transaksi'] ?? 0, 0, ',', '.') }}</div>
            </td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                @foreach($report['columns'] as $col)
                    <th>{{ $col }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] as $row)
                <tr>
                    @foreach($report['keys'] as $key)
                        @php($isMoney = in_array($key, $report['money_keys'] ?? [], true))
                        <td class="{{ $isMoney ? 'right' : '' }}">
                            @if($isMoney)
                                {{ \App\Services\Support\FormatHelper::rupiah($row[$key] ?? 0) }}
                            @else
                                {{ $row[$key] ?? '-' }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($report['columns']) }}" style="text-align: center; padding: 16px; color: #6B7280;">
                        Tidak ada data pada filter yang dipilih.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="footer">
        <tr>
            <td style="width: 60%; vertical-align: top; color: #6B7280;">
                {{ $sekolah?->footer_laporan }}
            </td>
            <td style="width: 40%; text-align: center; vertical-align: top;">
                <div>Tuban, {{ \App\Services\Support\FormatHelper::tanggal(now(), true) }}</div>
                <div>Mengetahui, Kepala Sekolah</div>
                <div style="height: 36px;"></div>
                <div><strong>{{ $sekolah?->kepala_sekolah_nama ?? 'Drs. H. Ahmad Munir, M.Pd.' }}</strong></div>
            </td>
        </tr>
    </table>
</body>
</html>
