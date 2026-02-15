<?php

use PHPUnit\Framework\TestCase;
use MB\Container\Container;
use MB\Container\Attributes\Inject;

interface LoggerInterface {}
class FileLogger implements LoggerInterface {}
class NullLogger implements LoggerInterface {}

class ServiceA {
    public function __construct(LoggerInterface $logger) {}
}

class ServiceB {
    public function __construct(
        LoggerInterface $logger,
        int $level = 1
    ) {}
}

class ServiceWithAttribute {
    public function __construct(
        #[Inject(FileLogger::class)]
        LoggerInterface $logger
    ) {}
}

class SingletonService {}

class VariadicService {
    public function __construct(string ...$items) {}
}

class ContainerTest extends TestCase
{
    public function test_basic_bind_and_make()
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);

        $service = $c->make(ServiceA::class);

        $this->assertInstanceOf(ServiceA::class, $service);
    }

    public function test_singleton_instance()
    {
        $c = new Container();
        $c->singleton(SingletonService::class, SingletonService::class);

        $a = $c->make(SingletonService::class);
        $b = $c->make(SingletonService::class);

        $this->assertSame($a, $b);
    }

    public function test_contextual_binding()
    {
        $c = new Container();

        $c->bind(LoggerInterface::class, NullLogger::class);

        $c->when(ServiceA::class)
            ->needs(LoggerInterface::class)
            ->give(FileLogger::class);

        $instance = $c->make(ServiceA::class);

        $this->assertInstanceOf(ServiceA::class, $instance);
    }

    public function test_attribute_injection()
    {
        $c = new Container();
        $instance = $c->make(ServiceWithAttribute::class);

        $this->assertInstanceOf(ServiceWithAttribute::class, $instance);
    }

    public function test_rebinding_hook_called()
    {
        $c = new Container();
        $called = false;

        $c->rebinding(LoggerInterface::class, function ($container, $instance) use (&$called) {
            $called = true;
        });

        $c->instance(LoggerInterface::class, new FileLogger());

        $this->assertTrue($called);
    }

    public function test_alias_resolution()
    {
        $c = new Container();
        $c->bind(FileLogger::class, FileLogger::class);
        $c->alias(FileLogger::class, 'logger');

        $instance = $c->make('logger');

        $this->assertInstanceOf(FileLogger::class, $instance);
    }

    public function test_tagging_and_tagged()
    {
        $c = new Container();

        $c->bind(FileLogger::class, FileLogger::class);
        $c->bind(NullLogger::class, NullLogger::class);

        $c->tag([FileLogger::class, NullLogger::class], 'loggers');

        $loggers = $c->tagged('loggers');

        $this->assertCount(2, $loggers);
        $this->assertContainsOnlyInstancesOf(LoggerInterface::class, $loggers);
    }

    public function test_variadic_parameter_resolves_to_empty_array()
    {
        $c = new Container();

        $instance = $c->make(VariadicService::class);

        $this->assertInstanceOf(VariadicService::class, $instance);
    }

    public function test_default_value_parameter()
    {
        $c = new Container();
        $c->bind(LoggerInterface::class, FileLogger::class);
        $instance = $c->make(ServiceB::class);

        $this->assertInstanceOf(ServiceB::class, $instance);
    }

    public function test_has_method_returns_true_for_existing_class()
    {
        $c = new Container();
        $this->assertTrue($c->has(FileLogger::class));
    }

    public function test_has_method_returns_false_for_non_existing()
    {
        $c = new Container();
        $this->assertFalse($c->has('NonExistingClass'));
    }

    public function test_circular_dependency_detection()
    {
        $this->expectException(\MB\Container\Exceptions\CircularDependencyException::class);

        $c = new Container();

        $c->bind('A', function ($c) { return $c->make('B'); });
        $c->bind('B', function ($c) { return $c->make('A'); });

        $c->make('A');
    }

    public function test_unresolvable_parameter_throws()
    {
        $this->expectException(\MB\Container\Exceptions\ContainerException::class);

        $c = new Container();



        $c->make(Unresolvable::class);
    }
}

class Unresolvable {
    public function __construct($param) {}
}
