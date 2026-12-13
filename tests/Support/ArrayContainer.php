<?php

declare(strict_types=1);

namespace KaririCode\ErrorHandling\Tests\Support;

use KaririCode\Contract\DI\BindableContainer;
use LogicException;

/**
 * A BindableContainer that passes itself to the factories and keeps the
 * first result of a singleton, as kariricode/dependency-injection does,
 * without its autowiring.
 */
final class ArrayContainer implements BindableContainer
{
    /** @var array<string, array{callable|string|null, bool}> */
    private array $bindings = [];

    /** @var array<string, mixed> */
    private array $resolved = [];

    /** @var array<string, int> how often each factory ran */
    public array $builds = [];

    #[\Override]
    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->resolved)) {
            return $this->resolved[$id];
        }

        [$concrete, $singleton] = $this->bindings[$id] ?? throw new LogicException("No entry {$id}.");

        if (!is_callable($concrete)) {
            throw new LogicException("The entry {$id} is not a factory.");
        }

        $this->builds[$id] = ($this->builds[$id] ?? 0) + 1;
        $service = $concrete($this);

        if ($singleton) {
            $this->resolved[$id] = $service;
        }

        return $service;
    }

    #[\Override]
    public function has(string $id): bool
    {
        return array_key_exists($id, $this->resolved) || isset($this->bindings[$id]);
    }

    #[\Override]
    public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void
    {
        $this->bindings[$abstract] = [$concrete, $singleton];
    }

    #[\Override]
    public function instance(string $abstract, mixed $value): void
    {
        $this->resolved[$abstract] = $value;
    }
}
