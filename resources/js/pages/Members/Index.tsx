import { Link, router } from '@inertiajs/react';
import {
    ActionIcon,
    Box,
    Button,
    Center,
    Group,
    Menu,
    Paper,
    ScrollArea,
    SegmentedControl,
    Select,
    SimpleGrid,
    Table,
    TextInput,
    VisuallyHidden,
} from '@mantine/core';
import { useDebouncedCallback, useLocalStorage } from '@mantine/hooks';
import {
    IconCalendarExclamation,
    IconCheck,
    IconDots,
    IconDownload,
    IconLayoutGrid,
    IconList,
    IconPhone,
    IconPlus,
    IconSearch,
    IconUser,
    IconX,
    type Icon,
} from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { EmptyState } from '@/components/EmptyState';
import { ListFooter } from '@/components/ListFooter';
import { MemberName } from '@/components/MemberName';
import { PageHeader } from '@/components/PageHeader';
import { PersonCard } from '@/components/PersonCard';
import { StatusBadge } from '@/components/StatusBadge';
import { formatDate, formatDigits, formatNumber, nameOf, t } from '@/lib/i18n';
import { labelOf, statusLabels } from '@/lib/labels';
import { useAsked } from '@/lib/useAsked';
import { useAuth } from '@/lib/useAuth';
import type { MemberStatus, MemberSummary, Named, Paginated } from '@/types';

import { MemberForm, type MemberTypes } from './Form';
import { DecisionForm } from './StatusForms';

type Row = MemberSummary & { mobile: string | null; father_name: string | null; joined_on: string; type: Named };
type Filters = { search: string; status: string; type: string };
type Props = {
    members: Paginated<Row>;
    filters: Filters;
    counts: Partial<Record<MemberStatus, number>>;
    types: MemberTypes;
    /** Null for someone who may not add members. */
    form: { types: MemberTypes; next_number: number } | null;
};

const statuses: MemberStatus[] = ['pending', 'active', 'inactive', 'suspended', 'resigned', 'rejected', 'deceased'];

