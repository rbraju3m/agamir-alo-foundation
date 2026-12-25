import { usePage } from '@inertiajs/react';

import type { Ability } from '@/types';

/** The signed-in user. `can` only hides things; the server checks every request itself. */
export function useAuth() {
    const { auth, hidden } = usePage().props;

    return {
        user: auth,
        can: (ability: Ability) => auth?.can.includes(ability) ?? false,
        isHidden: (ability: Ability) => hidden.includes(ability),
    };
}
