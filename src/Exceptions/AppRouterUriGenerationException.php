<?php

namespace Arris\Exceptions;

/**
 * Ошибка генерации URI по имени маршрута (getRouter()/makeRouter() при
 * OPTION_GETROUTER_THROW_ON_ERROR = true).
 *
 * Дополнительные данные доступны через getInfo():
 * - reason: unknown_route | missing_parameters | invalid_parameter
 * - route_name, route
 * - missing / provided / parameter / value / pattern (зависит от reason)
 */
class AppRouterUriGenerationException extends AppRouterException
{
    public const REASON_UNKNOWN_ROUTE = 'unknown_route';
    public const REASON_MISSING_PARAMETERS = 'missing_parameters';
    public const REASON_INVALID_PARAMETER = 'invalid_parameter';
}
