import { router } from '@inertiajs/react';
import { Alert, Button, Group, Modal, Stack, Text } from '@mantine/core';
import { useState } from 'react';

import { t } from '@/lib/i18n';

type Props = {
    title: string;
    text: string;
    button: string;
    /** What happens after confirming. Null keeps the question closed. */
    action: { method: 'post' | 'delete'; url: string } | null;
    onClose: () => void;
    /** Red is for what is hard to undo. */
    color?: 'red' | 'green';
    /** Leaves the page as it is after confirming, such as the panel that goes on with the next one. */
    stays?: boolean;
};

/** Asks before something that is hard to undo. A refusal by the server is shown in the same place. */
export function ConfirmModal({ title, text, button, action, onClose, color = 'red', stays = false }: Props) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const close = () => {
        setError(null);
        onClose();
    };
    const confirm = () => {
        if (action) {
            router.visit(action.url, {
                method: action.method,
                preserveScroll: true,
                // Otherwise the page starts anew after a refusal, and the reason is lost.
                preserveState: stays || 'errors',
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: close,
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
            });
        }
    };

    return (
        <Modal opened={action !== null} onClose={close} title={title}>
            <Stack>
                {error && <Alert color="red">{error}</Alert>}
                <Text>{text}</Text>
                <Group justify="flex-end">
                    <Button variant="default" onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button color={color === 'red' ? 'red' : undefined} loading={busy} onClick={confirm}>
                        {button}
                    </Button>
                </Group>
            </Stack>
        </Modal>
    );
}
