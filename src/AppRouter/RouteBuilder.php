<?php

namespace Arris\AppRouter;

use Arris\AppRouter\FastRoute\RouteParser\Std;
use Arris\Exceptions\AppRouterUriGenerationException;

/**
 * Генерация URI по имени маршрута.
 *
 * Два режима:
 * - getLegacy() — прежний regex-подход AppRouter::getRouter() (BC);
 * - build() — структурная генерация по распарсенным маршрутам FastRoute
 *   (корректно обрабатывает вложенные/опциональные группы и валидирует значения).
 *
 * При строгом режиме (OPTION_GETROUTER_THROW_ON_ERROR = true) вместо мягкой
 * подстановки/плейсхолдера бросается AppRouterUriGenerationException с контекстом.
 */
final class RouteBuilder
{
    private array $routeNames;

    /** @var array<string, array> кэш распарсенных маршрутов (ссылка на AppRouter::$routes_parsed) */
    private array $routesParsed;

    private array $aliases;

    private bool $useAliases;

    private bool $throwOnError;

    private string $defaultRoute;

    private string $trailingSlashPolicy;

    /**
     * @param array<string, string> $routeNames
     * @param array<string, array> $routesParsed
     * @param array<string, string> $aliases
     */
    public function __construct(
        array $routeNames,
        array &$routesParsed,
        array $aliases,
        bool $useAliases,
        bool $throwOnError,
        string $defaultRoute,
        string $trailingSlashPolicy = 'as_is'
    ) {
        $this->routeNames = $routeNames;
        $this->routesParsed = &$routesParsed;
        $this->aliases = $aliases;
        $this->useAliases = $useAliases;
        $this->throwOnError = $throwOnError;
        $this->defaultRoute = $defaultRoute;
        $this->trailingSlashPolicy = $trailingSlashPolicy;
    }

    /**
     * Прежний regex-подход AppRouter::getRouter().
     */
    public function getLegacy(string $name = '', array $parts = []): GeneratedUri
    {
        if ($name === '') {
            return new GeneratedUri($this->defaultRoute);
        }

        if (!array_key_exists($name, $this->routeNames)) {
            if ($this->throwOnError) {
                throw $this->unknownRouteException($name);
            }

            return new GeneratedUri($this->defaultRoute);
        }

        $route = $this->routeNames[$name];
        $effectiveRoute = $this->applyAliases($route);

        if ($this->throwOnError) {
            $this->assertLegacyRouteGeneratable($name, $effectiveRoute, $parts);
        }

        $resultRoute = $route;

        if (!empty($parts)) {
            $resultRoute = preg_replace_callback(
                '~\[?\{([a-zA-Z_][a-zA-Z0-9_-]*)(?::[^}]*)?\}\]?~',
                static function (array $matches) use ($parts): string {
                    return array_key_exists($matches[1], $parts) ? (string)$parts[$matches[1]] : $matches[0];
                },
                $resultRoute
            );
        }

        // Legacy-поведение getRouter(): оконечный необязательный слэш делаем
        // обязательным, затем отрезаем оставшиеся опциональные группы.
        $resultRoute = preg_replace('/\[\/]$/', '/', $resultRoute);
        $resultRoute = preg_replace('/\[.+\]$/', '', $resultRoute);

        $routePlaceholders = $this->placeholderNames($route);
        $unmatched = array_diff_key($parts, $routePlaceholders);
        $missing = array_keys($this->placeholderNames($resultRoute));

        return new GeneratedUri(
            $this->applyTrailingSlashPolicy($resultRoute),
            $unmatched,
            $missing
        );
    }

    /**
     * Структурная генерация по распарсенным маршрутам FastRoute.
     */
    public function build(string $name = '', array $parts = []): GeneratedUri
    {
        if ($name === '') {
            return new GeneratedUri($this->defaultRoute);
        }

        if (!array_key_exists($name, $this->routeNames)) {
            if ($this->throwOnError) {
                throw $this->unknownRouteException($name);
            }

            return new GeneratedUri($this->defaultRoute);
        }

        $route = $this->routeNames[$name];
        $effectiveRoute = $this->applyAliases($route);
        $variants = $this->parsedRoutes($effectiveRoute);

        $lastMissing = [];

        foreach ($variants as $variant) {
            $missing = $this->missingParameters($variant, $parts);

            if ($missing !== []) {
                $lastMissing = $missing;
                continue;
            }

            if ($this->throwOnError) {
                $this->validateParameters($name, $effectiveRoute, $variant, $parts);
            }

            [$path, $used] = $this->generatePath($variant, $parts);

            return new GeneratedUri(
                $this->applyTrailingSlashPolicy($path),
                array_diff_key($parts, $used)
            );
        }

        if ($this->throwOnError) {
            throw $this->missingParametersException($name, $effectiveRoute, $lastMissing, $parts);
        }

        // Мягкий режим: берём наименее специфичный вариант, отсутствующие
        // плейсхолдеры оставляем в пути, лишние параметры — в unmatched.
        // Для восстановления исходных плейсхолдеров (без alias-регексов) парсим
        // исходную строку маршрута.
        $rawVariants = $this->parsedRoutes($route);
        $variant = $rawVariants[count($rawVariants) - 1] ?? [];
        [$path, $used] = $this->generatePathLenient($variant, $parts);

        return new GeneratedUri(
            $this->applyTrailingSlashPolicy($path),
            array_diff_key($parts, $used),
            $this->missingParameters($variant, $parts)
        );
    }

