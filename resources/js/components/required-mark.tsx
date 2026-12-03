import type { Translate } from '@/lib/translations';

/**
 * Marks a box that must be filled in: the asterisk plus the word, since many residents do not
 * know what an asterisk alone means and it is easy to miss on a phone. Staff pages leave out
 * `t` and read "Required".
 */
export function RequiredMark({ t }: { t?: Translate }) {
    return (
        <span className="ml-1 text-xs font-medium whitespace-nowrap text-red-600 dark:text-red-400">
            <span aria-hidden="true">*</span>{' '}
            {t ? t('form.required') : 'Required'}
        </span>
    );
}
