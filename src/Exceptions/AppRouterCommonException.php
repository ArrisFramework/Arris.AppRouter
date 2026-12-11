<?php

namespace Arris\Exceptions;

class AppRouterCommonException extends \RuntimeException
{
    /**
     * Нормализованные данные контекста: всегда содержит ключи
     * request / uri / method / info / rule (+ любые дополнительные ключи из $info).
     *
     * @var array
     */
    protected array $_info;

    /**
     * Exception constructor
     *
     * @param string $message
     * @param int $code
     * @param array $info
     */
    public function __construct(string $message = "", int $code = 0 , array $info = [])
    {
        $this->_info = [
            'request' => $info['request'] ?? trim(($info['method'] ?? '') . ' ' . ($info['uri'] ?? '')),
            'uri'     => $info['uri'] ?? '',
            'method'  => $info['method'] ?? '',
            'info'    => $info['info'] ?? [],
            'rule'    => $info['rule'] ?? [],
        ] + $info;

        parent::__construct($message, $code, null);
    }

    /**
     * Get custom field
     *
     * @param $key
     * @return array|mixed|null
     */
    public function getInfo($key = null)
    {
        return is_null($key) ? $this->_info : ($this->_info[$key] ?? null);
    }

    /**
     * Человекочитаемое описание исключения с местом объявления роута.
     *
     * Внимание: место берётся из `rule['backtrace']`, которое собирается только при
     * включённой опции AppRouter::OPTION_DEBUG_BACKTRACE. Если опция выключена,
     * вместо file#line выводится AppRouter::BACKTRACE_DISABLED_MESSAGE.
     *
     * @return string
     */
    public function getError(): string
    {
        $backtrace = $this->_info['rule']['backtrace'] ?? [];

        if (($backtrace['file'] ?? '') === \Arris\AppRouter::BACKTRACE_DISABLED_MESSAGE) {
            return 'AppRouter throws exception: ' . $this->getMessage() . ', mentioned in ' . \Arris\AppRouter::BACKTRACE_DISABLED_MESSAGE;
        }

        $file = $backtrace['file'] ?? $this->getFile();
        $line = $backtrace['line'] ?? $this->getLine();

        return 'AppRouter throws exception: ' . $this->getMessage() . ', mentioned in ' . $file . ' at line ' . $line;
    }

}
