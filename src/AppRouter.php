<?php

namespace Arris;

use Arris\AppRouter\FastRoute\ConfigureRoutes;
use Arris\AppRouter\FastRoute\Dispatcher;
use Arris\AppRouter\GeneratedUri;
use Arris\AppRouter\Helper;
use Arris\AppRouter\RouteBuilder;
use Arris\AppRouter\Stack;
use Arris\Exceptions\AppRouterHandlerError;
use Arris\Exceptions\AppRouterMethodNotAllowedException;
use Arris\Exceptions\AppRouterNotFoundException;
use Arris\Toolkit\CallbackResolver;
use Arris\Toolkit\Exceptions\CallbackException;
use Arris\Toolkit\Exceptions\CallbackInvalidException;
use Arris\Toolkit\Exceptions\CallbackNotFoundException;
use Arris\Toolkit\InstanceRegistry;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

use function array_key_exists;
use function call_user_func_array;
use function debug_backtrace;
use function is_array;
use function is_callable;
use function is_null;
use function is_string;
use function md5;
use function preg_replace;
use function preg_replace_callback;
use function preg_split;
use function trim;
use function rawurldecode;
use function str_contains;

class AppRouter implements AppRouterInterface
{
    const OPTION_ALLOW_EMPTY_GROUPS = 'allowEmptyGroups';
    const OPTION_ALLOW_EMPTY_HANDLERS = 'allowEmptyHandlers';
    const OPTION_DEFAULT_ROUTE = 'getRouterDefaultValue';
    const OPTION_USE_ALIASES = 'useAliases';
    const OPTION_COLLAPSE_DOUBLE_SLASHES = 'collapseDoubleSlashes';
    const OPTION_GETROUTER_THROW_ON_ERROR = 'getRouterThrowOnError';
    const OPTION_GETROUTER_TRAILING_SLASH = 'getRouterTrailingSlash';

    const GETROUTER_TRAILING_SLASH_AS_IS = 'as_is';
    const GETROUTER_TRAILING_SLASH_ALWAYS = 'always';
    const GETROUTER_TRAILING_SLASH_NEVER = 'never';

    /**
     * Писать ли в каждое правило backtrace места регистрации (TRUE).
     * Используется только в отладочных дампах и в тексте исключений; на маршрутизацию не влияет.
     */
    const OPTION_DEBUG_BACKTRACE = 'debugBacktrace';

    /**
     * Заглушка, которая попадает в `rule['backtrace']`, если OPTION_DEBUG_BACKTRACE выключен.
     */
    public const BACKTRACE_DISABLED_MESSAGE = '[disabled, set OPTION_DEBUG_BACKTRACE to TRUE]';

    public const ALL_HTTP_METHODS = [
        'GET',
        'POST',
        'PUT',
        'PATCH',
        'DELETE',
        'HEAD',
        'OPTIONS'
    ];

    /**
     * @var
     */
    private static $dispatcher;

    /**
     * @var array<string, array>
     */
    private static array $rules = [];

    /**
     * @var string
     */
    private static string $current_namespace = '';

    /**
     * @var LoggerInterface
     */
    private static LoggerInterface $logger;

    /**
     * @var string
     */
    private static string $httpMethod;

    /**
     * @var string
     */
    private static string $uri = '';

    /**
     * @var array<string, string>
     */
    public static array $route_names = [];

    /**
     * @var string
     */
    private static string $current_prefix = '';

    /**
     * Current Routing Info
     *
     * @var Dispatcher\Result\ResultInterface
     */
    private static $routeInfo;

    /**
     * @var Stack
     */
    private static Stack $stack_prefix;

    /**
     * @var Stack
     */
    private static Stack $stack_namespace;

    /**
     * @var Stack
     */
    private static Stack $stack_middlewares_before;

    /**
     * @var Stack
     */
    private static Stack $stack_middlewares_after;

    /**
     * Реестр инстансов middleware (предрегистрация addHandlerMiddleware + memoize).
     * @var InstanceRegistry|null
     */
    private static ?InstanceRegistry $instances_middlewares = null;

    /**
     * Реестр инстансов обычных хендлеров (предрегистрация addHandler, без memoize).
     * @var InstanceRegistry|null
     */
    private static ?InstanceRegistry $instances = null;

    /**
     * Резолвер обычных хендлеров (remember: false).
     *
     * @var CallbackResolver|null
     */
    private static ?CallbackResolver $handler_resolver = null;

    /**
     * Резолвер middleware (remember: true).
     *
     * @var CallbackResolver|null
     */
    private static ?CallbackResolver $middleware_resolver = null;

    /**
     * @var array
     */
    public static array $stack_aliases = [];

    /**
     * В планах: дать возможность указывать нэйспейс для миддлваров, но не реализован. Зачем?
     */
    // private static $middlewares_namespace = '';

