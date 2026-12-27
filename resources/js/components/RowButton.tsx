import { ActionIcon, Button, Menu } from '@mantine/core';
import { IconDots, type Icon } from '@tabler/icons-react';
import type { ReactNode } from 'react';

import { t } from '@/lib/i18n';

type Props = {
    label: string;
    /** The name of what it changes, for a screen reader. */
    of: string;
    icon: Icon;
    color?: string;
    onClick: () => void;
};

/** A small button in a line of a list. Its word stands beside the picture, because a picture alone has to be guessed. */
export function RowButton({ label, of, icon: Picture, color, onClick }: Props) {
    return (
        <Button
            className="no-print"
            variant="subtle"
            size="compact-md"
            color={color}
            style={{ flex: 'none' }}
            leftSection={<Picture size={18} aria-hidden />}
            aria-label={`${label}: ${of}`}
            onClick={onClick}
        >
            {label}
        </Button>
    );
}

/** What is seldom done with a line. Holds Menu.Item. */
export function RowMenu({ of, children }: { of: string; children: ReactNode }) {
    return (
        <Menu position="bottom-end" width={240}>
            <Menu.Target>
                <ActionIcon
                    className="no-print"
                    variant="subtle"
                    color="gray"
                    aria-label={t('Menu of :name', { name: of })}
                >
                    <IconDots size={20} />
                </ActionIcon>
            </Menu.Target>
            <Menu.Dropdown>{children}</Menu.Dropdown>
        </Menu>
    );
}
