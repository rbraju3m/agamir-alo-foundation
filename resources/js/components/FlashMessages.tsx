import { Link, usePage } from '@inertiajs/react';
import { Anchor } from '@mantine/core';
import { notifications } from '@mantine/notifications';
import { useEffect } from 'react';

import { t } from '@/lib/i18n';

/** Shows the message a redirect came with. */
export function FlashMessages() {
    const { flash } = usePage().props;

    useEffect(() => {
        if (flash.success) {
            const { link } = flash;
            notifications.show({
                color: 'green',
                message: (
                    <>
                        {flash.success}{' '}
                        {link && (
                            <Anchor component={Link} href={link} size="sm" fw={600}>
                                {t('Open')}
                            </Anchor>
                        )}
                    </>
                ),
                autoClose: link ? 8000 : undefined,
            });
        }

        if (flash.error) {
            notifications.show({ message: flash.error, color: 'red', autoClose: 8000 });
        }
    }, [flash]);

    return null;
}
