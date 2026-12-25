import { useSyncExternalStore } from 'react';

/** The question that Chrome and Edge let a page ask, once they find that it can be installed. */
type InstallEvent = Event & { prompt: () => Promise<void>; userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }> };

let question: InstallEvent | null = null;
const listeners = new Set<() => void>();
const tell = () => listeners.forEach((listener) => listener());

/** Runs before the first page is drawn, because the browser offers this only once. */
export function startInstalling() {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        question = event as InstallEvent;
        tell();
    });
    window.addEventListener('appinstalled', () => {
        question = null;
        tell();
    });

    // Browsers allow this on https and on localhost only.
    if (import.meta.env.PROD && 'serviceWorker' in navigator) {
        window.addEventListener('load', () => void navigator.serviceWorker.register('/sw.js').catch(() => undefined));
    }
}

const isInstalled = () =>
    window.matchMedia('(display-mode: standalone)').matches ||
    ('standalone' in navigator && navigator.standalone === true);

/** iPhones and iPads never ask; there people add it from the share menu. */
const isApple = () =>
    /iPhone|iPad|iPod/.test(navigator.userAgent) ||
    (navigator.userAgent.includes('Mac') && navigator.maxTouchPoints > 1);

const isPhone = () => /Android|Mobile/.test(navigator.userAgent);

/** Asked by the browser, or done by hand from its menu. */
export type InstallWay = 'ask' | 'apple' | 'menu' | null;

/** How the application can be installed here, or null when it is installed already or cannot be. */
export function useInstall(): { way: InstallWay; ask: () => Promise<void> } {
    const asks = useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        () => question !== null,
    );

    return {
        way: isInstalled() ? null : asks ? 'ask' : isApple() ? 'apple' : isPhone() ? 'menu' : null,
        ask: async () => {
            await question?.prompt();
            await question?.userChoice;
            question = null;
            tell();
        },
    };
}
