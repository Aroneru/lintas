<?php

namespace App\Academic\Import;

use App\Academic\Actions\SaveRoom;
use App\Academic\Models\Room;
use App\Academic\RoomCodes;
use App\Support\Table\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves all rooms of a file, or none of them.
 */
final class ImportRooms
{
    public function __construct(
        private RoomFileCheck $check,
        private SaveRoom $saveRoom,
    ) {}

    /**
     * @param  string  $seen  The fingerprint of the report that the person agreed to
     *
     * @throws ValidationException When saving would do something else by now
     */
    public function handle(Table $file, string $seen): RoomFileReport
    {
        return DB::transaction(function () use ($file, $seen): RoomFileReport {
            RoomCodes::lock();
            $report = $this->check->handle($file);

            if ($report->rows(RoomFileAction::Refuse) !== [] || $report->fingerprint() !== $seen) {
                throw ValidationException::withMessages(['fingerprint' => __('import.changed')]);
            }

            // In parts, so a long file doesn't need more memory than a short one.
            foreach (array_chunk($report->rows, 1000) as $rows) {
                $changes = [];
                foreach ($rows as $row) {
                    if ($row->data !== null) {
                        $changes[] = [$row->data, $row->room ?? new Room];
                    }
                }
                $this->saveRoom->all($changes, ['source' => 'import']);
            }

            return $report;
        });
    }
}
