import { describe, expect, it, vi } from 'vitest';
import {
    closeMobileSidebar,
    createMobileNavClickHandler,
    registerMobileSidebarNavigationClose,
} from './sidebar-mobile';

describe('mobile sidebar helpers', () => {
    it('closes the mobile sidebar only when in mobile mode', () => {
        const setOpenMobile = vi.fn();

        closeMobileSidebar({ isMobile: false, setOpenMobile });
        expect(setOpenMobile).not.toHaveBeenCalled();

        closeMobileSidebar({ isMobile: true, setOpenMobile });
        expect(setOpenMobile).toHaveBeenCalledTimes(1);
        expect(setOpenMobile).toHaveBeenCalledWith(false);
    });

    it('preserves existing onclick handlers and closes mobile sidebar on click', () => {
        const originalOnClick = vi.fn();
        const setOpenMobile = vi.fn();
        let mobile = true;

        const handler = createMobileNavClickHandler(
            () => mobile,
            setOpenMobile,
            originalOnClick,
        );

        const event = { type: 'click' } as MouseEvent;
        handler(event);

        expect(originalOnClick).toHaveBeenCalledWith(event);
        expect(setOpenMobile).toHaveBeenCalledWith(false);

        setOpenMobile.mockClear();
        mobile = false;
        handler(event);

        expect(originalOnClick).toHaveBeenCalledTimes(2);
        expect(setOpenMobile).not.toHaveBeenCalled();
    });

    it('registers and cleans up Inertia navigate listener to close mobile sidebar', () => {
        let registeredCallback: (() => void) | undefined;
        const unsubscribe = vi.fn();
        const setOpenMobile = vi.fn();

        const routerSource = {
            on: vi.fn((_event: 'navigate', callback: () => void) => {
                registeredCallback = callback;
                return unsubscribe;
            }),
        };

        const cleanup = registerMobileSidebarNavigationClose(
            routerSource,
            setOpenMobile,
        );

        expect(routerSource.on).toHaveBeenCalledWith(
            'navigate',
            expect.any(Function),
        );

        registeredCallback?.();
        expect(setOpenMobile).toHaveBeenCalledWith(false);

        cleanup();
        expect(unsubscribe).toHaveBeenCalledTimes(1);
    });
});
