<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Bootstrap;

use LogicException;
use MyParcelNL\Pdk\Base\Pdk;
use MyParcelNL\Pdk\Base\Repository\Repository;
use Symfony\Contracts\Service\ResetInterface;

final class MockPdk extends Pdk
{
    /**
     * Make every repository that the container has created forget what it remembers, as a new request would.
     */
    public function flushRepositoryMemo(): void
    {
        foreach ($this->getResolvedRepositories() as $repository) {
            (fn () => $this->flushMemo())->call($repository);
        }
    }

    /**
     * The reset of repositories between tests. Call reset() on every repository that the container has created and
     * that implements ResetInterface, including the ones a test registered with set(). Then make every created
     * repository forget what it remembers. Services that do not extend Repository are reset through
     * TestCase::getResetServices().
     */
    public function resetRepositories(): void
    {
        foreach ($this->getResolvedRepositories() as $repository) {
            if ($repository instanceof ResetInterface) {
                $repository->reset();
            }
        }

        $this->flushRepositoryMemo();
    }

    /**
     * @param  string $key
     * @param  mixed  $value
     *
     * @return void
     */
    public function set(string $key, $value): void
    {
        $this->container->set($key, $value);
    }

    /**
     * @return \MyParcelNL\Pdk\Base\Repository\Repository[]
     */
    private function getResolvedRepositories(): array
    {
        if (! property_exists($this->container, 'resolvedEntries')) {
            throw new LogicException(
                sprintf('%s has no $resolvedEntries property, so repositories cannot be reset.', get_class($this->container))
            );
        }

        $resolvedEntries = (fn (): array => $this->resolvedEntries)->call($this->container);

        return array_filter($resolvedEntries, static function ($entry): bool {
            return $entry instanceof Repository;
        });
    }
}
