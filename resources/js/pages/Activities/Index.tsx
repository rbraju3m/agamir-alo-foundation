import { Link, router } from '@inertiajs/react';
import { Anchor, Button, Group, Paper, Select, Table, Text, TextInput } from '@mantine/core';
import { useDebouncedCallback } from '@mantine/hooks';
import { IconPlus, IconSearch } from '@tabler/icons-react';
import { useState } from 'react';

import { EmptyState } from '@/components/EmptyState';
import { ListFooter } from '@/components/ListFooter';
import { PageHeader } from '@/components/PageHeader';
import { PhoneTable } from '@/components/PhoneTable';
import { StatusBadge } from '@/components/StatusBadge';
import { formatDigits, formatMoney, formatPeriod, nameOf, t } from '@/lib/i18n';
import { labelOf, statusLabels } from '@/lib/labels';
import { useAsked } from '@/lib/useAsked';
import { useAuth } from '@/lib/useAuth';
import type { Paginated } from '@/types';

import { ActivityForm } from './ActivityForm';
import type { Activity, ActivityChoices } from './types';

type Filters = { search: string; type: string; status: string };
type Props = ActivityChoices & { activities: Paginated<Activity>; filters: Filters };

export default function Activities({ activities, filters, types, teams }: Props) {
    const { can } = useAuth();
    const [adding, setAdding] = useState(useAsked() !== null);
    const [search, setSearch] = useState(filters.search);
    const show = (changes: Partial<Filters>) =>
        router.get(
            '/activities',
            Object.fromEntries(Object.entries({ ...filters, search, ...changes }).filter(([, value]) => value !== '')),
            { preserveState: true, replace: true },
        );
    const searchSoon = useDebouncedCallback((value: string) => show({ search: value }), 300);

    return (
        <>
            <PageHeader title={t('Activities')} section={t('Organization')}>
                {can('activities.manage') && (
                    <Button leftSection={<IconPlus size={18} aria-hidden />} onClick={() => setAdding(true)}>
                        {t('Add activity')}
                    </Button>
                )}
            </PageHeader>
            <Paper>
                <Group p="md" className="filters">
                    <TextInput
                        aria-label={t('Search')}
                        placeholder={t('Search by name or place')}
                        leftSection={<IconSearch size={18} aria-hidden />}
                        w={{ base: '100%', xs: 300 }}
                        value={search}
                        onChange={(event) => {
                            setSearch(event.currentTarget.value);
                            searchSoon(event.currentTarget.value);
                        }}
                    />
                    <Select
                        aria-label={t('Activity type')}
                        placeholder={t('Every type')}
                        clearable
                        w={200}
                        data={types.map((type) => ({ value: String(type.id), label: nameOf(type) }))}
                        value={filters.type || null}
                        onChange={(type) => show({ type: type ?? '' })}
                    />
                    <Select
                        aria-label={t('Status')}
                        placeholder={t('Every status')}
                        clearable
                        w={180}
                        data={['planned', 'ongoing', 'completed', 'cancelled'].map((status) => ({
                            value: status,
                            label: labelOf(statusLabels, status),
                        }))}
                        value={filters.status || null}
                        onChange={(status) => show({ status: status ?? '' })}
                    />
                </Group>
                {activities.data.length === 0 ? (
                    <EmptyState text={t('Nothing was found.')} />
                ) : (
                    <PhoneTable minWidth={860}>
                        <Table highlightOnHover>
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>{t('Name')}</Table.Th>
                                    <Table.Th>{t('Date')}</Table.Th>
                                    <Table.Th>{t('Responsible teams')}</Table.Th>
                                    <Table.Th>{t('Status')}</Table.Th>
                                    <Table.Th ta="right">{t('Cost')}</Table.Th>
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {activities.data.map((activity) => (
                                    <Table.Tr key={activity.id}>
                                        <Table.Td>
                                            <Anchor
                                                component={Link}
                                                href={`/activities/${activity.id}`}
                                                fw={600}
                                                c="inherit"
                                            >
                                                {activity.name}
                                            </Anchor>
                                            <Text size="sm" c="dimmed">
                                                {[formatDigits(activity.code), nameOf(activity.type), activity.location]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </Text>
                                        </Table.Td>
                                        <Table.Td>{formatPeriod(activity.starts_on, activity.ends_on)}</Table.Td>
                                        <Table.Td>
                                            {activity.teams
                                                .filter((team) => team.is_responsible)
                                                .map(nameOf)
                                                .join(', ') || '–'}
                                        </Table.Td>
                                        <Table.Td>
                                            <StatusBadge status={activity.status} />
                                        </Table.Td>
                                        <Table.Td ta="right">
                                            <Text fw={600}>{formatMoney(activity.spent)}</Text>
                                            {activity.estimated_budget && (
                                                <Text size="sm" c={activity.over_budget ? 'orange.9' : 'dimmed'}>
                                                    {t('Budget :amount', {
                                                        amount: formatMoney(activity.estimated_budget),
                                                    })}
                                                </Text>
                                            )}
                                        </Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </PhoneTable>
                )}
                <ListFooter list={activities} />
            </Paper>
            {adding && <ActivityForm activity={null} types={types} teams={teams} onClose={() => setAdding(false)} />}
        </>
    );
}
