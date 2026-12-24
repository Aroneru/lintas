/**
 * The most minutes that fit between two classes. Classes start on the hour and
 * a credit is 50 minutes, so 10 minutes are left after any class and 20 after
 * one of two credits. With a free hour after such a class there are 80.
 */
export const LIMITS = [10, 20, 80] as const;

export type Level = 1 | 2 | 3 | 4;

export const level = (minutes: number): Level =>
    (1 + LIMITS.filter((limit) => minutes > limit).length) as Level;
