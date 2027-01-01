<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\NoSuchLake;
use App\Domain\Uuid;
use Turnout\Pipeline\DomainError;

/** The lake an id is of, to read it or to change it with its laps. Its page and the list on the site follow. */
final readonly class FindLake
{
    public function __construct(private Lakes $lakes, private SiteCopies $site)
    {
    }

    public function by(string $id): Lake|NoSuchLake
    {
        $id = Uuid::from($id);

        return ($id instanceof Uuid ? $this->lakes->of($id) : null) ?? new NoSuchLake();
    }

    public function add(Lake $lake): void
    {
        $this->lakes->add($lake);
        $this->site->follow($lake);
    }

    /**
     * What the owner takes away is gone from their site with the change itself.
     *
     * @template R of Lake|DomainError
     * @param callable(Lake): R $change
     * @return R|NoSuchLake
     */
    public function change(string $id, callable $change): Lake|DomainError
    {
        $id = Uuid::from($id);

        if (!$id instanceof Uuid) {
            return new NoSuchLake();
        }

        return $this->lakes->change($id, function (Lake $lake) use ($change): Lake|DomainError {
            $changed = $change($lake);
            if ($changed instanceof Lake) {
                $this->site->follow($changed);
            }

            return $changed;
        });
    }

    public function remove(Lake $lake): void
    {
        $this->lakes->remove($lake->id, $this->site->followRemoval(...));
    }
}
