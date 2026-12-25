import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** What a link such as /members?add=1 asks this page to open. The address loses it, so a reload does not ask again. */
export function useAsked(): string | null {
    const { url } = usePage();
    const [asked] = useState(() => new URL(url, window.location.origin).searchParams.get('add'));

    useEffect(() => {
        if (asked !== null) {
            const clean = new URL(window.location.href);
            clean.searchParams.delete('add');
            router.replace({ url: clean.pathname + clean.search, preserveState: true, preserveScroll: true });
        }
    }, [asked]);

    return asked;
}
