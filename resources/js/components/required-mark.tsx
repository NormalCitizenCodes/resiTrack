import type { Translate } from '@/lib/translations';

/**
 * Marks a box that must be filled in: the asterisk plus the word, since many residents do not
 * know what an asterisk alone means and it is easy to miss on a phone. Staff pages leave out
 * `t` and read "Required".
 */
export function RequiredMark({ t }: { t?: Translate }) {
    return (
        // Kept quiet next to the label: a red asterisk, then the word in soft grey (still readable;
        // a faded red would be too faint). Sized in rem so it grows with large text.
        <span className="ml-1 text-[0.6875rem] font-normal whitespace-nowrap text-muted-foreground/90">
            <span aria-hidden="true" className="text-red-500">
                *
            </span>{' '}
            {t ? t('form.required') : 'Required'}
        </span>
    );
}
