<?php

namespace Arris\AppRouter\Tests;

use Arris\AppRouter;
use Arris\AppRouter\Tests\Fixtures\RecordingLogger;
use Arris\Exceptions\AppRouterUriGenerationException;

class RouterUriGenerationTest extends AppRouterTestCase
{
    private function captureUriException(callable $callback): AppRouterUriGenerationException
    {
        try {
            $callback();
            $this->fail('Expected AppRouterUriGenerationException');
        } catch (AppRouterUriGenerationException $e) {
            return $e;
        }
    }

    public function testMakeRouterHandlesOptionalGroupsStructurally(): void
    {
        $this->setUpRouter();
        AppRouter::get('/user/{id}[/{action}]', fn() => null, 'user');

        $this->assertSame('/user/42', AppRouter::makeRouter('user', ['id' => 42]));
        $this->assertSame('/user/42/edit', AppRouter::makeRouter('user', ['id' => 42, 'action' => 'edit']));
    }

    public function testMakeRouterHandlesNestedOptionalGroups(): void
    {
        $this->setUpRouter();
        AppRouter::get('/a/{x}[/{y}[/{z}]]', fn() => null, 'nested');

        $this->assertSame('/a/1/2/3', AppRouter::makeRouter('nested', ['x' => 1, 'y' => 2, 'z' => 3]));
        $this->assertSame('/a/1/2', AppRouter::makeRouter('nested', ['x' => 1, 'y' => 2]));
        $this->assertSame('/a/1', AppRouter::makeRouter('nested', ['x' => 1]));
    }

    public function testLegacyAndModernShareSimpleBehavior(): void
    {
        $this->setUpRouter();
        AppRouter::get('/user/{name}[/]', fn() => null, 'user');

        $this->assertSame('/user/wombat/', AppRouter::getRouter('user', ['name' => 'wombat']));
        $this->assertSame('/user/wombat/', AppRouter::makeRouter('user', ['name' => 'wombat']));
    }

    public function testMakeRouterKeepsPlaceholdersInLenientMode(): void
    {
        $this->setUpRouter();
        AppRouter::get('/user/{id:\d+}', fn() => null, 'user');
        AppRouter::get('/user/{id}[/{action}]', fn() => null, 'optional');

        $this->assertSame('/user/{id:\d+}', AppRouter::makeRouter('user', []));
        $this->assertSame('/user/42', AppRouter::makeRouter('optional', ['id' => 42]));
        $this->assertSame('/user/{id}', AppRouter::makeRouter('optional', []));
    }

    public function testEmptyAndUnknownNamesUseDefaultRouteInLenientMode(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_DEFAULT_ROUTE, '/not-found');