    /**
     * @var string[]
     */
    public static array $route_parts;

    /**
     * @var array Current rule of dispatched route
     */
    private static array $routeRule = [];

    /**
     * Список паттернов (уже скомпилированных в regex), по которым URI исключается из роутинга.
     * Если REQUEST_URI совпадает с любым из них — dispatch() тихо возвращается,
     * не кидая исключений: обработку запроса берёт на себя веб-сервер.
     *
     * @var array<string>
     */
    private static array $exclusions = [];

    /**
     * STUB для внутренних опций
     *
     * @var array
     */
    private static array $options = [];

    /**
     * Разрешать ли пустые группы (без роутов, но с опциями или миддлварами)
     *
     * @var bool $option_allow_empty_groups
     */
    private static bool $option_allow_empty_groups = false;

    /**
     * Разрешать пустые хэндлеры ([])
     *
     * @var bool
     */
    private static bool $option_allow_empty_handlers = false;

    /**
     * getRouter: значение роута по-умолчанию (для ненайденных или пустых имён)
     *
     * @var string
     */
    private static string $option_getroute_default_value = '/';

    /**
     * getRouter/makeRouter: бросать исключение при ошибке генерации URI (FALSE — мягкий режим)
     *
     * @var bool
     */
    private static bool $option_getroute_throw_on_error = false;

    /**
     * getRouter/makeRouter: политика оконечного слэша (as_is|always|never)
     *
     * @var string
     */
    private static string $option_getroute_trailing_slash = self::GETROUTER_TRAILING_SLASH_AS_IS;

    /**
     * Кэш распарсенных маршрутов для генерации URI (RouteBuilder).
     *
     * @var array<string, array>
     */
    private static array $routes_parsed = [];

    /**
     * Кэшированный RouteBuilder (сбрасывается при изменении маршрутов/алиасов/опций).
     */
    private static ?RouteBuilder $route_builder = null;

    /**
     * Использовать ли механизм "алиасов"? (FALSE)
     *
     * @var bool
     */
    private static bool $option_use_aliases = false;

    /**
     * Схлопывать ли последовательности `/` в URI до одного слэша перед dispatch()? (FALSE)
     * Например `tavern//add` -> `tavern/add`.
     *
     * @var bool
     */
    private static bool $option_collapse_slashes = false;

    /**
     * Собирать ли backtrace при регистрации роута? (TRUE)
     * При выключении экономится debug_backtrace() на каждой регистрации, но отладочные
     * дампы и тексты исключений теряют место объявления роута.
     *
     * @var bool
     */
    private static bool $option_debug_backtrace_enable = true;

    /**
     * @inheritDoc
     */
    public function __construct(
        ?LoggerInterface $logger = null,
        string $namespace = '',
        string $prefix = '',
        bool $allowEmptyGroups = false,
        bool $allowEmptyHandlers = false,
        ?array $customDataSource = null,
    ) {
        self::init(
            $logger,
            namespace: $namespace,
            prefix: $prefix,
            allowEmptyGroups: $allowEmptyGroups,
            allowEmptyHandlers: $allowEmptyHandlers,
            customDataSource: $customDataSource
        );
    }

    /**
     * @inheritDoc
     */
    public static function init(
        ?LoggerInterface $logger = null,
        string $namespace = '',
        string $prefix = '',
        bool $allowEmptyGroups = false,
        bool $allowEmptyHandlers = false,
        bool $useAliases = false,
        ?array $customDataSource = null
    ): void
    {
        // Полный сброс накопленного состояния. init() должен давать чистое состояние
        // даже при повторном вызове в одном процессе (CLI, воркеры, тесты): иначе
        // объявленные ранее роуты, namespace, предрегистрированные инстансы и опции
        // протекают в следующий "запрос".
        self::$dispatcher = null;
        self::$rules = [];
        self::$route_names = [];
        self::$routes_parsed = [];
        self::$route_builder = null;
        self::$routeInfo = null;
        self::$routeRule = [];
        self::$route_parts = [];
        self::$instances = null;
        self::$instances_middlewares = null;
        self::$handler_resolver = null;
        self::$middleware_resolver = null;
        self::$current_namespace = '';
        self::$current_prefix = '';
        self::$stack_aliases = [];
        self::$exclusions = [];
        self::$options = [];

        self::$option_allow_empty_groups = false;
        self::$option_allow_empty_handlers = false;
        self::$option_use_aliases = false;
        self::$option_collapse_slashes = false;
        self::$option_debug_backtrace_enable = true;
        self::$option_getroute_default_value = '/';
        self::$option_getroute_throw_on_error = false;
        self::$option_getroute_trailing_slash = self::GETROUTER_TRAILING_SLASH_AS_IS;

        // $customDataSource - эмулятор $_SERVER как источника данных запроса (ключи массива
        // соответствуют $_SERVER: REQUEST_URI, REQUEST_METHOD). Позволяет запускать роутер
        // из CLI и покрывать тестами без HTTP-суперглобалов.
        $customDataSource ??= $_SERVER;

        self::$route_parts = preg_split("/\/+/", \preg_replace("/(\?.*)/", "", trim($customDataSource['REQUEST_URI'] ?? '/', '/')));

        self::$logger
            = ($logger instanceof LoggerInterface)
            ? $logger
            : new NullLogger();

        self::$httpMethod = $customDataSource['REQUEST_METHOD'] ?? 'GET';

        $uri = $customDataSource['REQUEST_URI'] ?? '/';
        $uri = strstr($uri, '?', true) ?: $uri;

        self::$uri = rawurldecode($uri);

        if (!empty($namespace)) {
            self::setDefaultNamespace($namespace);
        }

        if (!empty($prefix)) {
            self::$current_prefix = $prefix;
        }

        self::$option_allow_empty_groups = $allowEmptyGroups;
        self::$option_allow_empty_handlers = $allowEmptyHandlers;
        self::$option_use_aliases = $useAliases;

        self::$stack_prefix = new Stack();

        self::$stack_namespace = new Stack();

        self::$stack_middlewares_before = new Stack();

        self::$stack_middlewares_after = new Stack();

        self::$stack_aliases = [];

        self::$exclusions = [];

        // self::$routeReplacePattern = $routeReplacePattern;
    }

