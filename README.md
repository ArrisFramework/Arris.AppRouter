# Arris.AppRouter (`karelwintersky/arris.router`)

Статический роутер для Arris µFramework на базе форка [nikic/FastRoute](https://github.com/nikic/FastRoute) v2.
Поддерживает группы роутов, middleware (`before`/`after`), обратный роутинг и алиасы плейсхолдеров (BETA).

---

## Оглавление

- [Установка](#установка)
- [Быстрый старт](#быстрый-старт)
- [Инициализация](#инициализация)
- [Определение маршрутов](#определение-маршрутов)
- [Группировка маршрутов](#группировка-маршрутов)
- [Middleware](#middleware)
- [Обратный роутинг](#обратный-роутинг)
- [Алиасы параметров (BETA)](#алиасы-параметров-beta)
- [Обработка исключений](#обработка-исключений)
- [Настройки](#настройки)
- [Отладка](#отладка)
- [Примеры](#примеры)
- [API Reference](#api-reference)
- [Breaking changes и миграция](#breaking-changes-и-миграция)
- [Совместимость](#совместимость)

---

## Установка

```bash
composer require karelwintersky/arris.router
```

Зависимости: PHP `8.*`, `psr/log`. Ядро FastRoute входит в пакет и внешне не требуется.

## Быстрый старт

```php
use Arris\AppRouter;
use Arris\Exceptions\{
    AppRouterHandlerError,
    AppRouterMethodNotAllowedException,
    AppRouterNotFoundException
};

AppRouter::init();

AppRouter::get('/', function() { echo 'Главная'; }, 'home');
AppRouter::get('/about', 'AboutController@index', 'about');

try {
    AppRouter::dispatch();
} catch (AppRouterNotFoundException $e) {
    http_response_code(404);
    echo 'Страница не найдена';
} catch (AppRouterMethodNotAllowedException $e) {
    http_response_code(405);
    echo 'Метод не разрешен';
} catch (AppRouterHandlerError $e) {
    http_response_code(500);
    echo 'Ошибка сервера';
}
```

`AppRouter` — статический класс: `init()` считывает `$_SERVER['REQUEST_URI']` и `$_SERVER['REQUEST_METHOD']`
напрямую, роуты декларируются вызовами, `dispatch()` выполняет матчинг и вызывает обработчик.

## Инициализация

```php
AppRouter::init(
    logger?: Psr\Log\LoggerInterface,  // логгер (по умолчанию NullLogger)
    namespace?: string,                // неймспейс по умолчанию для строковых хэндлеров
    prefix?: string,                   // глобальный префикс URL
    allowEmptyGroups?: bool,           // разрешить пустые группы (false)
    allowEmptyHandlers?: bool,         // разрешить пустые обработчики (false)
    useAliases?: bool,                 // использовать алиасы параметров (false)
    customDataSource?: array            // источник данных запроса, эмулятор $_SERVER (null = $_SERVER)
);
```

`customDataSource` — массив, эмулирующий `$_SERVER` как источник данных запроса: ключи
соответствуют `$_SERVER` (`REQUEST_URI`, `REQUEST_METHOD`). По умолчанию `null` → используется
`$_SERVER`. Позволяет запускать роутер из CLI и писать тесты без HTTP-суперглобалов:

```php
AppRouter::init(
    allowEmptyHandlers: true,
    customDataSource: ['REQUEST_URI' => '/admin/users/', 'REQUEST_METHOD' => 'GET']
);
```

Отсутствующие ключи не роняют `init()`: `REQUEST_URI` → `/`, `REQUEST_METHOD` → `GET`.

`init()` полностью сбрасывает накопленное состояние: объявленные роуты и имена, собранный
диспетчер, `getRoutingInfo()`, предрегистрированные инстансы (`addHandler()`), текущий
namespace/prefix, алиасы, исключения (`exclude()`) и все опции (`setOption()`), включая
`OPTION_DEFAULT_ROUTE` и `OPTION_COLLAPSE_DOUBLE_SLASHES`. Поэтому в одном процессе
(CLI, воркер) повторный `init()` начинает с чистого листа; `setOption()` вызывайте после `init()`.

```php
// через конструктор (те же опции, кроме useAliases)
$router = new AppRouter(logger: $logger, namespace: 'App\Controllers', prefix: '/api/v1');

// через setOption
AppRouter::init();
AppRouter::setOption(AppRouter::OPTION_ALLOW_EMPTY_HANDLERS, true);
AppRouter::setOption(AppRouter::OPTION_DEFAULT_ROUTE, '/404');
```

## Определение маршрутов

```php
AppRouter::get($route, $handler, $name = null);
AppRouter::post($route, $handler, $name = null);
AppRouter::put($route, $handler, $name = null);
AppRouter::patch($route, $handler, $name = null);
AppRouter::delete($route, $handler, $name = null);
AppRouter::head($route, $handler, $name = null);
AppRouter::options($route, $handler, $name = null);

// все методы сразу
AppRouter::any($route, $handler, $name = null);

// произвольный набор методов
AppRouter::addRoute(['GET', 'POST'], $route, $handler, $name = null);
```

Синтаксис маршрута — FastRoute v2:

- статические части: `/user/list/`
- плейсхолдеры: `/user/{id}` (по умолчанию `[^/]+`), с регуляркой: `/user/{id:\d+}`
- опциональные группы: `/user/{id}[/{action}]`, `/add[/]`
- опциональными могут быть только оконечные группы.

**Порядок объявления имеет значение.** FastRoute запрещает «затенение»: если статический/менее жадный роут объявлен ПОСЛЕ уже объявленного переменного (с плейсхолдером), который его покрывает, на этапе `dispatch()` будет выброшено `BadRouteException` (пример: `Static route "/makeQR/" is shadowed by previously defined variable route "/{url}"`). Поэтому декларируйте роуты от менее жадных к более жадным и всегда ставьте «поглощающий» переменный роут вида `/{url}[/]` последним.


### Форматы обработчика

| Формат | Поведение |
|---|---|
| `function () { ... }` | Closure |
| `[ Class::class, 'method' ]` | тип метода определяется рефлексией; static → без инстанса; иначе инстанс из `addHandler()` или `new` на каждый `dispatch()` |
| `[ Class::class ]` | вызывается `__invoke()` класса |
| `'Class@method'` | тип метода определяется рефлексией; static → без инстанса; динамический метод → инстанс из `addHandler()` или `new` |
| `'Class@'` | вызывается `__invoke()` класса |
| `'Class::method'` | тип метода определяется рефлексией (static или динамический инстанс); поддерживается с 2.6.0 |
| `'function_name'` | обычная функция |
| `[]` или `null` | пустой хэндлер: маршрут регистрируется, хэндлер не вызывается, middleware выполняются. Требует `allowEmptyHandlers: true`; при `false` — `AppRouterHandlerError` **на этапе объявления** |

### Именование маршрутов

```php
AppRouter::get('/user/{id}/edit', 'UserController@edit', 'user.edit');
$url = AppRouter::getRouter('user.edit', ['id' => 42]); // => /user/42/edit
```

## Группировка маршрутов

```php
AppRouter::group(
    prefix: '/admin',
    namespace: 'App\Controllers\Admin',   // префикс неймспейса для строковых хэндлеров группы
    before: 'AuthMiddleware@check',
    after: 'LogMiddleware@log',
    callback: function () {
        AppRouter::get('/dashboard', 'DashboardController@index'); // => /admin/dashboard
        AppRouter::get('/settings', 'SettingsController@index');
    }
);
```

Сигнатура: `group(prefix='', namespace='', before=null, after=null, callback=null, alias=[])`.

> **Важно:** `callback` — пятый (именованный) параметр. `AppRouter::group('/admin', function () {...})`
> позиционно передаст замыкание в `$namespace` и вызовет `TypeError`. Всегда используйте именованные
> аргументы (`callback:`) либо полный позиционный набор.

Группы вкладываются (стек префиксов/неймспейсов/миддлваров). При исключении внутри `callback` стеки
восстанавливаются, а исключение уходит дальше по иерархии (обёртка `try/finally`).

```php
AppRouter::group('/api', '', null, null, function () {
    AppRouter::group('/v1', '', null, null, function () {
        AppRouter::get('/users', 'Api\V1\UserController@index'); // => /api/v1/users
    });
});
```

## Middleware

Регистрируются для группы в `before`/`after` и выполняются вокруг обработчика маршрута:

```php
AppRouter::group(
    prefix: '/admin',
    before: 'AuthMiddleware@check',
    after: 'LogMiddleware@log',
    callback: function () { /* роуты */ }
);
```

Форматы: строка `'Class@method'`, массив `[Class::class, 'method']`, Closure, имя функции.
Метод middleware вызывается с аргументами `($uri, $routeInfo)`.

Порядок выполнения для вложенных групп `GET /admin/users/list`:

```
1. Middleware1::before   (внешняя группа)
2. Middleware2::before   (внутренняя группа)
3. UserController::list  (обработчик)
4. Middleware2::after
5. Middleware1::after
```

Инстансы middleware можно зарегистрировать заранее (имитация контейнера):

```php
AppRouter::addHandlerMiddleware(AuthMiddleware::class, new AuthMiddleware());
AppRouter::addHandler(UserController::class, new UserController($db)); // то же для обработчиков
```

Неймспейс для middleware отдельно задавать не нужно — классы передаются с полным именем (FQN).

## Обратный роутинг

```php
AppRouter::get('/blog/{category}/{slug}', 'BlogController@show', 'blog.post');

$url = AppRouter::getRouter('blog.post', ['category' => 'news', 'slug' => 'hello-world']);
// => /blog/news/hello-world
```

- `getRouter('*', $parts)` — возвращает массив всех именованных маршрутов; `$parts` подставляются в каждый маршрут.
- `getRouter('')` — значение по умолчанию (по умолчанию `/`, см. `OPTION_DEFAULT_ROUTE`).
- Неизвестное имя — значение по умолчанию.
- Именованные плейсхолдеры (в т.ч. `{name:regex}`) заменяются переданными значениями;
  не переданные — остаются как есть.
- Оконечный необязательный слэш `[/]` заменяется на обязательный, необязательные группы удаляются.

Значения подставляются без интерпретации (не трактуются как regex-backreference).

### `getRouter()` и `makeRouter()`

- `getRouter()` — прежний regex-движок (BC).
- `makeRouter()` — структурный генератор по распарсенным маршрутам FastRoute: корректно
  обрабатывает вложенные и опциональные группы (`/user/{id}[/{action}]`) и валидирует
  значения по regex плейсхолдера.

Оба метода поддерживают `'*'`, пустое имя и `OPTION_DEFAULT_ROUTE`.

Поведение при ошибках задаётся опцией `OPTION_GETROUTER_THROW_ON_ERROR`:

- `false` (default) — мягкий режим: отсутствующие плейсхолдеры остаются в пути, значения
  подставляются без валидации, неизвестное имя → `OPTION_DEFAULT_ROUTE`; дополнительные
  данные (неиспользованные/отсутствующие параметры) логируются на уровне `debug`;
- `true` — бросается `AppRouterUriGenerationException` (`getInfo()` содержит `reason`,
  `route_name`, `route`, `missing`, `provided`, `parameter`, `value`, `pattern`).

Политика оконечного слэша задаётся опцией `OPTION_GETROUTER_TRAILING_SLASH`:

- `as_is` (default) — как в маршруте/текущем поведении;
- `always` — гарантировать `/` в конце (кроме корня `/`);
- `never` — убрать оконечный `/` (корень `/` остаётся `/`).

Политика применяется к сгенерированному пути (для обоих методов), но не к `OPTION_DEFAULT_ROUTE`.

Использование в Smarty-шаблонах (требует регистрации класса):

```php
$smarty->registerClass('Arris\AppRouter', 'Arris\AppRouter');
```

```smarty
<a href="{Arris\AppRouter::getRouter('blog.post', $post)}">{$post.title}</a>
```

## Алиасы параметров (BETA)

Включаются опцией `OPTION_USE_ALIASES`. Алиасы глобальные (задать алиасы только для группы нельзя).

```php
AppRouter::setOption(AppRouter::OPTION_USE_ALIASES, true);

AppRouter::addAlias('user_id', '\d+');
AppRouter::addAlias('username', '[a-zA-Z]+');
// или массивом (ассоциативный: alias => regexp)
AppRouter::addAlias([
    'user_id'  => '\d+',
    'username' => '[a-zA-Z]+',
]);

AppRouter::get('/user/{user_id}', function ($user_id) {...}, 'user.by_id');
AppRouter::get('/user/{username}', function ($username) {...}, 'user.by_name');
```

> **Важно:** начиная с 2.4.4 `addAlias()` принимает массив **только** в ассоциативном виде
> `['name' => 'regexp']`. Старый формат «массив пар» `[['name' => 'regexp'], ...]` больше не
> поддерживается и приводит к `TypeError`. Подробнее — в разделе
> [Breaking changes и миграция](#breaking-changes-и-миграция).

При запросе `/user/123/` сработает `user.by_id`, при `/user/wombat/` — `user.by_name`.
Без алиасов оба роута раскрываются в `([^/]+)` и конфликтуют (`BadRouteException`).
Обратный роутинг для алиасов работает штатно.

## Обработка исключений

| Исключение | Код | Случай |
|---|---|---|
| `AppRouterNotFoundException` | 404 | маршрут не найден |
| `AppRouterMethodNotAllowedException` | 405 | метод не разрешён для маршрута |
| `AppRouterHandlerError` | 500 | ошибка обработчика (пустой, несуществующий класс/метод/функция) |
| `AppRouterUriGenerationException` | 500 | ошибка генерации URI в `getRouter()`/`makeRouter()` при `OPTION_GETROUTER_THROW_ON_ERROR = true` |

Все наследуются от `Arris\Exceptions\AppRouterException` (и `RuntimeException`).
Кроме `getMessage()` доступны:

```php
catch (AppRouterNotFoundException $e) {
    $e->getError();         // строка с описанием и указанием места декларации роута
    $e->getInfo();          // ['request', 'uri', 'method', 'info', 'rule']
    $e->getInfo('uri');     // конкретный ключ
}
```

## Настройки

```php
AppRouter::OPTION_ALLOW_EMPTY_GROUPS      // разрешить пустые группы (default false)
AppRouter::OPTION_ALLOW_EMPTY_HANDLERS    // разрешить пустые хэндлеры null/[] (default false; при false — исключение при объявлении)
AppRouter::OPTION_DEFAULT_ROUTE           // значение getRouter() для пустых/ненайденных имён (default '/')
AppRouter::OPTION_USE_ALIASES             // включить алиасы параметров (default false)
AppRouter::OPTION_DEBUG_BACKTRACE         // собирать backtrace при регистрации роутов (default true)
AppRouter::OPTION_GETROUTER_THROW_ON_ERROR // getRouter()/makeRouter(): бросать исключение при ошибке вместо мягкого режима (default false)
AppRouter::OPTION_GETROUTER_TRAILING_SLASH // политика оконечного слэша: as_is|always|never (default as_is)

AppRouter::setOption($name, $value);
```

Замечания:

- `setDefaultNamespace()` и опция `namespace` в `init()`/`group()` — префикс неймспейса только для
  **строковых** хэндлеров (`'Class@method'`); на массивные `[Class::class, 'method']` не влияют.
- `OPTION_DEBUG_BACKTRACE` влияет только на отладочный вывод: `Closure at <file>#L=<line>` в
  `Helper::dumpRoutingRulesWeb()` и место объявления роута в тексте исключений. На маршрутизацию
  не влияет. При `false` в `rule['backtrace']` пишется `AppRouter::BACKTRACE_DISABLED_MESSAGE`;
  удобно выключать в production. `init()` сбрасывает опцию в `true`.
- Роуты компилируются (собираются в FastRoute-диспетчер) **при каждом вызове `dispatch()`** —
  кеш скомпилированных правил не используется.

## Отладка

```php
// все правила маршрутизации (включая backtrace декларации)
$rules = AppRouter::getRoutingRules();

// WEB-таблица
echo \Arris\AppRouter\Helper::dumpRoutingRulesWeb($rules, /*withMiddlewares*/ true);

// CLI-таблица
echo \Arris\AppRouter\Helper::dumpRoutingRulesCLI($rules);

// имя текущего роута, список имён, алиасы
$info     = AppRouter::getRoutingInfo();   // результат последнего dispatch(); null, если dispatch() не выполнялся или запрос исключён через exclude()
$names    = AppRouter::getRoutersNames();
$aliases  = AppRouter::getAliases();
```

## Примеры

Полный пример приложения:

```php
use Arris\AppRouter;
use Arris\Exceptions\{
    AppRouterNotFoundException,
    AppRouterMethodNotAllowedException,
    AppRouterHandlerError
};

class AuthMiddleware {
    public function check($uri, $routeInfo) {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
    }
}

AppRouter::init(namespace: 'App\Controllers');

AppRouter::get('/', 'HomeController@index', 'home');
AppRouter::get('/about', 'HomeController@about', 'about');

AppRouter::group(
    prefix: '/auth',
    callback: function () {
        AppRouter::get('/login', 'AuthController@loginForm', 'auth.login');
        AppRouter::post('/login', 'AuthController@login');
    }
);

AppRouter::group(
    prefix: '/user',
    before: 'AuthMiddleware@check',
    callback: function () {
        AppRouter::get('/profile', 'UserController@profile', 'user.profile');
        AppRouter::group(
            prefix: '/posts',
            callback: function () {
                AppRouter::get('/', 'PostController@index', 'user.posts');
                AppRouter::get('/{id}/edit', 'PostController@editForm', 'user.posts.edit');
                AppRouter::post('/{id}/edit', 'PostController@update');
            }
        );
    }
);

try {
    AppRouter::dispatch();
} catch (AppRouterNotFoundException $e) {
    http_response_code(404);
} catch (AppRouterMethodNotAllowedException $e) {
    http_response_code(405);
} catch (AppRouterHandlerError $e) {
    http_response_code(500);
    if (defined('DEBUG') && DEBUG) {
        echo $e->getMessage();
    }
}
```

## API Reference

Основные методы:

| Метод | Описание |
|---|---|
| `init(...$options)` | Инициализация роутера |
| `get/post/put/patch/delete/head/options($route, $handler, $name = null)` | Маршруты по методам |
| `any($route, $handler, $name = null)` | Маршрут для всех методов |
| `addRoute($httpMethod, $route, $handler, $name = null)` | Произвольный(ые) метод(ы) |
| `group($prefix, $namespace, $before, $after, $callback, $alias)` | Группа роутов |
| `dispatch()` | Матчинг и выполнение текущего запроса |
| `getRouter($name, $parts = [])` | Обратный роутинг (legacy regex-движок) |
| `makeRouter($name, $parts = [])` | Обратный роутинг (структурный генератор по распарсенным маршрутам) |

Вспомогательные:

| Метод | Описание |
|---|---|
| `setOption($name, $value)` | Установка опции |
| `setDefaultNamespace($namespace)` | Неймспейс по умолчанию для строковых хэндлеров |
| `addHandler($name, $instance)` | Предрегистрация инстанса обработчика |
| `addHandlerMiddleware($name, $instance)` | Предрегистрация инстанса middleware |
| `addAlias($name, $regexp = null)` | Добавление алиаса: `name`+`regexp` или ассоциативный массив `name => regexp` |
| `getRoutingRules()` | Все правила маршрутизации |
| `getRoutingInfo()` | Результат последнего `dispatch()` |
| `getRoutersNames()` | Список имён маршрутов |
| `getAliases()` | Список алиасов |

## Breaking changes и миграция

При обновлении между версиями проверьте этот раздел.

### 2.4.4 — формат `addAlias(array)`

`addAlias()` принимает массив **только** в ассоциативном виде `alias => regexp`:

```php
AppRouter::addAlias([
    'user_id'  => '\d+',
    'username' => '[a-zA-Z]+',
]);
```

Старый формат «массив пар» больше не поддерживается — второй аргумент получает массив
и возникает `TypeError`:

```php
// ❌ Не работает с 2.4.4
AppRouter::addAlias([
    ['user_id'  => '\d+'],
    ['username' => '[a-zA-Z]+'],
]);
```

Миграция: уберите один уровень вложенности (см. пример выше).

### 2.5.0 — `init()` полностью сбрасывает состояние

- `init()` обнуляет объявленные роуты и имена, собранный диспетчер, `getRoutingInfo()`,
  предрегистрированные инстансы (`addHandler()`), namespace/prefix, алиасы, исключения
  (`exclude()`) и **все опции** (`setOption()`).
- Вызывайте `setOption()` **после** `init()`.
- `getRoutingInfo()` возвращает `null`, если `dispatch()` не выполнялся или URI исключён через `exclude()`.
- `any()` без имени больше не регистрирует маршрут с пустым именем `''`.

### 2.5.6 — строгая типизация `route` и пустые хендлеры

- `$route` во всех методах объявления маршрутов теперь типизирован как `string`:
  `get(null, ...)` / `any(null, ...)` / `addRoute(..., null, ...)` дают `TypeError` (раньше `any`/`addRoute` молча игнорировали `null`).
- Пустой хендлер (`null` или `[]`) регулируется `OPTION_ALLOW_EMPTY_HANDLERS`:
  - `false` (default) — `AppRouterHandlerError` **на этапе объявления** маршрута; правило и имя не создаются;
  - `true` — маршрут и имя регистрируются, при `dispatch()` хендлер не вызывается, middleware выполняются.
  Раньше `null`-хендлер молча не регистрировал маршрут, а `[]` падал только на `dispatch()`.
- `getInfo()` всегда содержит ключи `request`, `uri`, `method`, `info`, `rule`; `getInfo('uri')` и т.п. возвращают `''`/`[]` вместо `null` для исключения, созданного без контекста.

## Совместимость

- PHP `8.*`
- PSR-3 Logger Interface
- FastRoute v2 встроен в пакет; PSR-7 не используется

## Лицензия

MIT
