<?php
declare(strict_types=1);

namespace Mconnect\LogDbCleaner\Model;

use Mconnect\LogDbCleaner\Model\Target\TargetInterface;

/**
 * Targets registered in etc/di.xml, keyed by code.
 */
class TargetPool
{
    /**
     * @var TargetInterface[]
     */
    private $targets = [];

    /**
     * @param TargetInterface[] $targets
     */
    public function __construct(array $targets = [])
    {
        foreach ($targets as $target) {
            if (!$target instanceof TargetInterface) {
                throw new \InvalidArgumentException(
                    (is_object($target) ? get_class($target) : gettype($target)) . ' must implement ' . TargetInterface::class
                );
            }
            $this->targets[$target->getCode()] = $target;
        }
    }

    /**
     * @return TargetInterface[]
     */
    public function getAll(): array
    {
        return $this->targets;
    }

    /**
     * @param string $code
     * @return TargetInterface|null
     */
    public function get(string $code): ?TargetInterface
    {
        return $this->targets[$code] ?? null;
    }
}
