import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/**
 * Goes through what waits in a list, one after the other. After a decision its line is gone from the list, and the one
 * that took its place is shown. `loaded` is the id of the prop `review`, which the server sends only when it is asked.
 */
export function useReview(ids: number[], loaded: number | undefined) {
    const [asked, setAsked] = useState<{ id: number; at: number } | null>(null);
    const at =
        asked === null ? -1 : ids.includes(asked.id) ? ids.indexOf(asked.id) : Math.min(asked.at, ids.length - 1);
    const id = ids[at] ?? null;
    const go = (to: number | null) => setAsked(to === null ? null : { id: to, at: ids.indexOf(to) });

    // The line that was looked at is gone, so the count goes on from the one in its place.
    if (asked !== null && id !== null && asked.id !== id) {
        setAsked({ id, at });
    }

    useEffect(() => {
        if (id !== null && loaded !== id) {
            router.reload({ only: ['review'], data: { review: id }, preserveUrl: true });
        }
    }, [id, loaded]);

    return {
        isOpen: asked !== null,
        id,
        at,
        count: ids.length,
        open: go,
        close: () => go(null),
        previous: at > 0 ? () => go(ids[at - 1] ?? null) : undefined,
        next: at >= 0 && at < ids.length - 1 ? () => go(ids[at + 1] ?? null) : undefined,
    };
}

export type Review = ReturnType<typeof useReview>;
