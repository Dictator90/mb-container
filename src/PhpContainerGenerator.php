<?php

namespace MB\Container;

use ReflectionAttribute;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use MB\Container\Attributes\Inject;

/**
 * Generates a PHP class file for fast resolution (Symfony-like).
 * Only bindings with string concrete and non-callable dependencies are included.
 */
class PhpContainerGenerator
{
    public function __construct(
        private BindingRegistry $bindings,
        private AliasRegistry $aliases,
        private ContextualRegistry $contextual,
        private TagRegistry $tags,
        private ExtensionRegistry $extensions
    ) {}

    /**
     * @param string $uniqueSuffix Optional suffix (e.g. file path) so the generated class name is unique per file
     * @return array{code: string, ids: array<string>, className: string}
     */
    public function generate(string $uniqueSuffix = ''): array
    {
        $definitions = [];
        $stack = [];
        $bindingKeys = array_fill_keys(
            array_map(fn ($k) => $this->aliases->resolve($k), array_keys($this->bindings->all())),
            true
        );

        foreach ($this->bindings->all() as $abstract => $binding) {
            $abstract = $this->aliases->resolve($abstract);
            $concrete = $this->bindings->getConcrete($abstract) ?? $abstract;
            if (is_callable($concrete)) {
                continue;
            }
            if (!is_string($concrete) || !class_exists($concrete)) {
                continue;
            }
            $deps = $this->collectDependencies($abstract, $concrete, $stack, $bindingKeys);
            if ($deps === null) {
                continue;
            }
            $definitions[$abstract] = [
                'concrete' => $concrete,
                'shared' => $this->bindings->isShared($abstract),
                'deps' => $deps,
            ];
        }

        $hash = substr(md5(implode("\n", array_keys($definitions)) . $uniqueSuffix), 0, 12);
        $className = 'CompiledContainer_' . $hash;
        $methodNames = [];
        foreach (array_keys($definitions) as $abstract) {
            $methodNames[$abstract] = 'get_svc_' . substr(md5($abstract), 0, 12);
        }

        $lines = [];
        $lines[] = '<?php';
        $lines[] = '';
        $lines[] = 'namespace MB\Container\Generated;';
        $lines[] = '';
        $lines[] = 'class ' . $className . ' {';
        $lines[] = '    private array $services = [];';
        $lines[] = '    /** @var array<string, string> */';
        $lines[] = '    private array $methods = ' . $this->exportArray($methodNames) . ';';
        $lines[] = '';
        $lines[] = '    public function get(string $id): object {';
        $lines[] = '        return $this->{$this->methods[$id]}();';
        $lines[] = '    }';
        $lines[] = '';

        foreach ($definitions as $abstract => $def) {
            $methodName = $methodNames[$abstract];
            $concrete = $def['concrete'];
            $shared = $def['shared'];
            $deps = $def['deps'];

            $lines[] = '    protected function ' . $methodName . '(): object {';
            if ($shared) {
                $lines[] = '        if (isset($this->services[' . var_export($abstract, true) . '])) {';
                $lines[] = '            return $this->services[' . var_export($abstract, true) . '];';
                $lines[] = '        }';
            }
            $args = [];
            foreach ($deps as $dep) {
                if (isset($dep['abstract'])) {
                    $args[] = '$this->' . $methodNames[$dep['abstract']] . '()';
                } elseif (array_key_exists('default', $dep)) {
                    $args[] = $this->exportValue($dep['default']);
                } elseif (!empty($dep['variadic'])) {
                    $args[] = '[]';
                }
            }
            $lines[] = '        $instance = new \\' . ltrim($concrete, '\\') . '(' . implode(', ', $args) . ');';
            if ($shared) {
                $lines[] = '        $this->services[' . var_export($abstract, true) . '] = $instance;';
            }
            $lines[] = '        return $instance;';
            $lines[] = '    }';
            $lines[] = '';
        }

        $lines[] = '}';
        $lines[] = '';

        return [
            'code' => implode("\n", $lines),
            'ids' => array_keys($definitions),
            'className' => 'MB\\Container\\Generated\\' . $className,
        ];
    }

    /**
     * @param array<string, true> $stack
     * @param array<string, true> $bindingKeys
     * @return array<int, array{abstract?: string, default?: mixed, variadic?: bool}>|null null if not generatable (callable deps, cycle, dep not in bindings)
     */
    private function collectDependencies(string $concreteAbstract, string $concreteClass, array &$stack, array $bindingKeys): ?array
    {
        if (isset($stack[$concreteAbstract])) {
            return null;
        }
        $stack[$concreteAbstract] = true;

        $reflection = new ReflectionClass($concreteClass);
        $constructor = $reflection->getConstructor();
        $deps = [];

        if ($constructor) {
            foreach ($constructor->getParameters() as $param) {
                $dep = $this->compileParameterForPhp($concreteClass, $param);
                if ($dep === null) {
                    unset($stack[$concreteAbstract]);
                    return null;
                }
                if (isset($dep['abstract'])) {
                    $depAbstract = $this->aliases->resolve($dep['abstract']);
                    if (!isset($bindingKeys[$depAbstract])) {
                        unset($stack[$concreteAbstract]);
                        return null;
                    }
                    $depConcrete = $this->bindings->getConcrete($depAbstract) ?? $depAbstract;
                    if (is_callable($depConcrete)) {
                        unset($stack[$concreteAbstract]);
                        return null;
                    }
                    if (!is_string($depConcrete) || !class_exists($depConcrete)) {
                        unset($stack[$concreteAbstract]);
                        return null;
                    }
                    $nested = $this->collectDependencies($depAbstract, $depConcrete, $stack, $bindingKeys);
                    if ($nested === null) {
                        unset($stack[$concreteAbstract]);
                        return null;
                    }
                    $dep['abstract'] = $depAbstract;
                }
                $deps[] = $dep;
            }
        }

        unset($stack[$concreteAbstract]);
        return $deps;
    }

    /**
     * @return array{abstract?: string, default?: mixed, variadic?: bool}|null
     */
    private function compileParameterForPhp(string $concrete, ReflectionParameter $param): ?array
    {
        $attributes = $param->getAttributes(Inject::class, ReflectionAttribute::IS_INSTANCEOF);
        if ($attributes) {
            $inject = $attributes[0]->newInstance();
            if (method_exists($inject, 'resolve')) {
                return null;
            }
            return ['abstract' => $inject->abstract];
        }

        $type = $param->getType();
        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            $needs = $type->getName();
            $contextual = $this->contextual->get($concrete, $needs);
            $give = $contextual ?? $needs;
            if (is_callable($give)) {
                return null;
            }
            return [
                'abstract' => $give,
                'variadic' => $param->isVariadic(),
            ];
        }

        if ($param->isDefaultValueAvailable()) {
            return [
                'default' => $param->getDefaultValue(),
            ];
        }
        if ($param->isVariadic()) {
            return ['variadic' => true, 'default' => []];
        }
        return null;
    }

    private function exportArray(array $arr): string
    {
        $pairs = [];
        foreach ($arr as $k => $v) {
            $pairs[] = var_export($k, true) . ' => ' . var_export($v, true);
        }
        return '[' . implode(', ', $pairs) . ']';
    }

    private function exportValue(mixed $value): string
    {
        return var_export($value, true);
    }
}
