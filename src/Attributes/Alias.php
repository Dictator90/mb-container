<?php

namespace MB\Container\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
class Alias
{
    public function __construct(
        public string $alias
    ) {}
}
