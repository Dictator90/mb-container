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
use MB\Container\Attributes\Alias as AliasAttribute;
use MB\Container\Attributes\Inject;
use MB\Container\Attributes\Singleton as SingletonAttribute;
use MB\Container\Attributes\Tag as TagAttribute;

class Container implements ContainerInterface
{
    private array $buildStack = [];

    private ?CompiledRepository $compiled = null;

    /** @var object|null Instance of generated container class (MB\Container\Generated\CompiledContainer_*) */
    private ?object $generatedContainer = null;

    /** @var array<string, true> Ids that have a method in the generated container */
    private array $generatedIds = [];

    /** @var array<string, true> Ids invalidated after compileToFile (bind/instance/give) */
    private array $invalidatedIds = [];

    public function __construct(
        private readonly BindingRegistry $bindings = new BindingRegistry(),
        private readonly AliasRegistry $aliases = new AliasRegistry(),
        private readonly ContextualRegistry $contextual = new ContextualRegistry(),
        private readonly TagRegistry $tags = new TagRegistry(),
        private readonly ExtensionRegistry $extensions = new ExtensionRegistry(),
        private readonly EventDispatcher $events = new EventDispatcher(),
        private readonly RebindingRegistry $rebindings = new RebindingRegistry()
    ) {}

    public function setCompiledRepository(CompiledRepository $repo): void
    {
        $this->compiled = $repo;
    }

    public function compile(): void
    {
        $compiler = new DefinitionCompiler(
            $this->bindings,
            $this->aliases,
            $this->contextual,
            $this->tags,
            $this->extensions
        );
        $this->compiled = new CompiledRepository();
        $this->compiled->store($compiler->compileAll());
    }

    public function compileToFile(string $path): void
    {
        $generator = new PhpContainerGenerator(
            $this->bindings,
            $this->aliases,
            $this->contextual,
            $this->tags,
            $this->extensions
        );
        $result = $generator->generate($path);
        file_put_contents($path, $result['code']);
        require_once $path;
        $this->generatedContainer = new $result['className']();
        $this->generatedIds = array_fill_keys($result['ids'], true);
        $this->invalidatedIds = [];
    }

    public function invalidateCompiled(string $abstract): void
    {
        $this->invalidatedIds[$abstract] = true;
        if ($this->compiled !== null) {
            $this->compiled->remove($abstract);
        }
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
        $this->invalidateCompiled($abstract);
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
        $this->invalidateCompiled($abstract);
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
        return new ContextualBuilder($this->contextual, $this->aliases->resolve($concrete), $this);
    }

    public function tag(array $abstracts, string $tag): void
    {
        $this->tags->tag($abstracts, $tag);
    }

    /**
     * Register a class and apply class attributes: Singleton, Alias, Tag.
     */
    public function registerClass(string $class): void
    {
        $reflection = new ReflectionClass($class);
        $shared = false;
        foreach ($reflection->getAttributes(SingletonAttribute::class, ReflectionAttribute::IS_INSTANCEOF) as $_) {
            $shared = true;
            break;
        }
        $this->bind($class, $class, $shared);
        foreach ($reflection->getAttributes(AliasAttribute::class, ReflectionAttribute::IS_INSTANCEOF) as $attr) {
            $instance = $attr->newInstance();
            $this->alias($class, $instance->alias);
        }
        foreach ($reflection->getAttributes(TagAttribute::class, ReflectionAttribute::IS_INSTANCEOF) as $attr) {
            $instance = $attr->newInstance();
            $this->tag([$class], $instance->tag);
        }
    }

    public function extend(string $abstract, callable $closure): void
    {
        $this->extensions->extend($abstract, $closure);
    }

    public function resolving(string $abstract, callable $callback): void
    {
        $this->events->resolving($abstract, $callback);
    }

    public function afterResolving(string $abstract, callable $callback): void
    {
        $this->events->afterResolving($abstract, $callback);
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

        $useGenerated = $this->generatedContainer !== null
            && isset($this->generatedIds[$abstract])
            && !isset($this->invalidatedIds[$abstract]);

        if ($useGenerated) {
            $object = $this->generatedContainer->get($abstract);
            if ($this->extensions->hasAny()) {
                $extensions = $this->extensions->get($abstract);
                if ($extensions !== []) {
                    foreach ($extensions as $ext) {
                        $object = $ext($object, $this);
                    }
                }
            }
        } else {
            if (in_array($abstract, $this->buildStack, true)) {
                throw new CircularDependencyException("Circular dependency detected");
            }
            $this->buildStack[] = $abstract;

            $factory = $this->compiled?->getFactory($abstract);

            if ($factory !== null) {
                $object = $factory($this);
            } else {
                $concrete = $this->bindings->getConcrete($abstract) ?? $abstract;

                if (is_callable($concrete)) {
                    $object = $concrete($this);
                } else {
                    $object = $this->build($concrete);
                }
            }

            if ($this->extensions->hasAny()) {
                $extensions = $this->extensions->get($abstract);
                if ($extensions !== []) {
                    foreach ($extensions as $ext) {
                        $object = $ext($object, $this);
                    }
                }
            }

            array_pop($this->buildStack);
        }

        if ($this->bindings->isShared($abstract)) {
            $this->bindings->setInstance($abstract, $object);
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
            $resolved = $this->resolveParameter($class, $param);
            if ($param->isVariadic() && is_array($resolved)) {
                $args = array_merge($args, $resolved);
            } else {
                $args[] = $resolved;
            }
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
            $give = $contextual ?? $abstract;

            if (is_callable($give)) {
                return $give($this);
            }
            return $this->make($give);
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
        if (!$this->has($id)) {
            throw new NotFoundException("No entry or class found for identifier [{$id}].");
        }
        return $this->make($id);
    }

    public function has(string $id): bool
    {
        $resolved = $this->aliases->resolve($id);
        return class_exists($resolved) || $this->bindings->getConcrete($resolved) !== null;
    }
}
