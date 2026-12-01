import * as React from 'react';

import { cn } from '@/lib/utils';

/**
 * A table wider than its space scrolls sideways inside its own box. Only then the box can be reached
 * and scrolled with the keyboard, and a line under it says that there is more to see.
 */
function Table({ className, ...props }: React.ComponentProps<'table'>) {
    const box = React.useRef<HTMLDivElement>(null);
    const [wide, setWide] = React.useState(false);

    React.useEffect(() => {
        const element = box.current;

        if (!element) {
            return;
        }

        const measure = () => setWide(element.scrollWidth > element.clientWidth + 1);
        const observer = new ResizeObserver(measure);
        observer.observe(element);

        if (element.firstElementChild) {
            observer.observe(element.firstElementChild);
        }

        return () => observer.disconnect();
    }, []);

    return (
        <>
            <div
                ref={box}
                data-slot="table-container"
                className="focus-visible:ring-ring/50 relative w-full overflow-x-auto rounded-[inherit] outline-none focus-visible:ring-[3px]"
                {...(wide ? { tabIndex: 0, role: 'region', 'aria-label': 'Table, scroll sideways for more columns' } : {})}
            >
                <table
                    data-slot="table"
                    className={cn('w-full caption-bottom text-sm', className)}
                    {...props}
                />
            </div>
            {wide && (
                <p aria-hidden="true" className="text-muted-foreground border-t px-2 py-1.5 text-center text-xs lg:hidden print:hidden">
                    ← Swipe sideways for more →
                </p>
            )}
        </>
    );
}

function TableHeader({ className, ...props }: React.ComponentProps<'thead'>) {
    return <thead data-slot="table-header" className={cn('[&_tr]:border-b', className)} {...props} />;
}

function TableBody({ className, ...props }: React.ComponentProps<'tbody'>) {
    return <tbody data-slot="table-body" className={cn('[&_tr:last-child]:border-0 [&_tr:nth-child(even):not(:hover)]:bg-muted/40', className)} {...props} />;
}

function TableFooter({ className, ...props }: React.ComponentProps<'tfoot'>) {
    return (
        <tfoot
            data-slot="table-footer"
            className={cn('bg-muted/50 border-t font-medium [&>tr]:last:border-b-0', className)}
            {...props}
        />
    );
}

function TableRow({ className, ...props }: React.ComponentProps<'tr'>) {
    return (
        <tr
            data-slot="table-row"
            className={cn('hover:bg-muted data-[state=selected]:bg-muted border-b transition-colors', className)}
            {...props}
        />
    );
}

function TableHead({ className, ...props }: React.ComponentProps<'th'>) {
    return (
        <th
            scope="col"
            data-slot="table-head"
            className={cn(
                'text-muted-foreground h-10 px-2 text-left align-middle font-medium whitespace-nowrap [&:has([role=checkbox])]:pr-0',
                className,
            )}
            {...props}
        />
    );
}

function TableCell({ className, ...props }: React.ComponentProps<'td'>) {
    return (
        <td
            data-slot="table-cell"
            className={cn('p-2 align-middle whitespace-nowrap [&:has([role=checkbox])]:pr-0', className)}
            {...props}
        />
    );
}

function TableCaption({ className, ...props }: React.ComponentProps<'caption'>) {
    return (
        <caption data-slot="table-caption" className={cn('text-muted-foreground mt-4 text-sm', className)} {...props} />
    );
}

export { Table, TableHeader, TableBody, TableFooter, TableHead, TableRow, TableCell, TableCaption };
