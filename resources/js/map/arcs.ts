/** A place on the map in pixels, so down is south. */
export type Point = { x: number; y: number };

export type Line = [from: Point, to: Point];

/** Enough for a smooth curve. Even, so one of its points is the middle. */
const PARTS = 24;

/** The flattest first. A negative one goes to the other side. */
const BENDS = [0.12, -0.12, 0.28, -0.28, 0.44, -0.44];

/**
 * A curve from one place to another. In the middle it's away from the straight
 * line by this share of its length: to the left, or to the right if negative.
 */
export function arc([from, to]: Line, bend: number): Point[] {
    // The curve is pulled towards this point, and gets halfway there.
    const pull = {
        x: (from.x + to.x) / 2 + (to.y - from.y) * bend * 2,
        y: (from.y + to.y) / 2 - (to.x - from.x) * bend * 2,
    };

    return Array.from({ length: PARTS + 1 }, (_, index) => {
        const way = index / PARTS;
        const [start, middle, end] = [
            (1 - way) ** 2,
            2 * way * (1 - way),
            way ** 2,
        ];

        return {
            x: start * from.x + middle * pull.x + end * to.x,
            y: start * from.y + middle * pull.y + end * to.y,
        };
    });
}

/**
 * How much to bend each line. Lines that go nearly the same way get different
 * bends, or they would cover each other.
 */
export function bends(lines: Line[]): number[] {
    const chosen: number[] = [];

    for (const [from, to] of lines) {
        const taken = chosen.flatMap((bend, index) => {
            const [start, end] = lines[index];
            const reach =
                Math.max(distance(from, to), distance(start, end)) / 4;
            const near = (one: Point, other: Point) =>
                distance(one, other) <= reach;

            if (near(from, start) && near(to, end)) {
                return [bend];
            }

            // Seen from the other end, left is right.
            return near(from, end) && near(to, start) ? [-bend] : [];
        });

        chosen.push(
            BENDS.find((bend) => !taken.includes(bend)) ??
                BENDS[taken.length % BENDS.length],
        );
    }

    return chosen;
}

const distance = (one: Point, other: Point): number =>
    Math.hypot(one.x - other.x, one.y - other.y);
