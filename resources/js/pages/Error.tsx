import { Head } from '@inertiajs/react';
import { Button, Center, Stack, Text, Title } from '@mantine/core';

import { formatDigits, t, type Text as Message } from '@/lib/i18n';

const messages: Record<number, [Message, Message]> = {
    403: ['You may not open this page', 'Your role does not allow it. Ask an administrator if you need it.'],
    404: ['This page was not found', 'The address may be wrong, or the page may have been removed.'],
    429: ['Too many tries', 'Please wait a minute, then try again.'],
    500: ['Something went wrong', 'The problem has been recorded. Please try again in a little while.'],
    503: ['The system is being updated', 'Please try again in a few minutes.'],
};

export default function ErrorPage({ status }: { status: number }) {
    const [title, text] = messages[status] ?? messages[500]!;

    return (
        <Center mih="100dvh" p="md">
            <Head title={t(title)} />
            <Stack align="center" ta="center" maw={460}>
                <Text fz={64} fw={700} c="gold.5" lh={1}>
                    {formatDigits(String(status))}
                </Text>
                <Title order={1} size="h2">
                    {t(title)}
                </Title>
                <Text c="dimmed">{t(text)}</Text>
                <Button component="a" href="/dashboard" mt="sm">
                    {t('Go to the dashboard')}
                </Button>
            </Stack>
        </Center>
    );
}
