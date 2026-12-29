<?php

namespace App\Scheduling\Actions;

use App\Academic\Actions\SaveGroups;
use App\Academic\Models\Facility;
use App\Models\User;
use App\Scheduling\ClassData;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Support\Bulk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The only way to create or change classes. The form, the import and the seed
 * data all use it, so a schedule is always checked again afterwards.
 *
 * A "change" is what a class becomes, together with that class.
 *
 * @phpstan-type Change array{ClassData, ClassSession}
 */
class SaveClasses
{
    public function __construct(
        private SaveGroups $saveGroups,
        private StartAudit $startAudit,
    ) {}

    /**
     * @param  list<Change>  $changes
     * @param  User|null  $by  Null for commands
     */
    public function handle(Schedule $schedule, array $changes, ?User $by = null): void
    {
        DB::transaction(function () use ($schedule, $changes): void {
            $data = array_column($changes, 0);
            $this->addNew($schedule, $data);

            foreach ($changes as [$data, $class]) {
                $class->fill([
                    'schedule_id' => $schedule->id,
                    'course_id' => $data->course->id,
                    'kind' => $data->kind,
                    'units' => $data->units,
                    'minutes' => $data->minutes,
                    'size' => $data->size,
                    'day' => $data->day,
                    'start_minute' => $data->start,
                    'delivery' => $data->delivery,
                    'room_id' => $data->roomId,
                    'zone_id' => $data->zoneId,
                    'room_types' => $data->roomTypes,
                    'weeks' => $data->weeks,
                ]);
            }

            Bulk::save(array_column($changes, 1));
            $this->saveLinks($changes);
        });

        DB::afterCommit(fn () => $this->startAudit->handle($schedule, $by));
    }

    /**
     * Courses, groups and lecturers that nobody used before.
     *
     * @param  list<ClassData>  $classes
     */
    private function addNew(Schedule $schedule, array $classes): void
    {
        $courses = $groups = $lecturers = [];
        foreach ($classes as $data) {
            $courses[] = $data->course;
            array_push($groups, ...$data->groups);
            array_push($lecturers, ...array_column($data->lecturers, 0));
        }

        Bulk::save($this->unsaved($courses));
        Bulk::save($this->unsaved($lecturers));
        $this->saveGroups->handle($schedule->term, $this->unsaved($groups));
    }

    /**
     * @template T of Model
     *
     * @param  list<T>  $models
     * @return list<T> Each of them once
     */
    private function unsaved(array $models): array
    {
        $unsaved = [];
        foreach ($models as $model) {
            if (! $model->exists) {
                $unsaved[spl_object_id($model)] = $model;
            }
        }

        return array_values($unsaved);
    }

    /**
     * @param  list<Change>  $changes
     */
    private function saveLinks(array $changes): void
    {
        $facilityIds = Facility::numbers(array_merge(...array_map(fn (array $change): array => $change[0]->facilities, $changes)));
        $groups = $lecturers = $facilities = [];

        foreach ($changes as [$data, $class]) {
            foreach ($data->groups as $group) {
                $groups[] = ['class_session_id' => $class->id, 'student_group_id' => $group->id];
            }
            foreach ($data->lecturers as [$lecturer, $weeks]) {
                $lecturers[] = ['class_session_id' => $class->id, 'lecturer_id' => $lecturer->id, 'weeks' => $weeks];
            }
            foreach ($data->facilities as $name) {
                $facilities[] = ['class_session_id' => $class->id, 'facility_id' => $facilityIds[Str::lower($name)]];
            }
        }

        $classes = array_column($changes, 1);
        Bulk::replace('class_session_group', 'class_session_id', $classes, $groups);
        Bulk::replace('class_session_lecturer', 'class_session_id', $classes, $lecturers);
        Bulk::replace('class_session_facility', 'class_session_id', $classes, $facilities);
    }
}
