/** The first stop for the keyboard on every page: past the menus, straight to the content. */
export function SkipLink() {
    return (
        <a
            href="#main-content"
            className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[100] focus:rounded-md focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground print:hidden"
            onClick={(event) => {
                event.preventDefault();
                const main = document.querySelector<HTMLElement>('main');

                if (main) {
                    main.tabIndex = -1;
                    main.focus();
                }
            }}
        >
            Skip to main content
        </a>
    );
}
