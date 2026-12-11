<?php

namespace Arris\AppRouter;

use Closure;

class Helper implements AppRouterHelperInterface
{
    /**
     * WEB-таблица объявленных роутов.
     *
     * Внимание: для замыканий выводится место объявления из `rule['backtrace']`.
     * Оно доступно только при включённой опции AppRouter::OPTION_DEBUG_BACKTRACE;
     * если опция выключена, вместо file#line выводится BACKTRACE_DISABLED_MESSAGE.
     *
     * @param array $routingRules
     * @param bool $withMiddlewares
     * @param bool $withIcons
     * @param bool $withFooter
     * @return string
     */
    public static function dumpRoutingRulesWeb(array $routingRules, bool $withMiddlewares = true, bool $withIcons = false, bool $withFooter = false): string
    {
        $table = "<table border='1' cellpadding='5' cellspacing='0' width='100%' style='width:100%; border-collapse: collapse;'>";
        $table .= "<thead>";

        $table .= "<tr>
        <th style='font-size: small'>Method</th>
        <th>Route</th>
        <th>Handler</th>
        <th>Name</th>";

        if ($withMiddlewares) {
            $table .= "<th>Before Middlewares</th>
        <th>After Middlewares</th>";
        }

        $table .= "</tr></thead><tbody>";

        foreach ($routingRules as $route) {
            // HTTP Method + Route
            // $methodRoute = "{$route['httpMethod']} {$route['route']}"; // не используется: метод и роут выводятся отдельными колонками

            // Handler
            $handler = '';
            if (is_array($route['handler']) && count($route['handler']) === 2) {
                $class = is_object($route['handler'][0]) ? get_class($route['handler'][0]) : $route['handler'][0];
                $handler = self::escapeHtml($class) . '@' . self::escapeHtml($route['handler'][1]); // [ Class, method ]
            } elseif ($route['handler'] instanceof Closure) {
                $backtrace = $route['backtrace'] ?? [];

                if (($backtrace['file'] ?? '') === \Arris\AppRouter::BACKTRACE_DISABLED_MESSAGE) {
                    $handler = 'Closure at<br>' . self::escapeHtml(\Arris\AppRouter::BACKTRACE_DISABLED_MESSAGE);
                } else {
                    $handler = 'Closure at<br>' . self::escapeHtml($backtrace['file'] ?? '') . '#L=' . self::escapeHtml($backtrace['line'] ?? '');
                }
            } elseif (isset($route['handler']['__invoke'])) {
                $handler = 'Invokable Class'; // Class@
            } elseif (is_string($route['handler']) && !str_contains($route['handler'], '@') && !str_contains($route['handler'], '::')) {
                $handler = self::escapeHtml($route['handler']) . '()'; // function
            } elseif (is_string($route['handler']) && ( str_contains($route['handler'], '@') || str_contains($route['handler'], '::' ) )) {
                $handler = self::escapeHtml($route['handler']); // Class@method or Class::method
            }

            // Name
            $name = self::escapeHtml($route['name'] ?? '--');

            // Before Middlewares
            $beforeMiddlewaresStr = $withMiddlewares ? self::formatMiddlewares($route['middlewares']['before']) : '-';

            // After Middlewares
            $afterMiddlewaresStr = $withMiddlewares ? self::formatMiddlewares($route['middlewares']['after']) : '-';

            $colorStyle = self::getMethodColor($route['httpMethod']);
            $methodIcon = $withIcons ? self::getMethodIcon($route['httpMethod']) : "";

            $table .= "<tr style='{$colorStyle}'>
            <td>{$methodIcon}" . self::escapeHtml($route['httpMethod']) . "</td>
            <td>" . self::escapeHtml($route['route']) . "</td>
            <td>{$handler}</td>
            <td>{$name}</td>";

            if ($withMiddlewares) {
                $table .= "<td>{$beforeMiddlewaresStr}</td>
            <td>{$afterMiddlewaresStr}</td>";
            }
            $table .= "</tr>";
        }

        if ($withFooter) {
            $table .= "<tfoot><tr>
        <th style='font-size: small'>Method</th>
        <th>Route</th>
        <th>Handler</th>
        <th>Name</th>";

            if ($withMiddlewares) {
                $table .= "<th>Before Middlewares</th>
        <th>After Middlewares</th>";
            }

            $table .= "</tr></tfoot>";
        }

        $table .= "</tbody></table>";
        return $table;
    }

