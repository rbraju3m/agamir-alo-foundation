import { router } from '@inertiajs/react';
import { Group, Paper, Skeleton, Stack, VisuallyHidden } from '@mantine/core';
import { useEffect, useRef, useState } from 'react';

import { t } from '@/lib/i18n';

/** A quick answer needs no sign, and one that comes and goes at once only disturbs. */
const WAIT = 250;

/** What is on its way: another page, or other lines of the same list. */
export function useLoading(): 'page' | 'list' | null {
    const [loading, setLoading] = useState<'page' | 'list' | null>(null);
    const timer = useRef<number>(undefined);

    useEffect(() => {
        const stopListening = [
            router.on('start', ({ detail: { visit } }) => {
                if (visit.method !== 'get' || visit.prefetch || visit.async) {
                    return;
                }

                window.clearTimeout(timer.current);
                timer.current = window.setTimeout(
                    () => setLoading(visit.url.pathname === window.location.pathname ? 'list' : 'page'),
                    WAIT,
                );
            }),
            router.on('finish', () => {
                window.clearTimeout(timer.current);
                setLoading(null);
            }),
        ];

        return () => {
            window.clearTimeout(timer.current);
            stopListening.forEach((stop) => stop());
        };
    }, []);

    return loading;
}

/** Grey shapes where the next page will be, so that nobody taps twice. */
export function PageShapes() {
    return (
        <div role="status">
            <VisuallyHidden>{t('Loading')}</VisuallyHidden>
            <Skeleton height={44} width="55%" maw={320} mb="lg" />
            <Paper p="md">
                <Stack gap="lg">
                    <Skeleton height={44} maw={320} />
                    {[0, 1, 2, 3, 4].map((line) => (
                        <Group key={line} wrap="nowrap">
                            <Skeleton height={44} circle />
                            <Stack gap={8} flex={1}>
                                <Skeleton height={14} width="60%" />
                                <Skeleton height={12} width="35%" />
                            </Stack>
                            <Skeleton height={18} width={72} />
                        </Group>
                    ))}
                </Stack>
            </Paper>
        </div>
    );
}
