import { Link } from '@inertiajs/react';
import { Alert, Button, Text } from '@mantine/core';

import { t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';

/** Shown until the first month and an amount are chosen. */
export function NotSetUp() {
    const { can } = useAuth();

    return (
        <Alert color="yellow" mb="md" title={t('Monthly fees are not set up yet')}>
            <Text size="sm">{t('Choose the first month and the amount for each type of member.')}</Text>
            {can('setup.finance') && (
                <Button component={Link} href="/setup/fees" size="sm" mt="sm">
                    {t('Set up fees')}
                </Button>
            )}
        </Alert>
    );
}
