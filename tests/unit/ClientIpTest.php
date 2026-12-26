<?php

namespace TryHackX\MagnetLink\Tests\unit;

use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TryHackX\MagnetLink\Support\ClientIp;

class ClientIpTest extends TestCase
{
    public static function addresses(): array
    {
        return [
            'IPv4' => ['83.12.44.7', '83.12.44.7'],
            'IPv4 written as IPv6 by nginx' => ['::ffff:83.12.44.7', '83.12.44.7'],
            'another one' => ['::ffff:5.173.200.1', '5.173.200.1'],
            'IPv6 is the network of the house' => ['2a02:a31:1:2:3:4:5:6', '2a02:a31:1:2::'],
            'the neighbour room' => ['2a02:a31:1:2:ffff::1', '2a02:a31:1:2::'],
            'another house' => ['2a02:a31:1:3::1', '2a02:a31:1:3::'],
            'nothing' => ['', '0.0.0.0'],
        ];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function one_connection_has_one_address(string $given, string $expected): void
    {
        $this->assertSame($expected, ClientIp::of((new ServerRequest())->withAttribute('ipAddress', $given)));
        $this->assertSame($expected, ClientIp::of(new ServerRequest(['REMOTE_ADDR' => $given])));
    }
}
