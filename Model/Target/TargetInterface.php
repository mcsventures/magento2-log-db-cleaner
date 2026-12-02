<?php
declare(strict_types=1);

namespace Mconnect\LogDbCleaner\Model\Target;

/**
 * One kind of data the cleaner can trim.
 */
interface TargetInterface
{
    /**
     * Short code, also used as the settings group id.
     *
     * @return string
     */
    public function getCode(): string;

    /**
     * @return string
     */
    public function getLabel(): string;

    /**
     * Report what a run would remove, without changing anything.
     *
     * Returned keys: available (bool), count (int), size (string), note (string).
     *
     * @return array
     */
    public function preview(): array;

    /**
     * Remove old data until done or until the unix time $deadline is reached.
     *
     * Returned keys: available (bool), removed (int), finished (bool), note (string).
     *
     * @param int $deadline
     * @return array
     */
    public function execute(int $deadline): array;
}
