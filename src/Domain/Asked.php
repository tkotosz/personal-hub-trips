<?php

declare(strict_types=1);

namespace App\Domain;

use Closure;

/**
 * What another service was asked, waited for only when the answer is needed. So a page asks for all it needs first, and
 * waits as long as the slowest answer takes, not for one after the other.
 *
 * @template-covariant T
 */
final readonly class Asked
{
    /** @param Closure(): T $wait */
    public function __construct(private Closure $wait)
    {
    }

    /**
     * @return T
     * @throws SourceUnavailable
     */
    public function answer(): mixed
    {
        return ($this->wait)();
    }
}
