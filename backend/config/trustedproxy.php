<?php

use Illuminate\Http\Request;

$rawProxies = env('TRUSTED_PROXIES');

$proxies = match (true) {
    $rawProxies === '*' => '*',
    is_string($rawProxies) && trim($rawProxies) !== '' => array_values(array_filter(
        array_map(static fn (string $ip): string => trim($ip), explode(',', $rawProxies)),
        static fn (string $ip): bool => $ip !== ''
    )),
    default => [
        '127.0.0.1',
        '::1',
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
    ],
};

return [
    'proxies' => $proxies,
    'headers' => Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_HOST
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO
        | Request::HEADER_X_FORWARDED_AWS_ELB,
];
