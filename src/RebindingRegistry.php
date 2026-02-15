<?php

namespace MB\Container;

class RebindingRegistry
{
    private array $callbacks = [];

    public function add(string $abstract, callable $callback): void
    {
        $this->callbacks[$abstract][] = $callback;
    }

    public function dispatch(string $abstract, Container $container, object $instance): void
    {
        foreach ($this->callbacks[$abstract] ?? [] as $callback) {
            $callback($container, $instance);
        }
    }

    public function has(string $abstract): bool
    {
        return isset($this->callbacks[$abstract]);
    }
}
