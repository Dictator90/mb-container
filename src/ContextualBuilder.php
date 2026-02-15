<?php

namespace MB\Container;

class ContextualBuilder
{
    private string $needs;

    public function __construct(
        private ContextualRegistry $registry,
        private string $concrete,
        private Container $container
    ) {}

    public function needs(string $abstract): self
    {
        $this->needs = $abstract;
        return $this;
    }

    public function give(string|callable $implementation): self
    {
        $this->registry->add($this->concrete, $this->needs, $implementation);
        $this->container->invalidateCompiled($this->concrete);
        return $this;
    }
}
