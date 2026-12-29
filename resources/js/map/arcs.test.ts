import { describe, expect, it } from 'vite-plus/test';
import { arc, bends } from '@/map/arcs';
import type { Line, Point } from '@/map/arcs';

const at = (x: number, y: number): Point => ({ x, y });

/** Roughly where the campuses are, in hundreds of metres. South is down. */
const dramaga = at(0, 0);
const gunungGede = at(88, 33);
const cilibende = at(88, 35);
const baranangsiang = at(88, 47);

describe('arc', () => {
    it('starts and ends exactly at the two places', () => {
        const points = arc([dramaga, cilibende], 0.2);

        expect(points[0]).toEqual(dramaga);
        expect(points.at(-1)).toEqual(cilibende);
    });

    it('is as far from the straight line in the middle as it is bent', () => {
        const points = arc([at(0, 0), at(100, 0)], 0.2);
        const middle = points[(points.length - 1) / 2];

        expect(middle.x).toBeCloseTo(50);
        expect(Math.abs(middle.y)).toBeCloseTo(20);
    });

    it('goes to the other side with a negative bend', () => {
        const [left, right] = [0.2, -0.2].map(
            (bend) => arc([at(0, 0), at(100, 0)], bend)[12],
        );

        // Left of someone who goes east is north, and that is up.
        expect(left.y).toBeCloseTo(-20);
        expect(right.y).toBeCloseTo(20);
    });

    it('is only a point for two rooms at the same place', () => {
        for (const point of arc([cilibende, cilibende], 0.2)) {
            expect(point.x).toBeCloseTo(cilibende.x);
            expect(point.y).toBeCloseTo(cilibende.y);
        }
    });
});

describe('bends', () => {
    /** How far apart two lines are in the middle. */
    const between = (lines: Line[], [one, other]: [number, number]) => {
        const bent = bends(lines);
        const middle = (index: number) => {
            const points = arc(lines[index], bent[index]);

            return points[(points.length - 1) / 2];
        };

        return Math.hypot(
            middle(one).x - middle(other).x,
            middle(one).y - middle(other).y,
        );
    };

    it('keeps lines apart that go nearly the same way', () => {
        const lines: Line[] = [
            [dramaga, cilibende],
            // In the other direction, as nobody sorted them.
            [gunungGede, dramaga],
            [dramaga, baranangsiang],
        ];

        for (const pair of [
            [0, 1],
            [0, 2],
            [1, 2],
        ] as [number, number][]) {
            expect(between(lines, pair)).toBeGreaterThan(8);
        }
    });

    it('leaves lines alone that go another way', () => {
        const [one, other] = bends([
            [dramaga, cilibende],
            [cilibende, baranangsiang],
        ]);

        expect(one).toBe(other);
    });

    it('still has an answer when there are more lines than bends', () => {
        const lines = Array.from({ length: 12 }, (): Line => [
            dramaga,
            cilibende,
        ]);

        expect(bends(lines)).toHaveLength(12);
        expect(bends(lines).every(Number.isFinite)).toBe(true);
    });
});
