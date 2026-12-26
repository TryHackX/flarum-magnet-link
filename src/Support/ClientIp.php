<?php

namespace TryHackX\MagnetLink\Support;

use Psr\Http\Message\ServerRequestInterface;

final class ClientIp
{
    /**
     * @return string the address of one connection: a household with IPv6 has a whole /64 network, so it counts as one
     */
    public static function of(ServerRequestInterface $request): string
    {
        $ip = $request->getAttribute('ipAddress') ?? $request->getServerParams()['REMOTE_ADDR'] ?? '';
        $bytes = is_string($ip) ? @inet_pton($ip) : false;

        return match (true) {
            $bytes === false => '0.0.0.0',
            strlen($bytes) === 4 => inet_ntop($bytes),
            str_starts_with($bytes, str_repeat("\0", 10)."\xff\xff") => inet_ntop(substr($bytes, 12)),
            default => inet_ntop(substr($bytes, 0, 8).str_repeat("\0", 8)),
        };
    }
}
