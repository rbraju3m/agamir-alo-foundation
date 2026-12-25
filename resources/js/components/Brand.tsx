import { usePage } from '@inertiajs/react';
import { Group, Image, Text } from '@mantine/core';

import { locale } from '@/lib/i18n';

type Props = {
    size?: number;
    color?: string;
    /** One line, which ends in dots where there is no room. */
    short?: boolean;
};

export function Brand({ size = 40, color, short }: Props) {
    const { organization } = usePage().props;

    return (
        <Group gap="sm" wrap="nowrap">
            <Image src={organization.logo ?? '/favicon.svg'} alt="" w={size} h={size} fit="contain" radius="md" />
            <Text fw={700} lh={1.3} c={color} truncate={short} className="brand-name">
                {locale === 'bn' ? organization.name_bn : organization.name_en}
            </Text>
        </Group>
    );
}
