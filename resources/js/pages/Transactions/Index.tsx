import { router } from '@inertiajs/react';
import { Button, Collapse, Group, Menu, Paper, Select, SimpleGrid, Text, TextInput } from '@mantine/core';
import { useDebouncedCallback } from '@mantine/hooks';
import {
    IconAdjustmentsHorizontal,
    IconArrowsExchange,
    IconDownload,
    IconMinus,
    IconPlus,
    IconSearch,
} from '@tabler/icons-react';
import { useState } from 'react';

import { AmountInput } from '@/components/AmountInput';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { EntryTable } from '@/components/EntryTable';
import { ListFooter } from '@/components/ListFooter';
import { MemberSelect } from '@/components/MemberSelect';
import { PageHeader } from '@/components/PageHeader';
import { formatMoney, nameOf, t } from '@/lib/i18n';
import { labelOf, stageLabels } from '@/lib/labels';
import { useAsked } from '@/lib/useAsked';
import { useAuth } from '@/lib/useAuth';
import type { Choice, Entry, MemberSummary, Paginated } from '@/types';

import { EntryForm, type EntryChoices } from './Form';
import { TransferForm } from './TransferForm';

const more = ['min', 'max', 'category', 'account', 'method', 'fund', 'activity', 'member', 'user'] as const;
type Filters = Record<'search' | 'from' | 'to' | 'type' | 'stage' | (typeof more)[number], string>;
type Props = {
    entries: Paginated<Entry>;
    totals: { income: string; expense: string };
    filters: Filters;
    member: MemberSummary | null;
    request_key: string;
    choices: {
        categories: (Choice & { type: 'income' | 'expense' })[];
        accounts: (Choice & { is_active: boolean })[];
        methods: Choice[];
        funds: (Choice & { is_active: boolean })[];
        activities: { id: number; name: string }[];
        users: { id: number; name: string }[];
    };
    form: EntryChoices | null;
};

const options = (items: Choice[]) => items.map((item) => ({ value: String(item.id), label: nameOf(item) }));

