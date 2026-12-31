import { usePage } from '@inertiajs/react';

import logo from '@/images/logo.webp';

import { nameOf } from './i18n';

/** The name and the logo of the foundation, for what is passed on to others. */
export function useFoundation() {
    const { organization } = usePage().props;

    return {
        name: nameOf({ name: organization.name_en, name_bn: organization.name_bn }),
        logo: organization.logo ?? logo,
    };
}
