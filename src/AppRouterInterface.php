<?php

namespace Arris;

use Psr\Log\LoggerInterface;

interface AppRouterInterface
{
    /**
     * Конструктор, инициализирующий статик класс
     *
     * @param LoggerInterface|null $logger
     * @param string $namespace
     * @param string $prefix
     * @param bool $allowEmptyGroups
     * @param bool $allowEmptyHandlers
     * @param array|null $customDataSource
     */
    public function __construct(
        ?LoggerInterface $logger = null,
        string $namespace = '',
        string $prefix = '',
        bool $allowEmptyGroups = false,
        bool $allowEmptyHandlers = false,
        ?array $customDataSource = null,
    );

    /**
     * Инициализирует статик-класс
     *
     * @param LoggerInterface|null $logger
     *
     * @param string $namespace
     * @param string $prefix
     * @param bool $allowEmptyGroups
     * @param bool $allowEmptyHandlers
     * @param bool $useAliases
     * @param array|null $customDataSource - источник данных запроса (эмулятор $_SERVER);
     *     ключи массива соответствуют $_SERVER: REQUEST_URI, REQUEST_METHOD;
     *     null - используется $_SERVER
     */
    public static function init(
        ?LoggerInterface $logger = null,
        string $namespace = '',
        string $prefix = '',
        bool $allowEmptyGroups = false,
        bool $allowEmptyHandlers = false,
        bool $useAliases = false,
        ?array $customDataSource = null
    );

    /**
     * Устанавливает кастомные опции:
     * - allowEmptyGroups - разрешить ли пустые группы? (НЕТ)
     * - allowEmptyHandlers - разрешить ли пустые хэндлеры (НЕТ)
     * - getRouterDefaultValue - роут по-умолчанию, если имя не найдено (/)
     * - collapseDoubleSlashes - схлопывать ли // в URI (НЕТ)
     * - useAliases - использовать ли алиасы параметров (НЕТ)
     * - debugBacktrace - собирать ли backtrace при регистрации роутов (ДА);
     *   при выключении в `rule['backtrace']` пишется AppRouter::BACKTRACE_DISABLED_MESSAGE
     * - getRouterThrowOnError - бросать ли исключение при ошибках генерации URI
     *   в getRouter()/makeRouter() (НЕТ: мягкий режим с плейсхолдерами)
     * - getRouterTrailingSlash - политика оконечного слэша: as_is (default), always, never
     *
     * @param string $name
     * @param null $value
     * @return void
     */
    public static function setOption(string $name, $value = null): void;

    /**
     * Устанавливает namespace по умолчанию (дублируется в опциях init() )
     *
     * @param string $namespace
     * @return void
     */
    public static function setDefaultNamespace(string $namespace = ''):void;

    /**
     * Задаёт паттерны-исключения: URI, попадающие под любой из них, полностью
     * игнорируются роутером при dispatch() — тихий выход без исключений.
     *
     * @param array<string> $regexes готовые regex-паттерны
     * @param array<string> $globs   glob-паттерны (конвертируются в regex)
     * @return void
     */
    public static function exclude(array $regexes = [], array $globs = []): void;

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
    public static function addHandler(string $name, object|callable $class):void;

    /**
     * Добавляет хэндлер-инстанс по имени класса в массив посредников.
     * Это позволяет инстанциировать обработчик посредника заранее.
     *
     * @param string $name
     * @param object|callable $class
     * @return void
     */
    public static function addHandlerMiddleware(string $name, object|callable $class):void;

    /**
     * Helper method GET
     *
     * @param string $route
     * @param mixed $handler
     * @param string|null $name - route internal name
     * @return void
     */
    public static function get(string $route, mixed $handler, ?string $name = null): void;

    /**
     * Helper method POST
     *
     * @param string $route
     * @param mixed $handler
     * @param string|null $name
     * @return void
     */
    public static function post(string $route, mixed $handler, ?string $name = null): void;

    /**
     * Helper method PUT
     *
     * @param string $route
     * @param mixed $handler
     * @param string|null $name
     * @return void
     */
    public static function put(string $route, mixed $handler, ?string $name = null): void;

    /**
     * Helper method PATCH
     *
     * @param string $route
     * @param mixed $handler
     * @param string|null $name
     * @return void
     */
    public static function patch(string $route, mixed $handler, ?string $name = null): void;

    /**
     * Helper method DELETE
     *
     * @param string $route
     * @param mixed $handler
     * @param string|null $name
     * @return void
     */
    public static function delete(string $route, mixed $handler, ?string $name = null): void;

    /**
     * Helper method HEAD
     *
     * @param string $route
     * @param mixed $handler
     * @param string|null $name
     * @return void
     */
    public static function head(string $route, mixed $handler, ?string $name = null): void;

    /**
     * Helper method OPTIONS
     *
     * @param string $route
     * @param mixed $handler
     * @param string|null $name
     * @return void
     */
    public static function options(string $route, mixed $handler, ?string $name = null): void;

    /**
     * Устанавливает роут для ВСЕХ методов
     *
     * @param string $route
     * @param mixed $handler
     * @param string|null $name
     * @return void
     */
    public static function any(string $route, mixed $handler, ?string $name = null): void;

    /**
     * Add route method
     * Добавляет роут с прямым указанием метода
     *
     * @param string|string[] $httpMethod
     * @param string $route
     * @param mixed $handler
     * @param string|null $name
     */
    public static function addRoute($httpMethod, string $route, mixed $handler, ?string $name = null);

    /**
     * Create routing group with options
     * Создает группу роутов
     *
     * @param string $prefix - prefix (URL prefix)
     * @param string $namespace - namespace
     * @param null $before - before (middleware handler)
     * @param null $after - after (middleware handler)
     * @param callable|null $callback inline callback function with group definition
     * @param array $alias ЗАРЕЗЕРВИРОВАНО: алиасы уровня группы (в будущем). Сейчас не используется;
     *                     глобальные алиасы задаются через AppRouter::addAlias().
     * @return bool
     */
    public static function group(string $prefix = '', string $namespace = '', $before = null, $after = null, ?callable $callback = null, array $alias = []): bool;

    /**
     * Dispatch routing
     *
     * @throws \Exception
     */
    public static function dispatch();

    /**
     * Возвращает информацию о роуте по имени
     *
     * @param string $name - имя роута
     * @param array $parts - массив замен именованных групп на параметры
     * @return string|array
     */
    public static function getRouter(string $name = '', array $parts = []): array|string;

    /**
     * Генерация URI по имени маршрута структурным генератором (по распарсенным маршрутам).
     *
     * @param string $name - имя роута
     * @param array $parts - массив замен именованных групп на параметры
     * @return string|array
     */
    public static function makeRouter(string $name = '', array $parts = []): array|string;

    /**
     * Возвращает информацию о текущем роутинге
     *
     * @return \Arris\AppRouter\FastRoute\Dispatcher\Result\ResultInterface|null
     */
    public static function getRoutingInfo();

    /**
     * @return array
     */
    public static function getRoutersNames(): array;

    /**
     * Возвращает список объявленных роутов: [ 'method route' => [ handler, namespace, name ]
     *
     * @return array
     */
    public static function getRoutingRules(): array;

    /**
     * Experimental - addAlias
     *
     * @param array|string $name
     * @param string|null $regexp
     * @return void
     */
    public static function addAlias(array|string $name, ?string $regexp = null): void;

    /**
     * Experimental: возвращает список алиасов
     *
     * @return array
     */
    public static function getAliases():array;

}