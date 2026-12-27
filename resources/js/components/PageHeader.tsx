import { Head, Link, usePage } from '@inertiajs/react';
import { ActionIcon, Group, Text, ThemeIcon, Title, Tooltip } from '@mantine/core';
import { IconArrowLeft } from '@tabler/icons-react';
import type { ReactNode } from 'react';

import { t } from '@/lib/i18n';
import { placeOf } from '@/lib/nav';

import { HelpButton } from './HelpButton';
import classes from './PageHeader.module.css';

type Props = { title: string; section?: string; children?: ReactNode };

/** The title of a page, where it belongs, and its main buttons. A page inside another one leads back to it. */
export function PageHeader({ title, section, children }: Props) {
    const path = usePage().url.split('?')[0] ?? '';
    const place = placeOf(path);

    return (
        <Group justify="space-between" align="center" mb="lg">
            <Head title={title} />
            <Group gap="md" wrap="nowrap" miw={0} className={classes.title}>
                {place && place.href !== path ? (
                    <Tooltip label={place.label}>
                        <ActionIcon
                            component={Link}
                            href={place.href}
                            className="no-print"
                            variant="default"
                            size={44}
                            radius="md"
                            aria-label={t('Back to :page', { page: place.label })}
                        >
                            <IconArrowLeft size={20} />
                        </ActionIcon>
                    </Tooltip>
                ) : (
                    place && (
                        <ThemeIcon size={44} radius="md" variant="light" className="no-print" visibleFrom="xs">
                            <place.icon size={24} stroke={1.7} aria-hidden />
                        </ThemeIcon>
                    )
                )}
                <div>
                    {section && (
                        <Text size="sm" c="dimmed" lh={1.3}>
                            {section}
                        </Text>
                    )}
                    <Title order={1} size="h2" lh={1.35}>
                        {title}
                    </Title>
                </div>
                <HelpButton className="no-print" />
            </Group>
            <Group gap="sm" className={`no-print ${classes.actions}`}>
                {children}
            </Group>
        </Group>
    );
}
