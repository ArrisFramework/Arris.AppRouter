<?php

/**
 * Наглядное сравнение обратного роутинга:
 *   OLD — AppRouter::getRouter()  (legacy regex-движок)
 *   NEW — AppRouter::makeRouter() (структурный генератор по распарсенным маршрутам)
 *
 * Запуск в CLI: php test_routing_reverse.php
 * В браузере: открыть файл через веб-сервер (или php -S ... /test_routing_reverse.php)
 * Принудительно HTML из CLI: php test_routing_reverse.php --html
 */

use Arris\AppRouter;
use Arris\Exceptions\AppRouterUriGenerationException;

require_once __DIR__ . '/vendor/autoload.php';

$isHtml = (PHP_SAPI !== 'cli') || in_array('--html', $argv ?? [], true);

if ($isHtml) {
    if (PHP_SAPI !== 'cli') {
        header('Content-Type: text/html; charset=utf-8');
    }
} else {
    header('Content-Type: text/plain; charset=utf-8');
}

AppRouter::init(customDataSource: [
    'REQUEST_URI' => '/',
    'REQUEST_METHOD' => 'GET',
]);

$noop = static function (): void {
};

AppRouter::get('/static/path', $noop, 'static');
AppRouter::get('/user/{id}', $noop, 'user.simple');
AppRouter::get('/user/{id}[/{action}]', $noop, 'user.optional');
AppRouter::get('/archive/{year}[/{month}[/{day}]]', $noop, 'archive');
AppRouter::get('/post/{id:\d+}[/{slug:[a-z-]+}]', $noop, 'post');
AppRouter::get('/add[/]', $noop, 'add');

