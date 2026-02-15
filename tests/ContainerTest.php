<?php

use PHPUnit\Framework\TestCase;
use MB\Container\Container;
use MB\Container\Tests\Fixtures\ArrayCache;
use MB\Container\Tests\Fixtures\CacheInterface;
use MB\Container\Tests\Fixtures\FileCache;
use MB\Container\Tests\Fixtures\FileLogger;
use MB\Container\Tests\Fixtures\LoggerInterface;
use MB\Container\Tests\Fixtures\NullLogger;
use MB\Container\Tests\Fixtures\ServiceA;
use MB\Container\Tests\Fixtures\ServiceB;
use MB\Container\Tests\Fixtures\ServiceC;
use MB\Container\Tests\Fixtures\ServiceWithAttribute;
use MB\Container\Tests\Fixtures\ServiceWithTwoDeps;
use MB\Container\Tests\Fixtures\FixtureWithAliasAttr;
use MB\Container\Tests\Fixtures\FixtureWithAllAttrs;
use MB\Container\Tests\Fixtures\FixtureWithTagAttr;
use MB\Container\Tests\Fixtures\FixtureWithSingletonAttr;
use MB\Container\Tests\Fixtures\PlainFixture;
use MB\Container\Tests\Fixtures\SingletonService;
use MB\Container\Tests\Fixtures\Unresolvable;
use MB\Container\Tests\Fixtures\VariadicService;

class ContainerTest extends TestCase
{
    public function test_basic_bind_and_make(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);

        $service = $c->make(ServiceA::class);

