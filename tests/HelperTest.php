<?php

namespace Arris\AppRouter\Tests;

use Arris\AppRouter;
use Arris\AppRouter\Helper;

class HelperTest extends AppRouterTestCase
{
    public function testExplodeFillsDefaults(): void
    {
        $this->assertSame(['Class', 'method'], Helper::explode('Class@method'));
        $this->assertSame(['Class', '__invoke'], Helper::explode('Class@'));
        $this->assertSame(['Class', '__invoke'], Helper::explode('Class'));
    }

    public function testExplodeDoesNotDropExtraParts(): void
    {
        // регрессия: array_map по двум массивам молча отбрасывал третий сегмент
        $this->assertSame(['A', 'B', 'C'], Helper::explode('A@B@C'));
    }

    public function testClosureInternalNameIsDeterministic(): void
    {
        $closure = function ($a, $b) {
            return $a + $b;
        };

        $first = Helper::getClosureInternalName($closure);
        $second = Helper::getClosureInternalName($closure);

        $this->assertSame($first, $second);
        $this->assertStringStartsWith('Closure(', $first);
        $this->assertStringContainsString(')=a:b', $first);
    }

    public function testDumpAliasesWebEscapesUserData(): void
    {
        $this->setUpRouter();

        AppRouter::addAlias('<script>', '<b>');

        $html = Helper::dumpAliasesWeb(AppRouter::getAliases());

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('&lt;b&gt;', $html);
    }

    public function testDumpRoutingRulesWebEscapesUserData(): void
    {
        $this->setUpRouter();

        AppRouter::get('/<script>{id}', Middleware::class . '@run', '<b>name</b>');

        $html = Helper::dumpRoutingRulesWeb(AppRouter::getRoutingRules(), true);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>name</b>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('&lt;b&gt;name&lt;/b&gt;', $html);
    }

    public function testDumpRoutingRulesWebShowsDisabledBacktraceMarker(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_DEBUG_BACKTRACE, false);

        AppRouter::get('/x', fn() => null);

        $html = Helper::dumpRoutingRulesWeb(AppRouter::getRoutingRules(), true);

        $this->assertStringContainsString(AppRouter::BACKTRACE_DISABLED_MESSAGE, $html);
    }

    public function testDumpMiddlewareArrayCallableIsNotDuplicatedAsClosure(): void
    {
        $this->setUpRouter();

        AppRouter::group(
            prefix: '/g',
            before: [Middleware::class, 'handle'],
            callback: function (): void {
                AppRouter::get('/x', Middleware::class . '@run');
            }
        );

        $html = Helper::dumpRoutingRulesWeb(AppRouter::getRoutingRules(), true);

        $this->assertSame(1, substr_count($html, 'Middleware@handle'));
        $this->assertSame(0, substr_count($html, 'Closure'));
    }

    public function testDumpMiddlewareStringFormIsRendered(): void
    {
        $this->setUpRouter();

        AppRouter::group(
            before: Middleware::class . '@handle',
            callback: function (): void {
                AppRouter::get('/x', Middleware::class . '@run');
            }
        );

        $html = Helper::dumpRoutingRulesWeb(AppRouter::getRoutingRules(), true);

        // регрессия: строковые middleware ('Class@method') не попадали в дамп вообще
        $this->assertStringContainsString('Middleware@handle', $html);
    }
}
