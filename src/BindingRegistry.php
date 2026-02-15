<?php

namespace MB\Container;

class BindingRegistry
{
    private array $bindings = [];
    private array $instances = [];

    public function bind(string $abstract, string|callable $concrete, bool $shared = false): void
    {
        $this->bindings[$abstract] = compact('concrete', 'shared');
    }

    public function singleton(string $abstract, string|callable $concrete): void
    {
        $this->bind($abstract, $concrete, true);
    }

    public function instance(string $abstract, object $instance): void
    {
        $this->instances[$abstract] = $instance;
    }

    public function getConcrete(string $abstract): string|callable|null
    {
        return $this->bindings[$abstract]['concrete'] ?? null;
    }

    public function isShared(string $abstract): bool
    {
        return $this->bindings[$abstract]['shared'] ?? false;
    }

    public function hasInstance(string $abstract): bool
    {
        return isset($this->instances[$abstract]);
    }

    public function getInstance(string $abstract): ?object
    {
        return $this->instances[$abstract] ?? null;
    }

    public function setInstance(string $abstract, object $object): void
    {
        $this->instances[$abstract] = $object;
    }

    public function all(): array
    {
        return $this->bindings;
    }
}