    /**
     * Стилизация строки для dumpRoutingRulesWeb
     *
     * @param string $method
     * @return string
     */
    private static function getMethodColor(string $method): string
    {
        return match(strtoupper($method)) {
            'GET'    => 'background: #E6F7FF; color: #003366;',
            'POST'   => 'background: #E8F5E9; color: #1B5E20;',
            'PUT',
            'PATCH'  => 'background: #FFF3E0; color: #E65100;', // Один стиль для PUT и PATCH
            'DELETE' => 'background: #FFEBEE; color: #C62828;',
            default  => 'background: #F5F5F5; color: #212121;'
        };
    }

    /**
     * Форматирует миддлвары в строку
     *
     * @param Stack|null $middlewares
     * @param string $separator
     * @param string $default
     * @return string
     */
    private static function formatMiddlewares(?Stack $middlewares = null, string $separator = '<br>', string $default = '-'):string
    {
        $result = [];
        if ($middlewares instanceof Stack) {
            foreach ($middlewares->toArray() as $middleware) {
                $formatted = self::formatMiddleware($middleware);

                if ($formatted !== null) {
                    // значения приходят из пользовательского кода — экранируем для WEB-вывода
                    $result[] = self::escapeHtml($formatted);
                }
            }
        }
        return implode($separator, $result) ?: $default;
    }

    /**
     * Нормализует один middleware в читаемую строку `Class@method` / `Closure` / имя функции.
     * Возвращает null, если значение не является поддерживаемой формой middleware.
     *
     * @param mixed $middleware
     * @return string|null
     */
    private static function formatMiddleware($middleware): ?string
    {
        // [ Class::class, 'method' ] или [ $instance, 'method' ] — массив может быть callable,
        // поэтому проверяем его ДО is_callable(), чтобы не дублировать запись как "Closure"
        if (is_array($middleware) && !empty($middleware)) {
            $class = is_object($middleware[0]) ? get_class($middleware[0]) : (string)$middleware[0];
            return $class . '@' . (string)($middleware[1] ?? '__invoke');
        }

        if ($middleware instanceof Closure) {
            return 'Closure';
        }

        if (is_string($middleware) && $middleware !== '') {
            return $middleware;
        }

        return null;
    }

