<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Pengaturan extends Model
{
    protected $table = 'pengaturan';

    protected $fillable = [
        'key',
        'value',
        'is_encrypted',
        'group',
        'label',
    ];

    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
        ];
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $row = static::where('key', $key)->first();
        if (! $row || $row->value === null) {
            return $default;
        }

        if ($row->is_encrypted) {
            try {
                return Crypt::decryptString($row->value);
            } catch (\Throwable) {
                return $default;
            }
        }

        return $row->value;
    }

    public static function setValue(
        string $key,
        mixed $value,
        bool $encrypt = false,
        string $group = 'umum',
        ?string $label = null
    ): self {
        $stored = $value === null ? null : (string) $value;
        if ($encrypt && $stored !== null && $stored !== '') {
            $stored = Crypt::encryptString($stored);
        }

        return static::updateOrCreate(
            ['key' => $key],
            [
                'value' => $stored,
                'is_encrypted' => $encrypt,
                'group' => $group,
                'label' => $label ?? $key,
            ]
        );
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $val = static::getValue($key);
        if ($val === null) {
            return $default;
        }

        return filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }

    public static function getInt(string $key, int $default = 0): int
    {
        $val = static::getValue($key);

        return $val !== null ? (int) $val : $default;
    }

    public static function maskSecret(?string $secret): string
    {
        if (! $secret) {
            return '';
        }
        $len = strlen($secret);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($secret, 0, 3) . str_repeat('*', min(12, $len - 6)) . substr($secret, -3);
    }
}
