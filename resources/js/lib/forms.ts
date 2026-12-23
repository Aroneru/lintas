/** The first error of a list: "aliases", "aliases.0" and so on. */
export const errorIn = (
    errors: Partial<Record<string, string>>,
    name: string,
): string | undefined =>
    Object.entries(errors).find(
        ([key]) => key === name || key.startsWith(`${name}.`),
    )?.[1];
