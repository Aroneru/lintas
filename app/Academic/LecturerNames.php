<?php

namespace App\Academic;

use App\Academic\Models\Lecturer;
use App\Support\SimilarNames;
use Illuminate\Support\Str;

/**
 * Lecturers by what people write: their code or their name. Some of them have
 * the same name, and then only the code tells them apart.
 */
final class LecturerNames
{
    /** @var list<Lecturer> */
    private array $everyone = [];

    /** @var array<array-key, Lecturer> By their code in capitals */
    private array $codes = [];

    /** @var array<array-key, non-empty-list<Lecturer>> By their name in capitals */
    private array $names = [];

    /** @param  iterable<Lecturer>  $lecturers */
    public function __construct(iterable $lecturers = [])
    {
        foreach ($lecturers as $lecturer) {
            $this->add($lecturer);
        }
    }

    /** Everyone, in the order that people see them in. */
    public static function known(): self
    {
        return new self(Lecturer::orderBy('name')->orderBy('code')->get());
    }

    public function add(Lecturer $lecturer): void
    {
        $this->everyone[] = $lecturer;
        $this->names[Str::upper($lecturer->name)][] = $lecturer;

        if ($lecturer->code !== null) {
            $this->codes[Str::upper($lecturer->code)] = $lecturer;
        }
    }

    /** @return list<Lecturer> */
    public function all(): array
    {
        return $this->everyone;
    }

    /**
     * There is only one of each code, so it counts before a name.
     *
     * @return list<Lecturer> More than one if several people have this name
     */
    public function find(string $text): array
    {
        $text = Str::upper($text);

        return array_filter([$this->codes[$text] ?? null])
            ?: $this->names[$text]
            ?? array_values(array_filter($this->everyone, fn (Lecturer $lecturer): bool => Str::upper($this->label($lecturer)) === $text));
    }

    /** Who people probably mean with a name that nobody has. */
    public function similar(string $text): ?string
    {
        $similar = new SimilarNames(array_map(fn (Lecturer $lecturer): string => $lecturer->name, $this->everyone), people: true)->find($text);

        return $similar === null ? null : $this->label($this->names[Str::upper($similar)][0]);
    }

    /** The name, and the code if someone else has the same name. */
    public function label(Lecturer $lecturer): string
    {
        return $lecturer->code === null || count($this->names[Str::upper($lecturer->name)]) === 1
            ? $lecturer->name
            : "{$lecturer->name} ({$lecturer->code})";
    }
}
