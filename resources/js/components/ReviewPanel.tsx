import { Button, Drawer, Group, Skeleton, Stack, Text, ThemeIcon, VisuallyHidden } from '@mantine/core';
import { useMediaQuery } from '@mantine/hooks';
import { IconChecks, IconChevronLeft, IconChevronRight } from '@tabler/icons-react';
import type { ReactNode } from 'react';

import { formatNumber, t } from '@/lib/i18n';
import type { Review } from '@/lib/useReview';

import classes from './ReviewPanel.module.css';

type Props = {
    review: Review;
    /** What there is to decide about, or null while it is on its way. */
    children: ReactNode;
    /** The buttons that decide. They stay in sight below. */
    actions: ReactNode;
};

/** A panel beside the list, in which someone decides about what waits without leaving the list. */
export function ReviewPanel({ review, children, actions }: Props) {
    const isPhone = useMediaQuery('(max-width: 48em)', false, { getInitialValueInEffect: false });
    const { isOpen, id, at, count, close, previous, next } = review;

    return (
        <Drawer
            opened={isOpen}
            onClose={close}
            position="right"
            size={isPhone ? '100%' : 560}
            title={t('Check what waits')}
            styles={{ title: { fontWeight: 650, fontSize: '1.15rem' } }}
            classNames={{ content: classes.content, body: classes.body }}
        >
            {id === null ? (
                <Stack align="center" ta="center" gap="md" py={64} role="status">
                    <ThemeIcon size={88} radius={44} color="green" aria-hidden>
                        <IconChecks size={52} />
                    </ThemeIcon>
                    <Text fz="lg" fw={650}>
                        {t('Nothing is waiting any more.')}
                    </Text>
                    <Button size="lg" onClick={close}>
                        {t('Close')}
                    </Button>
                </Stack>
            ) : (
                <>
                    {count > 1 && (
                        <Group justify="space-between" wrap="nowrap" mb="md" gap="xs">
                            <Button
                                variant="default"
                                px="sm"
                                leftSection={<IconChevronLeft size={18} aria-hidden />}
                                disabled={!previous}
                                onClick={previous}
                            >
                                {t('Previous')}
                            </Button>
                            <Text size="sm" c="dimmed" ta="center" aria-live="polite">
                                {t(':number of :all', { number: formatNumber(at + 1), all: formatNumber(count) })}
                            </Text>
                            <Button
                                variant="default"
                                px="sm"
                                rightSection={<IconChevronRight size={18} aria-hidden />}
                                disabled={!next}
                                onClick={next}
                            >
                                {t('Next one')}
                            </Button>
                        </Group>
                    )}
                    <div className={classes.words}>
                        {children ?? (
                            <Stack role="status">
                                <VisuallyHidden>{t('Loading')}</VisuallyHidden>
                                <Skeleton height={92} />
                                <Skeleton height={220} />
                            </Stack>
                        )}
                    </div>
                    {children && <div className={classes.actions}>{actions}</div>}
                </>
            )}
        </Drawer>
    );
}
