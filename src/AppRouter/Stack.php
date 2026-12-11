<?php

namespace Arris\AppRouter;

use RuntimeException;

/**
 * Class Stack
 * @package Arris\AppRouter
 *
 * Примитивный стэк.
 *
 * Основное отличие от обычного стэка - pop на пустом стэке кидает не исключение, а null
 */

final class Stack
{
    /**
     * @var array
     */
    private array $stack;

    public function __construct($values = null)
    {
        // initialize the stack
        $this->stack = [];

        if (\is_null($values)) {
            $values = [];
        } else if (!\is_array($values)) {
            $values = array($values);
        }

        foreach ($values as $value) {
            $this->push($value);
        }
    }

    public function reverse(): Stack
    {
        return new self(\array_reverse($this->stack));
    }

    /**
     * Push an item to the stack.
     *
     * @param mixed ...$items
     */
    public function push(...$items)
    {
        foreach ($items as $item) {
            $this->stack[] = $item;
        }
    }

    /**
     * Pop last value from stack.
     *
     * @return mixed
     */
    public function pop()
    {
        if ($this->count() === 0) {
            return null;
        }

        return \array_pop($this->stack);
    }

    /**
     * Validates whether stack is empty.
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return empty($this->stack);
    }

    public function count(): int
    {
        return \count($this->stack);
    }

    /**
     * Clear stack entirely.
     *
     * @return void
     */
    public function clear(): void
    {
        $this->stack = [];
    }

    /**
     * Все значения в порядке добавления (снизу вверх, тот же порядок, что и push()).
     *
     * @return array
     */
    public function get(): array
    {
        return $this->stack;
    }

    /**
     * Все значения в обратном порядке (сверху вниз — как их будет возвращать pop()).
     *
     * @return array
     */
    public function toArray():array
    {
        return \array_reverse($this->stack);
    }

    /**
     * Склеивает значения. По умолчанию — в порядке добавления;
     * при $inverse_order = true — в обратном порядке (см. toArray()).
     *
     * @param string $separator
     * @param bool $inverse_order
     * @return string
     */
    public function implode($separator = '', $inverse_order = false):string
    {
        return
            $inverse_order
            ? \implode($separator, \array_reverse($this->stack))
            : \implode($separator, $this->stack);
    }

}

# -eof-