export default function Members({ members, filters, counts, types, form }: Props) {
    const [adding, setAdding] = useState(useAsked() !== null);
    const [deciding, setDeciding] = useState<Deciding | null>(null);
    const [view, setView] = useLocalStorage<'cards' | 'table'>({
        key: 'members-view',
        defaultValue: 'cards',
        getInitialValueInEffect: false,
    });
    const { can } = useAuth();
    const [search, setSearch] = useState(filters.search);
    const wanted = (changes: Partial<Filters> = {}) =>
        Object.fromEntries(Object.entries({ ...filters, search, ...changes }).filter(([, value]) => value !== ''));
    const show = (changes: Partial<Filters>) =>
        router.get('/members', wanted(changes), { preserveState: true, replace: true });
    const searchSoon = useDebouncedCallback((value: string) => show({ search: value }), 300);

    return (
        <>
            <PageHeader title={t('Members')} section={t('Organization')}>
                {can('members.export') && (
                    <Menu>
                        <Menu.Target>
                            <Button variant="default" leftSection={<IconDownload size={18} aria-hidden />}>
                                {t('Download')}
                            </Button>
                        </Menu.Target>
                        <Menu.Dropdown>
                            {(['xlsx', 'csv'] as const).map((format) => (
                                <Menu.Item
                                    key={format}
                                    component="a"
                                    href={`/members/export?${new URLSearchParams({ ...wanted(), format })}`}
                                >
                                    {format === 'xlsx' ? 'Excel' : 'CSV'}
                                </Menu.Item>
                            ))}
                        </Menu.Dropdown>
                    </Menu>
                )}
                {form && (
                    <Button onClick={() => setAdding(true)} leftSection={<IconPlus size={18} aria-hidden />}>
                        {t('Add member')}
                    </Button>
                )}
            </PageHeader>
            <ScrollArea type="never" mb="md" className="no-print">
                <Group gap="xs" wrap="nowrap" role="group" aria-label={t('Status')}>
                    {[null, ...statuses.filter((status) => counts[status] || filters.status === status)].map(
                        (status) => {
                            const chosen = filters.status === (status ?? '');

                            return (
                                <Button
                                    key={status ?? 'all'}
                                    radius="xl"
                                    size="sm"
                                    variant={chosen ? 'filled' : 'default'}
                                    aria-pressed={chosen}
                                    style={{ flex: 'none' }}
                                    onClick={() => show({ status: status ?? '' })}
                                >
                                    {status ? labelOf(statusLabels, status) : t('All')}
                                    {' · '}
                                    {formatNumber(
                                        status
                                            ? (counts[status] ?? 0)
                                            : Object.values(counts).reduce((sum, count) => sum + count, 0),
                                    )}
                                </Button>
                            );
                        },
                    )}
                </Group>
            </ScrollArea>
            <Group mb="md" gap="sm" className="no-print">
                <TextInput
                    aria-label={t('Search')}
                    placeholder={t('Search by name, number or mobile')}
                    leftSection={<IconSearch size={18} aria-hidden />}
                    style={{ flex: '1 1 16rem' }}
                    maw={{ sm: 380 }}
                    value={search}
                    onChange={(event) => {
                        setSearch(event.currentTarget.value);
                        searchSoon(event.currentTarget.value);
                    }}
                />
                <Select
                    aria-label={t('Member type')}
                    placeholder={t('Every type')}
                    clearable
                    w={{ base: 'auto', xs: 200 }}
                    style={{ flex: '0 1 auto' }}
                    value={filters.type || null}
                    onChange={(type) => show({ type: type ?? '' })}
                    data={types.map((type) => ({ value: String(type.id), label: nameOf(type) }))}
                />
                <SegmentedControl
                    ml="auto"
                    aria-label={t('How to show the list')}
                    value={view}
                    onChange={(value) => setView(value as typeof view)}
                    data={[
                        { value: 'cards', label: <ViewLabel icon={IconLayoutGrid} text={t('Cards')} /> },
                        { value: 'table', label: <ViewLabel icon={IconList} text={t('Table')} /> },
                    ]}
                />
            </Group>
            {members.data.length === 0 ? (
                <Paper>
                    <EmptyState text={t('No members were found.')} />
                </Paper>
            ) : view === 'cards' ? (
                <>
                    <SimpleGrid cols={{ base: 1, sm: 2, xl: 3 }} spacing="md">
                        {members.data.map((member, index) => (
                            <PersonCard
                                key={member.id}
                                member={member}
                                serial={(members.from ?? 1) + index}
                                note={nameOf(member.type)}
                                corner={<MemberMenu member={member} onDecide={setDeciding} />}
                            />
                        ))}
                    </SimpleGrid>
                    <ListFooter list={members} />
                </>
            ) : (
                <Paper>
                    <PhoneTable minWidth={820}>
                        <Table highlightOnHover>
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>{t('Name')}</Table.Th>
                                    <Table.Th>{t("Father's name")}</Table.Th>
                                    <Table.Th>{t('Mobile number')}</Table.Th>
                                    <Table.Th>{t('Member type')}</Table.Th>
                                    <Table.Th>{t('Joined on')}</Table.Th>
                                    <Table.Th>{t('Status')}</Table.Th>
                                    <Table.Th />
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {members.data.map((member, index) => (
                                    <Table.Tr key={member.id}>
                                        <Table.Td>
                                            <MemberName member={member} serial={(members.from ?? 1) + index} />
                                        </Table.Td>
                                        <Table.Td>{member.father_name ?? '–'}</Table.Td>
                                        <Table.Td>{member.mobile ? formatDigits(member.mobile) : '–'}</Table.Td>
                                        <Table.Td>{nameOf(member.type)}</Table.Td>
                                        <Table.Td>{formatDate(member.joined_on)}</Table.Td>
                                        <Table.Td>
                                            <StatusBadge status={member.status} />
                                        </Table.Td>
                                        <Table.Td ta="right">
                                            <MemberMenu member={member} onDecide={setDeciding} />
                                        </Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </PhoneTable>
                    <ListFooter list={members} />
                </Paper>
            )}
            {deciding && <DecisionForm id={deciding.id} approve={deciding.approve} onClose={() => setDeciding(null)} />}
            {adding && form && (
                <MemberForm
                    member={null}
                    types={form.types}
                    nextNumber={form.next_number}
                    onClose={() => setAdding(false)}
                />
            )}
        </>
    );
}

type Deciding = { id: number; approve: boolean };

/** What can be done with someone without opening their page. */
function MemberMenu({ member, onDecide }: { member: Row; onDecide: (deciding: Deciding) => void }) {
    const { can } = useAuth();

    return (
        <Menu position="bottom-end" width={230}>
            <Menu.Target>
                <ActionIcon variant="subtle" color="gray" aria-label={t('Menu of :name', { name: nameOf(member) })}>
                    <IconDots size={20} />
                </ActionIcon>
            </Menu.Target>
            <Menu.Dropdown>
                <Menu.Item component={Link} href={`/members/${member.id}`} leftSection={<IconUser size={18} />}>
                    {t('Open profile')}
                </Menu.Item>
                {member.mobile && (
                    <Menu.Item component="a" href={`tel:${member.mobile}`} leftSection={<IconPhone size={18} />}>
                        {t('Call :number', { number: formatDigits(member.mobile) })}
                    </Menu.Item>
                )}
                {member.status === 'active' && can('fees.view') && (
                    <Menu.Item
                        component={Link}
                        href={`/fees/members/${member.id}`}
                        leftSection={<IconCalendarExclamation size={18} />}
                    >
                        {t('Monthly fees')}
                    </Menu.Item>
                )}
                {member.status === 'pending' && can('members.approve') && (
                    <>
                        <Menu.Divider />
                        <Menu.Item
                            leftSection={<IconCheck size={18} />}
                            onClick={() => onDecide({ id: member.id, approve: true })}
                        >
                            {t('Approve')}
                        </Menu.Item>
                        <Menu.Item
                            color="red"
                            leftSection={<IconX size={18} />}
                            onClick={() => onDecide({ id: member.id, approve: false })}
                        >
                            {t('Reject')}
                        </Menu.Item>
                    </>
                )}
            </Menu.Dropdown>
        </Menu>
    );
}

const ViewLabel = ({ icon: Picture, text }: { icon: Icon; text: string }) => (
    <Center style={{ gap: 6 }}>
        <Picture size={18} aria-hidden />
        <Box component="span" visibleFrom="xs">
            {text}
        </Box>
        <VisuallyHidden hiddenFrom="xs">{text}</VisuallyHidden>
    </Center>
);
