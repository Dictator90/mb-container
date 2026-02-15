<?php

namespace MB\Container;

class ContextualRegistry
{
    private array $contextual = [];

    public function add(string $concrete, string $needs, string|callable $give): void
    {
        $this->contextual[$concrete][$needs] = $give;
    }

    public function get(string $concrete, string $needs): string|callable|null
    {
        return $this->contextual[$concrete][$needs] ?? null;
    }

    public function all(): array
    {
        return $this->contextual;
    }
}
