<?php

namespace Arris\AppRouter\Tests;

use Arris\AppRouter\FastRoute\Dispatcher;
use Arris\AppRouter\FastRoute\FastRoute;
use PHPUnit\Framework\TestCase;

class FastRouteGroupPosBasedTest extends TestCase
{
    public function testPlaceholderMatchingEmptyStringAtRoot(): void
    {
        $route = FastRoute::recommendedSettings(function ($r): void {
            $r->addRoute('GET', '/{x:a*}', 'handler0');
        })->useGroupPosDispatcher();

        $result = $route->dispatcher()->dispatch('GET', '/');

        $this->assertSame(Dispatcher::FOUND, $result[0]);
        $this->assertSame('handler0', $result[1]);
        $this->assertSame(['x' => ''], $result[2]);
    }

    public function testEmptyPlaceholderMatchDoesNotFallThroughToNextRoute(): void
    {
        $route = FastRoute::recommendedSettings(function ($r): void {
            $r->addRoute('GET', '/page/{rest:.*}', 'handler0');
            $r->addRoute('GET', '/user/{id:\d+}', 'handler1');
        })->useGroupPosDispatcher();

        $result = $route->dispatcher()->dispatch('GET', '/page/');

        $this->assertSame(Dispatcher::FOUND, $result[0]);
        $this->assertSame('handler0', $result[1]);
        $this->assertSame(['rest' => ''], $result[2]);
    }
}
