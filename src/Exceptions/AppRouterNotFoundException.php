<?php

namespace Arris\Exceptions;

/**
 * Кидается, если не найдено правило для обработки URI.
 * Как правило, эта ситуация эквивалентна ошибке 404
 *
 * Дополнительные параметры:
 * - uri
 * - method
 * - routing info
 *
 * Можно получить в обработчике исключения с помощью метода getInfo()
 */
class AppRouterNotFoundException extends AppRouterException
{
    public function getError(): string
    {
        return sprintf("AppRouter::NotFoundException: URL '%s' not found", $this->getInfo('uri'));
    }
}
