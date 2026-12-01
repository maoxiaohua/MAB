<?php
declare(strict_types=1);

final class Mac
{
    /**
     * Accepts common switch/CSV MAC formats and returns canonical AA:BB:CC:DD:EE:FF.
     * Rejects multicast, all-zero and malformed values.
     */
    public static function normalize(mixed $input): ?string
    {
        if (!is_scalar($input)) {
            return null;
        }
        $value = trim((string) $input);
        if ($value === '' || strlen($value) > 32) {
            return null;
        }
        if (!preg_match('/^[0-9A-Fa-f\s:.\-]+$/', $value)) {
            return null;
        }
        $compact = preg_replace('/[\s:.\-]+/', '', $value);
        if (!is_string($compact) || !preg_match('/^[0-9A-Fa-f]{12}$/', $compact)) {
            return null;
        }
        $compact = strtoupper($compact);
        if ($compact === '000000000000') {
            return null;
        }
        $firstOctet = hexdec(substr($compact, 0, 2));
        if (($firstOctet & 1) === 1) {
            // Multicast/broadcast addresses cannot identify a supplicant.
            return null;
        }
        return implode(':', str_split($compact, 2));
    }

    public static function compact(string $canonical): string
    {
        return str_replace(':', '', strtoupper($canonical));
    }

    public static function isCanonical(string $value): bool
    {
        return (bool) preg_match('/^(?:[0-9A-F]{2}:){5}[0-9A-F]{2}$/', $value);
    }
}
