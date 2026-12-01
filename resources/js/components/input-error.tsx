import { useEffect, useId, useRef } from 'react';
import type { HTMLAttributes } from 'react';
import { nearbyControl } from '@/lib/form-control';
import { cn } from '@/lib/utils';

/**
 * A field's error. While it shows, its field is marked invalid and described by it, so a screen
 * reader says what is wrong when the person reaches the field (and app.tsx can move them to it).
 */
export default function InputError({
    message,
    className = '',
    ...props
}: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    const generated = useId();
    const id = props.id ?? generated;
    const text = useRef<HTMLParagraphElement>(null);
    const shown = Boolean(message);

    useEffect(() => {
        const control = text.current && nearbyControl(text.current, 'before');

        if (!shown || !control) {
            return;
        }

        const described = control.getAttribute('aria-describedby');
        control.setAttribute('aria-invalid', 'true');
        control.setAttribute(
            'aria-describedby',
            described ? `${described} ${id}` : id,
        );

        return () => {
            control.removeAttribute('aria-invalid');

            if (described) {
                control.setAttribute('aria-describedby', described);
            } else {
                control.removeAttribute('aria-describedby');
            }
        };
    }, [shown, id]);

    return message ? (
        <p
            {...props}
            id={id}
            ref={text}
            className={cn('text-sm text-red-600 dark:text-red-400', className)}
        >
            {message}
        </p>
    ) : null;
}
