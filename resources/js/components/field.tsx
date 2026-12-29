import { useEffect, useId, useRef } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Radio } from '@/components/ui/radio';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type ControlProps = {
    id: string;
    'aria-invalid': boolean;
    'aria-describedby'?: string;
};

/**
 * A form field with its label, hint and error. The control gets the
 * attributes that let screen readers connect them:
 *
 *     <Field label="Nama" error={errors.name}>
 *         {(control) => <Input {...control} name="name" />}
 *     </Field>
 */
export function Field({
    label,
    hint,
    error,
    optional = false,
    className,
    children,
}: {
    label: string;
    hint?: ReactNode;
    error?: string;
    optional?: boolean;
    className?: string;
    children: (control: ControlProps) => ReactNode;
}) {
    const id = useId();
    const describedBy = [hint && `${id}-hint`, error && `${id}-error`]
        .filter(Boolean)
        .join(' ');

    return (
        <div className={cn('grid content-start gap-2', className)}>
            <Label htmlFor={id}>
                {label}
                {optional && (
                    <>
                        {' '}
                        <span className="font-normal text-muted-foreground">
                            ({t('common.optional')})
                        </span>
                    </>
                )}
            </Label>
            {hint && (
                <p
                    id={`${id}-hint`}
                    className="-mt-1 text-sm text-muted-foreground"
                >
                    {hint}
                </p>
            )}
            {children({
                id,
                'aria-invalid': Boolean(error),
                'aria-describedby': describedBy || undefined,
            })}
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}

/** A field for a whole number, which doesn't need much room. */
export function NumberField({
    label,
    hint,
    error,
    optional = false,
    ...input
}: {
    label: string;
    hint?: string;
    error?: string;
    optional?: boolean;
} & Omit<ComponentProps<typeof Input>, 'type' | 'required' | 'className'>) {
    return (
        <Field label={label} hint={hint} error={error} optional={optional}>
            {(control) => (
                <Input
                    {...control}
                    type="number"
                    required={!optional}
                    autoComplete="off"
                    {...input}
                    className="max-w-32"
                />
            )}
        </Field>
    );
}

/** Several checkboxes that answer one question. */
export function CheckboxGroup({
    label,
    name,
    options,
    selected,
    error,
    className,
}: {
    label: string;
    name: string;
    options: { value: string; label: string; hint?: string }[];
    selected: string[];
    error?: string;
    className?: string;
}) {
    const id = useId();

    return (
        <fieldset className="grid gap-1">
            <legend className="mb-1 text-sm leading-tight font-medium">
                {label}
            </legend>
            <div className={className}>
                {options.map((option) => (
                    <label
                        key={option.value}
                        className="flex cursor-pointer items-start gap-3 py-1.5 text-sm pointer-coarse:py-2.5"
                    >
                        <Checkbox
                            name={`${name}[]`}
                            value={option.value}
                            defaultChecked={selected.includes(option.value)}
                            aria-invalid={Boolean(error)}
                            aria-describedby={error ? `${id}-error` : undefined}
                            className="mt-0.5"
                        />
                        <span>
                            {option.label}
                            {option.hint && (
                                <span className="block text-muted-foreground">
                                    {option.hint}
                                </span>
                            )}
                        </span>
                    </label>
                ))}
            </div>
            <InputError id={`${id}-error`} message={error} />
        </fieldset>
    );
}

/** A question with one answer out of a few, which are all in sight. */
export function RadioGroup<Value extends string>({
    label,
    name,
    options,
    selected,
    onChoose,
}: {
    label: string;
    name: string;
    options: { value: Value; label: string }[];
    /** What the form starts with. */
    selected: Value;
    /** For parts of the form that depend on the answer. */
    onChoose?: (value: Value) => void;
}) {
    return (
        <fieldset role="radiogroup" className="grid gap-1">
            <legend className="mb-1 text-sm leading-tight font-medium">
                {label}
            </legend>
            <div className="flex flex-wrap gap-x-6">
                {options.map(({ value, label }) => (
                    <label
                        key={value}
                        className="flex cursor-pointer items-center gap-2.5 py-1.5 text-sm pointer-coarse:py-2.5"
                    >
                        <Radio
                            name={name}
                            value={value}
                            defaultChecked={value === selected}
                            onChange={() => onChoose?.(value)}
                        />
                        {label}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

/**
 * Put this inside a form. After a failed save it moves focus to the first
 * field with an error, so nobody has to look for it.
 */
export function FocusFirstError({
    errors,
}: {
    errors: Partial<Record<string, string>>;
}) {
    const marker = useRef<HTMLSpanElement>(null);

    useEffect(() => {
        if (Object.keys(errors).length > 0) {
            marker.current
                ?.closest('form')
                ?.querySelector<HTMLElement>('[aria-invalid="true"]')
                ?.focus();
        }
    }, [errors]);

    return <span ref={marker} hidden />;
}
