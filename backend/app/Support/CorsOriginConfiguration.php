<?php

namespace App\Support;

class CorsOriginConfiguration
{
    /** @return list<string> */
    public static function parse(string $value): array
    {
        $origins = array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $origin): bool => $origin !== ''));
        $normalized = [];

        foreach ($origins as $origin) {
            $parts = parse_url($origin);
            if (! is_array($parts)
                || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
                || ! isset($parts['host'])
                || isset($parts['user'])
                || isset($parts['pass'])
                || isset($parts['query'])
                || isset($parts['fragment'])
                || ! in_array($parts['path'] ?? '', ['', '/'], true)) {
                return [];
            }

            $host = strtolower($parts['host']);
            if (str_contains($host, '*') || preg_match('/^[a-z0-9.\-:\[\]]+$/D', $host) !== 1) {
                return [];
            }

            $port = $parts['port'] ?? null;
            if ($port !== null && ($port < 1 || $port > 65535)) {
                return [];
            }

            $normalized[] = strtolower((string) $parts['scheme']).'://'.$host.($port === null ? '' : ':'.$port);
        }

        return array_values(array_unique($normalized));
    }
}
