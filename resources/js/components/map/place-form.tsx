import { router } from '@inertiajs/react';
import { RefreshCw, TriangleAlert } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import BuildingController from '@/actions/App/Http/Controllers/Map/BuildingController';
import CampusShapeController from '@/actions/App/Http/Controllers/Map/CampusShapeController';
import ZoneController from '@/actions/App/Http/Controllers/Map/ZoneController';
import { Field, FocusFirstError } from '@/components/field';
import { OutlineField } from '@/components/map/outline-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useArrive } from '@/hooks/use-arrive';
import { useLeaveWarning } from '@/hooks/use-leave-warning';
import { t } from '@/lib/i18n';
import type { CampusMap } from '@/map/campus-map';
import { simplify } from '@/map/shape-text';
import type { Building, Campus, Shape, Zone } from '@/map/types';

/** What someone is changing. A new zone or building has no data yet. */
export type Subject =
    | { kind: 'campus'; saved: Campus }
    | { kind: 'zone'; saved: Zone | null }
    | { kind: 'building'; saved: Building | null };

type Errors = Partial<Record<string, string>>;

function titleOf(subject: Subject): string {
    switch (subject.kind) {
        case 'campus':
            return t('campuses.edit_shape');
        case 'zone':
            return subject.saved
                ? t('zones.edit', { name: subject.saved.name })
                : t('zones.new');
        case 'building':
            return subject.saved
                ? t('buildings.edit', {
                      name: subject.saved.name ?? t('map.unnamed'),
                  })
                : t('buildings.new');
    }
}

/** The details that can be changed, as text for the fields. */
function detailsOf(subject: Subject): Record<string, string> {
    switch (subject.kind) {
        case 'campus':
            return {};
        case 'zone':
            return {
                code: subject.saved?.code ?? '',
                name: subject.saved?.name ?? '',
            };
        case 'building':
            return {
                name: subject.saved?.name ?? '',
                code: subject.saved?.code ?? '',
                other_names: subject.saved?.other_names ?? '',
                levels: subject.saved?.levels?.toString() ?? '',
            };
    }
}

function routeOf(subject: Subject, campus: string) {
    switch (subject.kind) {
        case 'campus':
            return CampusShapeController.update(campus);
        case 'zone':
            return subject.saved
                ? ZoneController.update(subject.saved.id)
                : ZoneController.store(campus);
        case 'building':
            return subject.saved
                ? BuildingController.update(subject.saved.id)
                : BuildingController.store(campus);
    }
}

export function PlaceForm({
    campus,
    subject,
    map,
    arriving,
    onClose,
    onReload,
}: {
    campus: string;
    /** Only read once. Changes by others arrive through onReload. */
    subject: Subject;
    map: CampusMap | null;
    /** See useArrive. */
    arriving: RefObject<boolean>;
    onClose: () => void;
    /** Start again with the latest data, after someone else changed it. */
    onReload: () => void;
}) {
    const [start] = useState(() => ({
        subject,
        details: detailsOf(subject),
        shape: subject.saved ? simplify(subject.saved.shape) : null,
    }));
    const [details, setDetails] = useState(start.details);
    const [shape, setShape] = useState(start.shape);
    const [errors, setErrors] = useState<Errors>({});
    const [saving, setSaving] = useState(false);
    const heading = useRef<HTMLHeadingElement>(null);

    const shapeChanged = shape !== start.shape;
    const changed =
        shapeChanged ||
        Object.entries(details).some(
            ([name, value]) => value !== start.details[name],
        );

    useArrive(arriving, () => heading.current);
    useLeaveWarning(changed && !saving, t('map.discard'));

    const save = (event: FormEvent) => {
        event.preventDefault();

        if (!shape || errors.typed) {
            setErrors({
                ...errors,
                shape: errors.typed ?? t('outline.missing'),
            });

            return;
        }

        router.visit(routeOf(start.subject, campus), {
            data: {
                ...details,
                ...(shapeChanged && { shape: { ...shape } }),
                ...(start.subject.saved && {
                    version: start.subject.saved.updated_at,
                }),
            },
            only: ['campus', 'places'],
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: onClose,
            onError: (found) => {
                setErrors(found);

                if (found.shape_at) {
                    const [longitude, latitude] = found.shape_at
                        .split(',')
                        .map(Number);
                    map?.markProblem([longitude, latitude]);
                }
            },
        });
    };

    const field = (
        name: string,
        label: string,
        options: {
            hint?: string;
            optional?: boolean;
            maxLength?: number;
            inputMode?: 'numeric';
            className?: string;
        } = {},
    ) => (
        <Field
            label={label}
            hint={options.hint}
            optional={options.optional}
            error={errors[name]}
            className={options.className}
        >
            {(control) => (
                <Input
                    {...control}
                    name={name}
                    value={details[name]}
                    maxLength={options.maxLength}
                    inputMode={options.inputMode}
                    autoComplete="off"
                    onChange={(event) =>
                        setDetails({ ...details, [name]: event.target.value })
                    }
                />
            )}
        </Field>
    );

    return (
        <form onSubmit={save} className="space-y-5" noValidate>
            <FocusFirstError errors={errors} />
            <h2 ref={heading} tabIndex={-1} className="text-lg font-semibold">
                {titleOf(start.subject)}
            </h2>

            {errors.version && (
                <div
                    role="alert"
                    className="space-y-3 rounded-md border border-warning-border bg-warning p-3 text-sm text-warning-foreground"
                >
                    <p className="flex items-start gap-2">
                        <TriangleAlert
                            className="mt-0.5 size-4 shrink-0"
                            aria-hidden
                        />
                        {errors.version}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={onReload}
                    >
                        <RefreshCw aria-hidden />
                        {t('map.load_latest')}
                    </Button>
                </div>
            )}

            {start.subject.kind === 'zone' && (
                <>
                    {field('code', t('zones.code'), { maxLength: 20 })}
                    {field('name', t('zones.name'), { maxLength: 120 })}
                </>
            )}

            {start.subject.kind === 'building' && (
                <>
                    {field('name', t('buildings.name'), {
                        maxLength: 120,
                        optional: start.subject.saved !== null,
                    })}
                    {field('code', t('buildings.code'), {
                        hint: t('buildings.code_hint'),
                        maxLength: 20,
                        optional: true,
                    })}
                    {field('other_names', t('buildings.other_names'), {
                        maxLength: 250,
                        optional: true,
                    })}
                    {field('levels', t('buildings.levels'), {
                        inputMode: 'numeric',
                        optional: true,
                        className: 'max-w-40',
                    })}
                </>
            )}

            <OutlineField
                map={map}
                original={start.shape}
                shape={shape}
                error={errors.typed ?? errors.shape}
                onChange={(next: Shape | null) => {
                    setShape(next);
                    setErrors({
                        ...errors,
                        shape: undefined,
                        shape_at: undefined,
                        typed: undefined,
                    });
                    map?.markProblem(null);
                }}
                onProblem={(typed) => setErrors({ ...errors, typed })}
            />

            <div className="flex flex-wrap gap-2 border-t pt-4">
                <Button type="submit" disabled={saving}>
                    {t('common.save')}
                </Button>
                <Button
                    type="button"
                    variant="secondary"
                    onClick={() => {
                        if (!changed || window.confirm(t('map.discard'))) {
                            onClose();
                        }
                    }}
                >
                    {t('common.cancel')}
                </Button>
            </div>
        </form>
    );
}
