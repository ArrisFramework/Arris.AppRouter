<?php

namespace Arris\AppRouter\Tests\Fixtures;

class HandlerFixture
{
    public static int $instances = 0;
    public static int $calls = 0;
    public static int $staticCalls = 0;
    public static array $middlewareCalls = [];
    public static array $params = [];

    public string $label;

    public function __construct(string $label = 'default')
    {
        self::$instances++;
        $this->label = $label;
    }

    public static function reset(): void
    {
        self::$instances = 0;
        self::$calls = 0;
        self::$staticCalls = 0;
        self::$middlewareCalls = [];
        self::$params = [];
    }

    public function instanceMethod(): string
    {
        self::$calls++;
        return $this->label;
    }

    public static function staticMethod(): string
    {
        self::$staticCalls++;
        return 'static';
    }

    public function withParam(string $id): void
    {
        self::$params[] = [$this->label, $id];
    }

    public function __invoke(): string
    {
        self::$calls++;
        return 'invoke:' . $this->label;
    }

    public function beforeMiddleware(string $uri, mixed $routeInfo): void
    {
        self::$middlewareCalls[] = ['before', $uri, $this->label, $routeInfo[0] ?? null];
    }

    public function afterMiddleware(string $uri, mixed $routeInfo): void
    {
        self::$middlewareCalls[] = ['after', $uri, $this->label, $routeInfo[0] ?? null];
    }
}
