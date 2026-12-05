<?php

use App\Support\TrustedProxyConfiguration;

return [
    // Empty by default: requests trust no forwarded headers until explicit
    // proxy addresses/CIDRs are supplied for a known deployment topology.
    'proxies' => TrustedProxyConfiguration::parse((string) env('TRUSTED_PROXIES', '')),
];
