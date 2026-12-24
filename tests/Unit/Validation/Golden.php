<?php

namespace Tests\Unit\Validation;

use App\Validation\Block;
use App\Validation\Facts;
use App\Validation\RoomFacts;
use App\Validation\Session;
use App\Validation\Violation;
use App\Validation\Weeks;

/**
 * Reads the shared test cases, see tests/golden/README.md.
 */
final class Golden
{
    private const FOLDER = __DIR__.'/../../golden/validator';

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function cases(string $file): array
    {
        $cases = [];
        foreach (self::read($file) as $case) {
            $cases[$case['name']] = [$case];
        }

        return $cases;
    }

    /**
     * @param  array<string, mixed>  $other
     */
    public static function facts(array $other = []): Facts
    {
        $facts = [...self::read('facts'), ...$other];

        return new Facts(
            days: $facts['days'],
            opens: self::minute($facts['opens']),
            closes: self::minute($facts['closes']),
            breaks: array_merge(...array_map(
                fn (array $break): array => array_map(
                    fn (int $day): Block => new Block($day, self::minute($break['from']), self::minute($break['until'])),
                    $break['days'],
                ),
                $facts['breaks'],
            )),
            longestWalk: $facts['longest_walk'],
            regions: $facts['regions'],
            zones: $facts['zones'],
            rooms: array_map(fn (array $room): RoomFacts => new RoomFacts(
                campus: $room['campus'],
                zone: $room['zone'],
                seats: $room['seats'],
                type: $room['type'],
                facilities: $room['facilities'],
                closed: $room['closed'] ?? false,
                blocked: self::blocks($room['blocked'] ?? []),
            ), $facts['rooms']),
            groups: $facts['groups'],
            lecturers: array_map(self::blocks(...), $facts['lecturers']),
            peakDays: $facts['peak']['days'],
            peakPeriods: array_map(
                fn (array $period): array => [self::minute($period['from']), self::minute($period['until'])],
                $facts['peak']['periods'],
            ),
            trips: $facts['trips']['normal'],
            peakTrips: $facts['trips']['peak'],
        );
    }

    /**
     * @param  array<string, mixed>  $class
     */
    public static function session(array $class): Session
    {
        $class += ['day' => 1, 'start' => '09:00', 'minutes' => 100, 'room' => 101];

        return new Session(
            id: $class['id'],
            day: $class['day'],
            start: $class['start'] === null ? 0 : self::minute($class['start']),
            minutes: $class['minutes'],
            weeks: self::weeks($class['weeks'] ?? null),
            room: $class['room'],
            zone: $class['zone'] ?? null,
            online: $class['online'] ?? false,
            size: $class['size'] ?? null,
            types: $class['room_types'] ?? [],
            facilities: $class['facilities'] ?? [],
            groups: $class['groups'] ?? [],
            lecturers: array_map(self::weeks(...), $class['lecturers'] ?? []),
        );
    }

    /**
     * What a case expects, with everything that it left out.
     *
     * @param  array<string, mixed>  $violation
     * @return array<string, mixed>
     */
    public static function expected(array $violation): array
    {
        return array_replace([
            'rule' => null,
            'level' => 'broken',
            'classes' => [],
            'groups' => [],
            'lecturers' => [],
            'weeks' => Weeks::list(Weeks::ALL),
            'period' => null,
            'gap' => null,
            'trip' => null,
            'buffer' => null,
            'peak' => false,
        ], $violation);
    }

    /**
     * The same for what the validator found.
     *
     * @return array<string, mixed>
     */
    public static function found(Violation $violation): array
    {
        return [
            'rule' => $violation->rule->value,
            'level' => $violation->level()->value,
            'classes' => $violation->second === null ? [$violation->first->id] : [$violation->first->id, $violation->second->id],
            'groups' => $violation->groups,
            'lecturers' => $violation->lecturers,
            'weeks' => Weeks::list($violation->weeks),
            'period' => $violation->period === null ? null : array_map(self::time(...), $violation->period),
            'gap' => $violation->gap(),
            'trip' => $violation->trip,
            'buffer' => $violation->buffer,
            'peak' => $violation->peak,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return list<Block>
     */
    private static function blocks(array $blocks): array
    {
        return array_map(fn (array $block): Block => new Block(
            $block['day'],
            self::minute($block['from']),
            self::minute($block['until']),
            self::weeks($block['weeks'] ?? null),
        ), $blocks);
    }

    /**
     * @param  list<int>|null  $weeks
     */
    private static function weeks(?array $weeks): int
    {
        return $weeks === null ? Weeks::ALL : Weeks::of($weeks);
    }

    private static function minute(string $time): int
    {
        [$hours, $minutes] = explode(':', $time);

        return (int) $hours * 60 + (int) $minutes;
    }

    private static function time(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function read(string $file): array
    {
        return json_decode((string) file_get_contents(self::FOLDER."/{$file}.json"), true, flags: JSON_THROW_ON_ERROR);
    }
}
