<?php

namespace MB\Container\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
class Tag
{
    public function __construct(
        public string $tag
    ) {}
}