export default function Transactions({ entries, totals, filters, member, request_key, choices, form }: Props) {
    const asked = useAsked();
    const { can } = useAuth();
    const [writing, setWriting] = useState<'income' | 'expense' | null>(
        (asked === 'income' && can('income.create')) || (asked === 'expense' && can('expenses.create')) ? asked : null,
    );
    const [typed, setTyped] = useState({ search: filters.search, min: filters.min, max: filters.max });
    const [open, setOpen] = useState(more.some((name) => filters[name] !== ''));
    const [moving, setMoving] = useState(false);
    const wanted = (changes: Partial<Filters> = {}) =>
        Object.fromEntries(
            Object.entries({ ...filters, ...typed, ...changes }).filter(([, value]) => value !== ''),
        ) as Record<string, string>;
    const show = (changes: Partial<Filters>) =>
        router.get('/transactions', wanted(changes), { preserveState: true, preserveScroll: true, replace: true });
    const showSoon = useDebouncedCallback((changes: Partial<Filters>) => show(changes), 400);
    const type = (name: keyof typeof typed) => (event: { currentTarget: { value: string } }) => {
        const { value } = event.currentTarget;
        setTyped((before) => ({ ...before, [name]: value }));
        showSoon({ [name]: value });
    };
    const choose = (name: keyof Filters) => (value: string | null) => show({ [name]: value ?? '' });

    return (
        <>
            <PageHeader title={t('Income and expenses')} section={t('Accounts and finance')}>
                {can('transactions.export') && (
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
                                    href={`/transactions/export?${new URLSearchParams({ ...wanted(), format })}`}
                                >
                                    {format === 'xlsx' ? 'Excel' : 'CSV'}
                                </Menu.Item>
                            ))}
                        </Menu.Dropdown>
                    </Menu>
                )}
                {can('transfers.create') && (
                    <Button
                        variant="default"
                        leftSection={<IconArrowsExchange size={18} aria-hidden />}
                        onClick={() => setMoving(true)}
                    >
                        {t('Move money')}
                    </Button>
                )}
                {can('expenses.create') && (
                    <Button
                        onClick={() => setWriting('expense')}
                        variant="light"
                        leftSection={<IconMinus size={18} aria-hidden />}
                    >
                        {t('Add expense')}
                    </Button>
                )}
                {can('income.create') && (
                    <Button onClick={() => setWriting('income')} leftSection={<IconPlus size={18} aria-hidden />}>
                        {t('Add income')}
                    </Button>
                )}
            </PageHeader>
            <Paper>
                <Group p="md" align="flex-end" className="filters">
                    <TextInput
                        aria-label={t('Search')}
                        placeholder={t('Search by name, number or description')}
                        leftSection={<IconSearch size={18} aria-hidden />}
                        w={{ base: '100%', xs: 300 }}
                        value={typed.search}
                        onChange={type('search')}
                    />
                    <DateField
                        aria-label={t('From')}
                        placeholder={t('From')}
                        clearable
                        w={150}
                        value={filters.from || null}
                        onChange={choose('from')}
                    />
                    <DateField
                        aria-label={t('To')}
                        placeholder={t('To')}
                        clearable
                        w={150}
                        value={filters.to || null}
                        onChange={choose('to')}
                    />
                    <Select
                        aria-label={t('Type')}
                        placeholder={t('Every type')}
                        clearable
                        w={150}
                        value={filters.type || null}
                        onChange={choose('type')}
                        data={[
                            { value: 'income', label: t('Income') },
                            { value: 'expense', label: t('Expense') },
                            { value: 'transfer', label: t('Transfer') },
                        ]}
                    />
                    <Select
                        aria-label={t('Status')}
                        placeholder={t('Every status')}
                        clearable
                        w={190}
                        value={filters.stage || null}
                        onChange={choose('stage')}
                        data={(
                            [
                                'draft',
                                'waiting',
                                'approved',
                                'posted',
                                'reversal_waiting',
                                'reversed',
                                'cancelled',
                            ] as const
                        ).map((stage) => ({ value: stage, label: labelOf(stageLabels, stage) }))}
                    />
                    <Button
                        variant="subtle"
                        leftSection={<IconAdjustmentsHorizontal size={18} aria-hidden />}
                        aria-expanded={open}
                        onClick={() => setOpen(!open)}
                    >
                        {t('More filters')}
                    </Button>
                </Group>
                <Collapse expanded={open}>
                    <SimpleGrid cols={{ base: 1, xs: 2, md: 4 }} px="md" pb="md">
                        <Select
                            label={t('Category')}
                            searchable
                            clearable
                            value={filters.category || null}
                            onChange={choose('category')}
                            data={(['income', 'expense'] as const).map((kind) => ({
                                group: kind === 'income' ? t('Income') : t('Expense'),
                                items: options(choices.categories.filter((category) => category.type === kind)),
                            }))}
                        />
                        <Select
                            label={t('Account')}
                            clearable
                            value={filters.account || null}
                            onChange={choose('account')}
                            data={options(choices.accounts)}
                        />
                        <Select
                            label={t('Payment method')}
                            clearable
                            value={filters.method || null}
                            onChange={choose('method')}
                            data={options(choices.methods)}
                        />
                        <Select
                            label={t('Fund')}
                            clearable
                            value={filters.fund || null}
                            onChange={choose('fund')}
                            data={options(choices.funds)}
                        />
                        {can('activities.view') && (
                            <Select
                                label={t('Activity')}
                                searchable
                                clearable
                                value={filters.activity || null}
                                onChange={choose('activity')}
                                data={choices.activities.map(({ id, name }) => ({ value: String(id), label: name }))}
                            />
                        )}
                        <AmountInput label={t('Smallest amount')} value={typed.min} onChange={type('min')} />
                        <AmountInput label={t('Largest amount')} value={typed.max} onChange={type('max')} />
                        {can('members.view') && (
                            <MemberSelect
                                label={t('Member')}
                                all
                                initial={member}
                                value={filters.member === '' ? null : Number(filters.member)}
                                onChange={(id) => show({ member: id === null ? '' : String(id) })}
                            />
                        )}
                        <Select
                            label={t('Written by')}
                            clearable
                            value={filters.user || null}
                            onChange={choose('user')}
                            data={choices.users.map((user) => ({ value: String(user.id), label: user.name }))}
                        />
                    </SimpleGrid>
                </Collapse>
                <Group gap="xl" px="md" pb="sm">
                    <Total label={t('Income')} amount={totals.income} />
                    <Total label={t('Expense')} amount={totals.expense} />
                    <Text size="sm" c="dimmed">
                        {t('Totals of what this list shows. Drafts and transfers do not count.')}
                    </Text>
                </Group>
                {entries.data.length === 0 ? (
                    <EmptyState text={t('Nothing was found.')} />
                ) : (
                    <EntryTable entries={entries.data} />
                )}
                <ListFooter list={entries} />
            </Paper>
            {writing && form && (
                <EntryForm
                    kind={writing}
                    entry={null}
                    choices={form}
                    requestKey={request_key}
                    onClose={() => setWriting(null)}
                />
            )}
            {moving && (
                <TransferForm
                    accounts={choices.accounts.filter((account) => account.is_active)}
                    funds={choices.funds.filter((fund) => fund.is_active)}
                    requestKey={request_key}
                    onClose={() => setMoving(false)}
                />
            )}
        </>
    );
}

function Total({ label, amount }: { label: string; amount: string }) {
    return (
        <Text>
            {label}:{' '}
            <Text span fw={700}>
                {formatMoney(amount)}
            </Text>
        </Text>
    );
}
