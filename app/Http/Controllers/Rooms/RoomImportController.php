<?php

namespace App\Http\Controllers\Rooms;

use App\Academic\Import\ImportRooms;
use App\Academic\Import\RoomFile;
use App\Academic\Import\RoomFileAction;
use App\Academic\Import\RoomFileCheck;
use App\Academic\Import\RoomFileReport;
use App\Academic\Import\RoomFileRow;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ReadsUploads;
use App\Support\Table\PendingFile;
use App\Support\Table\Table;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Rooms from a file, in two steps: look at what it does, then save it.
 */
class RoomImportController extends Controller
{
    use ReadsUploads;

    /** Nobody reads more rows than this, and the page stays quick. */
    private const SHOWN = 200;

    public function show(Request $request, RoomFileCheck $check): Response
    {
        $file = PendingFile::Rooms->get($request->user());

        return Inertia::render('rooms/import', [
            'file' => $file === null ? null : $this->result($file, $check->handle($file)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        PendingFile::Rooms->put($request->user(), $this->uploaded($request, RoomFile::template()));

        return to_route('rooms.import.show');
    }

    public function update(Request $request, ImportRooms $importRooms): RedirectResponse
    {
        $file = PendingFile::Rooms->get($request->user());

        if ($file === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('import.gone')]);

            return to_route('rooms.import.show');
        }

        $report = $importRooms->handle($file, Text::clean($request->input('fingerprint')));
        PendingFile::Rooms->forget($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('import.saved', [
            'created' => count($report->rows(RoomFileAction::Create)),
            'updated' => count($report->rows(RoomFileAction::Update)),
        ])]);

        return to_route('rooms.index');
    }

    public function destroy(Request $request): RedirectResponse
    {
        PendingFile::Rooms->forget($request->user());

        return to_route('rooms.import.show');
    }

    public function template(string $format): BinaryFileResponse
    {
        return response()->download(base_path("data/templates/template-data-ruang.{$format}"));
    }

    /**
     * @return array<string, mixed>
     */
    private function result(Table $file, RoomFileReport $report): array
    {
        $refused = $report->rows(RoomFileAction::Refuse);
        $created = $report->rows(RoomFileAction::Create);
        $updated = $report->rows(RoomFileAction::Update);

        return [
            'name' => $file->name,
            'unused' => $file->unused,
            'fingerprint' => $report->fingerprint(),
            'new_facilities' => $report->newFacilities,
            'wrong' => count($refused),
            'created' => count($created),
            'updated' => count($updated),
            'same' => count($report->rows(RoomFileAction::Nothing)),
            'errors' => collect($refused)->flatMap(fn (RoomFileRow $row): array => array_map(
                fn (string $column, string $message): array => [
                    'line' => $row->number,
                    'code' => $row->code,
                    'column' => $column,
                    'message' => $message,
                ],
                array_keys($row->errors),
                $row->errors,
            ))->take(self::SHOWN),
            'rooms' => array_map(fn (RoomFileRow $row): array => [
                'line' => $row->number,
                'code' => $row->code,
                'building' => $row->building?->label(),
                'campus' => $row->building?->campus->name,
                'floor' => $row->data?->floor,
                'capacity' => $row->data?->capacity,
                'type' => $row->data?->type,
            ], array_slice($created, 0, self::SHOWN)),
            'changes' => array_map(fn (RoomFileRow $row): array => [
                'line' => $row->number,
                'code' => $row->code,
                'synthetic' => $row->room?->synthetic,
                'changes' => $row->changes,
            ], array_slice($updated, 0, self::SHOWN)),
        ];
    }
}
