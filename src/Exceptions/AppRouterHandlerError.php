<?php

namespace Arris\Exceptions;

/**
 * Кидается, если обнаружена ошибка "компиляции" хэндлера-обработчика, не найден класс/метод/функция-обработчик.
 * Как правило, эта ситуация эквивалентна ошибке 500
 *
 * Дополнительные параметры:
 * - uri
 * - method
 * - routing info
 *
 * Можно получить в обработчике исключения с помощью метода getInfo()
 */
class AppRouterHandlerError extends AppRouterException
{
}
