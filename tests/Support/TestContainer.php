<?php

declare(strict_types=1);

namespace DDD\Tests\Translations\Support;

use ReflectionClass;
use Symfony\Component\DependencyInjection\Container;

/** The suite's minimal container: services are resolved by instantiating the requested class */
class TestContainer extends Container
{
    protected array $testInstances = [];

    public function get(string $id, int $invalidBehavior = self::EXCEPTION_ON_INVALID_REFERENCE): ?object
    {
        if (!isset($this->testInstances[$id])) {
            if (!class_exists($id)) {
                return null;
            }
            $reflectionClass = new ReflectionClass($id);
            $this->testInstances[$id] = $reflectionClass->getConstructor()
            && $reflectionClass->getConstructor()->getNumberOfRequiredParameters() > 0
                ? $reflectionClass->newInstanceWithoutConstructor()
                : new $id();
        }
        return $this->testInstances[$id];
    }

    /**
     * Puts an instance in place of a service id (e.g. 'logger'), until removeTestInstance()
     *
     * @param string $id
     * @param object $instance
     * @return void
     */
    public function setTestInstance(string $id, object $instance): void
    {
        $this->testInstances[$id] = $instance;
    }

    /**
     * @param string $id
     * @return void
     */
    public function removeTestInstance(string $id): void
    {
        unset($this->testInstances[$id]);
    }

    public function has(string $id): bool
    {
        return class_exists($id) || parent::has($id);
    }
}
