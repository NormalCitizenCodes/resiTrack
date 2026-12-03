import type { Translate } from '@/lib/translations';

/*
 * Monthly income is chosen as a range. The column keeps where the range starts (0, 5000, ...), so
 * amounts typed exactly before the ranges existed still fall into the right one. Show the range,
 * never the stored number. The same list is in app/Support/IncomeBracket.php; change both.
 */
export const INCOME_FLOORS = [0, 5000, 10000, 20000, 30000, 50000] as const;

const peso = (amount: number) => `₱${amount.toLocaleString('en-US')}`;

/** The start of the range an amount falls in, or null when none was given. */
export function incomeFloor(
    amount: string | number | null | undefined,
): number | null {
    if (amount === null || amount === undefined || amount === '') {
        return null;
    }

    const value = Number(amount);

    if (Number.isNaN(value)) {
        return null;
    }

    return INCOME_FLOORS.filter((start) => value >= start).at(-1) ?? 0;
}

/** "₱10,000 to ₱19,999", in the reader's language. */
export function incomeLabel(
    amount: string | number | null | undefined,
    t: Translate,
): string | null {
    const floor = incomeFloor(amount);

    if (floor === null) {
        return null;
    }

    const index = INCOME_FLOORS.indexOf(
        floor as (typeof INCOME_FLOORS)[number],
    );
    const next = INCOME_FLOORS[index + 1];

    if (floor === 0) {
        return t('income.below', { amount: peso(INCOME_FLOORS[1]) });
    }

    return next === undefined
        ? t('income.above', { amount: peso(floor) })
        : t('income.range', { from: peso(floor), to: peso(next - 1) });
}
