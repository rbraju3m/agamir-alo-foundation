import { Link, usePage } from '@inertiajs/react';
import { Anchor } from '@mantine/core';
import { notifications } from '@mantine/notifications';
import { useEffect } from 'react';

import { t } from '@/lib/i18n';

/** The message that something was saved, which DoneWindow replaces. */
export const SAVED = 'saved';

/** Shows the message a redirect came with. */
export function FlashMessages() {
    const { flash } = usePage().props;

    useEffect(() => {
        if (flash.success) {
            const { link } = flash;
            // One with the same id would keep the new one from showing.
            notifications.hide(SAVED);
            notifications.show({
                id: SAVED,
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
            // It stays until it is closed: not everyone reads quickly.
            notifications.show({ message: flash.error, color: 'red', autoClose: false });
        }
    }, [flash]);

    return null;
}
