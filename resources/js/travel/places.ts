import { shortName } from '@/lib/campus';
import type { Campus, Zone } from '@/travel/types';

/** A zone with the short name of its campus, such as Dramaga. */
export type Place = Zone & { campus: string };

/** All zones, in the order of the tables. */
export const placesOf = (campuses: Campus[]): Place[] =>
    campuses.flatMap(({ name, zones }) =>
        zones.map((zone) => ({ ...zone, campus: shortName(name) })),
    );

/** Whether the zones of a campus have their own codes. */
export const isDivided = ({ zones }: Campus): boolean =>
    zones.some(({ code }) => code !== null);

/** Such as FEM, or Cilibende for a campus that isn't divided. */
export const placeName = ({ code, campus }: Place): string => code ?? campus;

/** For people who don't know the codes. */
export const longPlaceName = ({ code, name, campus }: Place): string =>
    code ? `${campus}, ${name}` : campus;
