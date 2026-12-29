import { Link } from '@inertiajs/react';
import { Anchor, Group, SimpleGrid, Stack, Text, Timeline } from '@mantine/core';

import { Card } from '@/components/Card';
import { StatusBadge } from '@/components/StatusBadge';
import { formatDate, nameOf, t } from '@/lib/i18n';
import { labelOf, statusLabels } from '@/lib/labels';

import type { MemberPage } from './types';

/** How the status and type of a member changed, and the activities they were part of. */
export function HistoryTab({ status_history, type_history, activities }: MemberPage) {
    return (
        <Stack>
            <SimpleGrid cols={{ base: 1, lg: 2 }}>
                <Card title={t('Status history')}>
                    <Timeline bulletSize={14} lineWidth={2} active={0}>
                        {status_history.map((change) => (
                            <Timeline.Item key={change.id} title={labelOf(statusLabels, change.to)}>
                                <Text size="sm" c="dimmed">
                                    {[formatDate(change.on), change.by].filter(Boolean).join(' · ')}
                                </Text>
                                {change.reason && <Text size="sm">{change.reason}</Text>}
                                {change.hearing_note && (
                                    <Text size="sm">{t('Defence: :note', { note: change.hearing_note })}</Text>
                                )}
                            </Timeline.Item>
                        ))}
                    </Timeline>
                </Card>
                <Card title={t('Type history')}>
                    <Timeline bulletSize={14} lineWidth={2} active={0}>
                        {type_history.map((change) => (
                            <Timeline.Item key={change.id} title={nameOf(change.to)}>
                                <Text size="sm" c="dimmed">
                                    {[formatDate(change.on), change.by].filter(Boolean).join(' · ')}
                                </Text>
                            </Timeline.Item>
                        ))}
                    </Timeline>
                </Card>
            </SimpleGrid>
            {activities && activities.length > 0 && (
                <Card title={t('Activities')}>
                    <Stack gap="sm">
                        {activities.map((activity) => (
                            <Group key={activity.id} justify="space-between">
                                <div>
                                    <Anchor component={Link} href={`/activities/${activity.id}`} fw={600}>
                                        {activity.name}
                                    </Anchor>
                                    <Text size="sm" c="dimmed">
                                        {[formatDate(activity.starts_on), activity.duty].filter(Boolean).join(' · ')}
                                    </Text>
                                </div>
                                <Group gap="md">
                                    {activity.participated !== null && (
                                        <Text size="sm">
                                            {activity.participated ? t('Took part') : t('Did not take part')}
                                        </Text>
                                    )}
                                    <StatusBadge status={activity.status} />
                                </Group>
                            </Group>
                        ))}
                    </Stack>
                </Card>
            )}
        </Stack>
    );
}
