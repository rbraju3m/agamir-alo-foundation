import { Head } from '@inertiajs/react';
import { Alert, Box, Group, Text, Title } from '@mantine/core';
import type { ReactNode } from 'react';

import { AppearanceButton } from '@/components/AppearancePicker';
import { Brand } from '@/components/Brand';
import { FlashMessages } from '@/components/FlashMessages';
import { LanguageButton } from '@/components/LanguageButton';
import { MaintenanceNotice } from '@/components/Maintenance';
import { Sunrise } from '@/components/Sunrise';
import { t } from '@/lib/i18n';

import classes from './GuestLayout.module.css';

type Props = { title: string; text?: string; status?: string | null; children: ReactNode };

/** The pages people see before signing in. */
export function GuestLayout({ title, text, status, children }: Props) {
    return (
        <div className={classes.page}>
            <Head title={title} />
            <FlashMessages />
            <aside className={classes.side}>
                <Brand size={48} color="white" />
                <Text fz={28} fw={600} lh={1.6} maw={440} mb={300} pos="relative">
                    {t('Not for ourselves, but for the good of humanity.')}
                </Text>
                <div className={classes.sun} aria-hidden />
            </aside>
            <main className={classes.form}>
                <Group justify="flex-end" gap="xs">
                    <LanguageButton />
                    <AppearanceButton />
                </Group>
                <div className={classes.inner}>
                    <Box hiddenFrom="md" mb="xl">
                        <Sunrise p="lg" pb={56}>
                            <Brand color="white" />
                        </Sunrise>
                    </Box>
                    <Title order={1} size="h2">
                        {title}
                    </Title>
                    {text && (
                        <Text c="dimmed" mt={6}>
                            {text}
                        </Text>
                    )}
                    <Box mt="md">
                        <MaintenanceNotice />
                    </Box>
                    {status && (
                        <Alert color="green" mt="md">
                            {status}
                        </Alert>
                    )}
                    <Box mt="xl">{children}</Box>
                </div>
            </main>
        </div>
    );
}
