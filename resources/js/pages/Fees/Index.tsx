import { Link, router } from '@inertiajs/react';
import {
    ActionIcon,
    Alert,
    Anchor,
    Avatar,
    Button,
    Group,
    Paper,
    SegmentedControl,
    SimpleGrid,
    Table,
    Text,
    TextInput,
    Tooltip,
} from '@mantine/core';
import { useDebouncedCallback } from '@mantine/hooks';
import { IconCalendarPlus, IconCash, IconPhone, IconSearch } from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { EmptyState } from '@/components/EmptyState';
import { Figure } from '@/components/Figure';
import { ListFooter } from '@/components/ListFooter';
import { PageHeader } from '@/components/PageHeader';
import { RowCard } from '@/components/RowCard';
import { SortSelect } from '@/components/SortSelect';
import { SortTitle } from '@/components/SortTitle';
import { StatusBadge } from '@/components/StatusBadge';
import { formatDate, formatDigits, formatMoney, formatMonth, formatNumber, nameOf, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary, Paginated } from '@/types';

import { NotSetUp } from './NotSetUp';
import { StartMonths, type Start } from './StartMonths';

type Filters = { search: string; show: string };
type Debtor = MemberSummary & {
    /** Null for someone who may not see members. */
    mobile: string | null;
    owed: string;
    months: number;
    since: string | null;
    last_paid: string | null;
};
type Props = {
    members: Paginated<Debtor>;
    filters: Filters;
    sort: string;
    totals: { owed: string; members: number; collected: string };
    is_set_up: boolean;
    earliest: string | null;
    /** Only after the window was asked for. */
    starts?: Start[];
    missing: { months: number; members: number; amount: string } | null;
};

/** The order that needs no word in the address. */
const USUAL = '-owed';

