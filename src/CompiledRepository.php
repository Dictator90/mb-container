<?php

namespace MB\Container;

class CompiledRepository
{
    private array $factories = [];

    public function store(array $definitions): void
    {
        $this->factories = $definitions;
    }

    public function getFactory(string $abstract): ?callable
    {
        return $this->factories[$abstract] ?? null;
    }
}
