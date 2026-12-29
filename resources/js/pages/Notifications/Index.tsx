import { router } from '@inertiajs/react';
import { Button, Paper, SegmentedControl } from '@mantine/core';
import { IconChecks } from '@tabler/icons-react';

import { EmptyState } from '@/components/EmptyState';
import { ListFooter } from '@/components/ListFooter';
import { NoticeItem } from '@/components/NoticeItem';
import { PageHeader } from '@/components/PageHeader';
import { formatNumber, t } from '@/lib/i18n';
import type { Notice, Paginated } from '@/types';

type Props = { notices: Paginated<Notice>; show: 'all' | 'unread'; unread: number };

export default function Notifications({ notices, show, unread }: Props) {
    return (
        <>
            <PageHeader title={t('Notifications')}>
                {unread > 0 && (
                    <Button
                        variant="default"
                        leftSection={<IconChecks size={20} />}
                        onClick={() => router.post('/notifications/read', {}, { preserveScroll: true })}
                    >
                        {t('Mark all as read')}
                    </Button>
                )}
            </PageHeader>
            <SegmentedControl
                mb="md"
                size="md"
                value={show}
                onChange={(value) =>
                    router.get('/notifications', value === 'unread' ? { show: value } : {}, { replace: true })
                }
                data={[
                    { value: 'all', label: t('All') },
                    { value: 'unread', label: t('Not read (:count)', { count: formatNumber(unread) }) },
                ]}
            />
            <Paper style={{ overflow: 'hidden' }}>
                {notices.data.length === 0 ? (
                    <EmptyState
                        text={
                            show === 'unread'
                                ? t('Everything has been read.')
                                : t('Nothing yet. What waits for you, and news about your own work, will appear here.')
                        }
                    />
                ) : (
                    <>
                        {notices.data.map((notice) => (
                            <NoticeItem key={notice.id} notice={notice} />
                        ))}
                        <ListFooter list={notices} />
                    </>
                )}
            </Paper>
        </>
    );
}
