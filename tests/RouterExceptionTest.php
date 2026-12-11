<?php

namespace Arris\AppRouter\Tests;

use Arris\AppRouter;
use Arris\Exceptions\AppRouterHandlerError;
use Arris\Exceptions\AppRouterMethodNotAllowedException;
use Arris\Exceptions\AppRouterNotFoundException;

class RouterExceptionTest extends AppRouterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRouter();
    }

    public function testDispatchThrowsNotFoundException(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/does/not/exist', 'REQUEST_METHOD' => 'GET']);

        AppRouter::get('/exists', fn() => null);

        $this->expectException(AppRouterNotFoundException::class);
        AppRouter::dispatch();
    }

    public function testDispatchThrowsMethodNotAllowed(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/submit', 'REQUEST_METHOD' => 'GET']);

        AppRouter::post('/submit', fn() => null);

        $this->expectException(AppRouterMethodNotAllowedException::class);
        AppRouter::dispatch();
    }

    public function testNotFoundRequestData(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/missing', 'REQUEST_METHOD' => 'GET']);

        try {
            AppRouter::dispatch();
            $this->fail('Expected AppRouterNotFoundException');
        } catch (AppRouterNotFoundException $e) {
            $this->assertSame(404, $e->getCode());
        }
    }

    public function testMethodNotAllowedRequestData(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/submit', 'REQUEST_METHOD' => 'PUT']);

        AppRouter::post('/submit', fn() => null);

        try {
            AppRouter::dispatch();
            $this->fail('Expected AppRouterMethodNotAllowedException');
        } catch (AppRouterMethodNotAllowedException $e) {
            $this->assertSame(405, $e->getCode());
        }
    }

    public function testEmptyArrayHandlerThrowsAtDeclarationWhenDisallowed(): void
    {
        $this->expectException(AppRouterHandlerError::class);
        AppRouter::get('/empty', []);
    }

    public function testNullHandlerThrowsAtDeclarationWhenDisallowed(): void
    {
        $this->expectException(AppRouterHandlerError::class);
        AppRouter::get('/empty', null);
    }

    public function testRejectedEmptyHandlerDoesNotLeavePartialState(): void
    {
        try {
            AppRouter::any('/empty', [], 'empty');
            $this->fail('Expected AppRouterHandlerError');
        } catch (AppRouterHandlerError $e) {
            // expected
        }

        $this->assertSame([], AppRouter::getRoutingRules());
        $this->assertSame([], AppRouter::getRoutersNames());
    }

    public function testAllowedNullHandlerIsRegisteredAndDoesNothing(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/empty', 'REQUEST_METHOD' => 'GET']);
        AppRouter::setOption(AppRouter::OPTION_ALLOW_EMPTY_HANDLERS, true);

        $middlewareCalled = false;

        AppRouter::group(
            before: function () use (&$middlewareCalled): void {
                $middlewareCalled = true;
            },
            callback: function (): void {
                AppRouter::get('/empty', null, 'empty');
            }
        );

        $this->assertSame('/empty', AppRouter::getRoutersNames()['empty']);
        $this->assertCount(1, AppRouter::getRoutingRules());

        // пустой обработчик не вызывается, но middleware работают
        AppRouter::dispatch();

        $this->assertTrue($middlewareCalled);
    }

    public function testAllowedEmptyArrayHandlerIsRegisteredAndDoesNothing(): void
    {
        $this->setUpRouter(['REQUEST_URI' => '/empty', 'REQUEST_METHOD' => 'GET']);
        AppRouter::setOption(AppRouter::OPTION_ALLOW_EMPTY_HANDLERS, true);

        AppRouter::get('/empty', []);

        AppRouter::dispatch();

        $this->assertCount(1, AppRouter::getRoutingRules());
    }

    public function testGetErrorMentionsDisabledBacktrace(): void
    {
        $e = new AppRouterHandlerError('boom', 500, [
            'rule' => ['backtrace' => ['file' => AppRouter::BACKTRACE_DISABLED_MESSAGE, 'line' => 0]],
        ]);

        $this->assertStringContainsString(AppRouter::BACKTRACE_DISABLED_MESSAGE, $e->getError());
    }

    public function testExceptionInfoIsNormalized(): void
    {
        // регрессия: getInfo('uri') возвращал null, хотя свойства имели дефолты
        $e = new AppRouterHandlerError('nope', 500);

        $this->assertSame('', $e->getInfo('uri'));
        $this->assertSame('', $e->getInfo('method'));
        $this->assertSame('', $e->getInfo('request'));
        $this->assertSame([], $e->getInfo('info'));
        $this->assertSame([], $e->getInfo('rule'));
        $this->assertNull($e->getInfo('unknown'));
        $this->assertStringContainsString('nope', $e->getError());
    }

    public function testExceptionInfoKeepsProvidedValues(): void
    {
        $e = new AppRouterHandlerError('nope', 500, [
            'uri'    => '/missing',
            'method' => 'GET',
            'rule'   => ['backtrace' => ['file' => '/app/routes.php', 'line' => 42]],
        ]);

        $this->assertSame('/missing', $e->getInfo('uri'));
        $this->assertSame('GET', $e->getInfo('method'));
        $this->assertSame('GET /missing', $e->getInfo('request'));
        $this->assertStringContainsString('/app/routes.php at line 42', $e->getError());
    }
}
