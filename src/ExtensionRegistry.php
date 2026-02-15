<?php

namespace MB\Container;

class ExtensionRegistry
{
    private array $extenders = [];

    public function extend(string $abstract, callable $closure): void
    {
        $this->extenders[$abstract][] = $closure;
    }

    public function hasAny(): bool
    {
        return $this->extenders !== [];
    }

    public function get(string $abstract): array
    {
        return $this->extenders[$abstract] ?? [];
    }
}
