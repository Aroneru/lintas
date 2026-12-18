<?php

namespace App\Http\Controllers\Rooms;

use App\Academic\Models\Room;
use App\Academic\Models\RoomBlock;
use App\ChangeLog\ChangeLog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\RoomBlockRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Times when a room can't be used.
 */
class RoomBlockController extends Controller
{
    public function store(RoomBlockRequest $request, Room $room): RedirectResponse
    {
        ChangeLog::record($room, fn () => $room->blocks()->create($request->validated()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('rooms.block_added', ['code' => $room->code])]);

        return to_route('rooms.show', $room);
    }

    public function destroy(Room $room, RoomBlock $block): RedirectResponse
    {
        ChangeLog::record($room, fn () => $block->delete());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('rooms.block_removed', ['code' => $room->code])]);

        return to_route('rooms.show', $room);
    }
}
