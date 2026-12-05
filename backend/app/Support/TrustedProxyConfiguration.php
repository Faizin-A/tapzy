<?php

namespace App\Support;

class TrustedProxyConfiguration
{
    /** @return list<string> */
    public static function parse(string $value): array
    {
        $entries = array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $entry): bool => $entry !== ''));

        if (in_array('*', $entries, true) || in_array('**', $entries, true)) {
            return [];
        }

        foreach ($entries as $entry) {
            if (! self::isValidAddressOrCidr($entry)) {
                return [];
            }
        }

        return $entries;
    }

    private static function isValidAddressOrCidr(string $entry): bool
    {
        [$address, $prefix] = array_pad(explode('/', $entry, 2), 2, null);
        $packed = @inet_pton($address);

        if ($packed === false) {
            return false;
        }

        if ($prefix === null) {
            return true;
        }

        if ($prefix === '' || ! ctype_digit($prefix)) {
            return false;
        }

        $maximumPrefix = strlen($packed) * 8;

        return (int) $prefix <= $maximumPrefix;
    }
}
