<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

use function Safe\preg_match;

/** Who made a trail, and their website: the owner's site names them and sends visitors there for files and rules. */
final readonly class TrailSource
{
    private const int LONGEST_URL = 300;
    /**
     * https, a host of two parts or more, a port. No user name or password: they could make it look like another
     * address. Nothing that browsers read in another way than people do: spaces, backslashes, characters nobody sees.
     */
    private const string ADDRESS = '~^https://[\p{L}\p{M}\p{N}-]+(\.[\p{L}\p{M}\p{N}-]+)+(:[0-9]{1,5})?'
        . '([/?#][^\s\p{C}\\\\<>"]*)?$~uD';

    private function __construct(public Name $name, private string $url)
    {
    }

    public static function from(string $name, string $url): self|InvalidValue
    {
        $made = Name::from($name);
        if ($made instanceof InvalidValue) {
            return self::invalid($made->message);
        }

        return mb_strlen($url) <= self::LONGEST_URL && preg_match(self::ADDRESS, $url) === 1
            ? new self($made, $url)
            : self::invalid(sprintf(
                'A website is an address that begins with https://, without a user name, at most %d characters long.',
                self::LONGEST_URL,
            ));
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $name, string $url): self
    {
        $valid = self::from($name, $url);

        return $valid instanceof self ? $valid : throw new RuntimeException('A stored source of a trail is not one');
    }

    public function url(): string
    {
        return $this->url;
    }

    private static function invalid(string $message): InvalidValue
    {
        return new InvalidValue('source', 'INVALID_SOURCE', $message);
    }
}
