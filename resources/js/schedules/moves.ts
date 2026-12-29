import { t, tn } from '@/lib/i18n';
import { levelsInWords } from '@/schedules/audits';
import type { MoveLine, Problem } from '@/schedules/types';

/** The worst one first. */
export const LEVELS = ['broken', 'tight', 'unknown'] as const;

export const countOf = ({ levels }: MoveLine): number =>
    levels.broken + levels.tight + levels.unknown;

export const worstLevel = ({ levels }: MoveLine): Problem['level'] =>
    LEVELS.find((level) => levels[level] > 0) ?? 'unknown';

/** In pixels. Twice as many moves are two pixels more. */
export const widthOf = (line: MoveLine): number =>
    Math.round(Math.min(3 + 2 * Math.log2(countOf(line)), 11) * 10) / 10;

/** How a line of this width looks: solid, dashed or dotted. */
export function lookOf(
    level: Problem['level'],
    width: number,
): { dashes?: string; cap: 'round' | 'butt' } {
    switch (level) {
        case 'broken':
            return { cap: 'round' };
        case 'tight':
            return { cap: 'butt', dashes: `${width * 2} ${width * 1.2}` };
        case 'unknown':
            // Only its round ends are left of each dash.
            return { cap: 'round', dashes: `0.1 ${width * 1.8}` };
    }
}

/** Such as "Dramaga – Cilibende". */
export function placesInWords({ between: [one, other] }: MoveLine): string {
    return one.name === other.name
        ? t('moves.inside', { place: one.name })
        : `${one.name} – ${other.name}`;
}

/** Such as "4 melanggar aturan, paling banyak kurang 38 menit". */
export function troubleInWords(line: MoveLine): string {
    const levels = levelsInWords(line);

    if (line.shortfall === null) {
        return levels;
    }

    const minutes = tn('travel.count_minutes', line.shortfall);

    return `${levels}, ${t(countOf(line) === 1 ? 'moves.short' : 'moves.most_short', { minutes })}`;
}
