import { MantineProvider } from '@mantine/core';
import { useColorScheme } from '@mantine/hooks';
import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';

import { isDark, type Appearance } from '@/lib/appearance';
import { themeFor } from '@/theme';

type Value = { appearance: Appearance; change: (changes: Partial<Appearance>) => void };

const Context = createContext<Value | null>(null);

/** Colours the whole application. The choice is a cookie, so the server draws the first page in the right colours too. */
export function AppearanceProvider({ initial, children }: { initial: Appearance; children: ReactNode }) {
    const [appearance, setAppearance] = useState(initial);
    const computer = useColorScheme('light', { getInitialValueInEffect: false });
    const scheme = isDark(appearance.mode, computer === 'dark' ? 'dark' : 'light') ? 'dark' : 'light';
    const theme = useMemo(
        () => themeFor(appearance.color, appearance.mode === 'dim'),
        [appearance.color, appearance.mode],
    );
    const value = useMemo<Value>(
        () => ({
            appearance,
            change: (changes) => {
                const next = { ...appearance, ...changes };
                document.cookie = `appearance=${next.color}.${next.mode}; path=/; max-age=31536000; samesite=lax`;
                setAppearance(next);
            },
        }),
        [appearance],
    );

    useEffect(() => {
        const root = document.documentElement;
        root.dataset.mode = appearance.mode;
        // The bar of the phone above an installed application.
        document
            .querySelector('meta[name="theme-color"]')
            ?.setAttribute('content', getComputedStyle(root).getPropertyValue('--mantine-color-body').trim());

        // Paper is white, whatever the screen looks like.
        const print = () => {
            root.dataset.mode = 'light';
            root.dataset.mantineColorScheme = 'light';
        };
        const back = () => {
            root.dataset.mode = appearance.mode;
            root.dataset.mantineColorScheme = scheme;
        };
        window.addEventListener('beforeprint', print);
        window.addEventListener('afterprint', back);

        return () => {
            window.removeEventListener('beforeprint', print);
            window.removeEventListener('afterprint', back);
        };
    }, [appearance.mode, scheme]);

    return (
        <Context.Provider value={value}>
            <MantineProvider theme={theme} forceColorScheme={scheme}>
                {children}
            </MantineProvider>
        </Context.Provider>
    );
}

export function useAppearance() {
    const value = useContext(Context);

    if (!value) {
        throw new Error('useAppearance() needs an AppearanceProvider around it.');
    }

    return value;
}
