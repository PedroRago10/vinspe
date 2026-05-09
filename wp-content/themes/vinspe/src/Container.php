<?php

declare(strict_types=1);

namespace Vinspe;

use RuntimeException;

/**
 * Simple dependency injection container.
 *
 * Supports bind (transient), singleton and make.
 * Requirement 13.6 — PSR-4 autoloading, modular architecture.
 */
final class Container
{
    /** @var array<string, callable> */
    private array $bindings = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /**
     * Register a transient binding.
     * Each call to make() will invoke the factory and return a new instance.
     *
     * @param string   $abstract The abstract identifier (interface or class name).
     * @param callable $factory  A factory callable that receives this container.
     */
    public function bind(string $abstract, callable $factory): void
    {
        $this->bindings[$abstract] = $factory;
    }

    /**
     * Register a singleton binding.
     * The factory is called only once; subsequent calls to make() return the same instance.
     *
     * @param string   $abstract The abstract identifier.
     * @param callable $factory  A factory callable that receives this container.
     */
    public function singleton(string $abstract, callable $factory): void
    {
        $this->bind($abstract, function () use ($abstract, $factory): mixed {
            if (!isset($this->instances[$abstract])) {
                $this->instances[$abstract] = $factory($this);
            }

            return $this->instances[$abstract];
        });
    }

    /**
     * Resolve an abstract from the container.
     *
     * @param string $abstract The abstract identifier to resolve.
     *
     * @throws RuntimeException When no binding is registered for the given abstract.
     */
    public function make(string $abstract): mixed
    {
        if (isset($this->bindings[$abstract])) {
            return ($this->bindings[$abstract])($this);
        }

        throw new RuntimeException(
            sprintf('No binding registered for "%s" in the container.', $abstract)
        );
    }

    /**
     * Check whether a binding exists for the given abstract.
     */
    public function has(string $abstract): bool
    {
        return isset($this->bindings[$abstract]);
    }
}
