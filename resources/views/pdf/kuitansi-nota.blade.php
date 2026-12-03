<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kuitansi {{ $pembayaran->nomor_kuitansi }}</title>
    <style>
        @page { margin: 8mm 10mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9.5pt; color: #111827; margin: 0; padding: 0; position: relative; }
        .watermark {
            position: fixed; top: 38%; left: 18%; transform: rotate(-18deg);
            font-size: 42pt; font-weight: bold; color: rgba(239, 68, 68, 0.18);
            border: 4px solid rgba(239, 68, 68, 0.2); padding: 6px 18px; z-index: 999;
        }
        .salinan-badge {
            display: inline-block; background: #FEF3C7; color: #92400E;
            border: 1px solid #F59E0B; font-size: 7.5pt; font-weight: bold;
            padding: 2px 6px; border-radius: 3px;
        }
        .header-table { width: 100%; border-bottom: 2px solid #2563EB; padding-bottom: 6px; margin-bottom: 8px; }
        .school-name { font-size: 13pt; font-weight: bold; color: #1D4ED8; margin: 0; }
        .school-sub { font-size: 8pt; color: #4B5563; margin: 2px 0 0 0; }
        .doc-title { text-align: right; }
        .doc-title h2 { font-size: 13pt; margin: 0; color: #111827; letter-spacing: 0.5px; }
        .doc-title .no { font-size: 9pt; font-weight: bold; color: #2563EB; margin-top: 2px; }
        .meta-table { width: 100%; margin-bottom: 8px; font-size: 8.5pt; }
        .meta-table td { padding: 2px 4px; vertical-align: top; }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 8.5pt; }
        .items-table th { background: #EFF6FF; color: #1E3A8A; text-align: left; padding: 5px 6px; border-top: 1px solid #BFDBFE; border-bottom: 1px solid #BFDBFE; }
        .items-table td { padding: 4px 6px; border-bottom: 1px solid #E5E7EB; }
        .right { text-align: right; }
        .total-row td { font-weight: bold; background: #F9FAFB; border-top: 1.5px solid #2563EB; border-bottom: 1.5px solid #2563EB; font-size: 9.5pt; }
        .terbilang-box { background: #EFF6FF; border-left: 3px solid #2563EB; padding: 5px 8px; font-size: 8.5pt; font-style: italic; margin-bottom: 8px; }
        .footer-grid { width: 100%; margin-top: 6px; }
        .footer-note { font-size: 7.5pt; color: #6B7280; line-height: 1.35; }
        .ttd-box { text-align: center; font-size: 8.5pt; }
        .ttd-space { height: 34px; }
    </style>
</head>
<body>
    @if($isVoid)
        <div class="watermark">DIBATALKAN</div>
    @endif

    <table class="header-table">
        <tr>
            <td style="width: 65%; vertical-align: top;">
                <p class="school-name">{{ $sekolah?->nama_sekolah ?? 'SMK ABDI NEGARA TUBAN' }}</p>
                @if($opsi['tampilkan_kop'] ?? true)
                    <p class="school-sub">{{ $sekolah?->alamat_lengkap ?? 'Jl. Dr. Wahidin Sudirohusodo No. 798, Tuban' }}</p>
                    <p class="school-sub">NPSN: {{ $sekolah?->npsn ?? '-' }} &middot; Telp: {{ $sekolah?->kontak_json['telepon'] ?? '-' }}</p>
                @endif
            </td>
            <td class="doc-title" style="width: 35%; vertical-align: top;">
                <h2>KUITANSI PEMBAYARAN</h2>
                <div class="no">{{ $pembayaran->nomor_kuitansi }}</div>
                @if($isSalinan)
                    <div style="margin-top:3px;"><span class="salinan-badge">SALINAN (Cetak ke-{{ $pembayaran->print_count }})</span></div>
                @endif
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td style="width: 16%; color: #6B7280;">Nama Siswa</td>
            <td style="width: 36%;">: <strong>{{ $pembayaran->siswa->nama }}</strong></td>
            <td style="width: 18%; color: #6B7280;">Tanggal Bayar</td>
            <td style="width: 30%;">: {{ \App\Services\Support\FormatHelper::tanggal($pembayaran->tanggal, true) }} {{ $pembayaran->tanggal->format('H:i') }} WIB</td>
        </tr>
        <tr>
            <td style="color: #6B7280;">NIS / Kelas</td>
            <td>: {{ $pembayaran->siswa->nis ?? '-' }} / {{ $kelasNama }}</td>
            <td style="color: #6B7280;">Metode</td>
            <td>: <strong>{{ $pembayaran->metode }}</strong>
                @if($pembayaran->rekening)
                    ({{ $pembayaran->rekening->bank }})
                @endif
            </td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 6%;">No</th>
                <th style="width: 50%;">Komponen &amp; Keterangan Tagihan</th>
                <th class="right" style="width: 22%;">Nominal Dibayar</th>
                <th class="right" style="width: 22%;">Sisa Tagihan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($pembayaran->alokasi as $idx => $alloc)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td>
                        {{ $alloc->tagihan?->keterangan ?? '-' }}
                        @if($alloc->tagihan?->potongan > 0)
                            <span style="font-size: 7.5pt; color: #6B7280;">(Potongan: {{ \App\Services\Support\FormatHelper::rupiah($alloc->tagihan->potongan) }})</span>
                        @endif
                    </td>
                    <td class="right">{{ \App\Services\Support\FormatHelper::rupiah($alloc->nominal) }}</td>
                    <td class="right">{{ \App\Services\Support\FormatHelper::rupiah($alloc->tagihan?->sisa ?? 0) }}</td>
                </tr>
            @endforeach
            @if($pembayaran->kelebihan_ke_saldo > 0)
                <tr>
                    <td>+</td>
                    <td>Kelebihan bayar disimpan ke <strong>Saldo Siswa</strong></td>
                    <td class="right">{{ \App\Services\Support\FormatHelper::rupiah($pembayaran->kelebihan_ke_saldo) }}</td>
                    <td class="right">-</td>
                </tr>
            @endif
            <tr class="total-row">
                <td colspan="2" class="right">TOTAL PEMBAYARAN</td>
                <td class="right">{{ \App\Services\Support\FormatHelper::rupiah($pembayaran->total) }}</td>
                <td class="right">
                    @if($pembayaran->kembalian > 0)
                        Kembali: {{ \App\Services\Support\FormatHelper::rupiah($pembayaran->kembalian) }}
                    @else
                        {{ $pembayaran->status }}
                    @endif
                </td>
            </tr>
        </tbody>
    </table>

    @if($opsi['tampilkan_terbilang'] ?? true)
        <div class="terbilang-box">
            <strong>Terbilang:</strong> {{ $terbilang }}
        </div>
    @endif

    <table class="footer-grid">
        <tr>
            <td style="width: 52%; vertical-align: top;" class="footer-note">
                @if(($opsi['tampilkan_saldo'] ?? true) && ($pembayaran->siswa->saldo > 0 || $pembayaran->nominal_saldo > 0 || $pembayaran->kelebihan_ke_saldo > 0))
                    <div style="margin-bottom: 4px; color: #111827;">
                        <strong>Saldo Siswa Saat Ini:</strong> {{ \App\Services\Support\FormatHelper::rupiah($pembayaran->siswa->saldo) }}
                        @if($pembayaran->nominal_saldo > 0)
                            (Dipakai: {{ \App\Services\Support\FormatHelper::rupiah($pembayaran->nominal_saldo) }})
                        @endif
                    </div>
                @endif
                <div>{{ $cfg->footer }}</div>
                @if($isVoid && $pembayaran->alasan_void)
                    <div style="color: #DC2626; font-weight: bold; margin-top: 3px;">Alasan Batal: {{ $pembayaran->alasan_void }}</div>
                @endif
            </td>
            <td style="width: 16%; text-align: center; vertical-align: top;">
                @if($qrDataUri)
                    <img src="{{ $qrDataUri }}" alt="QR" style="width: 56px; height: 56px;">
                    <div style="font-size: 6.5pt; color: #6B7280;">Scan Verifikasi</div>
                @endif
            </td>
            <td style="width: 32%; vertical-align: top;" class="ttd-box">
                <div>Tuban, {{ \App\Services\Support\FormatHelper::tanggal($pembayaran->tanggal, true) }}</div>
                <div>{{ $cfg->jabatan_penandatangan ?: 'Bendahara Sekolah' }}</div>
                <div class="ttd-space"></div>
                <div><strong>{{ $pembayaran->penginput?->name ?: ($cfg->nama_penandatangan ?: 'Petugas Keuangan') }}</strong></div>
            </td>
        </tr>
    </table>
</body>
</html>