    /**
     * Устанавливает опцию по имени.
     *
     * Внимание: OPTION_DEBUG_BACKTRACE управляет сбором backtrace при регистрации роутов.
     * Если он выключен, `rule['backtrace']` содержит BACKTRACE_DISABLED_MESSAGE — это
     * отражается в Helper::dumpRoutingRulesWeb() и AppRouterCommonException::getError().
     * Вызывайте setOption() после init(): init() сбрасывает все опции в значения по умолчанию.
     *
     * @param string $name
     * @param mixed $value
     * @return void
     */
    public static function setOption(string $name, $value = null):void
    {
        match ($name) {
            self::OPTION_ALLOW_EMPTY_GROUPS     => self::$option_allow_empty_groups     = (bool)$value,
            self::OPTION_ALLOW_EMPTY_HANDLERS   => self::$option_allow_empty_handlers   = (bool)$value,
            self::OPTION_DEFAULT_ROUTE          => self::$option_getroute_default_value = $value,
            self::OPTION_USE_ALIASES            => self::$option_use_aliases            = (bool)$value,
            self::OPTION_COLLAPSE_DOUBLE_SLASHES=> self::$option_collapse_slashes       = (bool)$value,
            self::OPTION_DEBUG_BACKTRACE        => self::$option_debug_backtrace_enable = (bool)$value,
            self::OPTION_GETROUTER_THROW_ON_ERROR => self::$option_getroute_throw_on_error = (bool)$value,
            self::OPTION_GETROUTER_TRAILING_SLASH => self::$option_getroute_trailing_slash = self::normalizeTrailingSlashPolicy($value),
            default => null,
        };

        self::$route_builder = null;
    }

    private static function normalizeTrailingSlashPolicy(mixed $value): string
    {
        return \in_array($value, [
            self::GETROUTER_TRAILING_SLASH_AS_IS,
            self::GETROUTER_TRAILING_SLASH_ALWAYS,
            self::GETROUTER_TRAILING_SLASH_NEVER,
        ], true)
            ? $value
            : self::GETROUTER_TRAILING_SLASH_AS_IS;
    }

    public static function setDefaultNamespace(string $namespace = ''):void
    {
        self::$current_namespace = $namespace;
    }

    /**
     * Задаёт паттерны-исключения: URI, попадающие под любой из них, полностью
     * игнорируются роутером при dispatch() — вызывается тихий выход без
     * исключения AppRouterNotFoundException/MethodNotAllowed. Ответственность
     * за обработку таких запросов берёт на себя веб-сервер.
     *
     * Оба аргумента дополняют уже накопленный список исключений (не перезаписывают).
     *
     * @param array<string> $regexes  готовые regex-паттерны (используются как есть)
     * @param array<string> $globs    glob-паттерны, конвертируются в regex:
     *                                  `**` -> `.*`, `*` -> `[^/]*`, `?` -> `[^/]`
     * @return void
     */
    public static function exclude(array $regexes = [], array $globs = []): void
    {
        foreach ($regexes as $regex) {
            self::$exclusions[] = self::normalizeRegex($regex);
        }

        foreach ($globs as $glob) {
            self::$exclusions[] = self::globToRegex($glob);
        }
    }

