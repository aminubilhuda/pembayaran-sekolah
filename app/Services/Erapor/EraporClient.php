<?php

namespace App\Services\Erapor;

use App\Models\Pengaturan;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class EraporClient
{
    public function getBaseUrl(): string
    {
        return rtrim(
            (string) (Pengaturan::getValue('erapor_api_url') ?: config('sipay.erapor.url')),
            '/'
        );
    }

    public function getApiKey(): string
    {
        return (string) (Pengaturan::getValue('erapor_api_key') ?: config('sipay.erapor.api_key'));
    }

    public function isConfigured(): bool
    {
        return $this->getBaseUrl() !== '' && $this->getApiKey() !== '';
    }

    /**
     * Perform GET request against E-Rapor API with X-API-KEY header, retry & timeout.
     *
     * @return array{data: mixed, meta?: array<string, mixed>, message?: string}
     */
    public function get(string $path, array $query = []): array
    {
        $apiKey = $this->getApiKey();
        if ($apiKey === '') {
            throw new RuntimeException('API Key E-Rapor belum dikonfigurasi.');
        }

        $url = $this->getBaseUrl() . '/' . ltrim($path, '/');

        try {
            /** @var Response $response */
            $response = Http::withHeaders([
                'X-API-KEY' => $apiKey,
                'Accept' => 'application/json',
                'Cache-Control' => 'no-store',
            ])
                ->timeout((int) config('sipay.erapor.timeout', 20))
                ->retry(
                    (int) config('sipay.erapor.retry_times', 3),
                    (int) config('sipay.erapor.retry_sleep_ms', 500),
                    fn ($exception, $request) => ! ($exception instanceof \Illuminate\Http\Client\RequestException
                        && in_array($exception->response?->status(), [400, 401, 403, 404], true))
                )
                ->get($url, $query);
        } catch (ConnectionException $e) {
            throw new RuntimeException(
                'Server E-Rapor tidak dapat dijangkau (koneksi internet/jaringan sedang offline). Aplikasi tetap berjalan normal menggunakan data lokal terakhir.',
                0,
                $e
            );
        }

        $json = $response->json();

        if (! $response->successful() || ! is_array($json) || ! ($json['success'] ?? false)) {
            $status = $response->status();
            $msg = is_array($json) ? ($json['message'] ?? 'Unknown error') : $response->body();
            throw new RuntimeException("E-Rapor API error ({$status}): {$msg}", $status);
        }

        return [
            'data' => $json['data'] ?? null,
            'meta' => $json['meta'] ?? [],
            'message' => $json['message'] ?? '',
        ];
    }

    public function testConnection(): array
    {
        $res = $this->get('/periode');

        return [
            'ok' => true,
            'message' => $res['message'] ?: 'Koneksi ke E-Rapor berhasil.',
            'periode_aktif' => $res['data']['periode_aktif'] ?? null,
        ];
    }
}