        $this->assertInstanceOf(ServiceA::class, $service);
    }

    public function test_singleton_instance(): void
    {
        $c = new Container();
        $c->singleton(SingletonService::class, SingletonService::class);

        $a = $c->make(SingletonService::class);
        $b = $c->make(SingletonService::class);

        $this->assertSame($a, $b);
    }

    public function test_contextual_binding(): void
    {
        $c = new Container();

        $c->bind(LoggerInterface::class, NullLogger::class);

        $c->when(ServiceA::class)
            ->needs(LoggerInterface::class)
            ->give(FileLogger::class);

        $instance = $c->make(ServiceA::class);

        $this->assertInstanceOf(ServiceA::class, $instance);
    }

    public function test_contextual_binding_with_callable(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, NullLogger::class);

        $c->when(ServiceA::class)
            ->needs(LoggerInterface::class)
            ->give(fn (Container $c) => $c->make(FileLogger::class));

        $instance = $c->make(ServiceA::class);

        $this->assertInstanceOf(ServiceA::class, $instance);
        $this->assertInstanceOf(FileLogger::class, $instance->logger ?? null);
    }

    public function test_attribute_injection(): void
    {
        $c = new Container();
        $instance = $c->make(ServiceWithAttribute::class);

        $this->assertInstanceOf(ServiceWithAttribute::class, $instance);
    }

    public function test_rebinding_hook_called(): void
    {
        $c = new Container();
        $called = false;

        $c->rebinding(LoggerInterface::class, function ($container, $instance) use (&$called) {
            $called = true;
        });

        $c->instance(LoggerInterface::class, new FileLogger());

        $this->assertTrue($called);
    }

    public function test_alias_resolution(): void
    {
        $c = new Container();
        $c->bind(FileLogger::class, FileLogger::class);
        $c->alias(FileLogger::class, 'logger');

        $instance = $c->make('logger');

        $this->assertInstanceOf(FileLogger::class, $instance);
    }

    public function test_has_returns_true_for_alias(): void
    {
        $c = new Container();
        $c->bind(FileLogger::class, FileLogger::class);
        $c->alias(FileLogger::class, 'logger');

        $this->assertTrue($c->has('logger'));
    }

    public function test_tagging_and_tagged(): void
    {
        $c = new Container();

        $c->bind(FileLogger::class, FileLogger::class);
        $c->bind(NullLogger::class, NullLogger::class);

        $c->tag([FileLogger::class, NullLogger::class], 'loggers');

        $loggers = $c->tagged('loggers');

        $this->assertCount(2, $loggers);
        $this->assertContainsOnlyInstancesOf(LoggerInterface::class, $loggers);
    }

    public function test_register_class_singleton_attribute(): void
    {
        $c = new Container();
        $c->registerClass(FixtureWithSingletonAttr::class);

        $a = $c->make(FixtureWithSingletonAttr::class);
        $b = $c->make(FixtureWithSingletonAttr::class);

        $this->assertSame($a, $b);
    }

    public function test_register_class_alias_attribute(): void
    {
        $c = new Container();
        $c->registerClass(FixtureWithAliasAttr::class);

        $byClass = $c->make(FixtureWithAliasAttr::class);
        $byAlias = $c->make('foo');

        $this->assertInstanceOf(FixtureWithAliasAttr::class, $byClass);
        $this->assertInstanceOf(FixtureWithAliasAttr::class, $byAlias);
    }

    public function test_register_class_tag_attribute(): void
    {
        $c = new Container();
        $c->registerClass(FixtureWithTagAttr::class);

        $handlers = $c->tagged('handlers');

        $this->assertCount(1, $handlers);
        $this->assertInstanceOf(FixtureWithTagAttr::class, $handlers[0]);
    }

    public function test_register_class_all_attributes_combined(): void
    {
        $c = new Container();
        $c->registerClass(FixtureWithAllAttrs::class);

        $byClass = $c->make(FixtureWithAllAttrs::class);
        $byAlias = $c->make('svc');
        $this->assertSame($byClass, $byAlias);

        $tagged = $c->tagged('t');
        $this->assertCount(1, $tagged);
        $this->assertSame($byClass, $tagged[0]);
    }

    public function test_register_class_without_attributes(): void
    {
        $c = new Container();
        $c->registerClass(PlainFixture::class);

        $a = $c->make(PlainFixture::class);
        $b = $c->make(PlainFixture::class);

        $this->assertInstanceOf(PlainFixture::class, $a);
        $this->assertNotSame($a, $b);
    }

    public function test_extend_modifies_resolution(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);

        $decorated = null;
        $c->extend(LoggerInterface::class, function (object $instance) use (&$decorated) {
            $decorated = $instance;
            return $instance;
        });

        $c->make(LoggerInterface::class);

        $this->assertInstanceOf(FileLogger::class, $decorated);
    }

    public function test_resolving_callback_called(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);

        $resolved = null;
        $c->resolving(LoggerInterface::class, function (object $instance) use (&$resolved) {
            $resolved = $instance;
        });

        $c->make(LoggerInterface::class);

        $this->assertInstanceOf(FileLogger::class, $resolved);
    }

    public function test_after_resolving_callback_called(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);

        $resolved = null;
        $c->afterResolving(LoggerInterface::class, function (object $instance) use (&$resolved) {
            $resolved = $instance;
        });

        $c->make(LoggerInterface::class);

        $this->assertInstanceOf(FileLogger::class, $resolved);
    }

    public function test_variadic_parameter_resolves_to_empty_array(): void
    {
        $c = new Container();

        $instance = $c->make(VariadicService::class);

        $this->assertInstanceOf(VariadicService::class, $instance);
    }

    public function test_default_value_parameter(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);
        $instance = $c->make(ServiceB::class);

        $this->assertInstanceOf(ServiceB::class, $instance);
    }

    public function test_has_method_returns_true_for_existing_class(): void
    {
        $c = new Container();
        $this->assertTrue($c->has(FileLogger::class));
    }

    public function test_has_method_returns_false_for_non_existing(): void
    {
        $c = new Container();
        $this->assertFalse($c->has('NonExistingClass'));
    }

    public function test_get_throws_not_found_when_has_false(): void
    {
        $this->expectException(\MB\Container\Exceptions\NotFoundException::class);
        $this->expectExceptionMessage('No entry or class found for identifier');

        $c = new Container();
        $c->get('NonExistingClass');
    }

    public function test_circular_dependency_detection(): void
    {
        $this->expectException(\MB\Container\Exceptions\CircularDependencyException::class);

        $c = new Container();

        $c->bind('A', function ($c) {
            return $c->make('B');
        });
        $c->bind('B', function ($c) {
            return $c->make('A');
        });

        $c->make('A');
    }

    public function test_unresolvable_parameter_throws(): void
    {
        $this->expectException(\MB\Container\Exceptions\ContainerException::class);

        $c = new Container();
        $c->make(Unresolvable::class);
    }

    public function test_compiled_container_resolves_correctly(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);
        $c->bind(ServiceA::class, ServiceA::class);

        $c->compile();

        $instance = $c->make(ServiceA::class);

        $this->assertInstanceOf(ServiceA::class, $instance);
    }

    public function test_rebind_after_compile_uses_new_binding(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);
        $c->compile();

        $c->bind(LoggerInterface::class, NullLogger::class);

        $instance = $c->make(LoggerInterface::class);

        $this->assertInstanceOf(NullLogger::class, $instance);
    }

    public function test_contextual_after_compile_uses_new_contextual(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);
        $c->bind(ServiceA::class, ServiceA::class);
        $c->when(ServiceA::class)->needs(LoggerInterface::class)->give(FileLogger::class);
        $c->compile();

        $c->when(ServiceA::class)->needs(LoggerInterface::class)->give(NullLogger::class);

        $instance = $c->make(ServiceA::class);

        $this->assertInstanceOf(ServiceA::class, $instance);
        $this->assertInstanceOf(NullLogger::class, $instance->logger);
    }

    public function test_deep_dependency_chain_resolved(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);
        $c->bind(ServiceA::class, ServiceA::class);
        $c->bind(ServiceC::class, ServiceC::class);

        $instance = $c->make(ServiceC::class);

        $this->assertInstanceOf(ServiceC::class, $instance);
        $this->assertInstanceOf(ServiceA::class, $instance->serviceA);
        $this->assertInstanceOf(FileLogger::class, $instance->serviceA->logger);
    }

    public function test_deep_dependency_chain_after_compile(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);
        $c->bind(ServiceA::class, ServiceA::class);
        $c->bind(ServiceC::class, ServiceC::class);
        $c->compile();

        $instance = $c->make(ServiceC::class);

        $this->assertInstanceOf(ServiceC::class, $instance);
        $this->assertInstanceOf(ServiceA::class, $instance->serviceA);
        $this->assertInstanceOf(FileLogger::class, $instance->serviceA->logger);
    }

    public function test_singleton_after_compile_same_instance(): void
    {
        $c = new Container();
        $c->singleton(LoggerInterface::class, FileLogger::class);
        $c->compile();

        $a = $c->make(LoggerInterface::class);
        $b = $c->make(LoggerInterface::class);

        $this->assertSame($a, $b);
        $this->assertInstanceOf(FileLogger::class, $a);
    }

    public function test_multiple_contextual_different_concretes(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, NullLogger::class);

        $c->when(ServiceA::class)->needs(LoggerInterface::class)->give(FileLogger::class);
        $c->when(ServiceB::class)->needs(LoggerInterface::class)->give(NullLogger::class);

        $serviceA = $c->make(ServiceA::class);
        $serviceB = $c->make(ServiceB::class);

        $this->assertInstanceOf(FileLogger::class, $serviceA->logger);
        $this->assertInstanceOf(NullLogger::class, $serviceB->logger);
    }

    public function test_fluent_contextual_two_dependencies(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, NullLogger::class);
        $c->bind(CacheInterface::class, FileCache::class);

        $c->when(ServiceWithTwoDeps::class)
            ->needs(LoggerInterface::class)
            ->give(FileLogger::class)
            ->needs(CacheInterface::class)
            ->give(ArrayCache::class);

        $instance = $c->make(ServiceWithTwoDeps::class);

        $this->assertInstanceOf(FileLogger::class, $instance->logger);
        $this->assertInstanceOf(ArrayCache::class, $instance->cache);
    }

    public function test_resolving_before_after_resolving_order(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);

        $order = [];
        $c->resolving(LoggerInterface::class, function (object $instance) use (&$order) {
            $order[] = 'resolving';
        });
        $c->afterResolving(LoggerInterface::class, function (object $instance) use (&$order) {
            $order[] = 'afterResolving';
        });

        $c->make(LoggerInterface::class);

        $this->assertSame(['resolving', 'afterResolving'], $order);
    }

    public function test_extend_chain_multiple_extenders(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);

        $chain = [];
        $c->extend(LoggerInterface::class, function (object $instance) use (&$chain) {
            $chain[] = 1;
            return $instance;
        });
        $c->extend(LoggerInterface::class, function (object $instance) use (&$chain) {
            $chain[] = 2;
            return $instance;
        });

        $instance = $c->make(LoggerInterface::class);

        $this->assertInstanceOf(FileLogger::class, $instance);
        $this->assertSame([1, 2], $chain);
    }

    public function test_instance_after_compile_returns_same_instance(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);
        $c->compile();

        $injected = new NullLogger();
        $c->instance(LoggerInterface::class, $injected);

        $resolved = $c->make(LoggerInterface::class);

        $this->assertSame($injected, $resolved);
        $this->assertInstanceOf(NullLogger::class, $resolved);
    }

    public function test_tagged_preserves_singleton_instances(): void
    {
        $c = new Container();
        $c->singleton(FileLogger::class, FileLogger::class);
        $c->bind(NullLogger::class, NullLogger::class);
        $c->tag([FileLogger::class, NullLogger::class], 'loggers');

        $loggers = $c->tagged('loggers');

        $this->assertCount(2, $loggers);
        $this->assertSame($loggers[0], $c->make(FileLogger::class));
    }

    public function test_alias_resolution_through_compiled(): void
    {
        $c = new Container();
        $c->singleton(FileLogger::class, FileLogger::class);
        $c->alias(FileLogger::class, 'logger');
        $c->compile();

        $byAlias = $c->make('logger');
        $byClass = $c->make(FileLogger::class);

        $this->assertInstanceOf(FileLogger::class, $byAlias);
        $this->assertSame($byAlias, $byClass);
    }

    public function test_not_found_exception_message_contains_identifier(): void
    {
        $c = new Container();

        $this->expectException(\MB\Container\Exceptions\NotFoundException::class);
        $this->expectExceptionMessage('NonExistingEntry');

        $c->get('NonExistingEntry');
    }

    public function test_class_not_found_exception_message(): void
    {
        $c = new Container();
        $c->bind('FakeAbstract', 'NonExistentClassName');

        $this->expectException(\MB\Container\Exceptions\NotFoundException::class);
        $this->expectExceptionMessage('NonExistentClassName');

        $c->make('FakeAbstract');
    }

    public function test_circular_dependency_exception_message(): void
    {
        $c = new Container();
        $c->bind('A', fn (Container $c) => $c->make('B'));
        $c->bind('B', fn (Container $c) => $c->make('A'));

        $this->expectException(\MB\Container\Exceptions\CircularDependencyException::class);
        $this->expectExceptionMessage('Circular dependency');

        $c->make('A');
    }

    public function test_extend_then_compile_applies_extension(): void
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);
        $c->extend(LoggerInterface::class, function (object $instance) {
            return $instance;
        });
        $c->compile();

        $instance = $c->make(LoggerInterface::class);

        $this->assertInstanceOf(FileLogger::class, $instance);
    }

    public function test_rebinding_called_on_bind_after_instance(): void
    {
        $c = new Container();
        $rebound = [];
        $c->rebinding(LoggerInterface::class, function (Container $c, object $old) use (&$rebound) {
            $rebound[] = $old;
        });

        $first = new FileLogger();
        $c->instance(LoggerInterface::class, $first);
        $this->assertCount(1, $rebound);
        $this->assertSame($first, $rebound[0]);

        $c->bind(LoggerInterface::class, NullLogger::class);
        $this->assertCount(2, $rebound);
        $this->assertInstanceOf(FileLogger::class, $rebound[1]);
    }

    public function test_compile_to_file_resolves_correctly(): void
    {
        $path = sys_get_temp_dir() . '/mb_container_compiled_' . uniqid('', true) . '.php';
        try {
            $c = new Container();
            $c->setCompiledRepository(new \MB\Container\CompiledRepository());
            $c->bind(LoggerInterface::class, FileLogger::class);
            $c->bind(ServiceA::class, ServiceA::class);
            $c->compileToFile($path);

            $this->assertFileExists($path);

            $service = $c->make(ServiceA::class);
            $this->assertInstanceOf(ServiceA::class, $service);
            $this->assertInstanceOf(FileLogger::class, $service->logger);

            $logger = $c->make(LoggerInterface::class);
            $this->assertInstanceOf(FileLogger::class, $logger);
        } finally {
            if (file_exists($path)) {
                @unlink($path);
            }
        }
    }

    public function test_rebind_after_compile_to_file_uses_fallback(): void
    {
        $path = sys_get_temp_dir() . '/mb_container_compiled_' . uniqid('', true) . '.php';
        try {
            $c = new Container();
            $c->setCompiledRepository(new \MB\Container\CompiledRepository());
            $c->bind(LoggerInterface::class, FileLogger::class);
            $c->compileToFile($path);

            $c->bind(LoggerInterface::class, NullLogger::class);

            $instance = $c->make(LoggerInterface::class);
            $this->assertInstanceOf(NullLogger::class, $instance);
        } finally {
            if (file_exists($path)) {
                @unlink($path);
            }
        }
    }

    public function test_compile_to_file_singleton_same_instance(): void
    {
        $path = sys_get_temp_dir() . '/mb_container_compiled_' . uniqid('', true) . '.php';
        try {
            $c = new Container();
            $c->setCompiledRepository(new \MB\Container\CompiledRepository());
            $c->singleton(LoggerInterface::class, FileLogger::class);
            $c->compileToFile($path);

            $a = $c->make(LoggerInterface::class);
            $b = $c->make(LoggerInterface::class);

            $this->assertSame($a, $b);
            $this->assertInstanceOf(FileLogger::class, $a);
        } finally {
            if (file_exists($path)) {
                @unlink($path);
            }
        }
    }
}
