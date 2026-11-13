import { Home } from 'lucide-react';
import { useTranslation } from '@/hooks/use-translation';
import type { Resident } from '@/types';

// "Sep 23, 2020" from "2020-09-23". Fixed zone so the server and the browser print the same date.
const formatDay = (value: string) =>
    new Date(`${value.substring(0, 10)}T00:00:00Z`).toLocaleDateString(
        'en-PH',
        { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' },
    );

/** "12 years", "1 year" or "Less than a year", in the resident's language. */
export function useResidencyLabel() {
    const { t } = useTranslation();

    return (years: number | null | undefined): string | null => {
        if (years === null || years === undefined) {
            return null;
        }

        if (years < 1) {
            return t('residency.lessThanYear');
        }

        return t(years === 1 ? 'residency.year' : 'residency.years', {
            count: years,
        });
    };
}

/** How long the resident has lived in the barangay, with the date it counts from. */
export function ResidencyYears({
    resident,
}: {
    resident: Pick<Resident, 'years_of_residency' | 'residency_start_date'>;
}) {
    const { t } = useTranslation();
    const label = useResidencyLabel()(resident.years_of_residency);

    return (
        <div className="flex items-start gap-3 rounded-lg border bg-muted/40 p-3">
            <span
                className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                aria-hidden="true"
            >
                <Home className="size-5" />
            </span>
            <div className="min-w-0">
                <p className="text-xs text-muted-foreground">
                    {t('residency.title')}
                </p>
                {label ? (
                    <>
                        <p className="text-lg leading-tight font-semibold">
                            {label}
                        </p>
                        {resident.residency_start_date && (
                            <p className="text-xs text-muted-foreground">
                                {t('residency.since', {
                                    date: formatDay(
                                        resident.residency_start_date,
                                    ),
                                })}
                            </p>
                        )}
                    </>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {t('residency.notSet')}
                    </p>
                )}
            </div>
        </div>
    );
}
