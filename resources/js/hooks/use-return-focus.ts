import { useRef } from 'react';

type Handler = ((event: Event) => void) | undefined;

/**
 * Sends focus back to whatever opened a pop-up when it closes. Radix only does that for pop-ups
 * opened by its own trigger; the ones opened from code dropped the keyboard at the top of the page.
 */
export function useReturnFocus(onOpen: Handler, onClose: Handler) {
    const opener = useRef<HTMLElement | null>(null);

    return {
        onOpenAutoFocus: (event: Event) => {
            opener.current =
                document.activeElement instanceof HTMLElement &&
                document.activeElement !== document.body
                    ? document.activeElement
                    : null;
            onOpen?.(event);
        },
        onCloseAutoFocus: (event: Event) => {
            onClose?.(event);

            // Gone when it was a menu item, or when the page changed meanwhile.
            if (!event.defaultPrevented && opener.current?.isConnected) {
                event.preventDefault();
                opener.current.focus();
            }
        },
    };
}
