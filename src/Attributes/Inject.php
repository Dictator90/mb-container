<?php

namespace MB\Container\Attributes;

use Attribute;
use MB\Container\Container;

#[Attribute(Attribute::TARGET_PARAMETER)]
class Inject
{
    public function __construct(
        public string $abstract
    ) {}

    public function resolve(Container $container): mixed
    {
        return $container->make($this->abstract);
    }
}
