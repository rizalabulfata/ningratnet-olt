export type CloseMobileSidebarOptions = {
    isMobile: boolean;
    setOpenMobile: (value: boolean) => void;
};

export type NavigationEventSource = {
    on: (event: 'navigate', callback: () => void) => () => void;
};

export function closeMobileSidebar({
    isMobile,
    setOpenMobile,
}: CloseMobileSidebarOptions): void {
    if (isMobile) {
        setOpenMobile(false);
    }
}

export function createMobileNavClickHandler<TEvent = MouseEvent>(
    getIsMobile: () => boolean,
    setOpenMobile: (value: boolean) => void,
    originalOnClick?: (event?: TEvent) => void,
): (event?: TEvent) => void {
    return (event?: TEvent) => {
        originalOnClick?.(event);
        closeMobileSidebar({
            isMobile: getIsMobile(),
            setOpenMobile,
        });
    };
}

export function registerMobileSidebarNavigationClose(
    routerSource: NavigationEventSource,
    setOpenMobile: (value: boolean) => void,
): () => void {
    return routerSource.on('navigate', () => {
        setOpenMobile(false);
    });
}
