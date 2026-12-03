<?php

namespace App\Services\Kuitansi;

use App\Models\Pembayaran;
use App\Models\PengaturanKuitansi;
use App\Models\SekolahProfil;
use App\Services\Support\FormatHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class KuitansiService
{
    /**
     * Build DomPDF instance for a receipt.
     * Paper default: A5 Landscape (Nota) per PRD §5.8 & §15.1 #12.
     */
    public function generatePdf(Pembayaran $pembayaran, ?string $paperOverride = null, bool $incrementPrintCount = false)
    {
        if ($incrementPrintCount) {
            $pembayaran->increment('print_count');
            $pembayaran->refresh();
        }

        $pembayaran->loadMissing([
            'siswa.jurusan',
            'siswa.saldoSiswa',
            'alokasi.tagihan.jenisTagihan',
            'alokasi.tagihan.kelasSnapshot',
            'rekening',
            'penginput',
            'verifikator',
        ]);

        $sekolah = SekolahProfil::first();
        $cfg = PengaturanKuitansi::current();
        $paper = $paperOverride ?: ($cfg->ukuran_kertas ?: 'A5_LANDSCAPE');
        $opsi = $cfg->opsi_json ?? [];

        $verifyUrl = url('/verifikasi-kuitansi/' . $pembayaran->verification_token);
        $qrSvgDataUri = null;
        if ($opsi['tampilkan_qr'] ?? true) {
            $qrSvgDataUri = $this->makeQrDataUri($verifyUrl);
        }

        $kelasNama = $pembayaran->alokasi->first()?->tagihan?->kelasSnapshot?->nama_kelas
            ?? $pembayaran->siswa->kelasAktif()?->nama_kelas
            ?? '-';

        $viewData = [
            'pembayaran' => $pembayaran,
            'sekolah' => $sekolah,
            'cfg' => $cfg,
            'opsi' => $opsi,
            'kelasNama' => $kelasNama,
            'terbilang' => FormatHelper::terbilang((int) $pembayaran->total),
            'verifyUrl' => $verifyUrl,
            'qrDataUri' => $qrSvgDataUri,
            'isSalinan' => $pembayaran->print_count > 1,
            'isVoid' => $pembayaran->status === 'VOID',
            'paper' => $paper,
        ];

        $viewName = $paper === 'THERMAL_80' ? 'pdf.kuitansi-thermal' : 'pdf.kuitansi-nota';
        $pdf = Pdf::loadView($viewName, $viewData);

        if ($paper === 'THERMAL_80') {
            // 80mm width (~226.77pt), dynamic tall receipt height
            $heightPt = 440 + ($pembayaran->alokasi->count() * 26);
            $pdf->setPaper([0, 0, 226.77, $heightPt], 'portrait');
        } elseif ($paper === 'A4') {
            $pdf->setPaper('a4', 'portrait');
        } else {
            // Default: A5 Landscape (kertas nota / setengah A4 lanskap)
            $pdf->setPaper('a5', 'landscape');
        }

        return $pdf;
    }

    private function makeQrDataUri(string $text): ?string
    {
        try {
            $options = new QROptions([
                'outputType' => QROutputInterface::GDIMAGE_PNG,
                'eccLevel' => EccLevel::M,
                'scale' => 4,
                'outputBase64' => true,
            ]);

            return (new QRCode($options))->render($text);
        } catch (\Throwable) {
            return null;
        }
    }
}
