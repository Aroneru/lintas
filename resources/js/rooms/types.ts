/** See app/Academic/Enums. */
export type RoomType =
    | 'classroom'
    | 'auditorium'
    | 'computer_lab'
    | 'laboratory'
    | 'studio'
    | 'meeting'
    | 'field'
    | 'other';
export type StepFree = 'yes' | 'no' | 'unknown';
export type RoomStatus = 'active' | 'renovation' | 'unused';

export type Options = {
    types: RoomType[];
    step_free: StepFree[];
    statuses: RoomStatus[];
};

export type Room = {
    id: number;
    code: string;
    floor: number;
    capacity: number;
    type: RoomType;
    step_free: StepFree;
    status: RoomStatus;
    /** Invented for development, not a real room. */
    synthetic: boolean;
};

/** A room in the list. */
export type RoomRow = Room & { building: string; campus: string };

/** Everything about one room. */
export type RoomDetails = Room & {
    building: {
        id: number;
        name: string;
        campus: { code: string; name: string };
    };
    facilities: string[];
    aliases: string[];
    managed_by: string | null;
    blocks: Block[];
    /** Only sent to room managers. */
    note?: string | null;
};

/** A time when a room can't be used. */
export type Block = {
    id: number;
    starts_at: string;
    ends_at: string;
    reason: string;
};

/** What the form starts with. */
export type RoomValues = Room & {
    building_id: number;
    facilities: string[];
    aliases: string[];
    managed_by: string | null;
    note: string | null;
    version: string;
};
