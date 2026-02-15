<?php

namespace MB\Container\Tests\Fixtures;

use MB\Container\Attributes\Alias;
use MB\Container\Attributes\Inject;
use MB\Container\Attributes\Singleton;
use MB\Container\Attributes\Tag;

interface LoggerInterface {}

class FileLogger implements LoggerInterface {}

class NullLogger implements LoggerInterface {}

class ServiceA
{
    public function __construct(public readonly LoggerInterface $logger) {}
}

class ServiceB
{
    public function __construct(
        public readonly LoggerInterface $logger,
        int $level = 1
    ) {}
}

class ServiceWithAttribute
{
    public function __construct(
        #[Inject(FileLogger::class)]
        LoggerInterface $logger
    ) {}
}

class SingletonService {}

class VariadicService
{
    public function __construct(string ...$items) {}
}

class Unresolvable
{
    public function __construct($param) {}
}

interface CacheInterface {}

class ArrayCache implements CacheInterface {}

class FileCache implements CacheInterface {}

class ServiceWithTwoDeps
{
    public function __construct(
        public readonly LoggerInterface $logger,
        public readonly CacheInterface $cache
    ) {}
}

class ServiceC
{
    public function __construct(public readonly ServiceA $serviceA) {}
}

/** Fixture for registerClass + #[Singleton] */
#[Singleton]
class FixtureWithSingletonAttr {}

/** Fixture for registerClass + #[Alias] */
#[Alias('foo')]
class FixtureWithAliasAttr {}

/** Fixture for registerClass + #[Tag] */
#[Tag('handlers')]
class FixtureWithTagAttr {}

/** Fixture for registerClass with Singleton, Alias, Tag */
#[Singleton]
#[Alias('svc')]
#[Tag('t')]
class FixtureWithAllAttrs {}

/** Fixture for registerClass with no attributes */
class PlainFixture {}
