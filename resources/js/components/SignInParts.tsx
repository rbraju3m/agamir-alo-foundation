import { Badge } from '@mantine/core';
import { IconDeviceDesktop, IconDeviceMobile, IconDeviceTablet, IconDevices, type Icon } from '@tabler/icons-react';

import { t } from '@/lib/i18n';

export type SignIn = {
    id: number;
    user: string | null;
    user_id: number;
    device_type: 'phone' | 'tablet' | 'computer' | null;
    device: string | null;
    platform: string | null;
    browser: string | null;
    ip: string | null;
    at: string;
    last_seen_at: string;
    ended_at: string | null;
    state: 'working' | 'away' | 'signed_out';
};

const kinds: Record<string, { icon: Icon; name: string }> = {
    phone: { icon: IconDeviceMobile, name: t('Phone') },
    tablet: { icon: IconDeviceTablet, name: t('Tablet') },
    computer: { icon: IconDeviceDesktop, name: t('Computer') },
};

/** A picture of the kind of device, and its name when the browser told it. */
export const deviceOf = ({ device_type, device }: SignIn) => {
    const kind = kinds[device_type ?? ''] ?? { icon: IconDevices, name: t('Unknown device') };

    return { icon: kind.icon, name: device ?? kind.name };
};

export const systemOf = ({ platform, browser }: SignIn) => [platform, browser].filter(Boolean).join(' · ');

export function SignInState({ state }: Pick<SignIn, 'state'>) {
    const [color, label] = {
        working: ['green', t('Working now')],
        away: ['gray.5', t('Not working now')],
        signed_out: ['gray.5', t('Signed out')],
    }[state] as [string, string];

    return (
        <Badge color={color} variant="dot">
            {label}
        </Badge>
    );
}