    private function assertLegacyRouteGeneratable(string $name, string $effectiveRoute, array $parts): void
    {
        $variants = $this->parsedRoutes($effectiveRoute);
        $lastMissing = [];

        foreach ($variants as $variant) {
            $missing = $this->missingParameters($variant, $parts);

            if ($missing === []) {
                $this->validateParameters($name, $effectiveRoute, $variant, $parts);
                return;
            }

            $lastMissing = $missing;
        }

        throw $this->missingParametersException($name, $effectiveRoute, $lastMissing, $parts);
    }

    /**
     * @param array<int, mixed> $variant
     * @param array<string, mixed> $parts
     * @return list<string>
     */
    private function missingParameters(array $variant, array $parts): array
    {
        $missing = [];

        foreach ($variant as $part) {
            if (is_string($part)) {
                continue;
            }

            $parameterName = $part[0];

            if (!array_key_exists($parameterName, $parts)) {
                $missing[] = $parameterName;
            }
        }

        return $missing;
    }

    private function validateParameters(string $routeName, string $route, array $variant, array $parts): void
    {
        foreach ($variant as $part) {
            if (is_string($part)) {
                continue;
            }

            [$parameterName, $regex] = $part;
            $value = (string)$parts[$parameterName];

            if (preg_match('~^' . $regex . '$~u', $value) !== 1) {
                throw $this->invalidParameterException($routeName, $route, $parameterName, $value, $regex);
            }
        }
    }

    /**
     * @return array{0: string, 1: array<string, bool>}
     */
    private function generatePath(array $variant, array $parts): array
    {
        $path = '';
        $used = [];

        foreach ($variant as $part) {
            if (is_string($part)) {
                $path .= $part;
                continue;
            }

            [$parameterName] = $part;
            $path .= (string)$parts[$parameterName];
            $used[$parameterName] = true;
        }

        return [$path, $used];
    }

    /**
     * @return array{0: string, 1: array<string, bool>}
     */
    private function generatePathLenient(array $variant, array $parts): array
    {
        $path = '';
        $used = [];

        foreach ($variant as $part) {
            if (is_string($part)) {
                $path .= $part;
                continue;
            }

            [$parameterName, $regex] = $part;

            if (array_key_exists($parameterName, $parts)) {
                $path .= (string)$parts[$parameterName];
                $used[$parameterName] = true;
            } else {
                $path .= $regex === Std::DEFAULT_DISPATCH_REGEX
                    ? '{' . $parameterName . '}'
                    : '{' . $parameterName . ':' . $regex . '}';
            }
        }

        return [$path, $used];
    }

    /**
     * @return array<int, array> варианты маршрута (от более специфичного к менее специфичному)
     */
    private function parsedRoutes(string $effectiveRoute): array
    {
        if (!isset($this->routesParsed[$effectiveRoute])) {
            $parser = new Std();
            $this->routesParsed[$effectiveRoute] = array_reverse($parser->parse($effectiveRoute));
        }

        return $this->routesParsed[$effectiveRoute];
    }

    private function applyTrailingSlashPolicy(string $path): string
    {
        return match ($this->trailingSlashPolicy) {
            'always' => $path === '/' || str_ends_with($path, '/') ? $path : $path . '/',
            'never' => rtrim($path, '/') ?: '/',
            default => $path,
        };
    }

    private function applyAliases(string $route): string
    {
        if (!$this->useAliases || !str_contains($route, '{')) {
            return $route;
        }

        return preg_replace_callback('/\{(\w+)\}/', function (array $matches): string {
            $parameterName = $matches[1];

            return isset($this->aliases[$parameterName])
                ? '{' . $parameterName . ':' . $this->aliases[$parameterName] . '}'
                : $matches[0];
        }, $route);
    }

    /**
     * @return array<string, bool> имена плейсхолдеров, встречающихся в строке маршрута
     */
    private function placeholderNames(string $route): array
    {
        preg_match_all('~\{([a-zA-Z_][a-zA-Z0-9_-]*)(?::[^}]*)?\}~', $route, $matches);

        return array_fill_keys($matches[1], true);
    }

    private function unknownRouteException(string $name): AppRouterUriGenerationException
    {
        return new AppRouterUriGenerationException(
            "Route '{$name}' is not defined for URI generation",
            500,
            [
                'reason' => AppRouterUriGenerationException::REASON_UNKNOWN_ROUTE,
                'route_name' => $name,
            ]
        );
    }

    /**
     * @param list<string> $missing
     */
    private function missingParametersException(
        string $name,
        string $route,
        array $missing,
        array $parts
    ): AppRouterUriGenerationException {
        $missingList = implode(', ', $missing);

        return new AppRouterUriGenerationException(
            "Cannot generate URI for route '{$name}': missing parameters: {$missingList}",
            500,
            [
                'reason' => AppRouterUriGenerationException::REASON_MISSING_PARAMETERS,
                'route_name' => $name,
                'route' => $route,
                'missing' => $missing,
                'provided' => array_keys($parts),
            ]
        );
    }

    private function invalidParameterException(
        string $name,
        string $route,
        string $parameterName,
        string $value,
        string $regex
    ): AppRouterUriGenerationException {
        return new AppRouterUriGenerationException(
            "Parameter '{$parameterName}' for route '{$name}' does not match pattern '{$regex}'",
            500,
            [
                'reason' => AppRouterUriGenerationException::REASON_INVALID_PARAMETER,
                'route_name' => $name,
                'route' => $route,
                'parameter' => $parameterName,
                'value' => $value,
                'pattern' => $regex,
            ]
        );
    }
}
