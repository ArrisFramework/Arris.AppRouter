<?php

namespace Arris\Exceptions;

/**
 * Кидается, если обнаружена для переданного URI использован недопустимый метод.
 * Как правило, эта ситуация эквивалентна ошибке 405
 *
 * Дополнительные параметры:
 * - uri
 * - method
 * - routing info
 *
 * Можно получить в обработчике исключения с помощью метода getInfo()
 */
class AppRouterMethodNotAllowedException extends AppRouterException
{
    public function getError(): string
    {
        return sprintf("Method %s not allowed for URI %s", $this->getInfo('method'), $this->getInfo('uri'));
    }
}
