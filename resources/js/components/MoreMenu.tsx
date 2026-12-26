import { Button, Menu } from '@mantine/core';
import { IconDots } from '@tabler/icons-react';
import type { ReactNode } from 'react';

import { t } from '@/lib/i18n';

/** What is seldom needed on a page, so that the main buttons stand out. Holds Menu.Item. */
export function MoreMenu({ children }: { children: ReactNode }) {
    return (
        <Menu position="bottom-end" width={240}>
            <Menu.Target>
                <Button variant="default" leftSection={<IconDots size={20} aria-hidden />}>
                    {t('More')}
                </Button>
            </Menu.Target>
            <Menu.Dropdown>{children}</Menu.Dropdown>
        </Menu>
    );
}
