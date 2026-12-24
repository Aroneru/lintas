/** Five decimals of a degree, about a metre. */
const PRECISION = 1e5;

/**
 * Reads a line that OSRM wrote as text. Every number is the difference from
 * the one before, in groups of five bits, which is far shorter than a list of
 * coordinates: https://developers.google.com/maps/documentation/utilities/polylinealgorithm
 */
export function decode(line: string): [latitude: number, longitude: number][] {
    const points: [number, number][] = [];
    let position = 0;
    let latitude = 0;
    let longitude = 0;

    const difference = (): number => {
        let bits = 0;
        let shift = 0;
        let group: number;

        do {
            group = line.charCodeAt(position++) - 63;
            bits |= (group & 0x1f) << shift;
            shift += 5;
        } while (group >= 0x20);

        // The last bit says whether the number is negative.
        return bits & 1 ? ~(bits >> 1) : bits >> 1;
    };

    while (position < line.length) {
        latitude += difference();
        longitude += difference();
        points.push([latitude / PRECISION, longitude / PRECISION]);
    }

    return points;
}