export default function Fees({ members, filters, sort, totals, is_set_up, earliest, starts, missing }: Props) {
    const { can } = useAuth();
    const [search, setSearch] = useState(filters.search);
    const [busy, setBusy] = useState(false);
    const [starting, setStarting] = useState<'asked' | 'open' | null>(null);
    const start = () =>
        router.reload({
            only: ['starts'],
            onStart: () => setStarting('asked'),
            onSuccess: () => setStarting('open'),
            onFinish: () => setStarting((now) => (now === 'asked' ? null : now)),
        });
    const show = (changes: Partial<Filters>, order = sort) =>
        router.get(
            '/fees',
            { ...filters, search, ...changes, ...(order === USUAL ? {} : { sort: order }) },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const sorting = { sort, onSort: (order: string) => show({}, order) };
    const searchSoon = useDebouncedCallback((text: string) => show({ search: text }), 300);

    return (
        <>
            <PageHeader title={t('Who owes fees')} section={t('Accounts and finance')}>
                {can('fees.collect') && (
                    <Button component={Link} href="/fees/collection" leftSection={<IconCash size={18} aria-hidden />}>
                        {t('Take fees')}
                    </Button>
                )}
                {can('fees.exempt') && is_set_up && (
                    <Button
                        variant="default"
                        leftSection={<IconCalendarPlus size={18} aria-hidden />}
                        loading={starting === 'asked'}
                        onClick={start}
                    >
                        {t('First month of fees')}
                    </Button>
                )}
            </PageHeader>
            {starting === 'open' && starts && (
                <StartMonths members={starts} earliest={earliest} onClose={() => setStarting(null)} />
            )}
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
            <SimpleGrid cols={{ base: 2, xs: 3 }} spacing={{ base: 'xs', xs: 'md' }} mb="lg" className="figures">
                <Figure
                    label={t('Unpaid monthly fees')}
                    value={formatMoney(totals.owed)}
                    tone={totals.members === 0 ? 'green' : 'red'}
                />
                <Figure label={t('Members who owe fees')} value={totals.members} />
                <Figure label={t('Fees taken this month')} value={formatMoney(totals.collected)} tone="green" />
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
                        className="whole-line"
                        aria-label={t('Show')}
                        value={filters.show}
                        onChange={(value) => show({ show: value })}
                        data={[
                            { value: 'owing', label: t('Owes') },
                            { value: 'clear', label: t('Owes nothing') },
                            { value: 'all', label: t('All') },
                        ]}
                    />
                    <SortSelect
                        phoneOnly
                        wide
                        {...sorting}
                        data={[
                            { value: '-owed', label: t('Owes most first') },
                            { value: 'owed', label: t('Owes least first') },
                            { value: 'since', label: t('Unpaid longest first') },
                            { value: '-since', label: t('Unpaid shortest first') },
                            { value: 'paid', label: t('Paid longest ago first') },
                            { value: '-paid', label: t('Paid last first') },
                        ]}
                    />
                </Group>
                {members.data.length === 0 ? (
                    <>
                        <EmptyState
                            text={
                                filters.show === 'owing' && filters.search === ''
                                    ? t('Nobody owes a monthly fee.')
                                    : t('Nobody was found.')
                            }
                            action={
                                filters.search !== '' && (
                                    <Button
                                        variant="light"
                                        onClick={() => {
                                            searchSoon.cancel();
                                            setSearch('');
                                            show({ search: '', show: 'all' });
                                        }}
                                    >
                                        {t('Show everyone')}
                                    </Button>
                                )
                            }
                        />
                        {totals.members === 0 && is_set_up && can('fees.exempt') && (
                            <Text ta="center" px="md" pb="xl" c="dimmed">
                                {t(
                                    'A fee starts in the month after joining. If someone should pay from an earlier month, press “First month of fees” above.',
                                )}
                            </Text>
                        )}
                    </>
                ) : (
                    <>
                        <div className="phone-only">
                            {members.data.map((member, index) => (
                                <DebtorCard key={member.id} member={member} serial={(members.from ?? 1) + index} />
                            ))}
                        </div>
                        <div className="wide-only">
                            <PhoneTable minWidth={820}>
                                <Table highlightOnHover>
                                    <Table.Thead>
                                        <Table.Tr>
                                            <Table.Th>{t('Member')}</Table.Th>
                                            <Table.Th>{t('Status')}</Table.Th>
                                            <SortTitle label={t('Unpaid since')} first="since" {...sorting} />
                                            <SortTitle label={t('Last payment')} first="-paid" {...sorting} />
                                            <SortTitle label={t('Owes')} first="-owed" right {...sorting} />
                                            <Table.Th className="no-print" />
                                        </Table.Tr>
                                    </Table.Thead>
                                    <Table.Tbody>
                                        {members.data.map((member, index) => (
                                            <Table.Tr key={member.id}>
                                                <Table.Td>
                                                    <Text span c="dimmed" mr="xs">
                                                        {formatDigits(String((members.from ?? 1) + index))}.
                                                    </Text>
                                                    <Anchor
                                                        component={Link}
                                                        href={`/fees/members/${member.id}`}
                                                        fw={600}
                                                        c="inherit"
                                                    >
                                                        {nameOf(member)}
                                                    </Anchor>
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
                                                <Table.Td className="no-print">
                                                    <Group gap="xs" wrap="nowrap" justify="flex-end">
                                                        {member.mobile && (
                                                            <Tooltip
                                                                label={`${t('Call')}: ${formatDigits(member.mobile)}`}
                                                            >
                                                                <ActionIcon
                                                                    component="a"
                                                                    href={`tel:${member.mobile}`}
                                                                    variant="default"
                                                                    size={40}
                                                                    aria-label={`${t('Call')}: ${nameOf(member)}`}
                                                                >
                                                                    <IconPhone size={20} />
                                                                </ActionIcon>
                                                            </Tooltip>
                                                        )}
                                                        <TakeButton member={member} />
                                                    </Group>
                                                </Table.Td>
                                            </Table.Tr>
                                        ))}
                                    </Table.Tbody>
                                </Table>
                            </PhoneTable>
                        </div>
                    </>
                )}
                <ListFooter list={members} />
            </Paper>
        </>
    );
}

/** Opens the form for this member. */
function TakeButton({ member }: { member: Debtor }) {
    const { can } = useAuth();

    return (
        member.months > 0 &&
        can('fees.collect') && (
            <Button
                component={Link}
                href={`/fees/collection?member=${member.id}`}
                aria-label={`${t('Take fee')}: ${nameOf(member)}`}
                leftSection={<IconCash size={20} aria-hidden />}
            >
                {t('Take fee')}
            </Button>
        )
    );
}

function DebtorCard({ member, serial }: { member: Debtor; serial: number }) {
    const { can } = useAuth();
    const name = nameOf(member);

    return (
        <RowCard
            href={`/fees/members/${member.id}`}
            left={<Avatar src={member.photo} name={name} color="initials" size={48} radius="xl" alt="" />}
            title={`${formatDigits(String(serial))}. ${name}`}
            lines={
                <>
                    {member.since && t('Since :month', { month: formatMonth(member.since) })}
                    {member.status !== 'active' && (
                        <div>
                            <StatusBadge status={member.status} />
                        </div>
                    )}
                </>
            }
            right={
                member.months > 0 ? (
                    <>
                        <Text fz="lg" fw={700}>
                            {formatMoney(member.owed)}
                        </Text>
                        <Text size="sm" c="dimmed">
                            {t(':count months', { count: formatNumber(member.months) })}
                        </Text>
                    </>
                ) : (
                    <Text c="green" fw={600}>
                        {t('Owes nothing')}
                    </Text>
                )
            }
        >
            {(member.mobile !== null || (member.months > 0 && can('fees.collect'))) && (
                <>
                    <TakeButton member={member} />
                    {member.mobile && (
                        <Button
                            component="a"
                            href={`tel:${member.mobile}`}
                            variant="light"
                            aria-label={`${t('Call')}: ${name}`}
                            leftSection={<IconPhone size={20} aria-hidden />}
                        >
                            {t('Call')}
                        </Button>
                    )}
                </>
            )}
        </RowCard>
    );
}
