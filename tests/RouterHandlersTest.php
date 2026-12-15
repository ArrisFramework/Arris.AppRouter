<?php

namespace Arris\AppRouter\Tests;

use Arris\AppRouter;
use Arris\AppRouter\Tests\Fixtures\HandlerFixture;
use Arris\AppRouter\Tests\Fixtures\RequiredCtorFixture;

/**
 * Характеризующие тесты разрешения хендлеров и middleware в AppRouter 2.5.6.
 *
 * Фиксируют текущее поведение перед выносом логики в Arris.Toolkit.Callbacks:
 * формы R1–R7, идентичность инстансов, addHandler/addHandlerMiddleware,
 * namespace-префикс и известные ограничения.
 */
function router_characterization_function(): void
{
    $GLOBALS['router_characterization_function_called'] = true;
}

class RouterHandlersTest extends AppRouterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HandlerFixture::reset();
        RequiredCtorFixture::reset();
        $GLOBALS['router_characterization_function_called'] = false;
    }

    // --- R1: Closure -----------------------------------------------------

    public function testClosureHandler(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/closure', 'REQUEST_METHOD' => 'GET']);

        $called = false;
        AppRouter::get('/closure', function () use (&$called): void {
            $called = true;
        });

        AppRouter::dispatch();

        $this->assertTrue($called);
    }

    // --- R2: function name ------------------------------------------------

    public function testFunctionHandlerByName(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/function', 'REQUEST_METHOD' => 'GET']);

        AppRouter::get('/function', __NAMESPACE__ . '\\router_characterization_function');

        AppRouter::dispatch();

        $this->assertTrue($GLOBALS['router_characterization_function_called']);
    }

    public function testFunctionHandlerWithDefaultNamespace(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/function-ns', 'REQUEST_METHOD' => 'GET']);

        AppRouter::setDefaultNamespace(__NAMESPACE__);
        AppRouter::get('/function-ns', 'router_characterization_function');

        AppRouter::dispatch();

        $this->assertTrue($GLOBALS['router_characterization_function_called']);
    }

    // --- R3/R4: 'Class@method' / 'Class@' ---------------------------------

    public function testStringClassHandlerWithStaticMethodDoesNotInstantiate(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/static', 'REQUEST_METHOD' => 'GET']);

        AppRouter::get('/static', HandlerFixture::class . '@staticMethod');

        AppRouter::dispatch();

        $this->assertSame(1, HandlerFixture::$staticCalls);
        $this->assertSame(0, HandlerFixture::$instances);
    }

    public function testStringClassHandlerWithInstanceMethodCreatesNewInstancePerDispatch(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/instance', 'REQUEST_METHOD' => 'GET']);

        AppRouter::get('/instance', HandlerFixture::class . '@instanceMethod');

        AppRouter::dispatch();
        AppRouter::dispatch();

        $this->assertSame(2, HandlerFixture::$calls);
        $this->assertSame(2, HandlerFixture::$instances);
    }

    public function testStringClassHandlerWithDefaultNamespace(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/static-ns', 'REQUEST_METHOD' => 'GET']);

        AppRouter::setDefaultNamespace('Arris\\AppRouter\\Tests\\Fixtures');
        AppRouter::get('/static-ns', 'HandlerFixture@staticMethod');

        AppRouter::dispatch();

        $this->assertSame(1, HandlerFixture::$staticCalls);
    }

    public function testInvokableStringHandler(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/invoke-string', 'REQUEST_METHOD' => 'GET']);

        AppRouter::get('/invoke-string', HandlerFixture::class . '@');

        AppRouter::dispatch();

        $this->assertSame(1, HandlerFixture::$calls);
        $this->assertSame(1, HandlerFixture::$instances);
    }

    public function testStaticStringHandlerWithRequiredConstructorDoesNotInstantiate(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/static-required', 'REQUEST_METHOD' => 'GET']);

        AppRouter::get('/static-required', RequiredCtorFixture::class . '@staticMethod');

        AppRouter::dispatch();

        $this->assertSame(1, RequiredCtorFixture::$calls);
    }

    // --- R5/R6: array forms ------------------------------------------------

    public function testArrayHandlerUsesNewInstancePerDispatch(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/array', 'REQUEST_METHOD' => 'GET']);

        AppRouter::get('/array', [HandlerFixture::class, 'instanceMethod']);

        AppRouter::dispatch();
        AppRouter::dispatch();

        $this->assertSame(2, HandlerFixture::$instances);
        $this->assertSame(2, HandlerFixture::$calls);
    }

    public function testArrayHandlerUsesPreRegisteredInstance(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/array-pre', 'REQUEST_METHOD' => 'GET']);

        $instance = new HandlerFixture('pre');
        AppRouter::addHandler(HandlerFixture::class, $instance);
        AppRouter::get('/array-pre', [HandlerFixture::class, 'instanceMethod']);

        AppRouter::dispatch();
        AppRouter::dispatch();

        $this->assertSame(1, HandlerFixture::$instances); // только ручной new
        $this->assertSame(2, HandlerFixture::$calls);
    }

    public function testPreRegisteredInstanceIsUsedByStringClassHandlerForm(): void
    {
        // С 2.6.0 addHandler() применяется и к строковой 'Class@method'
        $this->setUpRouter(['REQUEST_URI' => '/string-pre', 'REQUEST_METHOD' => 'GET']);

        $instance = new HandlerFixture('pre');
        AppRouter::addHandler(HandlerFixture::class, $instance);
        AppRouter::get('/string-pre', HandlerFixture::class . '@instanceMethod');

        AppRouter::dispatch();

        $this->assertSame(1, HandlerFixture::$instances); // только ручной new
        $this->assertSame(1, HandlerFixture::$calls);
    }

    public function testSingleElementArrayHandlerInvokesInvokable(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/invoke-array', 'REQUEST_METHOD' => 'GET']);

        AppRouter::get('/invoke-array', [HandlerFixture::class]);

        AppRouter::dispatch();

        $this->assertSame(1, HandlerFixture::$instances);
        $this->assertSame(1, HandlerFixture::$calls);
    }

    public function testArrayHandlerWithStaticMethodDoesNotInstantiate(): void
    {
        // С 2.6.0 статичность определяется через Reflection и для массивной формы
        $this->setUpRouter(['REQUEST_URI' => '/array-static', 'REQUEST_METHOD' => 'GET']);

        AppRouter::get('/array-static', [HandlerFixture::class, 'staticMethod']);

        AppRouter::dispatch();

        $this->assertSame(0, HandlerFixture::$instances);
        $this->assertSame(1, HandlerFixture::$staticCalls);
    }

    public function testArrayHandlerIsNotAffectedByDefaultNamespace(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/array-ns', 'REQUEST_METHOD' => 'GET']);

        AppRouter::setDefaultNamespace('Arris\\AppRouter\\Tests\\Fixtures');
        AppRouter::get('/array-ns', [HandlerFixture::class, 'staticMethod']);

        AppRouter::dispatch();

        $this->assertSame(1, HandlerFixture::$staticCalls);
        $this->assertSame(0, HandlerFixture::$instances);
    }

    public function testArrayHandlerReceivesNamedRouteParameter(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/item/42', 'REQUEST_METHOD' => 'GET']);

        AppRouter::get('/item/{id:\d+}', [HandlerFixture::class, 'withParam']);

        AppRouter::dispatch();

        $this->assertSame([['default', '42']], HandlerFixture::$params);
    }

    // --- middleware --------------------------------------------------------

    public function testMiddlewareArrayFormIsMemoizedBetweenDispatches(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/mw', 'REQUEST_METHOD' => 'GET']);

        AppRouter::group(
            before: [HandlerFixture::class, 'beforeMiddleware'],
            callback: function (): void {
                AppRouter::get('/mw', fn () => null);
            }
        );

        AppRouter::dispatch();
        AppRouter::dispatch();

        $this->assertSame(1, HandlerFixture::$instances); // инстанс middleware мемоизирован
        $this->assertCount(2, HandlerFixture::$middlewareCalls);
        $this->assertSame(['before', '/mw', 'default', 1], HandlerFixture::$middlewareCalls[0]);
    }

    public function testMiddlewareStringClassHandlerForm(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/mw-string', 'REQUEST_METHOD' => 'GET']);

        AppRouter::group(
            before: HandlerFixture::class . '@beforeMiddleware',
            callback: function (): void {
                AppRouter::get('/mw-string', fn () => null);
            }
        );

        AppRouter::dispatch();

        $this->assertCount(1, HandlerFixture::$middlewareCalls);
        $this->assertSame('before', HandlerFixture::$middlewareCalls[0][0]);
    }

    public function testMiddlewareUsesPreRegisteredInstance(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/mw-pre', 'REQUEST_METHOD' => 'GET']);

        $middleware = new HandlerFixture('mw-pre');
        AppRouter::addHandlerMiddleware(HandlerFixture::class, $middleware);

        AppRouter::group(
            before: [HandlerFixture::class, 'beforeMiddleware'],
            callback: function (): void {
                AppRouter::get('/mw-pre', fn () => null);
            }
        );

        AppRouter::dispatch();

        $this->assertSame(1, HandlerFixture::$instances); // только ручной new
        $this->assertSame(['before', '/mw-pre', 'mw-pre', 1], HandlerFixture::$middlewareCalls[0]);
    }

    // --- известные ограничения --------------------------------------------

    public function testDoubleColonStaticStringHandlerIsSupported(): void
    {
        // С 2.6.0 CallbackResolver поддерживает 'Class::method' (форма Cache)
        $this->setUpRouter(['REQUEST_URI' => '/double-colon', 'REQUEST_METHOD' => 'GET']);

        AppRouter::get('/double-colon', HandlerFixture::class . '::staticMethod');

        AppRouter::dispatch();

        $this->assertSame(1, HandlerFixture::$staticCalls);
        $this->assertSame(0, HandlerFixture::$instances);
    }

    public function testDoubleColonInstanceStringHandlerCreatesInstance(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/double-colon-instance', 'REQUEST_METHOD' => 'GET']);

        AppRouter::get('/double-colon-instance', HandlerFixture::class . '::instanceMethod');

        AppRouter::dispatch();

        $this->assertSame(1, HandlerFixture::$calls);
        $this->assertSame(1, HandlerFixture::$instances);
    }

    public function testArrayWithObjectHandlerThrowsAtRegistration(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/object-array', 'REQUEST_METHOD' => 'GET']);

        $instance = new HandlerFixture('object');

        $this->expectException(\Error::class);
        $this->expectExceptionMessage('could not be converted to string');
        AppRouter::get('/object-array', [$instance, 'instanceMethod']);
    }
}
