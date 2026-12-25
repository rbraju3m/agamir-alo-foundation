import { router } from '@inertiajs/react';
import { Alert } from '@mantine/core';
import { useNetwork } from '@mantine/hooks';
import { notifications } from '@mantine/notifications';
import { IconWifiOff } from '@tabler/icons-react';
import { useEffect } from 'react';

import { t } from '@/lib/i18n';

/** Says why nothing happens. Nothing is kept on the device, so no page can open without internet. */
export function OfflineBanner() {
    const { online } = useNetwork();

    useEffect(
        () =>
            router.on('networkError', (event) => {
                event.preventDefault();
                notifications.show({
                    id: 'no-connection',
                    color: 'red',
                    message: t('The server could not be reached. Nothing was saved. Try again.'),
                });
            }),
        [],
    );

    return (
        !online && (
            <Alert color="orange" icon={<IconWifiOff aria-hidden />} mb="lg" className="no-print">
                {t('There is no internet. Pages cannot be opened or saved until it is back.')}
            </Alert>
        )
    );
}
