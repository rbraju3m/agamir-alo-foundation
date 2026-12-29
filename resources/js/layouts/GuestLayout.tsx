import { Head } from '@inertiajs/react';
import { Alert, Box, Button, Group, Text, Title } from '@mantine/core';
import { IconPhoneCall } from '@tabler/icons-react';
import { Fragment, useEffect, type ReactNode } from 'react';

import { AppearanceButton } from '@/components/AppearancePicker';
import { Brand } from '@/components/Brand';
import { Dawn } from '@/components/Dawn';
import { FlashMessages } from '@/components/FlashMessages';
import { LanguageButton } from '@/components/LanguageButton';
import { MaintenanceNotice } from '@/components/Maintenance';
import { formatDigits, t } from '@/lib/i18n';
import { forgetRecent } from '@/lib/recent';

import classes from './GuestLayout.module.css';

type Props = {
    title: string;
    text?: string;
    status?: string | null;
    /** Whom to call for help. */
    phone?: string | null;
    children: ReactNode;
};

/** The pages people see before signing in. */
export function GuestLayout({ title, text, status, phone, children }: Props) {
    // Also when the sign-in ended by itself.
    useEffect(forgetRecent, []);

    return (
        <div className={classes.page}>
            <Head title={title} />
            <FlashMessages />
            <Dawn className={classes.side}>
                <div className={classes.brand}>
                    <Brand size={96} color="white" />
                </div>
                <Text className={classes.words}>
                    {t('Not for ourselves, but for the good of humanity.')
                        .split(' ')
                        .map((word, index) => (
                            <Fragment key={index}>
                                <span style={{ animationDelay: `${1.6 + index * 0.16}s` }}>{word}</span>{' '}
                            </Fragment>
                        ))}
                </Text>
            </Dawn>
            <main className={classes.form}>
                <Group justify="flex-end" gap="xs">
                    <LanguageButton />
                    <AppearanceButton />
                </Group>
                <div className={classes.inner}>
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
                    <Box mt="lg">{children}</Box>
                    {phone && (
                        <Button
                            component="a"
                            href={`tel:${phone}`}
                            variant="default"
                            size="lg"
                            fullWidth
                            h="auto"
                            py="xs"
                            mt="xl"
                            leftSection={<IconPhoneCall size={26} aria-hidden />}
                        >
                            <Text span inherit lh={1.6}>
                                {t('Call us if you need help')}
                                <br />
                                {formatDigits(phone)}
                            </Text>
                        </Button>
                    )}
                </div>
            </main>
        </div>
    );
}
