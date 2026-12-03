import { useId, useState } from 'react';
import InputError from '@/components/input-error';
import { RequiredMark } from '@/components/required-mark';
import { Input } from '@/components/ui/input';
import type { Translate } from '@/lib/translations';
import { cn } from '@/lib/utils';

/*
 * A date far in the past (a birth date, the year someone moved in) typed as Month, Day and Year
 * instead of a calendar: going back decades month by month in a date picker was the slowest part
 * of the form on a phone. The order is the Philippine one (month first, as on the RBI form). The
 * form still receives one "YYYY-MM-DD" string; an unfinished date is passed through as typed, so
 * the server answers with its own "not a valid date" message instead of the field silently
 * staying empty.
 */

type Parts = { year: string; month: string; day: string };

const MONTHS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];

const split = (value: string): Parts => {
    const [year = '', month = '', day = ''] = value ? value.split('-') : [];

    return { year, month, day };
};

const compose = ({ year, month, day }: Parts): string =>
    year || month || day
        ? `${year}-${month}-${day.length === 1 ? `0${day}` : day}`
        : '';

/** A finished date that is not on the calendar (February 30, April 31). */
const impossible = ({ year, month, day }: Parts): boolean => {
    if (year.length !== 4 || !month || !day) {
        return false;
    }

    const date = new Date(Date.UTC(Number(year), Number(month) - 1, 1));
    date.setUTCDate(Number(day));

    return (
        Number(day) < 1 ||
        date.getUTCMonth() !== Number(month) - 1 ||
        date.getUTCFullYear() !== Number(year)
    );
};

const digits = (text: string) => text.replace(/\D/g, '');

const SELECT =
    'h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm dark:bg-input/30';

export function DatePartsField({
    name,
    label,
    required,
    value,
    onChange,
    error,
    t,
    birthday = false,
    className,
}: {
    name: string;
    label: string;
    required?: boolean;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    t: Translate;
    /** Lets the browser offer the saved birthday (autocomplete bday-*). */
    birthday?: boolean;
    className?: string;
}) {
    const hintId = useId();
    const [parts, setParts] = useState<Parts>(() => split(value));
    const [seen, setSeen] = useState(value);

    // The form changed the date by itself (a reset, a saved draft): show that date.
    if (value !== seen) {
        setSeen(value);

        if (value !== compose(parts)) {
            setParts(split(value));
        }
    }

    const change = (next: Partial<Parts>) => {
        const merged = { ...parts, ...next };
        const composed = compose(merged);
        setParts(merged);
        setSeen(composed);
        onChange(composed);
    };

    const wrong = impossible(parts);
    const invalid = Boolean(error) || wrong || undefined;

    return (
        <fieldset className={cn('min-w-0', className)}>
            <legend className="mb-1.5 text-sm leading-none font-medium">
                {label} {required && <RequiredMark t={t} />}
            </legend>
            <div className="grid max-w-sm grid-cols-[minmax(0,1fr)_4.25rem_5.5rem] gap-2">
                <div className="min-w-0">
                    <label
                        htmlFor={`${name}_month`}
                        className="mb-1 block text-xs text-muted-foreground"
                    >
                        {t('date.month')}
                    </label>
                    <select
                        id={`${name}_month`}
                        value={parts.month}
                        onChange={(e) => change({ month: e.target.value })}
                        autoComplete={birthday ? 'bday-month' : 'off'}
                        aria-invalid={invalid}
                        aria-describedby={wrong ? hintId : undefined}
                        className={SELECT}
                    >
                        <option value="">{t('date.chooseMonth')}</option>
                        {MONTHS.map((month) => {
                            const code = String(month).padStart(2, '0');

                            return (
                                <option key={code} value={code}>
                                    {t(`date.month${month}`)}
                                </option>
                            );
                        })}
                    </select>
                </div>
                <div>
                    <label
                        htmlFor={`${name}_day`}
                        className="mb-1 block text-xs text-muted-foreground"
                    >
                        {t('date.day')}
                    </label>
                    <Input
                        id={`${name}_day`}
                        value={parts.day}
                        onChange={(e) =>
                            change({ day: digits(e.target.value).slice(0, 2) })
                        }
                        inputMode="numeric"
                        maxLength={2}
                        placeholder="DD"
                        autoComplete={birthday ? 'bday-day' : 'off'}
                        aria-invalid={invalid}
                        aria-describedby={wrong ? hintId : undefined}
                    />
                </div>
                <div>
                    <label
                        htmlFor={`${name}_year`}
                        className="mb-1 block text-xs text-muted-foreground"
                    >
                        {t('date.year')}
                    </label>
                    <Input
                        id={`${name}_year`}
                        value={parts.year}
                        onChange={(e) =>
                            change({ year: digits(e.target.value).slice(0, 4) })
                        }
                        inputMode="numeric"
                        maxLength={4}
                        placeholder="YYYY"
                        autoComplete={birthday ? 'bday-year' : 'off'}
                        aria-invalid={invalid}
                        aria-describedby={wrong ? hintId : undefined}
                    />
                </div>
            </div>
            {wrong && !error && (
                <p id={hintId} className="mt-1 text-sm text-destructive">
                    {t('date.notReal')}
                </p>
            )}
            <InputError message={error} className="mt-1" />
        </fieldset>
    );
}
