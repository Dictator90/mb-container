<?php

namespace MB\Container;

use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use MB\Container\Exceptions\ContainerException;

class DefinitionCompiler
{
    public function __construct(
        private BindingRegistry $bindings,
        private AliasRegistry $aliases,
        private ContextualRegistry $contextual,
        private TagRegistry $tags,
        private ExtensionRegistry $extensions
    ) {}

    public function compileAll(): array
    {
        $definitions = [];

        foreach ($this->bindings->all() as $abstract => $_) {
            $definitions[$abstract] = $this->compile($abstract);
        }

        return $definitions;
    }

    public function compile(string $abstract): callable
    {
        $abstract = $this->aliases->resolve($abstract);

        $concrete = $this->bindings->getConcrete($abstract) ?? $abstract;

        if (is_callable($concrete)) {
            return $concrete;
        }

        $reflection = new ReflectionClass($concrete);
        $constructor = $reflection->getConstructor();

        $dependencies = [];

        if ($constructor) {
            foreach ($constructor->getParameters() as $param) {
                $dependencies[] = $this->compileParameter($abstract, $param);
            }
        }

        $extensions = $this->extensions->get($abstract);

        return function (Container $c) use ($concrete, $dependencies, $extensions) {

            $args = [];

            foreach ($dependencies as $dep) {
                if ($dep['variadic']) {
                    $args = array_merge($args, [$c->make($dep['abstract'])]);
                } else {
                    $args[] = $c->make($dep['abstract']);
                }
            }

            $object = new $concrete(...$args);

            foreach ($extensions as $ext) {
                $object = $ext($object, $c);
            }

            return $object;
        };
    }

    private function compileParameter(string $concrete, ReflectionParameter $param): array
    {
        $type = $param->getType();

        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {

            $needs = $type->getName();

            $contextual = $this->contextual->get($concrete, $needs);

            return [
                'abstract' => $contextual ?? $needs,
                'variadic' => $param->isVariadic(),
            ];
        }

        if ($param->isDefaultValueAvailable()) {
            return [
                'abstract' => null,
                'variadic' => false,
            ];
        }

        throw new ContainerException("Unresolvable parameter \${$param->getName()}");
    }
}