    /**
     * Приводит передаваемый пользователем паттерн к виду, пригодному для preg_match().
     *
     * - паттерн без разделителей (`/storage/.*`) оборачивается в `~...~`
     * - паттерн с разделителями (`#/storage/.*#i`) используется как есть
     *
     * @param string $pattern
     * @return string
     */
    private static function normalizeRegex(string $pattern): string
    {
        // паттерн уже с разделителями вида `DEL(.*)DEL[modifiers]`? тогда как есть
        if (\preg_match('~^([^a-zA-Z0-9\\\\\s])(.*)\1[imsxADSUXJu]*$~s', $pattern) === 1) {
            return $pattern;
        }

        // иначе — паттерн без разделителей: оборачиваем в `~...~`
        return '~' . $pattern . '~';
    }

    /**
     * Конвертирует glob-паттерн в regex.
     *
     * - `**` -> `.*` (любые символы, включая `/`)
     * - `*`  -> `[^/]*` (любые символы, кроме `/`)
     * - `?`  -> `[^/]` (один символ, кроме `/`)
     * - всё остальное экранируется через preg_quote()
     *
     * @param string $glob
     * @return string
     */
    private static function globToRegex(string $glob): string
    {
        $regex = '';
        $length = \strlen($glob);

        for ($i = 0; $i < $length; $i++) {
            $char = $glob[$i];

            // `**` -> `.*`
            if ($char === '*' && ($glob[$i + 1] ?? null) === '*') {
                $regex .= '.*';
                $i++;
                continue;
            }

            $regex .= match ($char) {
                '*' => '[^/]*',
                '?' => '[^/]',
                default => \preg_quote($char, '~'),
            };
        }

        return '~^' . $regex . '$~';
    }

    /**
     * Добавляет хэндлер-интанс по имени класса в массив предопределенных до роутига инстансов, что
     * позволяет инстанциировать обработчики роутов заранее.
     *
     * Имена должны передаваться с FQDN
     *
     * @param string $name
     * @param object|callable $class
     * @return void
     */
    public static function addHandler(string $name, object|callable $class):void
    {
        self::handlerResolver();
        self::$instances->register($name, $class);
    }

    /**
     * Добавляет хэндлер-инстанс по имени класса в массив посредников.
     * Это позволяет инстанциировать обработчик посредника заранее.
     *
     * @param string $name
     * @param object|callable $class
     * @return void
     */
    public static function addHandlerMiddleware(string $name, object|callable $class):void
    {
        self::middlewareResolver();
        self::$instances_middlewares->register($name, $class);
    }

