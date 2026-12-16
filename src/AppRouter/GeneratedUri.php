<?php

namespace Arris\AppRouter;

/**
 * Результат генерации URI по имени маршрута.
 *
 * Приводится к строке (__toString), дополнительные данные предназначены
 * для логирования/отладки (неиспользованные подстановки, отсутствующие параметры).
 */
final class GeneratedUri
{
    /**
     * @param string $path
     * @param array<string, mixed> $unmatchedSubstitutions переданные, но не использованные в маршруте параметры
     * @param array<int, string> $missingParameters имена плейсхолдеров, для которых не был передан параметр
     */
    public function __construct(
        public string $path,
        public array $unmatchedSubstitutions = [],
        public array $missingParameters = []
    ) {
    }

    public function __toString(): string
    {
        return $this->path;
    }
}
