<?php
declare(strict_types=1);

namespace App\Domain;

final class Layout implements \JsonSerializable
{
    public const int COLS = 12;

    public function __construct(
        public readonly int $x,
        public readonly int $y,
        public readonly int $w,
        public readonly int $h,
    ) {}

    public static function clamped(int $x, int $y, int $w, int $h): self
    {
        $w = self::bound($w, 1, self::COLS);
        $x = self::bound($x, 1, self::COLS - $w + 1);
        return new self($x, max(1, $y), $w, max(1, $h));
    }

    /**
     * Finds the first free place for a widget, looking from the top left.
     *
     * @param  Layout[]  $taken
     */
    public static function firstFree(int $w, int $h, array $taken): self
    {
        // The highest free place is always in row 1 or right below another widget.
        $rows = [1, ...array_map(static fn (Layout $l): int => $l->y + $l->h, $taken)];
        sort($rows);

        foreach ($rows as $y) {
            for ($x = 1; $x <= self::COLS - $w + 1; $x++) {
                $place = self::clamped($x, $y, $w, $h);
                if (array_filter($taken, $place->overlaps(...)) === []) {
                    return $place;
                }
            }
        }

        return self::clamped(1, max($rows), $w, $h);
    }

    private function overlaps(self $other): bool
    {
        return $this->x < $other->x + $other->w && $other->x < $this->x + $this->w
            && $this->y < $other->y + $other->h && $other->y < $this->y + $this->h;
    }

    /** @return array{x:int,y:int,w:int,h:int} */
    public function jsonSerialize(): array
    {
        return ['x' => $this->x, 'y' => $this->y, 'w' => $this->w, 'h' => $this->h];
    }

    private static function bound(int $v, int $min, int $max): int
    {
        return max($min, min($max, $v));
    }
}
