<?php

namespace MB\Container;

class ContextualBuilder
{
    private string $needs;

    public function __construct(
        private ContextualRegistry $registry,
        private string $concrete
    ) {}

    public function needs(string $abstract): self
    {
        $this->needs = $abstract;
        return $this;
    }

    public function give(string|callable $implementation): void
    {
        $this->registry->add($this->concrete, $this->needs, $implementation);
    }
}
