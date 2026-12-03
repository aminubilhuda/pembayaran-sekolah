<?php

namespace App\Services\Support;

use Carbon\Carbon;

class FormatHelper
{
    private const BULAN_ID = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    private const BULAN_PENUH_ID = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public static function rupiah(int|float|null $amount): string
    {
        $val = (int) round($amount ?? 0);
        $prefix = $val < 0 ? '-Rp ' : 'Rp ';

        return $prefix . number_format(abs($val), 0, ',', '.');
    }

    public static function tanggal(Carbon|string|null $date, bool $fullMonth = false): string
    {
        if (! $date) {
            return '-';
        }
        $c = $date instanceof Carbon ? $date : Carbon::parse($date);
        $bulan = $fullMonth ? self::BULAN_PENUH_ID[$c->month] : self::BULAN_ID[$c->month];

        return sprintf('%02d %s %d', $c->day, $bulan, $c->year);
    }

    public static function maskPhone(?string $phone): string
    {
        if (! $phone) {
            return '-';
        }
        $clean = preg_replace('/\s+/', '', $phone);
        if (strlen($clean) <= 6) {
            return $clean;
        }

        return substr($clean, 0, 4) . '****' . substr($clean, -3);
    }

    public static function terbilang(int $angka): string
    {
        if ($angka === 0) {
            return 'Nol Rupiah';
        }
        $negative = $angka < 0;
        $words = trim(self::terbilangCore(abs($angka)));
        $result = ucwords(preg_replace('/\s+/', ' ', $words)) . ' Rupiah';

        return $negative ? 'Minus ' . $result : $result;
    }

    private static function terbilangCore(int $n): string
    {
        $satuan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        if ($n < 12) {
            return $satuan[$n];
        }
        if ($n < 20) {
            return self::terbilangCore($n - 10) . ' belas';
        }
        if ($n < 100) {
            return self::terbilangCore(intdiv($n, 10)) . ' puluh ' . self::terbilangCore($n % 10);
        }
        if ($n < 200) {
            return 'seratus ' . self::terbilangCore($n - 100);
        }
        if ($n < 1000) {
            return self::terbilangCore(intdiv($n, 100)) . ' ratus ' . self::terbilangCore($n % 100);
        }
        if ($n < 2000) {
            return 'seribu ' . self::terbilangCore($n - 1000);
        }
        if ($n < 1_000_000) {
            return self::terbilangCore(intdiv($n, 1000)) . ' ribu ' . self::terbilangCore($n % 1000);
        }
        if ($n < 1_000_000_000) {
            return self::terbilangCore(intdiv($n, 1_000_000)) . ' juta ' . self::terbilangCore($n % 1_000_000);
        }
        if ($n < 1_000_000_000_000) {
            return self::terbilangCore(intdiv($n, 1_000_000_000)) . ' miliar ' . self::terbilangCore($n % 1_000_000_000);
        }

        return self::terbilangCore(intdiv($n, 1_000_000_000_000)) . ' triliun ' . self::terbilangCore($n % 1_000_000_000_000);
    }
}
