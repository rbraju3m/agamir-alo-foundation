import { Link, usePage } from '@inertiajs/react';
import { Button, Group, Modal, Stack, Text, ThemeIcon } from '@mantine/core';
import { IconHelpCircle, IconPlayerStopFilled, IconVolume } from '@tabler/icons-react';
import { useState } from 'react';

import { guide, help } from '@/lib/help';
import { formatNumber, t } from '@/lib/i18n';
import { useSpeech } from '@/lib/speech';

/** Shows how the work of this page is done. Pages that are not for every day lead to the user guide at once. */
export function HelpButton({ className }: { className?: string }) {
    const [opened, setOpened] = useState(false);
    const path = usePage().url.split('?')[0] ?? '';
    const steps = help[path];
    const topic = guide[path] && `/guide/${guide[path]}`;
    const speech = useSpeech((steps ?? []).map(([, text]) => text));
    const close = () => {
        speech.stop();
        setOpened(false);
    };
    const look = {
        variant: 'default',
        className,
        style: { flex: 'none' },
        leftSection: <IconHelpCircle size={22} aria-hidden />,
    };

    if (!steps) {
        return (
            topic && (
                <Button component={Link} href={topic} {...look}>
                    {t('Help')}
                </Button>
            )
        );
    }

    return (
        <>
            <Button {...look} onClick={() => setOpened(true)}>
                {t('Help')}
            </Button>
            <Modal opened={opened} onClose={close} title={t('How it is done')}>
                {speech.may && (
                    <Button
                        variant="light"
                        size="lg"
                        fullWidth
                        mb="lg"
                        leftSection={
                            speech.at === null ? (
                                <IconVolume size={26} aria-hidden />
                            ) : (
                                <IconPlayerStopFilled size={24} aria-hidden />
                            )
                        }
                        onClick={speech.at === null ? speech.read : speech.stop}
                    >
                        {speech.at === null ? t('Listen') : t('Stop')}
                    </Button>
                )}
                <Stack gap="lg" component="ol" m={0} p={0} style={{ listStyle: 'none' }}>
                    {steps.map(([Picture, text], index) => (
                        <Group key={text} component="li" wrap="nowrap">
                            <ThemeIcon
                                size={56}
                                radius="xl"
                                // The step that is being read aloud.
                                variant={speech.at === index ? 'filled' : 'light'}
                                aria-hidden
                            >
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
                <Button size="lg" fullWidth mt="xl" onClick={close}>
                    {t('I understand')}
                </Button>
                {topic && (
                    <Button component={Link} href={topic} size="lg" variant="light" fullWidth mt="sm">
                        {t('See it with pictures')}
                    </Button>
                )}
            </Modal>
        </>
    );
}
