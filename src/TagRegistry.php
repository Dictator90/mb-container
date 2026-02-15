<?php

namespace MB\Container;

class TagRegistry
{
    private array $tags = [];

    public function tag(array $abstracts, string $tag): void
    {
        foreach ($abstracts as $abstract) {
            $this->tags[$tag][] = $abstract;
        }
    }

    public function get(string $tag): array
    {
        return $this->tags[$tag] ?? [];
    }
}
