import { Check, RotateCcw, SquarePen, Undo2 } from 'lucide-react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { Field } from '@/components/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { t, tn } from '@/lib/i18n';
import type { CampusMap } from '@/map/campus-map';
import type { OutlineEditor } from '@/map/outline-editor';
import { readShape, writeShape } from '@/map/shape-text';
import type { Shape } from '@/map/types';

/**
 * Draws or changes an outline on the map. The same outline can also be typed
 * as coordinates, for people who can't use a mouse or already have them.
 */
export function OutlineField({
    map,
    original,
    shape,
    error,
    onChange,
    onProblem,
}: {
    map: CampusMap | null;
    /** The saved outline, or null for something new. It must not change. */
    original: Shape | null;
    /** Null while there is no complete outline. */
    shape: Shape | null;
    error?: string;
    onChange: (shape: Shape | null) => void;
    /** The typed coordinates can't be read. */
    onProblem: (message: string) => void;
}) {
    const [editor, setEditor] = useState<OutlineEditor | null>(null);
    const [points, setPoints] = useState<number | null>(null);
    const [crossing, setCrossing] = useState(false);
    const [toolsFailed, setToolsFailed] = useState(false);
    // Null while the coordinates aren't shown.
    const [text, setText] = useState<string | null>(null);
    // Whether coordinates were typed that the map doesn't show yet.
    const typed = useRef(false);
    const [spoken, setSpoken] = useState('');
    const speaking = useRef<number>(undefined);

    useEffect(() => () => clearTimeout(speaking.current), []);

    /** For screen readers, once they have read where the focus went. */
    const say = (message: string) => {
        clearTimeout(speaking.current);
        setSpoken('');

        if (message) {
            speaking.current = window.setTimeout(() => setSpoken(message), 500);
        }
    };

    const change = (next: Shape | null) => {
        typed.current = false;
        setCrossing(false);
        say('');
        onChange(next);
        setText((current) =>
            current === null ? null : next ? writeShape(next) : '',
        );
    };
    const drawn = useEffectEvent(change);

    useEffect(() => {
        if (!map) {
            return;
        }

        setEditor(
            map.edit(original, {
                onShape: (next) => drawn(next),
                onDrawing: setPoints,
                onCrossing: () => setCrossing(true),
                onFailed: () => setToolsFailed(true),
            }),
        );

        return () => {
            map.stopEditing();
            setEditor(null);
        };
    }, [map, original]);

    /**
     * Coordinates count as soon as they can be read. If that waited until
     * someone leaves the field, the form would change right when they click
     * "Save", and the button could move away from under the mouse.
     */
    const type = (value: string) => {
        setText(value);
        typed.current = true;
        const result = readShape(value);

        if ('shape' in result) {
            setCrossing(false);
            say('');
            onChange(
                original && writeShape(original) === writeShape(result.shape)
                    ? original
                    : result.shape,
            );
        }
    };

    /** When the typing is finished, the map follows or the mistake is explained. */
    const finish = (value: string) => {
        if (!typed.current || (!value.trim() && !shape)) {
            return;
        }

        typed.current = false;
        const result = readShape(value);

        if ('error' in result) {
            onProblem(result.error);
            say(`${t('outline.text_label')}: ${result.error}`);

            return;
        }

        editor?.replace(result.shape);
        map?.moveToShape(result.shape);
    };

    return (
        <fieldset className="grid gap-3">
            <legend className="mb-1 text-sm leading-tight font-medium">
                {t('outline.title')}
            </legend>

            {editor && !toolsFailed && (
                <>
                    <p className="text-sm text-muted-foreground">
                        {points === null
                            ? t('outline.edit_hint')
                            : t('outline.draw_hint')}
                    </p>
                    {points !== null && (
                        <p role="status" className="text-sm">
                            {tn('outline.points', points)}
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2">
                        {points === null ? (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => {
                                    change(null);
                                    editor.draw();
                                }}
                            >
                                <SquarePen aria-hidden />
                                {t('outline.redraw')}
                            </Button>
                        ) : (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={points < 3}
                                    onClick={() => editor.finish()}
                                >
                                    <Check aria-hidden />
                                    {t('outline.finish')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={points === 0}
                                    onClick={() => editor.undoPoint()}
                                >
                                    <Undo2 aria-hidden />
                                    {t('outline.undo')}
                                </Button>
                            </>
                        )}
                        {original && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                // Always there, so nothing moves when it's needed.
                                disabled={shape === original && !error}
                                onClick={() => {
                                    change(original);
                                    editor.replace(original);
                                }}
                            >
                                <RotateCcw aria-hidden />
                                {t('outline.reset')}
                            </Button>
                        )}
                    </div>
                </>
            )}

            <div role="alert" className="empty:hidden">
                {toolsFailed && (
                    <InputError message={t('outline.tools_failed')} />
                )}
                {crossing && <InputError message={t('outline.crossing')} />}
                {text === null && <InputError message={error} />}
            </div>
            <p aria-live="polite" className="sr-only">
                {spoken}
            </p>

            <details
                open={text !== null}
                onToggle={(event) => {
                    const open = event.currentTarget.open;
                    setText((current) =>
                        open
                            ? (current ?? (shape ? writeShape(shape) : ''))
                            : null,
                    );
                }}
            >
                <summary className="cursor-pointer rounded-md py-1 text-sm font-medium underline-offset-4 hover:underline pointer-coarse:py-3">
                    {t('outline.as_text')}
                </summary>
                {text !== null && (
                    <Field
                        label={t('outline.text_label')}
                        hint={t('outline.text_hint')}
                        error={error}
                        className="pt-2"
                    >
                        {(control) => (
                            <Textarea
                                {...control}
                                value={text}
                                rows={10}
                                spellCheck={false}
                                autoCapitalize="none"
                                className="tabular-nums md:text-xs"
                                onChange={(event) => {
                                    const { value } = event.target;
                                    const { inputType } =
                                        event.nativeEvent as InputEvent;

                                    type(value);

                                    if (inputType === 'insertFromPaste') {
                                        finish(value);
                                    }
                                }}
                                onBlur={() => finish(text)}
                            />
                        )}
                    </Field>
                )}
            </details>
        </fieldset>
    );
}
