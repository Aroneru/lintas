<?php

namespace App\Scheduling\Import;

use App\Academic\GroupNames;
use App\Academic\Models\Course;
use App\Academic\Models\Lecturer;
use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use App\Support\SimilarNames;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The courses, groups and lecturers that a file mentions. It makes the ones
 * that nobody used before, but doesn't save them.
 */
final class FileNames
{
    /** Any fixed number works, as long as nothing else uses it. */
    private const int LOCK = 7_200_502;

    /** @var array<array-key, Course> By their code in capitals */
    private array $courses;

    private GroupNames $groups;

    /** @var list<Lecturer> */
    private array $everyone;

    /** @var array<array-key, non-empty-list<Lecturer>> By their code or name in capitals */
    private array $lecturers;

    public function __construct(private readonly Term $term)
    {
        $this->courses = Course::orderBy('id')->get()->keyBy(fn (Course $course): string => Str::upper($course->code))->all();
        $this->groups = new GroupNames(StudentGroup::where('term_id', $term->id)->orderBy('id')->get());
        $this->everyone = array_values(Lecturer::orderBy('id')->get()->all());

        $codes = $names = [];
        foreach ($this->everyone as $lecturer) {
            $names[Str::upper($lecturer->name)][] = $lecturer;
            if ($lecturer->code !== null) {
                $codes[Str::upper($lecturer->code)] = [$lecturer];
            }
        }
        // There is only one of each code, so it counts before a name.
        $this->lecturers = $codes + $names;
    }

    /**
     * Lets one transaction at a time add names, so two people who use a new
     * course at the same moment don't add it twice.
     */
    public static function lock(): void
    {
        DB::select('select pg_advisory_xact_lock(?)', [self::LOCK]);
    }

    public function course(string $code): ?Course
    {
        return $this->courses[Str::upper($code)] ?? null;
    }

    public function addCourse(string $code, string $name): Course
    {
        return $this->courses[Str::upper($code)] = new Course(['code' => $code, 'name' => $name]);
    }

    public function group(int $semester, string $name): StudentGroup
    {
        $group = $this->groups->find($semester, $name);

        if ($group === null) {
            $this->groups->add($group = new StudentGroup([
                'term_id' => $this->term->id, 'semester' => $semester, 'name' => $name, 'parent_id' => null, 'size' => null,
            ]));
        }

        return $group;
    }

    /**
     * @param  string  $text  A code or a name
     * @return non-empty-list<Lecturer> More than one if several people have this name
     */
    public function lecturers(string $text): array
    {
        $key = Str::upper($text);

        if (! isset($this->lecturers[$key])) {
            $this->everyone[] = $new = new Lecturer(['code' => null, 'name' => $text]);
            $this->lecturers[$key] = [$new];
        }

        return $this->lecturers[$key];
    }

    /**
     * What saving the file would add. A name that is written in two ways would
     * be two people or two groups, and then nobody finds their overlaps. So
     * this also says which other name each of them looks like.
     *
     * @return array{
     *     courses: list<array{name: string, similar: string|null}>,
     *     groups: list<array{name: string, semester: int|null, parent: string|null, similar: string|null}>,
     *     lecturers: list<array{name: string, similar: string|null}>,
     * }
     */
    public function added(): array
    {
        $courses = $this->describe($this->courses, fn (Course $course): string => $course->code);
        $lecturers = $this->describe($this->everyone, fn (Lecturer $lecturer): string => $lecturer->name, people: true);
        $groups = [];
        foreach (collect($this->groups->all())->sortBy('semester')->groupBy(fn (StudentGroup $group): string => (string) $group->semester) as $semester) {
            array_push($groups, ...$this->describe($semester, fn (StudentGroup $group): string => $group->name));
        }

        return [
            'courses' => array_map(fn (array $new): array => [
                'name' => $new[0]->recordedName(),
                'similar' => $new[1] === null ? null : $this->course($new[1])?->recordedName(),
            ], $courses),
            'groups' => array_map(fn (array $new): array => [
                'name' => $new[0]->name,
                'semester' => $new[0]->semester,
                'parent' => $this->groups->parent($new[0])?->name,
                'similar' => $new[1],
            ], $groups),
            'lecturers' => array_map(fn (array $new): array => ['name' => $new[0]->name, 'similar' => $new[1]], $lecturers),
        ];
    }

    /**
     * @template T of Model
     *
     * @param  iterable<T>  $models
     * @param  Closure(T): string  $name
     * @return list<array{T, string|null}> The new ones in the order of their names, each with the name that it looks like
     */
    private function describe(iterable $models, Closure $name, bool $people = false): array
    {
        [$known, $new] = collect($models)->partition(fn (Model $model): bool => $model->exists);
        $names = new SimilarNames($known->map($name), $people);

        $described = [];
        foreach ($new->sortBy($name, SORT_NATURAL | SORT_FLAG_CASE) as $model) {
            $described[] = [$model, $names->find($name($model))];
            $names->add($name($model));
        }

        return $described;
    }
}
