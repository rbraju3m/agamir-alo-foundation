import { Button, Stack } from '@mantine/core';
import { IconChevronDown, IconChevronUp } from '@tabler/icons-react';
import { useState, type ReactNode } from 'react';

import { t } from '@/lib/i18n';

type Props = {
    /** Opened from the start, such as when something is written there already. */
    opened?: boolean;
    /** Something inside was refused, so it must be seen. */
    hasError: boolean;
    children: ReactNode;
};

/** The fields of a form that most people can leave alone. */
export function MoreDetails({ opened = false, hasError, children }: Props) {
    const [open, setOpen] = useState(opened);
    const isOpen = open || hasError;

    return (
        <>
            <Button
                variant="light"
                aria-expanded={isOpen}
                rightSection={isOpen ? <IconChevronUp size={20} /> : <IconChevronDown size={20} />}
                onClick={() => setOpen(!isOpen)}
            >
                {t('More details (not required)')}
            </Button>
            {isOpen && <Stack>{children}</Stack>}
        </>
    );
}
