<?php

/**
 * Realistic container benchmark: resolve graph of dependencies with and without compilation.
 * Run from project root: php benchmarks/container_benchmark.php
 *
 * Optional comparison with Laravel / Symfony:
 *   composer require --dev illuminate/container
 *   composer require --dev symfony/dependency-injection
 */

require __DIR__ . '/../vendor/autoload.php';

const WARMUP_ITERATIONS = 500;
const MEASURE_ITERATIONS = 25_000;

// --- Benchmark fixture classes (self-contained, prefixed to avoid collisions) ---

interface BenchLoggerInterface {}
interface BenchCacheInterface {}
interface BenchMailerInterface {}

class BenchFileLogger implements BenchLoggerInterface {}
class BenchArrayCache implements BenchCacheInterface {}
class BenchSmtpMailer implements BenchMailerInterface {}

class BenchOrderService
{
    public function __construct(
        public readonly BenchLoggerInterface $logger,
        public readonly BenchCacheInterface $cache
    ) {}
}

class BenchUserService
{
    public function __construct(
        public readonly BenchCacheInterface $cache,
        public readonly BenchMailerInterface $mailer
    ) {}
}

class BenchAppService
{
    public function __construct(
        public readonly BenchOrderService $orderService,
        public readonly BenchUserService $userService
    ) {}
}

// ---

use MB\Container\CompiledRepository;
use MB\Container\Container;

function registerMbBindings(Container $c): void
{
    $c->bind(BenchLoggerInterface::class, BenchFileLogger::class);
    $c->bind(BenchCacheInterface::class, BenchArrayCache::class);
    $c->bind(BenchMailerInterface::class, BenchSmtpMailer::class);
    $c->bind(BenchOrderService::class, BenchOrderService::class);
    $c->bind(BenchUserService::class, BenchUserService::class);
    $c->bind(BenchAppService::class, BenchAppService::class);
}

/** @return string[] */
function resolveTargets(): array
{
    return [
        BenchLoggerInterface::class,
        BenchCacheInterface::class,
        BenchMailerInterface::class,
        BenchOrderService::class,
        BenchUserService::class,
        BenchAppService::class,
    ];
}

function runWarmup(Container $c, array $targets): void
{
    for ($i = 0; $i < WARMUP_ITERATIONS; $i++) {
        foreach ($targets as $abstract) {
            $c->make($abstract);
        }
    }
}

function runMeasure(Container $c, array $targets): array
{
    $start = microtime(true);
    for ($i = 0; $i < MEASURE_ITERATIONS; $i++) {
        foreach ($targets as $abstract) {
            $c->make($abstract);
        }
    }
    $duration = microtime(true) - $start;
    $totalResolves = MEASURE_ITERATIONS * count($targets);
    return [
        'ms' => round($duration * 1000, 2),
        'per_sec' => round($totalResolves / $duration, 0),
    ];
}

// --- Scenario 1: Without compile (empty compiled repository so no factories used) ---
$containerWithout = new Container();
$containerWithout->setCompiledRepository(new CompiledRepository());
registerMbBindings($containerWithout);
$targets = resolveTargets();
runWarmup($containerWithout, $targets);
$resultWithout = runMeasure($containerWithout, $targets);

// --- Scenario 2: With compile ---
$containerWith = new Container();
registerMbBindings($containerWith);
$containerWith->compile();
runWarmup($containerWith, $targets);
$resultWith = runMeasure($containerWith, $targets);

// --- Scenario 3: compileToFile (PHP class) ---
$pathPhp = sys_get_temp_dir() . '/mb_bench_compiled_' . uniqid('', true) . '.php';
$containerPhp = new Container();
$containerPhp->setCompiledRepository(new CompiledRepository());
registerMbBindings($containerPhp);
$containerPhp->compileToFile($pathPhp);
runWarmup($containerPhp, $targets);
$resultPhp = runMeasure($containerPhp, $targets);
@unlink($pathPhp);

