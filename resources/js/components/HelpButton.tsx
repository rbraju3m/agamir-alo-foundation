import { usePage } from '@inertiajs/react';
import { Button, Group, Modal, Stack, Text, ThemeIcon } from '@mantine/core';
import { IconHelpCircle } from '@tabler/icons-react';
import { useState } from 'react';

import { help } from '@/lib/help';
import { formatNumber, t } from '@/lib/i18n';

/** Shows how the work of this page is done. Pages that are not for every day have no help. */
export function HelpButton({ className }: { className?: string }) {
    const [opened, setOpened] = useState(false);
    const steps = help[usePage().url.split('?')[0] ?? ''];

    if (!steps) {
        return null;
    }

    return (
        <>
            <Button
                variant="default"
                className={className}
                style={{ flex: 'none' }}
                leftSection={<IconHelpCircle size={22} aria-hidden />}
                onClick={() => setOpened(true)}
            >
                {t('Help')}
            </Button>
            <Modal opened={opened} onClose={() => setOpened(false)} title={t('How it is done')}>
                <Stack gap="lg" component="ol" m={0} p={0} style={{ listStyle: 'none' }}>
                    {steps.map(([Picture, text], index) => (
                        <Group key={text} component="li" wrap="nowrap">
                            <ThemeIcon size={56} radius="xl" variant="light" aria-hidden>
                                <Picture size={32} stroke={1.7} />
                            </ThemeIcon>
                            <Text fz="lg">
                                <Text span inherit fw={700}>
                                    {formatNumber(index + 1)}.
                                </Text>{' '}
                                {text}
                            </Text>
                        </Group>
                    ))}
                </Stack>
                <Button size="lg" fullWidth mt="xl" onClick={() => setOpened(false)}>
                    {t('I understand')}
                </Button>
            </Modal>
        </>
    );
}