    /**
     * Регистрирует правило маршрута: имя роута (если задано) + запись в $rules.
     *
     * Внимание: backtrace места регистрации собирается только если включена опция
     * OPTION_DEBUG_BACKTRACE (по умолчанию TRUE). При выключенной опции в
     * `rule['backtrace']` пишется заглушка BACKTRACE_DISABLED_MESSAGE.
     *
     * @param string $httpMethod
     * @param string $route
     * @param mixed $handler
     * @param string|null $name
     * @return void
     */
    private static function registerRule(string $httpMethod, string $route, mixed $handler, ?string $name): void
    {
        self::assertHandlerAllowed($route, $handler);

        if ($name !== null) {
            self::$route_names[$name] = self::$current_prefix . $route;
            self::$route_builder = null;
        }

        $key = self::getInternalRuleKey($httpMethod, $handler, $route);

        self::$rules[$key] = [
            'httpMethod'    =>  $httpMethod,
            'route'         =>  self::$current_prefix . $route,
            'handler'       =>  $handler,
            'namespace'     =>  self::$current_namespace,
            'name'          =>  $name,
            'middlewares'   =>  [
                    'before'    =>  clone self::$stack_middlewares_before,
                    'after'     =>  clone self::$stack_middlewares_after
                ],
            // frame[0] — вызов registerRule(), frame[1] — вызов публичного метода,
            // из которого зарегистрирован роут
            'backtrace'     =>  self::$option_debug_backtrace_enable
                                ? debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]
                                : ['file' => self::BACKTRACE_DISABLED_MESSAGE, 'line' => 0]
        ];
    }

    /**
     * Проверяет, допустим ли пустой обработчик (null / [] / '').
     *
     * Пустые обработчики разрешены только при OPTION_ALLOW_EMPTY_HANDLERS = true:
     * маршрут регистрируется, но при dispatch() обработчик не вызывается
     * (middleware при этом выполняются как обычно).
     *
     * @param string $route
     * @param mixed $handler
     * @return void
     * @throws AppRouterHandlerError
     */
    private static function assertHandlerAllowed(string $route, mixed $handler): void
    {
        if (empty($handler) && !self::$option_allow_empty_handlers) {
            throw new AppRouterHandlerError(
                "Handler for route '{$route}' is empty; set OPTION_ALLOW_EMPTY_HANDLERS to TRUE to allow it",
                500,
                self::exceptionContext()
            );
        }
    }

    public static function get(string $route, mixed $handler, ?string $name = null): void
    {
        self::registerRule('GET', $route, $handler, $name);
    }

    public static function post(string $route, mixed $handler, ?string $name = null): void
    {
        self::registerRule('POST', $route, $handler, $name);
    }

    public static function put(string $route, mixed $handler, ?string $name = null): void
    {
        self::registerRule('PUT', $route, $handler, $name);
    }

    public static function patch(string $route, mixed $handler, ?string $name = null): void
    {
        self::registerRule('PATCH', $route, $handler, $name);
    }

    public static function delete(string $route, mixed $handler, ?string $name = null): void
    {
        self::registerRule('DELETE', $route, $handler, $name);
    }

    public static function head(string $route, mixed $handler, ?string $name = null): void
    {
        self::registerRule('HEAD', $route, $handler, $name);
    }

    public static function options(string $route, mixed $handler, ?string $name = null): void
    {
        self::registerRule('OPTIONS', $route, $handler, $name);
    }

    public static function any(string $route, mixed $handler, ?string $name = null): void
    {
        // проверяем до цикла, чтобы при ошибке не осталось частично зарегистрированных имён
        self::assertHandlerAllowed($route, $handler);

        foreach (self::ALL_HTTP_METHODS as $method) {
            if (!is_null($name)) {
                self::$route_names["{$method}.{$name}"] = self::$current_prefix . $route;
            }

            self::registerRule($method, $route, $handler, $name);
        }
    }

    public static function addRoute($httpMethod, string $route, mixed $handler, ?string $name = null): void
    {
        foreach ((array)$httpMethod as $method) {
            self::registerRule($method, $route, $handler, $name);
        }
    }

    /**
     * Создаёт группу роутов с общим префиксом, namespace и middleware.
     *
     * @param string $prefix
     * @param string $namespace
     * @param mixed $before
     * @param mixed $after
     * @param callable|null $callback
     * @param array $alias ЗАРЕЗЕРВИРОВАНО: алиасы уровня группы (в будущем). Сейчас не используется;
     *                     глобальные алиасы задаются через AppRouter::addAlias().
     * @return bool
     */
    public static function group(string $prefix = '', string $namespace = '', $before = null, $after = null, ?callable $callback = null, array $alias = []):bool
    {
        // $alias зарезервирован под будущий механизм алиасов для группы; см. docblock выше.

        if (empty($callback) && !self::$option_allow_empty_groups) {
            return false;
        }

        $_setPrefix = !empty($prefix);
        $_setNamespace = !empty($namespace);

        if ($_setPrefix) {
            self::$stack_prefix->push($prefix);
            self::$current_prefix = self::$stack_prefix->implode();
        }

        if ($_setNamespace) {
            self::$stack_namespace->push($namespace);
            self::$current_namespace = self::$stack_namespace->implode('\\');
        }

        $group_have_before_middleware = false;
        if (!is_null($before)) {
            self::$stack_middlewares_before->push($before);
            $group_have_before_middleware = true;
        }

        $group_have_after_middleware = false;
        if (!is_null($after)) {
            self::$stack_middlewares_after->push($after);
            $group_have_after_middleware = true;
        }

        try {
            if (is_callable($callback)) {
                $callback();
            }
        } finally {
            // стеки восстанавливаются в любом случае, даже если коллбэк группы бросил исключение;
            // само исключение при этом уходит дальше по иерархии
            if ($group_have_before_middleware) {
                self::$stack_middlewares_before->pop();
            }

            if ($group_have_after_middleware) {
                self::$stack_middlewares_after->pop();
            }

            if ($_setNamespace) {
                self::$stack_namespace->pop();
                self::$current_namespace = self::$stack_namespace->implode('\\');
            }

            if ($_setPrefix) {
                self::$stack_prefix->pop();
                self::$current_prefix = self::$stack_prefix->implode();
            }
        }

        return true;
    }


    /**
     * Генерация URI по имени маршрута (legacy-режим, прежнее поведение getRouter()).
     */
    public static function getRouter(string $name = '', array $parts = []): array|string
    {
        return self::buildRouter('legacy', $name, $parts);
    }

    /**
     * Генерация URI по имени маршрута (структурный режим по распарсенным маршрутам).
     */
    public static function makeRouter(string $name = '', array $parts = []): array|string
    {
        return self::buildRouter('modern', $name, $parts);
    }

    private static function buildRouter(string $kind, string $name, array $parts): array|string
    {
        $builder = self::routeBuilder();

        if ($name === '*') {
            $set = [];

            foreach (array_keys(self::$route_names) as $routeName) {
                $result = $kind === 'modern'
                    ? $builder->build($routeName, $parts)
                    : $builder->getLegacy($routeName, $parts);

                self::logGeneratedUri($routeName, $result);
                $set[$routeName] = $result->path;
            }

            return $set;
        }

        $result = $kind === 'modern'
            ? $builder->build($name, $parts)
            : $builder->getLegacy($name, $parts);

        self::logGeneratedUri($name, $result);

        return $result->path;
    }

    private static function routeBuilder(): RouteBuilder
    {
        if (self::$route_builder === null) {
            self::$route_builder = new RouteBuilder(
                self::$route_names,
                self::$routes_parsed,
                self::$stack_aliases,
                self::$option_use_aliases,
                self::$option_getroute_throw_on_error,
                self::$option_getroute_default_value,
                self::$option_getroute_trailing_slash
            );
        }

        return self::$route_builder;
    }

    private static function logGeneratedUri(string $name, GeneratedUri $result): void
    {
        if ($result->unmatchedSubstitutions === [] && $result->missingParameters === []) {
            return;
        }

        if (!isset(self::$logger)) {
            return;
        }

        $context = ['route' => $name];

        if ($result->unmatchedSubstitutions !== []) {
            $context['unmatched'] = array_keys($result->unmatchedSubstitutions);
        }

        if ($result->missingParameters !== []) {
            $context['missing'] = $result->missingParameters;
        }

        self::$logger->debug("Route URI generation for '{$name}'", $context);
    }


    public static function getRoutersNames(): array
    {
        return self::$route_names;
    }

    public static function dispatch()
    {
        // Результат прошлого dispatch() не должен "просвечивать" через getRoutingInfo(),
        // если текущий запрос не дошёл до диспетчера (например, исключён из роутинга).
        self::$routeInfo = null;
        self::$routeRule = [];

        // Если включена опция — схлопываем последовательности `/` в URI до одного слэша
        // (например `tavern//add` -> `tavern/add`), чтобы такие пути отлавливались роутером.
        if (self::$option_collapse_slashes) {
            self::$uri = preg_replace('~/{2,}~', '/', self::$uri);
        }

        // Если URI попадает под какой-либо паттерн исключения — тихо выходим,
        // НЕ бросая исключений. Такие запросы обрабатываются веб-сервером.
        foreach (self::$exclusions as $pattern) {
            if (preg_match($pattern, self::$uri)) {
                return;
            }
        }

        self::$dispatcher = \Arris\AppRouter\FastRoute\FastRoute::recommendedSettings(function (ConfigureRoutes $r){
            foreach (self::$rules as $rule) {
                $handler
                    = (is_string($rule['handler']) && !empty($rule['namespace']))
                    ? "{$rule['namespace']}\\{$rule['handler']}"
                    : $rule['handler'];

                if (self::$option_use_aliases) {
                    $route = str_contains($rule['route'], '{') ? self::applyAliases($rule['route']) : $rule['route'];
                } else {
                    $route = $rule['route'];
                }

                $r->addRoute($rule['httpMethod'], $route, $handler, $rule);
            }
        });

        // Fetch method and URI from somewhere
        self::$routeInfo = $routeInfo = (self::$dispatcher->dispatcher())->dispatch(self::$httpMethod, self::$uri);

        // несмотря на то, что $routeInfo - Arris\AppRouter\FastRoute\Dispatcher\Result\Matched - доступ по [N] возможен, поскольку
        // класс реализует метод ArrayAccess
        //
        $state = $routeInfo[0]; // тут ВСЕГДА что-то есть
        $handler = $routeInfo[1] ?? [];
        $method_parameters = $routeInfo[2] ?? [];

        // dispatch errors
        if ($state === Dispatcher::NOT_FOUND) {
            throw new AppRouterNotFoundException("URL not found", 404, self::exceptionContext([
                'backtrace' =>  debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]
            ]));
        }

        if ($state === Dispatcher::METHOD_NOT_ALLOWED) {
            throw new AppRouterMethodNotAllowedException(sprintf("Method %s not allowed for URI %s", self::$httpMethod, self::$uri), 405, self::exceptionContext());
        }

        // Route Rule доступен только для Matched-роутов - 3=extra parameters - он всегда есть и не пустой
        self::$routeRule = $rule = $routeInfo[3];

        /**
         * Посредники ПЕРЕД - они будут вызваны даже если реальный обработчик с ошибкой или неправильный.
         *
         * Если делать иначе - то идет большая избыточность кода - нужно сначала валидировать хэндлер без вызова, а потом
         * только вызвать.
         *
         * @var Stack $middlewares_before
         */
        $middlewares_before = $rule['middlewares']['before'] ?? null;

        if (!is_null($middlewares_before) && !$middlewares_before->isEmpty()) {
            $middlewares_before = $middlewares_before->reverse(); // инвертируем массив before-middlewares (иначе порядок будет неверный)

            do {
                $middleware_handler = $middlewares_before->pop();

                if (!is_null($middleware_handler)) {
                    $before = self::compileHandlerMiddleware($middleware_handler);
                    if (is_callable($before)) {
                        call_user_func_array($before, [ self::$uri, self::$routeInfo ] );
                    }

                    unset($before);
                }
            } while (!$middlewares_before->isEmpty());
        }

        // На стадии компиляции хэндлера происходит инстанциирование.
        // По-хорошему, надо это разделить - на компиляцию, проверку и инстанциирование

        $actor = self::compileHandler($handler);

        // Handler пустой или некорректный
        if (empty($handler) && !self::$option_allow_empty_handlers) {
            throw new AppRouterHandlerError("Handler not found or empty", 500, self::exceptionContext());
        }

        // c PHP8 поведение можно поменять?
        // self::$uri, self::$routeInfo как именованные параметры и первым параметром собственно $method_parameters
        // или вообще передавать в конструктор параметрами три экземпляра:
        // - Route_Params (implements ArrayAccess)
        // - Request (HTTP) (implements ArrayAccess)
        // - Response (HTTP) (implements ArrayAccess)
        // это нам даст ОО-подход к $_REQUEST итд.
        if (!empty($actor)) {
            call_user_func_array($actor, $method_parameters); // @todo: invoke actor
        }

        /**
         * Посредники ПОСЛЕ
         *
         * @var Stack $middlewares_after
         */
        $middlewares_after = $rule['middlewares']['after'] ?? null;

        if (!is_null($middlewares_after) && !$middlewares_after->isEmpty()) {
            do {
                $middleware_handler = $middlewares_after->pop();

                if (!is_null($middleware_handler)) {
                    $after = self::compileHandlerMiddleware($middleware_handler);
                    if (is_callable($after)) {
                        call_user_func_array($after, [ self::$uri, self::$routeInfo ] );
                    }

                    unset($after);
                }
            } while (!$middlewares_after->isEmpty());
        }

        unset($state, $rules, $rules_key, $rule);
    }

    /**
     * @inheritDoc
     *
     * @return Dispatcher\Result\ResultInterface|null null, если dispatch() не выполнялся
     *         или запрос был исключён из роутинга через exclude()
     */
    public static function getRoutingInfo(): ?Dispatcher\Result\ResultInterface
    {
        return self::$routeInfo;
    }

    /**
     * DEBUG: Возвращает список объявленных роутов: [ 'method: handler' => [ handler, namespace, extra params ]
     *
     * @return array
     */
    public static function getRoutingRules(): array
    {
        return self::$rules;
    }

    /**
     * Контекст исключения: текущий запрос, результат маршрутизации и правило.
     *
     * @param array|null $rule переопределить текущее правило (по умолчанию self::$routeRule)
     * @return array
     */
    private static function exceptionContext(?array $rule = null): array
    {
        return [
            'request'   =>  self::$httpMethod . ' ' . self::$uri,
            'uri'       =>  self::$uri,
            'method'    =>  self::$httpMethod,
            'info'      =>  self::$routeInfo,
            'rule'      =>  $rule ?? self::$routeRule,
        ];
    }

    /**
     * Контекст для PSR-3 логов: URI и HTTP-метод текущего запроса + произвольные поля.
     *
     * @param array $extra
     * @return array
     */
    private static function loggerContext(array $extra = []): array
    {
        return $extra + [
            'uri'       =>  self::$uri,
            'method'    =>  self::$httpMethod,
        ];
    }

    /**
     * Генерирует имя внутреннего ключа для массива именованных роутов
     * на основе метода и хэндлера:
     *
     * - Замыкание (Closure(LineStart-LineEnd)=аргумент1:аргумент2:аргумент3 или [таймштамп] Closure(<md5(1, 4096)>)=.
     * - Метод класса, переданный строкой
     * - Метод класса, переданный массивом [ класс, метод ]
     * - функция
     *
     * @param string $httpMethod
     * @param $handler
     * @param string $route
     * @param bool $append_namespace
     * @param string $force_use_namespace -- если не пусто - будет использован этот неймспейс вместо `self::$current_namespace`. Зачем?
     * Дело в том, что на этапе диспетчера current_namespace уже может быть пустым, а не тем, что соответствует роуту. Поэтому внутреннее имя будет вычислено неверно.
     * Поэтому будем передавать в `force_use_namespace` нэймспейс, который идет в $rule['namespace']
     * @return string
     */
    private static function getInternalRuleKey(string $httpMethod, $handler, string $route, bool $append_namespace = true, string $force_use_namespace = ''): string
    {
        $namespace = '';
        if ($append_namespace && self::$current_namespace !== '') {
            $namespace = self::$current_namespace . '\\';
        }

        if (!empty($force_use_namespace)) {
            $namespace = rtrim($force_use_namespace, '\\') . '\\';
        }

        if ($handler instanceof \Closure) {
            $internal_name = Helper::getClosureInternalName($handler);
        } elseif (is_array($handler)) {

            // Хэндлер может быть массивом, но пустым. Вообще, это ошибка, поэтому генерим имя на основе md5 роута и метода.
            $class = $handler[0] ?? md5($httpMethod . ':' . self::$current_prefix . $route);
            $method = $handler[1] ?? '__invoke';

            $internal_name = "{$namespace}{$class}@{$method}";
        } elseif (is_string($handler)) {
            $internal_name = "{$namespace}{$handler}";
        } elseif (is_null($handler)) {
            // пустой хендлер (null) — допустим при OPTION_ALLOW_EMPTY_HANDLERS,
            // ключ строим без участия хендлера
            return md5($httpMethod . ':' . self::$current_prefix . $route);
        } else {
            // function by name
            $internal_name = $handler;
        }
        $r = self::$current_prefix . $route;

        return "{$httpMethod} {$r} {$internal_name}";
    }

    /**
     * Резолвер обычных хендлеров (remember: false) и его реестр предрегистрации.
     *
     * @return CallbackResolver
     */
    private static function handlerResolver(): CallbackResolver
    {
        if (self::$handler_resolver === null) {
            self::$instances ??= new InstanceRegistry();
            self::$handler_resolver = new CallbackResolver(self::$instances, remember: false);
        }

        return self::$handler_resolver;
    }

    /**
     * Резолвер middleware (remember: true) и его реестр (предрегистрация + memoize).
     *
     * @return CallbackResolver
     */
    private static function middlewareResolver(): CallbackResolver
    {
        if (self::$middleware_resolver === null) {
            self::$instances_middlewares ??= new InstanceRegistry();
            self::$middleware_resolver = new CallbackResolver(self::$instances_middlewares, remember: true);
        }

        return self::$middleware_resolver;
    }

    /**
     * Превращает исключение CallbackResolver в AppRouterHandlerError с роут-контекстом и логом.
     *
     * @param CallbackException $e
     * @return AppRouterHandlerError
     */
    private static function wrapCallbackException(CallbackException $e): AppRouterHandlerError
    {
        $context = [];

        if ($e instanceof CallbackInvalidException || $e instanceof CallbackNotFoundException) {
            $context['reason'] = $e->reason;

            if ($e->class !== null) {
                $context['class'] = $e->class;
            }
            if ($e->method !== null) {
                $context['method'] = $e->method;
            }
            if ($e->function !== null) {
                $context['handler'] = $e->function;
            }
        }

        self::$logger->error($e->getMessage(), self::loggerContext($context));

        return new AppRouterHandlerError($e->getMessage(), 500, self::exceptionContext());
    }

    /**
     * @param mixed $handler
     *
     * @return array|\Closure|string
     */
    private static function compileHandlerMiddleware(mixed $handler): array|\Closure|string
    {
        if (empty($handler)) {
            return [];
        }

        try {
            return self::middlewareResolver()->resolve($handler);
        } catch (CallbackException $e) {
            throw self::wrapCallbackException($e);
        }
    }

    /**
     * Компилирует хэндлер (Closure, функция, 'Class@method', 'Class::method',
     * [Class, method], [Class]) в готовый callable через CallbackResolver.
     *
     * @param mixed $handler
     * @return array|\Closure|string
     * @throws AppRouterHandlerError
     */
    private static function compileHandler(mixed $handler): array|\Closure|string
    {
        if (empty($handler)) {
            return [];
        }

        try {
            return self::handlerResolver()->resolve($handler);
        } catch (CallbackException $e) {
            throw self::wrapCallbackException($e);
        }
    }

    /**
     * Experimental - use only if str_contains('{')
     *
     * @param $route
     * @return array|string|string[]|null
     */
    private static function applyAliases($route): array|string|null
    {
        return preg_replace_callback('/\{(\w+)\}/', function($matches) {
            $paramName = $matches[1];
            if (isset(self::$stack_aliases[$paramName])) {
                return '{' . $paramName . ':' . self::$stack_aliases[$paramName] . '}';
            }
            return $matches[0]; // Если алиас не найден, оставляем как есть
        }, $route);
    }

    /**
     * @inheritDoc
     */
    public static function addAlias(array|string $name, ?string $regexp = null): void
    {
        if (is_array($name)) {
            foreach ($name as $_name => $_regexp) {
                self::addAlias($_name, $_regexp);
            }
        } elseif (!is_null($regexp)) {
            self::$stack_aliases[$name] = $regexp;
        }

        // Алиасы влияют на распарсенные маршруты (регексы плейсхолдеров)
        self::$routes_parsed = [];
        self::$route_builder = null;
    }

    /**
     * @inheritDoc
     */
    public static function getAliases():array
    {
        return self::$stack_aliases;
    }

}

# -eof- #