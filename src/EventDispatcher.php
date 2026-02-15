<?php

namespace MB\Container;

class EventDispatcher
{
    private array $resolving = [];
    private array $afterResolving = [];
    private bool $hasListeners = false;

    public function resolving(string $abstract, callable $callback): void
    {
        $this->resolving[$abstract][] = $callback;
        $this->hasListeners = true;
    }

    public function afterResolving(string $abstract, callable $callback): void
    {
        $this->afterResolving[$abstract][] = $callback;
        $this->hasListeners = true;
    }

    public function dispatchResolving(string $abstract, object $object): void
    {
        foreach ($this->resolving[$abstract] ?? [] as $cb) {
            $cb($object);
        }
    }

    public function dispatchAfter(string $abstract, object $object): void
    {
        foreach ($this->afterResolving[$abstract] ?? [] as $cb) {
            $cb($object);
        }
    }

    public function hasListeners(): bool
    {
        return $this->hasListeners;
    }
}