    /**
     * Экранирует значение для вставки в HTML.
     *
     * @param mixed $value
     * @return string
     */
    private static function escapeHtml($value): string
    {
        return \htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Иконка для метода
     *
     * @param string $method
     * @return string
     */
    private static function getMethodIcon(string $method): string {
        $icons = [
            'GET'    => '🔵 ',
            'POST'   => '🟢 ',
            'DELETE' => '🔴 '
        ];
        return $icons[strtoupper($method)] ?? '';
    }

    public static function dumpRoutingRulesCLI(array $routingRules, bool $withMiddlewares = false):string
    {
        $output = "HTTP Method + Route\tHandler\tName\tBefore Middlewares\tAfter Middlewares\n";
        $output .= str_repeat("-", 150) . "\n";

        foreach ($routingRules as $route) {
            // HTTP Method + Route
            $methodRoute = "{$route['httpMethod']} {$route['route']}";

            // Handler
            $handler = '';
            if (is_array($route['handler']) && count($route['handler']) === 2) {
                $class = is_object($route['handler'][0]) ? get_class($route['handler'][0]) : $route['handler'][0];
                $handler = "{$class}@{$route['handler'][1]}";
            } elseif ($route['handler'] instanceof Closure) {
                $handler = 'Closure';
            } elseif (isset($route['handler']['__invoke'])) {
                $handler = 'Invokable Class';
            }

            // Name
            $name = $route['name'] ?? 'NULL';

            // Before Middlewares
            $beforeMiddlewares = [];
            if ($withMiddlewares) {
                $beforeMiddlewaresStack = $route['middlewares']['before']; /* @var Stack $beforeMiddlewaresStack */

                if ($beforeMiddlewaresStack instanceof Stack) {
                    foreach ($beforeMiddlewaresStack->toArray() as $middleware) {
                        $formatted = self::formatMiddleware($middleware);
                        if ($formatted !== null) {
                            $beforeMiddlewares[] = $formatted;
                        }
                    } // foreach
                } // if instanceOf
            } // if $withMiddlewares

            $beforeMiddlewaresStr = implode(', ', $beforeMiddlewares) ?: 'None';

            // After Middlewares
            $afterMiddlewares = [];
            if ($withMiddlewares) {
                $afterMiddlewaresStack = $route['middlewares']['after']; /* @var Stack $afterMiddlewaresStack */

                if ($afterMiddlewaresStack instanceof Stack) {
                    foreach ($afterMiddlewaresStack->toArray() as $middleware) {
                        $formatted = self::formatMiddleware($middleware);
                        if ($formatted !== null) {
                            $afterMiddlewares[] = $formatted;
                        }
                    } // foreach
                } // if instanceOf
            } // if $withMiddlewares

            $afterMiddlewaresStr = implode(', ', $afterMiddlewares) ?: 'None';

            $output .= sprintf("%-40s %-40s %-15s %-30s %-30s\n",
                $methodRoute,
                $handler,
                $name,
                $beforeMiddlewaresStr,
                $afterMiddlewaresStr
            );
        }

        return $output;
    }

    /**
     * Превращает дамп алиасов (массив `name => regexp`) в WEB-таблицу.
     *
     * @param array $aliases - AppRouter::getAliases()
     * @return string
     */
    public static function dumpAliasesWeb(array $aliases): string
    {
        $table = "<table border='1' cellpadding='5' cellspacing='0' width='100%' style='width:100%; border-collapse: collapse;'>";
        $table .= "<thead><tr>
            <th>Alias</th>
            <th>Regexp</th>
        </tr></thead><tbody>";

        foreach ($aliases as $name => $regexp) {
            $table .= "<tr>
                <td>" . self::escapeHtml($name) . "</td>
                <td><code>" . self::escapeHtml($regexp) . "</code></td>
            </tr>";
        }

        $table .= "</tbody></table>";
        return $table;
    }

    /**
     * Превращает дамп алиасов (массив `name => regexp`) в CLI-таблицу.
     *
     * @param array $aliases - AppRouter::getAliases()
     * @return string
     */
    public static function dumpAliasesCLI(array $aliases): string
    {
        if (empty($aliases)) {
            return "Aliases: none\n";
        }

        $output = "Alias\tRegexp\n";
        $output .= str_repeat("-", 50) . "\n";

        foreach ($aliases as $name => $regexp) {
            $output .= sprintf("%-20s %s\n", $name, $regexp);
        }

        return $output;
    }

    /**
     * Разбивает строку по разделителю, подставляя значения по умолчанию для пустых
     * и недостающих сегментов. Лишние сегменты НЕ отбрасываются.
     *
     * Примеры (default = [null, '__invoke']):
     * - 'Class@method' -> ['Class', 'method']
     * - 'Class@'       -> ['Class', '__invoke']
     * - 'Class'        -> ['Class', '__invoke']
     * - 'A@B@C'        -> ['A', 'B', 'C']
     *
     * @param string $income
     * @param array $default
     * @param string $separator
     * @return array
     */
    public static function explode($income, array $default = [ null, '__invoke' ], string $separator = '@'): array
    {
        $parts = \explode($separator, (string)$income);

        $result = [];
        foreach ($parts as $index => $part) {
            $result[] = empty($part) ? ($default[$index] ?? null) : $part;
        }

        // добиваем недостающие сегменты значениями по умолчанию
        $count = count($parts);
        for ($index = $count; $index < count($default); $index++) {
            $result[] = $default[$index];
        }

        return $result;
    }

    public static function getClosureInternalName($closure): string
    {
        try {
            $reflected = new \ReflectionFunction($closure);

            $arguments = [];
            foreach ($reflected->getParameters() as $parameter) {
                $arguments[] = $parameter->name;
            }
            foreach (array_keys($reflected->getStaticVariables()) as $name) {
                $arguments[] = $name;
            }

            // "Closure(start-end)=param1:param2:static1:static2"
            return 'Closure(' . $reflected->getStartLine() . '-' . $reflected->getEndLine() . ')=' . implode(':', $arguments);
        } catch (\ReflectionException $e) {
            // детерминированный fallback: одно и то же замыкание даёт одно и то же имя
            $seed = is_object($closure) ? spl_object_id($closure) : (string)$closure;

            return 'Closure(' . md5($seed) . ')=.';
        }
    }

}