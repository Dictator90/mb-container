<?php

namespace MB\Container;

use Psr\Container\ContainerInterface;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use MB\Container\Exceptions\NotFoundException;
use MB\Container\Exceptions\CircularDependencyException;
use MB\Container\Exceptions\ContainerException;
use MB\Container\Attributes\Inject;

class Container implements ContainerInterface
{
    private bool $frozen = false;
    private array $buildStack = [];

    public function __construct(
        private readonly BindingRegistry $bindings = new BindingRegistry(),
        private readonly AliasRegistry $aliases = new AliasRegistry(),
        private readonly ContextualRegistry $contextual = new ContextualRegistry(),
        private readonly TagRegistry $tags = new TagRegistry(),
        private readonly ExtensionRegistry $extensions = new ExtensionRegistry(),
        private readonly EventDispatcher $events = new EventDispatcher(),
        private readonly RebindingRegistry $rebindings = new RebindingRegistry(),
    ) {

    }

    public function bind(string $abstract, string|callable $concrete, bool $shared = false): void
    {
        $this->bindings->bind($abstract, $concrete, $shared);

        if ($this->bindings->hasInstance($abstract) && $this->rebindings->has($abstract)) {
            $this->rebindings->dispatch(
                $abstract,
                $this,
                $this->bindings->getInstance($abstract)
            );
        }
    }

    public function singleton(string $abstract, string|callable $concrete): void
    {
        $this->bind($abstract, $concrete, true);
    }

    public function instance(string $abstract, object $instance): void
    {
        $this->bindings->instance($abstract, $instance);

        if ($this->rebindings->has($abstract)) {
            $this->rebindings->dispatch($abstract, $this, $instance);
        }
    }

    public function rebinding(string $abstract, callable $callback): void
    {
        $this->rebindings->add($abstract, $callback);
    }

    public function alias(string $abstract, string $alias): void
    {
        $this->aliases->alias($abstract, $alias);
    }

    /**
     * @param string|class-string $concrete
     * @return ContextualBuilder
     */
    public function when(string $concrete): ContextualBuilder
    {
        return new ContextualBuilder($this->contextual, $this->aliases->resolve($concrete));
    }

    public function tag(array $abstracts, string $tag): void
    {
        $this->tags->tag($abstracts, $tag);
    }

    /**
     * @param string $tag
     * @return array
     * @throws CircularDependencyException
     * @throws NotFoundException
     */
    public function tagged(string $tag): array
    {
        return array_map(
            fn($a) => $this->make($a), $this->tags->get($tag));
    }

    /**
     * @throws NotFoundException
     * @throws CircularDependencyException
     */
    public function make(string $abstract): mixed
    {
        $abstract = $this->aliases->resolve($abstract);

        if ($this->bindings->hasInstance($abstract)) {
            return $this->bindings->getInstance($abstract);
        }

        if (in_array($abstract, $this->buildStack, true)) {
            throw new CircularDependencyException("Circular dependency detected");
        }

        $this->buildStack[] = $abstract;

        $concrete = $this->bindings->getConcrete($abstract) ?? $abstract;

        if (is_callable($concrete)) {
            $object = $concrete($this);
        } else {
            $object = $this->build($concrete);
        }

        array_pop($this->buildStack);

        if ($this->bindings->isShared($abstract)) {
            $this->bindings->setInstance($abstract, $object);
        }

        foreach ($this->extensions->get($abstract) as $ext) {
            $object = $ext($object, $this);
        }

        if ($this->events->hasListeners()) {
            $this->events->dispatchResolving($abstract, $object);
            $this->events->dispatchAfter($abstract, $object);
        }

        return $object;
    }

    private function build(string $class): object
    {
        if (!class_exists($class)) {
            throw new NotFoundException("Class [$class] not found.");
        }

        $reflection = new ReflectionClass($class);
        $constructor = $reflection->getConstructor();

        if (!$constructor) {
            return new $class;
        }

        $args = [];

        foreach ($constructor->getParameters() as $param) {
            $args[] = $this->resolveParameter($class, $param);
        }

        return new $class(...$args);
    }

    private function resolveParameter(string $concrete, ReflectionParameter $param)
    {
        $attributes = $param->getAttributes(Inject::class, ReflectionAttribute::IS_INSTANCEOF);

        if ($attributes) {
            $inject = $attributes[0]->newInstance();
            if (method_exists($inject, 'resolve')) {
                return $inject->resolve($this);
            }
            return $this->make($inject->abstract);
        }

        $type = $param->getType();

        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {

            $abstract = $type->getName();
            $contextual = $this->contextual->get($concrete, $abstract);
            
            return $this->make($contextual ?? $abstract);
        }

        if ($param->isDefaultValueAvailable()) {
            return $param->getDefaultValue();
        }

        if ($param->isVariadic()) {
            return [];
        }

        throw new ContainerException("Unresolvable parameter \${$param->getName()}");
    }

    public function get(string $id): mixed
    {
        return $this->make($id);
    }

    public function has(string $id): bool
    {
        return class_exists($id) || $this->bindings->getConcrete($id) !== null;
    }
}