// --- Optional: Laravel ---
$resultLaravel = null;
if (class_exists(\Illuminate\Container\Container::class)) {
    $laravel = new \Illuminate\Container\Container();
    $laravel->bind(BenchLoggerInterface::class, BenchFileLogger::class);
    $laravel->bind(BenchCacheInterface::class, BenchArrayCache::class);
    $laravel->bind(BenchMailerInterface::class, BenchSmtpMailer::class);
    $laravel->bind(BenchOrderService::class, BenchOrderService::class);
    $laravel->bind(BenchUserService::class, BenchUserService::class);
    $laravel->bind(BenchAppService::class, BenchAppService::class);
    for ($i = 0; $i < WARMUP_ITERATIONS; $i++) {
        foreach ($targets as $abstract) {
            $laravel->make($abstract);
        }
    }
    $start = microtime(true);
    for ($i = 0; $i < MEASURE_ITERATIONS; $i++) {
        foreach ($targets as $abstract) {
            $laravel->make($abstract);
        }
    }
    $duration = microtime(true) - $start;
    $totalResolves = MEASURE_ITERATIONS * count($targets);
    $resultLaravel = [
        'ms' => round($duration * 1000, 2),
        'per_sec' => round($totalResolves / $duration, 0),
    ];
}

// --- Optional: Symfony ---
$resultSymfony = null;
if (class_exists(\Symfony\Component\DependencyInjection\ContainerBuilder::class)) {
    $builder = new \Symfony\Component\DependencyInjection\ContainerBuilder();
    $builder->register(BenchLoggerInterface::class, BenchFileLogger::class)->setPublic(true);
    $builder->register(BenchCacheInterface::class, BenchArrayCache::class)->setPublic(true);
    $builder->register(BenchMailerInterface::class, BenchSmtpMailer::class)->setPublic(true);
    $builder->register(BenchOrderService::class, BenchOrderService::class)->setPublic(true)->setAutowired(true);
    $builder->register(BenchUserService::class, BenchUserService::class)->setPublic(true)->setAutowired(true);
    $builder->register(BenchAppService::class, BenchAppService::class)->setPublic(true)->setAutowired(true);
    $builder->compile();
    for ($i = 0; $i < WARMUP_ITERATIONS; $i++) {
        foreach ($targets as $abstract) {
            $builder->get($abstract);
        }
    }
    $start = microtime(true);
    for ($i = 0; $i < MEASURE_ITERATIONS; $i++) {
        foreach ($targets as $abstract) {
            $builder->get($abstract);
        }
    }
    $duration = microtime(true) - $start;
    $totalResolves = MEASURE_ITERATIONS * count($targets);
    $resultSymfony = [
        'ms' => round($duration * 1000, 2),
        'per_sec' => round($totalResolves / $duration, 0),
    ];
}

// --- Output ---
$totalResolves = MEASURE_ITERATIONS * count($targets);
echo "Container benchmark (resolves = " . number_format($totalResolves) . " per scenario)\n";
echo str_repeat('-', 60) . "\n";
echo sprintf("MB (no compile):  %s ms, %s resolves/s\n", $resultWithout['ms'], number_format($resultWithout['per_sec']));
echo sprintf("MB (compile):     %s ms, %s resolves/s\n", $resultWith['ms'], number_format($resultWith['per_sec']));
echo sprintf("MB (PHP file):    %s ms, %s resolves/s\n", $resultPhp['ms'], number_format($resultPhp['per_sec']));
if ($resultLaravel !== null) {
    echo sprintf("Laravel:          %s ms, %s resolves/s\n", $resultLaravel['ms'], number_format($resultLaravel['per_sec']));
}
if ($resultSymfony !== null) {
    echo sprintf("Symfony:          %s ms, %s resolves/s\n", $resultSymfony['ms'], number_format($resultSymfony['per_sec']));
}
echo str_repeat('-', 60) . "\n";
$ratio = $resultWithout['ms'] / max(0.001, $resultWith['ms']);
echo sprintf("MB compile is %.2fx faster than MB without compile.\n", $ratio);
$ratioPhp = $resultWithout['ms'] / max(0.001, $resultPhp['ms']);
echo sprintf("MB PHP file is %.2fx faster than MB without compile.\n", $ratioPhp);
echo "Summary (MB PHP file vs others):\n";
$phpMs = $resultPhp['ms'];
foreach (
    array_filter(
        [
            'Laravel' => $resultLaravel,
            'Symfony' => $resultSymfony,
        ]
    ) as $name => $other
) {
    $otherMs = max(0.001, $other['ms']);
    if ($phpMs < $otherMs) {
        echo sprintf("  %s:  MB %.2fx faster\n", $name, $otherMs / $phpMs);
    } else {
        echo sprintf("  %s:  MB %.2fx slower\n", $name, $phpMs / $otherMs);
    }
}
