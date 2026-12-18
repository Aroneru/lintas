/** "Kampus IPB Dramaga" is Dramaga to everyone who studies there. */
export const shortName = (name: string): string =>
    name.replace(/^Kampus IPB\s+/, '').replace(/\s*\(.*\)$/, '');
