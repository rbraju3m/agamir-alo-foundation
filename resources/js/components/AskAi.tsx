import { usePage } from '@inertiajs/react';
import { ActionIcon, Button, Tooltip } from '@mantine/core';
import { useHotkeys } from '@mantine/hooks';
import { IconSparkles } from '@tabler/icons-react';
import { lazy, Suspense, useState } from 'react';

import { t } from '@/lib/i18n';

/** The window is loaded when someone opens it for the first time. */
const AskWindow = lazy(() => import('./AskWindow'));

/** Asks an AI how something is done, from any page: with the button or with Ctrl + J. Only there once it is set up. */
export function AskAi() {
    const isOn = usePage().props.ask_ai;
    const [opened, setOpened] = useState(false);
    // It stays after closing, so that the conversation is still there on the next page.
    const [wasOpened, setWasOpened] = useState(false);
    const open = () => {
        setWasOpened(true);
        setOpened(true);
    };
    useHotkeys([['mod+J', () => (opened ? setOpened(false) : isOn && open())]], []);

    return (
        isOn && (
            <>
                <Tooltip label="Ctrl + J">
                    <Button visibleFrom="lg" variant="light" leftSection={<IconSparkles size={18} />} onClick={open}>
                        {t('Ask AI')}
                    </Button>
                </Tooltip>
                <ActionIcon hiddenFrom="lg" variant="subtle" size="lg" aria-label={t('Ask AI')} onClick={open}>
                    <IconSparkles size={20} />
                </ActionIcon>
                {wasOpened && (
                    <Suspense>
                        <AskWindow opened={opened} onClose={() => setOpened(false)} />
                    </Suspense>
                )}
            </>
        )
    );
}
