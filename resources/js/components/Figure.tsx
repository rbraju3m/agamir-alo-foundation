import { Link } from '@inertiajs/react';
import { Group, Paper, Text, ThemeIcon } from '@mantine/core';
import type { Icon } from '@tabler/icons-react';

import { formatNumber } from '@/lib/i18n';

type Props = { label: string; value: number | string; href?: string; icon?: Icon; color?: string; note?: string };

/** One number that matters, with what it means. */
export function Figure({ label, value, href, icon: Picture, color, note }: Props) {
    const content = (
        <Group justify="space-between" wrap="nowrap" align="flex-start" gap="xs">
            <div>
                <Text size="sm" c="dimmed">
                    {label}
                </Text>
                <Text fz={{ base: 20, sm: 28 }} fw={700} lh={1.4}>
                    {typeof value === 'number' ? formatNumber(value) : value}
                </Text>
                {note && (
                    <Text size="xs" c="dimmed">
                        {note}
                    </Text>
                )}
            </div>
            {Picture && (
                <ThemeIcon size={42} radius="md" variant="light" color={color} visibleFrom="sm">
                    <Picture size={23} stroke={1.7} aria-hidden />
                </ThemeIcon>
            )}
        </Group>
    );

    return href ? (
        <Paper p={{ base: 'sm', sm: 'lg' }} component={Link} href={href} c="inherit" td="none" className="lift">
            {content}
        </Paper>
    ) : (
        <Paper p={{ base: 'sm', sm: 'lg' }}>{content}</Paper>
    );
}
