<?php

namespace Arris\AppRouter\Tests\Fixtures;

class RequiredCtorFixture
{
    public static int $calls = 0;

    public function __construct(string $required)
    {
    }

    public static function reset(): void
    {
        self::$calls = 0;
    }

    public static function staticMethod(): string
    {
        self::$calls++;
        return 'static-required';
    }
}
