import { useLocalStorage } from '@mantine/hooks';

import type { Choice } from '@/types';

type Place = { account: string | null; method: string | null };

/** How money was handled the last time in this browser. It is only suggested, and always shown before saving. */
export function useLastPlace(accounts: Choice[], methods: Choice[]) {
    const [last, remember] = useLocalStorage<Place>({
        key: 'last-place',
        defaultValue: { account: null, method: null },
        getInitialValueInEffect: false,
    });
    // Something that was made inactive since cannot be chosen any more.
    const kept = (items: Choice[], id: string | null) => (items.some((item) => String(item.id) === id) ? id : null);
    const place: Place = {
        account: kept(accounts, last.account) ?? (accounts.length === 1 ? String(accounts[0]?.id) : null),
        method: kept(methods, last.method) ?? (methods[0] ? String(methods[0].id) : null),
    };

    return { place, remember };
}
