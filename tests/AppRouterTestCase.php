<?php

namespace Arris\AppRouter\Tests;

use Arris\AppRouter;
use PHPUnit\Framework\TestCase;

abstract class AppRouterTestCase extends TestCase
{
    /**
     * Полный сброс статического состояния AppRouter между тестами.
     *
     * init() полностью сбрасывает накопленное состояние ($rules, $route_names,
     * $dispatcher, $routeInfo, $instances, $current_namespace, $current_prefix,
     * опции и т.д.), поэтому дополнительный сброс через Reflection не требуется.
     *
     * @param array $serverData эмулятор $_SERVER (REQUEST_URI, REQUEST_METHOD)
     */
    protected function setUpRouter(array $serverData = ['REQUEST_URI' => '/', 'REQUEST_METHOD' => 'GET']): void
    {
        AppRouter::init(customDataSource: $serverData);
    }
}
