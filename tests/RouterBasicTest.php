<?php

namespace Arris\AppRouter\Tests;

use Arris\AppRouter;

class RouterBasicTest extends AppRouterTestCase
{
    public function testSimpleGetRouteDispatches(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/hello', 'REQUEST_METHOD' => 'GET']);

        $called = false;
        AppRouter::get('/hello', function () use (&$called): void {
            $called = true;
        });

        AppRouter::dispatch();

        $this->assertTrue($called);
    }

    public function testRouteWithNamedParameter(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/user/wombat', 'REQUEST_METHOD' => 'GET']);

        $captured = null;
        AppRouter::get('/user/{name}', function (string $name) use (&$captured): void {
            $captured = $name;
        });

        AppRouter::dispatch();

        $this->assertSame('wombat', $captured);
    }

    public function testRouteWithMultipleParameters(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/post/42/edit', 'REQUEST_METHOD' => 'GET']);

        $captured = [];
        AppRouter::get('/post/{id}/edit', function (string $id) use (&$captured): void {
            $captured[] = $id;
        });

        AppRouter::dispatch();

        $this->assertSame(['42'], $captured);
    }

    public function testPostMethodRouting(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/submit', 'REQUEST_METHOD' => 'POST']);

        $called = false;
        AppRouter::post('/submit', function () use (&$called): void {
            $called = true;
        });

        AppRouter::dispatch();

        $this->assertTrue($called);
    }

    public function testUriWithoutLeadingSlash(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/foo/bar', 'REQUEST_METHOD' => 'GET']);

        $called = false;
        AppRouter::get('/foo/bar', function () use (&$called): void {
            $called = true;
        });

        AppRouter::dispatch();

        $this->assertTrue($called);
    }

    public function testUriWithQueryStringIsStripped(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/hello?foo=bar&baz=qux', 'REQUEST_METHOD' => 'GET']);

        $called = false;
        AppRouter::get('/hello', function () use (&$called): void {
            $called = true;
        });

        AppRouter::dispatch();

        $this->assertTrue($called);
    }

    public function testUriWithTrailingSlash(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/hello/', 'REQUEST_METHOD' => 'GET']);

        $called = false;
        AppRouter::get('/hello[/]', function () use (&$called): void {
            $called = true;
        });

        AppRouter::dispatch();

        $this->assertTrue($called);
    }

    public function testDefaultRequestUriWhenMissing(): void
    {
        $this->setUpRouter(['REQUEST_METHOD' => 'GET']);

        $called = false;
        AppRouter::get('/', function () use (&$called): void {
            $called = true;
        });

        AppRouter::dispatch();

        $this->assertTrue($called);
    }

    public function testAnyRouteWithoutNameDoesNotRegisterEmptyName(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/any', 'REQUEST_METHOD' => 'PATCH']);

        $called = false;
        AppRouter::any('/any', function () use (&$called): void {
            $called = true;
        });

        // безымянный any() не должен создавать запись с пустым именем
        $this->assertSame([], AppRouter::getRoutersNames());

        AppRouter::dispatch();

        $this->assertTrue($called);
    }

    public function testAnyRouteWithNameRegistersBaseAndMethodNames(): void
    {
        $this->setUpRouter();

        AppRouter::any('/any', fn() => null, 'any_route');

        $names = AppRouter::getRoutersNames();

        $this->assertSame('/any', $names['any_route']);
        $this->assertSame('/any', $names['GET.any_route']);
        $this->assertSame('/any', $names['POST.any_route']);
    }

    public function testAddRouteWithArrayOfMethodsRegistersEachMethod(): void
    {
        $this->setUpRouter();

        AppRouter::addRoute(['GET', 'POST'], '/multi', fn() => null, 'multi');

        $this->assertCount(2, AppRouter::getRoutingRules());
        $this->assertSame('/multi', AppRouter::getRoutersNames()['multi']);
    }

    public function testRuleBacktracePointsToCallSite(): void
    {
        $this->setUpRouter();

        AppRouter::get('/get', fn() => null);
        AppRouter::post('/post', fn() => null);
        AppRouter::put('/put', fn() => null);
        AppRouter::patch('/patch', fn() => null);
        AppRouter::delete('/delete', fn() => null);
        AppRouter::head('/head', fn() => null);
        AppRouter::options('/options', fn() => null);
        AppRouter::any('/any', fn() => null);
        AppRouter::addRoute('GET', '/added', fn() => null);

        foreach (AppRouter::getRoutingRules() as $rule) {
            $this->assertSame(__FILE__, $rule['backtrace']['file']);
        }
    }

    public function testNullRouteThrowsTypeErrorForGet(): void
    {
        $this->expectException(\TypeError::class);
        AppRouter::get(null, fn() => null);
    }

    public function testNullRouteThrowsTypeErrorForAny(): void
    {
        $this->expectException(\TypeError::class);
        AppRouter::any(null, fn() => null);
    }

    public function testNullRouteThrowsTypeErrorForAddRoute(): void
    {
        $this->expectException(\TypeError::class);
        AppRouter::addRoute('GET', null, fn() => null);
    }

    public function testDebugBacktraceDisabledStoresMarker(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_DEBUG_BACKTRACE, false);

        AppRouter::get('/no-backtrace', fn() => null);

        $rules = AppRouter::getRoutingRules();
        $rule = reset($rules);

        $this->assertSame(AppRouter::BACKTRACE_DISABLED_MESSAGE, $rule['backtrace']['file']);
        $this->assertSame(0, $rule['backtrace']['line']);
    }

    public function testInitResetsDebugBacktraceToEnabled(): void
    {
        AppRouter::setOption(AppRouter::OPTION_DEBUG_BACKTRACE, false);

        $this->setUpRouter();
        // addRoute() вызывается напрямую, поэтому backtrace указывает на этот файл
        AppRouter::addRoute('GET', '/with-backtrace', fn() => null);

        $rules = AppRouter::getRoutingRules();
        $rule = reset($rules);

        $this->assertSame(__FILE__, $rule['backtrace']['file']);
    }

    public function testEmptyArrayHandlerKeysDoNotCollideBetweenMethods(): void
    {
        // регрессия: ключ правила вычислялся по методу текущего запроса, а не по методу роута,
        // поэтому пустые хэндлеры GET и POST на одном URI перезаписывали друг друга
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_ALLOW_EMPTY_HANDLERS, true);

        AppRouter::get('/empty-handler', []);
        AppRouter::post('/empty-handler', []);

        $this->assertCount(2, AppRouter::getRoutingRules());
    }
}
