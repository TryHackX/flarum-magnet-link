<?php

namespace TryHackX\MagnetLink\Tests\unit;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TryHackX\MagnetLink\Support\HostResolver;

class HostResolverTest extends TestCase
{
    private function resolver(array $names): HostResolver
    {
        return new class(new Repository(new ArrayStore()), $names) extends HostResolver {
            public int $lookups = 0;

            public function __construct(Repository $cache, public array $names)
            {
                parent::__construct($cache);
            }

            protected function lookup(string $host): array
            {
                $this->lookups++;

                return $this->names[$host] ?? [];
            }
        };
    }

    #[Test]
    public function a_name_is_looked_up_once_also_when_it_does_not_exist(): void
    {
        $resolver = $this->resolver(['a.example' => ['93.184.216.34', '2606:4700:4700::1111']]);

        for ($i = 0; $i < 2; $i++) {
            $this->assertSame('93.184.216.34', $resolver->resolve('A.example'));
            $this->assertNull($resolver->resolve('missing.example'));
        }

        $this->assertSame(2, $resolver->lookups);
    }

    #[Test]
    public function one_private_address_forbids_the_name_and_a_later_change_does_not_get_in(): void
    {
        $resolver = $this->resolver(['mixed.example' => ['93.184.216.34', '10.0.0.1'], 'later.example' => ['93.184.216.34']]);

        $this->assertNull($resolver->resolve('mixed.example'));
        $this->assertSame('93.184.216.34', $resolver->resolve('later.example'));

        $resolver->names['later.example'] = ['127.0.0.1'];
        $this->assertSame('93.184.216.34', $resolver->resolve('later.example'));
    }

    #[Test]
    public function private_addresses_only_on_the_word_of_the_administrator(): void
    {
        $resolver = $this->resolver(['own.example' => ['10.0.0.1']]);

        $this->assertNull($resolver->resolve('own.example'));
        $this->assertSame('10.0.0.1', $resolver->resolve('own.example', true));
        $this->assertNull($resolver->resolve('own.example'));
        $this->assertNull($resolver->resolve('127.0.0.1'));
        $this->assertSame('127.0.0.1', $resolver->resolve('127.0.0.1', true));
        $this->assertSame('2606:4700:4700::1111', $resolver->resolve('[2606:4700:4700::1111]'));
    }
}
