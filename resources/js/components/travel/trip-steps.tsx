import { t, tn } from '@/lib/i18n';
import type { Gap, Step } from '@/travel/types';
import '../../../css/travel.css';

/** What people do between two classes, with the minutes of every step. */
export function TripSteps({
    title,
    gap: { minutes, buffer, trip },
    destination,
}: {
    /** When this is, or nothing if it's always the same. */
    title: string | null;
    gap: Gap;
    destination: string;
}) {
    return (
        <section aria-label={title ?? undefined} className="space-y-3">
            <div>
                {title && (
                    <h3 className="text-sm text-muted-foreground">{title}</h3>
                )}
                <p className="text-3xl font-semibold">
                    {tn('travel.count_minutes', minutes)}
                </p>
            </div>
            <StepList
                parts={trip.parts}
                buffer={buffer}
                destination={destination}
            />
        </section>
    );
}

export function StepList({
    parts,
    buffer,
    destination,
}: {
    parts: Step[];
    buffer: number;
    destination: string;
}) {
    return (
        <ol className="text-sm">
            {parts.map((step, index) => (
                <Row
                    key={index}
                    kind={step.kind}
                    text={inWords(step, destination)}
                    minutes={step.minutes}
                />
            ))}
            <Row
                kind="buffer"
                text={t('travel.step_buffer')}
                minutes={buffer}
            />
        </ol>
    );
}

function Row({
    kind,
    text,
    minutes,
}: {
    kind: Step['kind'] | 'buffer';
    text: string;
    minutes: number;
}) {
    return (
        <li className="trip-step" data-kind={kind}>
            <span>{text}</span>{' '}
            <span className="shrink-0 tabular-nums">
                {tn('travel.count_minutes', minutes)}
            </span>
        </li>
    );
}

function inWords({ kind, to }: Step, destination: string): string {
    switch (kind) {
        case 'walk':
            return t('travel.step_walk', { place: to ?? destination });
        case 'ride':
            return t('travel.step_ride', { place: to ?? destination });
        case 'pickup':
            return t('travel.step_pickup');
        case 'trip':
            return t('travel.step_trip');
        case 'peak':
            return t('travel.step_peak');
        case 'within':
            return t('travel.step_within');
    }
}
