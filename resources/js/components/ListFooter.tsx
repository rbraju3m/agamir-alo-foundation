import { router } from '@inertiajs/react';
import { Group, Pagination, Text } from '@mantine/core';

import { formatNumber, t } from '@/lib/i18n';
import type { Paginated } from '@/types';

export function ListFooter({ list }: { list: Paginated<unknown> }) {
    const go = (page: number) => {
        const url = new URL(window.location.href);
        url.searchParams.set('page', String(page));
        router.get(url.pathname + url.search, {}, { preserveState: true });
    };

    return (
        <Group justify="space-between" p="md">
            <Text size="sm" c="dimmed">
                {t('Total: :count', { count: formatNumber(list.total) })}
            </Text>
            {list.last_page > 1 && (
                <Pagination
                    total={list.last_page}
                    value={list.current_page}
                    onChange={go}
                    getItemProps={(page) => ({ children: formatNumber(page), 'aria-label': t('Page :page', { page }) })}
                    getControlProps={(control) => ({
                        'aria-label': control === 'next' ? t('Next page') : t('Previous page'),
                    })}
                />
            )}
        </Group>
    );
}
