import { Link, router } from '@inertiajs/react';
import {
    Alert,
    Anchor,
    Button,
    Group,
    Paper,
    SegmentedControl,
    SimpleGrid,
    Table,
    Text,
    TextInput,
} from '@mantine/core';
import { useDebouncedCallback } from '@mantine/hooks';
import { IconCash, IconSearch } from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { EmptyState } from '@/components/EmptyState';
import { Figure } from '@/components/Figure';
import { ListFooter } from '@/components/ListFooter';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { formatDate, formatDigits, formatMoney, formatMonth, formatNumber, nameOf, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary, Paginated } from '@/types';

import { NotSetUp } from './NotSetUp';

type Filters = { search: string; show: string };
type Props = {
    members: Paginated<
        MemberSummary & { owed: string; months: number; since: string | null; last_paid: string | null }
    >;
    filters: Filters;
    totals: { owed: string; members: number; collected: string };
    is_set_up: boolean;
    missing: { months: number; members: number; amount: string } | null;
};

export default function Fees({ members, filters, totals, is_set_up, missing }: Props) {
    const { can } = useAuth();
    const [search, setSearch] = useState(filters.search);
    const [busy, setBusy] = useState(false);
    const show = (changes: Partial<Filters>) =>
        router.get(
            '/fees',
            { ...filters, search, ...changes },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const searchSoon = useDebouncedCallback((text: string) => show({ search: text }), 300);

    return (
        <>
            <PageHeader title={t('Who owes fees')} section={t('Accounts and finance')}>
                {can('fees.collect') && (
                    <Button component={Link} href="/fees/collection" leftSection={<IconCash size={18} aria-hidden />}>
                        {t('Take fees')}
                    </Button>
                )}
            </PageHeader>
            {!is_set_up && <NotSetUp />}
            {missing && (
                <Alert color="yellow" mb="md" title={t('Some months are not charged yet')}>
                    <Text size="sm">
                        {t(
                            ':months monthly fees of :members members, :amount in all. This happens by itself every night.',
                            {
                                months: formatNumber(missing.months),
                                members: formatNumber(missing.members),
                                amount: formatMoney(missing.amount),
                            },
                        )}
                    </Text>
                    <Button
                        size="xs"
                        mt="sm"
                        loading={busy}
                        onClick={() =>
                            router.post(
                                '/fees/dues',
                                {},
                                {
                                    preserveScroll: true,
                                    onStart: () => setBusy(true),
                                    onFinish: () => setBusy(false),
                                },
                            )
                        }
                    >
                        {t('Charge them now')}
                    </Button>
                </Alert>
            )}
            <SimpleGrid cols={{ base: 1, xs: 3 }} mb="lg">
                <Figure label={t('Unpaid monthly fees')} value={formatMoney(totals.owed)} />
                <Figure label={t('Members who owe fees')} value={totals.members} />
                <Figure label={t('Fees taken this month')} value={formatMoney(totals.collected)} />
            </SimpleGrid>
            <Paper>
                <Group p="md" className="filters">
                    <TextInput
                        aria-label={t('Search')}
                        placeholder={t('Search by name, number or mobile')}
                        leftSection={<IconSearch size={18} aria-hidden />}
                        w={{ base: '100%', xs: 300 }}
                        value={search}
                        onChange={(event) => {
                            setSearch(event.currentTarget.value);
                            searchSoon(event.currentTarget.value);
                        }}
                    />
                    <SegmentedControl
                        aria-label={t('Show')}
                        value={filters.show}
                        onChange={(value) => show({ show: value })}
                        data={[
                            { value: 'owing', label: t('Owes') },
                            { value: 'clear', label: t('Owes nothing') },
                            { value: 'all', label: t('All') },
                        ]}
                    />
                </Group>
                {members.data.length === 0 ? (
                    <EmptyState
                        text={filters.show === 'owing' ? t('Nobody owes a monthly fee.') : t('Nobody was found.')}
                    />
                ) : (
                    <PhoneTable minWidth={700}>
                        <Table highlightOnHover>
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>{t('Member')}</Table.Th>
                                    <Table.Th>{t('Status')}</Table.Th>
                                    <Table.Th>{t('Unpaid since')}</Table.Th>
                                    <Table.Th>{t('Last payment')}</Table.Th>
                                    <Table.Th ta="right">{t('Owes')}</Table.Th>
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {members.data.map((member) => (
                                    <Table.Tr key={member.id}>
                                        <Table.Td>
                                            <Anchor
                                                component={Link}
                                                href={`/fees/members/${member.id}`}
                                                fw={600}
                                                c="inherit"
                                            >
                                                {nameOf(member)}
                                            </Anchor>
                                            <Text size="sm" c="dimmed">
                                                {formatDigits(String(member.member_no))}
                                            </Text>
                                        </Table.Td>
                                        <Table.Td>
                                            <StatusBadge status={member.status} />
                                        </Table.Td>
                                        <Table.Td>{member.since ? formatMonth(member.since) : '–'}</Table.Td>
                                        <Table.Td>{formatDate(member.last_paid)}</Table.Td>
                                        <Table.Td ta="right">
                                            <Text fw={600}>{formatMoney(member.owed)}</Text>
                                            {member.months > 0 && (
                                                <Text size="sm" c="dimmed">
                                                    {t(':count months', { count: formatNumber(member.months) })}
                                                </Text>
                                            )}
                                        </Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </PhoneTable>
                )}
                <ListFooter list={members} />
            </Paper>
        </>
    );
}
