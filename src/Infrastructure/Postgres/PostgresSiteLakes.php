<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Name;
use App\Domain\SiteLakeList;
use App\Domain\SiteLakes;
use App\Domain\SiteSource;
use App\Domain\Words;
use DateTimeImmutable;
use RuntimeException;

use function Safe\json_encode;

/** The one row of the table `site_lakes`. Every change locks it before anything else is read. */
final readonly class PostgresSiteLakes implements SiteLakes
{
    public function __construct(private Database $database)
    {
    }

    public function settings(): SiteLakeList
    {
        $row = $this->row();

        return new SiteLakeList(
            Name::fromTrusted($row->text('title')),
            Words::fromTrusted($row->text('text')),
            $row->number('is_on') === 1,
        );
    }

    public function save(SiteLakeList $list, callable $make): void
    {
        $this->database->atOnce(function () use ($list, $make): void {
            $this->row('FOR UPDATE');
            $this->database->run(
                'UPDATE site_lakes SET title = :title, text = :text, is_on = :is_on, copied_at = NULL'
                . ($list->isOn ? '' : ', content = NULL, source = NULL'),
                [
                    'title' => $list->title->asString(),
                    'text' => $list->text->asString(),
                    'is_on' => $list->isOn ? 1 : 0,
                ],
            );
            $this->rebuild($make);
        });
    }

    public function rebuild(callable $make): void
    {
        $this->database->atOnce(function () use ($make): void {
            $source = $this->row('FOR UPDATE')->textOrNull('source');
            if ($source !== null) {
                $this->database->run(
                    'UPDATE site_lakes SET content = :content, copied_at = NULL',
                    ['content' => self::content($make(StoredSource::read($source)))],
                );
            }
        });
    }

    public function publish(SiteSource $source, callable $make, DateTimeImmutable $now): void
    {
        $this->database->atOnce(function () use ($source, $make, $now): void {
            if ($this->row('FOR UPDATE')->number('is_on') === 1) {
                $this->database->run(
                    'UPDATE site_lakes SET content = :content, source = :source, copied_at = :now',
                    [
                        'content' => self::content($make($source)),
                        'source' => StoredSource::write($source),
                        'now' => Times::write($now),
                    ],
                );
            }
        });
    }

    public function isDue(DateTimeImmutable $before): bool
    {
        return $this->database->rows(
            'SELECT is_on FROM site_lakes WHERE is_on = 1 AND (copied_at IS NULL OR copied_at < :before)',
            ['before' => Times::write($before)],
        ) !== [];
    }

    private function row(string $lock = ''): Row
    {
        return $this->database->rows("SELECT title, text, is_on, source FROM site_lakes $lock")[0]
            ?? throw new RuntimeException('The list of the lakes has no row');
    }

    /** @param ?array<string, mixed> $content */
    private static function content(?array $content): ?string
    {
        return $content === null ? null : json_encode($content);
    }
}