        $this->assertSame('/not-found', AppRouter::getRouter(''));
        $this->assertSame('/not-found', AppRouter::makeRouter(''));
        $this->assertSame('/not-found', AppRouter::getRouter('missing'));
        $this->assertSame('/not-found', AppRouter::makeRouter('missing'));
    }

    public function testEmptyNameStillReturnsDefaultInStrictMode(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_THROW_ON_ERROR, true);
        AppRouter::setOption(AppRouter::OPTION_DEFAULT_ROUTE, '/home');

        $this->assertSame('/home', AppRouter::getRouter(''));
        $this->assertSame('/home', AppRouter::makeRouter(''));
    }

    public function testStrictModeThrowsOnMissingParametersForMakeRouter(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_THROW_ON_ERROR, true);
        AppRouter::get('/user/{id}', fn() => null, 'user');

        $e = $this->captureUriException(fn() => AppRouter::makeRouter('user', ['other' => 1]));

        $this->assertSame(AppRouterUriGenerationException::REASON_MISSING_PARAMETERS, $e->getInfo('reason'));
        $this->assertSame('user', $e->getInfo('route_name'));
        $this->assertSame('/user/{id}', $e->getInfo('route'));
        $this->assertSame(['id'], $e->getInfo('missing'));
        $this->assertSame(['other'], $e->getInfo('provided'));
    }

    public function testStrictModeThrowsOnMissingParametersForLegacyGetRouter(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_THROW_ON_ERROR, true);
        AppRouter::get('/user/{id}', fn() => null, 'user');

        $e = $this->captureUriException(fn() => AppRouter::getRouter('user', []));

        $this->assertSame(AppRouterUriGenerationException::REASON_MISSING_PARAMETERS, $e->getInfo('reason'));
        $this->assertSame(['id'], $e->getInfo('missing'));
    }

    public function testStrictModeThrowsOnInvalidParameterValue(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_THROW_ON_ERROR, true);
        AppRouter::get('/user/{id:\d+}', fn() => null, 'user');

        $e = $this->captureUriException(fn() => AppRouter::makeRouter('user', ['id' => 'abc']));

        $this->assertSame(AppRouterUriGenerationException::REASON_INVALID_PARAMETER, $e->getInfo('reason'));
        $this->assertSame('user', $e->getInfo('route_name'));
        $this->assertSame('id', $e->getInfo('parameter'));
        $this->assertSame('abc', $e->getInfo('value'));
        $this->assertSame('\d+', $e->getInfo('pattern'));

        $e2 = $this->captureUriException(fn() => AppRouter::getRouter('user', ['id' => 'abc']));
        $this->assertSame(AppRouterUriGenerationException::REASON_INVALID_PARAMETER, $e2->getInfo('reason'));
    }

    public function testLenientModeSubstitutesInvalidValueWithoutValidation(): void
    {
        $this->setUpRouter();
        AppRouter::get('/user/{id:\d+}', fn() => null, 'user');

        $this->assertSame('/user/abc', AppRouter::getRouter('user', ['id' => 'abc']));
        $this->assertSame('/user/abc', AppRouter::makeRouter('user', ['id' => 'abc']));
    }

    public function testStrictModeThrowsOnUnknownRoute(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_THROW_ON_ERROR, true);

        $e = $this->captureUriException(fn() => AppRouter::makeRouter('missing'));

        $this->assertSame(AppRouterUriGenerationException::REASON_UNKNOWN_ROUTE, $e->getInfo('reason'));
        $this->assertSame('missing', $e->getInfo('route_name'));

        $e2 = $this->captureUriException(fn() => AppRouter::getRouter('missing'));
        $this->assertSame(AppRouterUriGenerationException::REASON_UNKNOWN_ROUTE, $e2->getInfo('reason'));
    }

    public function testStrictModeDoesNotTreatExtraParameterAsError(): void
    {
        $logger = new RecordingLogger();
        AppRouter::init(logger: $logger, customDataSource: ['REQUEST_URI' => '/', 'REQUEST_METHOD' => 'GET']);
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_THROW_ON_ERROR, true);
        AppRouter::get('/user/{id}', fn() => null, 'user');

        $this->assertSame('/user/42', AppRouter::makeRouter('user', ['id' => 42, 'extra' => 'x']));
        $this->assertSame('/user/42', AppRouter::getRouter('user', ['id' => 42, 'extra' => 'x']));

        $debug = array_values(array_filter($logger->records, static fn(array $r): bool => $r['level'] === 'debug'));
        $this->assertCount(2, $debug);
        $this->assertSame(['extra'], $debug[0]['context']['unmatched']);
        $this->assertSame(['extra'], $debug[1]['context']['unmatched']);
    }

    public function testWildcardWorksInBothModes(): void
    {
        $this->setUpRouter();
        AppRouter::get('/a/{id}', fn() => null, 'a');
        AppRouter::get('/b/{id}[/]', fn() => null, 'b');

        $parts = ['id' => 'x'];

        $this->assertSame(['a' => '/a/x', 'b' => '/b/x/'], AppRouter::getRouter('*', $parts));
        $this->assertSame(['a' => '/a/x', 'b' => '/b/x/'], AppRouter::makeRouter('*', $parts));
    }

    public function testStaticAndRootRoutes(): void
    {
        $this->setUpRouter();
        AppRouter::get('/', fn() => null, 'root');
        AppRouter::get('/about', fn() => null, 'about');

        $this->assertSame('/', AppRouter::getRouter('root'));
        $this->assertSame('/', AppRouter::makeRouter('root'));
        $this->assertSame('/about', AppRouter::getRouter('about'));
        $this->assertSame('/about', AppRouter::makeRouter('about'));
    }

    public function testDollarAndBackslashInValuesArePreserved(): void
    {
        $this->setUpRouter();
        AppRouter::get('/user/{name}', fn() => null, 'user');

        $parts = ['name' => 'x$1y\\z'];

        $this->assertSame('/user/x$1y\\z', AppRouter::getRouter('user', $parts));
        $this->assertSame('/user/x$1y\\z', AppRouter::makeRouter('user', $parts));
    }

    public function testAliasesAddedBetweenRegistrationsAreAppliedLazily(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_USE_ALIASES, true);
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_THROW_ON_ERROR, true);

        AppRouter::get('/a/{user_id}', fn() => null, 'a');
        AppRouter::addAlias(['user_id' => '\d+']);

        AppRouter::group(
            prefix: '/g',
            callback: function (): void {
                AppRouter::get('/x/{user_id}', fn() => null, 'grouped');
            }
        );

        $this->assertSame('/a/42', AppRouter::makeRouter('a', ['user_id' => '42']));
        $this->assertSame('/g/x/42', AppRouter::makeRouter('grouped', ['user_id' => '42']));

        $e = $this->captureUriException(fn() => AppRouter::makeRouter('grouped', ['user_id' => 'abc']));
        $this->assertSame(AppRouterUriGenerationException::REASON_INVALID_PARAMETER, $e->getInfo('reason'));
        $this->assertSame('\d+', $e->getInfo('pattern'));

        // В мягком режиме отсутствующий плейсхолдер восстанавливается в исходном виде (без alias-регекса)
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_THROW_ON_ERROR, false);
        $this->assertSame('/a/{user_id}', AppRouter::makeRouter('a', []));
    }

    public function testUnmatchedAndMissingDataAreLoggedAtDebug(): void
    {
        $logger = new RecordingLogger();
        AppRouter::init(logger: $logger, customDataSource: ['REQUEST_URI' => '/', 'REQUEST_METHOD' => 'GET']);
        AppRouter::get('/user/{id}', fn() => null, 'user');

        // Чистая генерация — без debug-записи
        $this->assertSame('/user/42', AppRouter::makeRouter('user', ['id' => 42]));
        $this->assertSame(0, count(array_filter($logger->records, static fn(array $r): bool => $r['level'] === 'debug')));

        // Лишний параметр
        $this->assertSame('/user/42', AppRouter::makeRouter('user', ['id' => 42, 'extra' => 'x']));
        $debug = array_values(array_filter($logger->records, static fn(array $r): bool => $r['level'] === 'debug'));
        $this->assertCount(1, $debug);
        $this->assertSame('user', $debug[0]['context']['route']);
        $this->assertSame(['extra'], $debug[0]['context']['unmatched']);

        // Отсутствующий параметр в мягком режиме
        $logger->records = [];
        $this->assertSame('/user/{id}', AppRouter::makeRouter('user', []));
        $debug = array_values(array_filter($logger->records, static fn(array $r): bool => $r['level'] === 'debug'));
        $this->assertCount(1, $debug);
        $this->assertSame(['id'], $debug[0]['context']['missing']);
    }

    public function testThrowOptionResetsOnInit(): void
    {
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_THROW_ON_ERROR, true);

        $this->setUpRouter();
        AppRouter::get('/user/{id}', fn() => null, 'user');

        $this->assertSame('/user/{id}', AppRouter::makeRouter('user', []));
    }

    public function testTrailingSlashPolicyAlways(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_TRAILING_SLASH, AppRouter::GETROUTER_TRAILING_SLASH_ALWAYS);

        AppRouter::get('/', fn() => null, 'root');
        AppRouter::get('/user/{id}', fn() => null, 'user');
        AppRouter::get('/admin/users/', fn() => null, 'admin');
        AppRouter::get('/add[/]', fn() => null, 'add');
        AppRouter::get('/user/{id}[/{action}]', fn() => null, 'optional');

        foreach (['getRouter', 'makeRouter'] as $method) {
            $this->assertSame('/', AppRouter::$method('root'));
            $this->assertSame('/user/42/', AppRouter::$method('user', ['id' => 42]));
            $this->assertSame('/admin/users/', AppRouter::$method('admin'));
            $this->assertSame('/add/', AppRouter::$method('add'));
            $this->assertSame('/user/42/', AppRouter::$method('optional', ['id' => 42]));
        }

        $this->assertSame('/user/42/edit/', AppRouter::makeRouter('optional', ['id' => 42, 'action' => 'edit']));
    }

    public function testTrailingSlashPolicyNever(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_TRAILING_SLASH, AppRouter::GETROUTER_TRAILING_SLASH_NEVER);

        AppRouter::get('/', fn() => null, 'root');
        AppRouter::get('/user/{id}', fn() => null, 'user');
        AppRouter::get('/admin/users/', fn() => null, 'admin');
        AppRouter::get('/add[/]', fn() => null, 'add');
        AppRouter::get('/user/{id}[/{action}]', fn() => null, 'optional');

        foreach (['getRouter', 'makeRouter'] as $method) {
            $this->assertSame('/', AppRouter::$method('root'));
            $this->assertSame('/user/42', AppRouter::$method('user', ['id' => 42]));
            $this->assertSame('/admin/users', AppRouter::$method('admin'));
            $this->assertSame('/add', AppRouter::$method('add'));
            $this->assertSame('/user/42', AppRouter::$method('optional', ['id' => 42]));
        }

        $this->assertSame('/user/42/edit', AppRouter::makeRouter('optional', ['id' => 42, 'action' => 'edit']));
    }

    public function testTrailingSlashPolicyInvalidValueFallsBackToAsIs(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_TRAILING_SLASH, 'invalid-policy');
        AppRouter::get('/user/{id}', fn() => null, 'user');

        $this->assertSame('/user/42', AppRouter::getRouter('user', ['id' => 42]));
        $this->assertSame('/user/42', AppRouter::makeRouter('user', ['id' => 42]));
    }

    public function testTrailingSlashPolicyResetsOnInit(): void
    {
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_TRAILING_SLASH, AppRouter::GETROUTER_TRAILING_SLASH_ALWAYS);

        $this->setUpRouter();
        AppRouter::get('/user/{id}', fn() => null, 'user');

        $this->assertSame('/user/42', AppRouter::makeRouter('user', ['id' => 42]));
    }

    public function testTrailingSlashPolicyDoesNotAffectDefaultRoute(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_DEFAULT_ROUTE, '/fallback/');
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_TRAILING_SLASH, AppRouter::GETROUTER_TRAILING_SLASH_NEVER);

        $this->assertSame('/fallback/', AppRouter::getRouter(''));
        $this->assertSame('/fallback/', AppRouter::makeRouter('missing'));

        AppRouter::setOption(AppRouter::OPTION_DEFAULT_ROUTE, '/fallback');
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_TRAILING_SLASH, AppRouter::GETROUTER_TRAILING_SLASH_ALWAYS);

        $this->assertSame('/fallback', AppRouter::getRouter(''));
        $this->assertSame('/fallback', AppRouter::makeRouter('missing'));
    }

    public function testTrailingSlashPolicyAppliedToWildcard(): void
    {
        $this->setUpRouter();
        AppRouter::setOption(AppRouter::OPTION_GETROUTER_TRAILING_SLASH, AppRouter::GETROUTER_TRAILING_SLASH_ALWAYS);
        AppRouter::get('/a/{id}', fn() => null, 'a');
        AppRouter::get('/b/', fn() => null, 'b');

        $expected = ['a' => '/a/1/', 'b' => '/b/'];

        $this->assertSame($expected, AppRouter::getRouter('*', ['id' => 1]));
        $this->assertSame($expected, AppRouter::makeRouter('*', ['id' => 1]));
    }
}
