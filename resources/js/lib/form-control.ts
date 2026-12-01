/** What a label names and an error describes: the real control, not the hidden copies Radix adds for forms. */
const CONTROL =
    'input:not([type="hidden"]):not([aria-hidden="true"]), textarea, select:not([aria-hidden="true"]), button[role="combobox"], button[role="checkbox"]';

/**
 * The form control a label or an error belongs to, when they were written side by side without
 * being connected: in the same wrapper, the first control after a label or the last one before an
 * error. Looks no further than that wrapper, so it never picks another field's control.
 */
export function nearbyControl(
    element: HTMLElement,
    side: 'after' | 'before',
): HTMLElement | null {
    const controls = Array.from(
        element.parentElement?.querySelectorAll<HTMLElement>(CONTROL) ?? [],
    );
    const wanted =
        side === 'after'
            ? Node.DOCUMENT_POSITION_FOLLOWING
            : Node.DOCUMENT_POSITION_PRECEDING;
    const matches = controls.filter(
        (control) => element.compareDocumentPosition(control) & wanted,
    );

    return (
        (side === 'after' ? matches[0] : matches[matches.length - 1]) ?? null
    );
}