function reverseFormatParams(array $parts): string
{
    return json_encode($parts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function reverseCallResult(callable $callback): string
{
    try {
        $value = $callback();
        return is_array($value)
            ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : (string)$value;
    } catch (Throwable $e) {
        return get_class($e) . ': ' . $e->getMessage();
    }
}

$cases = [
    ['Статический маршрут', 'static', []],
    ['Простой параметр', 'user.simple', ['id' => 42]],
    ['Опциональная группа, только id', 'user.optional', ['id' => 42]],
    ['Опциональная группа, id + action', 'user.optional', ['id' => 42, 'action' => 'edit']],
    ['Вложенные опциональные группы, year+month+day', 'archive', ['year' => 2026, 'month' => 12, 'day' => 15]],
    ['Вложенные опциональные группы, year+month', 'archive', ['year' => 2026, 'month' => 12]],
    ['Вложенные опциональные группы, только year', 'archive', ['year' => 2026]],
    ['Regex-параметр + опциональная группа', 'post', ['id' => 42, 'slug' => 'hello-world']],
    ['Regex-параметр, невалидное значение (lenient)', 'post', ['id' => 'abc']],
    ['Отсутствующий обязательный параметр (lenient)', 'user.simple', []],
    ['Лишний параметр', 'user.simple', ['id' => 42, 'extra' => 'x']],
    ['Опциональный слэш [/]', 'add', []],
];

$rows = [];
$differences = 0;

foreach ($cases as $index => [$label, $routeName, $parts]) {
    $old = reverseCallResult(static fn() => AppRouter::getRouter($routeName, $parts));
    $new = reverseCallResult(static fn() => AppRouter::makeRouter($routeName, $parts));
    $different = $old !== $new;

    if ($different) {
        $differences++;
    }

    $rows[] = [
        'index' => $index + 1,
        'label' => $label,
        'routeName' => $routeName,
        'routePattern' => AppRouter::getRoutersNames()[$routeName],
        'parts' => reverseFormatParams($parts),
        'old' => $old,
        'new' => $new,
        'different' => $different,
    ];
}

// -------------------------------------------------------------------------
// Строгий режим
// -------------------------------------------------------------------------

AppRouter::setOption(AppRouter::OPTION_GETROUTER_THROW_ON_ERROR, true);

$strictCases = [
    ['makeRouter — отсутствует параметр', static fn() => AppRouter::makeRouter('user.simple', [])],
    ['makeRouter — значение не проходит regex', static fn() => AppRouter::makeRouter('post', ['id' => 'abc'])],
    ['makeRouter — неизвестный маршрут', static fn() => AppRouter::makeRouter('missing')],
    ['getRouter — отсутствует параметр', static fn() => AppRouter::getRouter('user.simple', [])],
    ['getRouter — значение не проходит regex', static fn() => AppRouter::getRouter('post', ['id' => 'abc'])],
    ['getRouter — неизвестный маршрут', static fn() => AppRouter::getRouter('missing')],
    ['makeRouter — лишний параметр (не ошибка)', static fn() => AppRouter::makeRouter('user.simple', ['id' => 42, 'extra' => 'x'])],
    ['getRouter — лишний параметр (не ошибка)', static fn() => AppRouter::getRouter('user.simple', ['id' => 42, 'extra' => 'x'])],
];

$strictRows = [];

foreach ($strictCases as $index => [$label, $callback]) {
    $result = '';
    $exception = '';
    $info = '';

    try {
        $value = $callback();
        $result = is_array($value)
            ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : (string)$value;
    } catch (AppRouterUriGenerationException $e) {
        $rawInfo = $e->getInfo();
        $details = array_filter([
            'reason' => $rawInfo['reason'] ?? null,
            'route_name' => $rawInfo['route_name'] ?? null,
            'missing' => $rawInfo['missing'] ?? null,
            'provided' => $rawInfo['provided'] ?? null,
            'parameter' => $rawInfo['parameter'] ?? null,
            'value' => $rawInfo['value'] ?? null,
            'pattern' => $rawInfo['pattern'] ?? null,
        ], static fn($v): bool => $v !== null);

        $exception = get_class($e) . ': ' . $e->getMessage();
        $info = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        $exception = get_class($e) . ': ' . $e->getMessage();
    }

    $strictRows[] = [
        'index' => $index + 1,
        'label' => $label,
        'result' => $result,
        'exception' => $exception,
        'info' => $info,
    ];
}

// -------------------------------------------------------------------------
// Рендеринг
// -------------------------------------------------------------------------

if ($isHtml) {
    $e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <title>AppRouter: getRouter() vs makeRouter()</title>
    <style>
        body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; margin: 24px; color: #1f2937; background: #f8fafc; }
        h1 { font-size: 22px; margin: 0 0 6px; }
        h2 { font-size: 17px; margin: 26px 0 10px; }
        .meta { color: #64748b; font-size: 13px; margin-bottom: 18px; }
        .summary { display: inline-block; padding: 8px 12px; border-radius: 8px; background: #e2e8f0; font-size: 14px; margin-bottom: 16px; }
        .summary strong { color: #b91c1c; }
        table { border-collapse: collapse; width: 100%; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.06); border-radius: 8px; overflow: hidden; font-size: 13px; }
        th, td { border: 1px solid #e2e8f0; padding: 8px 10px; vertical-align: top; text-align: left; }
        th { background: #eef2f7; font-weight: 600; white-space: nowrap; }
        tr.diff td { background: #fff7ed; }
        tr.diff td.result { color: #b91c1c; font-weight: 700; }
        td.result.same { color: #15803d; }
        code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; background: #f1f5f9; padding: 1px 4px; border-radius: 4px; word-break: break-word; }
        .muted { color: #64748b; font-size: 11px; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 999px; font-size: 11px; font-weight: 600; }
        .badge.same { background: #dcfce7; color: #166534; }
        .badge.diff { background: #fee2e2; color: #991b1b; }
        .note { color: #475569; font-size: 12px; margin-top: 10px; }
        td.exc { color: #b91c1c; }
    </style>
</head>
<body>
<h1>Обратный роутинг: <code>getRouter()</code> vs <code>makeRouter()</code></h1>
<div class="meta">PHP <?= $e(PHP_VERSION) ?> · OLD = legacy regex-движок · NEW = структурный генератор по распарсенным маршрутам</div>

<h2>Мягкий режим: <code>OPTION_GETROUTER_THROW_ON_ERROR = false</code></h2>
<div class="summary">Различий: <strong><?= $differences ?></strong> из <?= count($cases) ?></div>

<table>
    <thead>
    <tr>
        <th>#</th>
        <th>Кейс</th>
        <th>Маршрут</th>
        <th>Параметры</th>
        <th>OLD: getRouter()</th>
        <th>NEW: makeRouter()</th>
        <th>Результат</th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr class="<?= $row['different'] ? 'diff' : '' ?>">
            <td><?= $row['index'] ?></td>
            <td><?= $e($row['label']) ?></td>
            <td>
                <code><?= $e($row['routePattern']) ?></code><br>
                <span class="muted"><?= $e($row['routeName']) ?></span>
            </td>
            <td><code><?= $e($row['parts']) ?></code></td>
            <td><code><?= $e($row['old']) ?></code></td>
            <td><code><?= $e($row['new']) ?></code></td>
            <td class="result <?= $row['different'] ? '' : 'same' ?>">
                <?php if ($row['different']): ?>
                    <span class="badge diff">DIFFERENT</span>
                <?php else: ?>
                    <span class="badge same">same</span>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<div class="note">
    Различия ожидаемы для опциональных групп с переданными параметрами: legacy regex отрезает
    группу целиком, структурный генератор подставляет значения.
</div>

<h2>Строгий режим: <code>OPTION_GETROUTER_THROW_ON_ERROR = true</code></h2>
<table>
    <thead>
    <tr>
        <th>#</th>
        <th>Операция</th>
        <th>Результат</th>
        <th>Исключение</th>
        <th>getInfo()</th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($strictRows as $row): ?>
        <tr>
            <td><?= $row['index'] ?></td>
            <td><?= $e($row['label']) ?></td>
            <td><code><?= $e($row['result'] !== '' ? $row['result'] : '—') ?></code></td>
            <td class="exc"><?= $e($row['exception'] !== '' ? $row['exception'] : '—') ?></td>
            <td><code><?= $e($row['info'] !== '' ? $row['info'] : '—') ?></code></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<div class="note">
    Лишние параметры не считаются ошибкой даже в строгом режиме: они попадают в
    <code>unmatchedSubstitutions</code> результата и логируются на уровне <code>debug</code>.
</div>
</body>
</html>
<?php
    return;
}

// -------------------------------------------------------------------------
// CLI-рендер
// -------------------------------------------------------------------------

function reverseCliWidth(string $value): int
{
    $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

    return function_exists('mb_strwidth') ? mb_strwidth($value, 'UTF-8') : strlen($value);
}

function reverseCliPad(string $value, int $width): string
{
    $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
    $length = reverseCliWidth($value);

    return $value . str_repeat(' ', max(0, $width - $length));
}

function reverseCliTable(array $headers, array $rows): string
{
    $widths = array_map('reverseCliWidth', $headers);

    foreach ($rows as $row) {
        foreach (array_values($row) as $i => $cell) {
            $widths[$i] = max($widths[$i] ?? 0, reverseCliWidth((string)$cell));
        }
    }

    $border = '+' . implode('+', array_map(static fn(int $w): string => str_repeat('-', $w + 2), $widths)) . '+';
    $line = static function (array $cells) use ($widths): string {
        $parts = [];
        foreach (array_values($cells) as $i => $cell) {
            $parts[] = ' ' . reverseCliPad((string)$cell, $widths[$i]) . ' ';
        }

        return '|' . implode('|', $parts) . '|';
    };

    $output = $border . PHP_EOL . $line($headers) . PHP_EOL . $border . PHP_EOL;

    foreach ($rows as $row) {
        $output .= $line($row) . PHP_EOL;
    }

    return $output . $border . PHP_EOL;
}

echo 'PHP ' . PHP_VERSION . ' | OLD = getRouter(), NEW = makeRouter()' . PHP_EOL;
echo 'Мягкий режим (OPTION_GETROUTER_THROW_ON_ERROR = false): различий '
    . $differences . ' из ' . count($cases) . PHP_EOL . PHP_EOL;

$cliRows = array_map(static function (array $row): array {
    return [
        $row['index'],
        $row['label'],
        $row['routePattern'] . ' (' . $row['routeName'] . ')',
        $row['parts'],
        $row['old'],
        $row['new'],
        $row['different'] ? 'DIFFERENT' : 'same',
    ];
}, $rows);

echo reverseCliTable(
    ['#', 'Кейс', 'Маршрут', 'Параметры', 'OLD getRouter()', 'NEW makeRouter()', 'Результат'],
    $cliRows
);

echo PHP_EOL . 'Строгий режим (OPTION_GETROUTER_THROW_ON_ERROR = true)' . PHP_EOL . PHP_EOL;

$cliStrictRows = array_map(static function (array $row): array {
    return [
        $row['index'],
        $row['label'],
        $row['result'] !== '' ? $row['result'] : '—',
        $row['exception'] !== '' ? $row['exception'] : '—',
        $row['info'] !== '' ? $row['info'] : '—',
    ];
}, $strictRows);

echo reverseCliTable(
    ['#', 'Операция', 'Результат', 'Исключение', 'getInfo()'],
    $cliStrictRows
);

echo PHP_EOL . 'Лишние параметры не считаются ошибкой даже в строгом режиме: попадают в unmatchedSubstitutions и логируются на debug.' . PHP_EOL;
