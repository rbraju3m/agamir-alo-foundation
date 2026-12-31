import { Link } from '@inertiajs/react';
import { Button, Modal, Stack, Text, ThemeIcon } from '@mantine/core';
import { notifications } from '@mantine/notifications';
import { IconReceipt } from '@tabler/icons-react';
import { useEffect, type ReactNode } from 'react';

import { t } from '@/lib/i18n';

import classes from './DoneWindow.module.css';
import { SAVED } from './FlashMessages';

type Props = {
    /** What happened, in a few words. */
    title: string;
    amount: string;
    /** From or to whom, and what for. */
    text?: string;
    link?: { label: string; href: string } | null;
    /** When two receipts were made at once. */
    second?: { label: string; href: string };
    /** The button that sends the receipt. It is the next step, so it stands above the others. */
    send?: ReactNode;
    again?: { label: string; onClick: () => void };
    onClose: () => void;
};

/** Says that money was saved, so large that nobody has to wonder and write it twice. */
export function DoneWindow({ title, amount, text, link, second, send, again, onClose }: Props) {
    // The small message says the same.
    useEffect(() => {
        notifications.hide(SAVED);
    }, []);

    return (
        <Modal opened onClose={onClose} size="sm" aria-label={title}>
            <Stack align="center" gap="xs" ta="center" pb="xs" role="status">
                <ThemeIcon size={88} radius={44} color="green" className={classes.round} aria-hidden>
                    <svg width={60} height={60} viewBox="0 0 24 24" className={classes.tick}>
                        <path d="M5 12.5l4.5 4.5L19 7.5" pathLength={1} />
                    </svg>
                </ThemeIcon>
                <Text fz="xl" fw={700} mt="xs">
                    {title}
                </Text>
                <Text fz={34} fw={700} lh={1.3}>
                    {amount}
                </Text>
                {text && <Text>{text}</Text>}
            </Stack>
            <Stack gap="sm" mt="md">
                {send}
                {[link, second].map(
                    (receipt) =>
                        receipt && (
                            <Button
                                key={receipt.href}
                                component={Link}
                                href={receipt.href}
                                size="lg"
                                variant={send ? 'light' : 'filled'}
                                leftSection={<IconReceipt size={24} aria-hidden />}
                            >
                                {receipt.label}
                            </Button>
                        ),
                )}
                {again && (
                    <Button size="lg" variant="light" onClick={again.onClick}>
                        {again.label}
                    </Button>
                )}
                <Button size="lg" variant="default" onClick={onClose}>
                    {t('Close')}
                </Button>
            </Stack>
        </Modal>
    );
}
