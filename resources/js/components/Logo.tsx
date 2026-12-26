import { usePage } from '@inertiajs/react';

import emblem from '@/images/emblem.webp';
import logo from '@/images/logo.webp';

/** Below this the words around the logo cannot be read, so only the hands and the sun are shown. */
const READABLE = 80;

/** The logo of the foundation, or the one that was uploaded under Foundation details. */
export function Logo({ size }: { size: number }) {
    const { organization } = usePage().props;

    return (
        <img
            src={organization.logo ?? (size < READABLE ? emblem : logo)}
            alt=""
            width={size}
            height={size}
            style={{ objectFit: 'contain', flex: 'none' }}
        />
    );
}
