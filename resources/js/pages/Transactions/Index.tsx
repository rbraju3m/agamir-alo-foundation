import { router } from '@inertiajs/react';
import {
    Box,
    Button,
    Collapse,
    Group,
    Menu,
    Paper,
    SegmentedControl,
    Select,
    SimpleGrid,
    Text,
    TextInput,
} from '@mantine/core';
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
import { EmptyState } from '@/components/EmptyState';
import { EntryTable } from '@/components/EntryTable';
import { FilterChips, type Chip } from '@/components/FilterChips';
import { ListFooter } from '@/components/ListFooter';
import { MemberSelect } from '@/components/MemberSelect';
import { PageHeader } from '@/components/PageHeader';
import { PeriodChoice } from '@/components/PeriodChoice';
import { SortSelect } from '@/components/SortSelect';
import { formatDate, formatMoney, formatNumber, nameOf, t } from '@/lib/i18n';
import { labelOf, stageLabels } from '@/lib/labels';
import { periods } from '@/lib/periods';
import { useAsked } from '@/lib/useAsked';
import { useAuth } from '@/lib/useAuth';
import { useReview } from '@/lib/useReview';
import type { Choice, Entry, MemberSummary, Paginated } from '@/types';

import type { EntryDetails } from './EntryParts';
import { EntryReview } from './EntryReview';
import { EntryForm, type EntryChoices } from './Form';
import classes from './Index.module.css';
import { TransferForm } from './TransferForm';

/** What stands behind "More filters". */
const more = ['stage', 'min', 'max', 'category', 'account', 'method', 'fund', 'activity', 'member', 'user'] as const;
type Filters = Record<'search' | 'from' | 'to' | 'type' | (typeof more)[number], string>;
/** The order that needs no word in the address. */
const USUAL = '-date';
type Props = {
    entries: Paginated<Entry>;
    totals: { income: string; expense: string };
    filters: Filters;
    sort: string;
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
    /** Only after it was asked for, by someone who may approve. */
    review?: EntryDetails | null;
};

const options = (items: Choice[]) => items.map((item) => ({ value: String(item.id), label: nameOf(item) }));

export default function Transactions(props: Props) {
    const { entries, totals, filters, sort, member, request_key, choices, form } = props;
    const asked = useAsked();
    const { can } = useAuth();
    const [writing, setWriting] = useState<'income' | 'expense' | null>(
        (asked === 'income' && can('income.create')) || (asked === 'expense' && can('expenses.create')) ? asked : null,
    );
    const [typed, setTyped] = useState({ search: filters.search, min: filters.min, max: filters.max });
    const [open, setOpen] = useState(more.some((name) => filters[name] !== ''));
    /** Grows with each entry, so that the next form starts empty. */
    const [turn, setTurn] = useState(0);
    const [moving, setMoving] = useState(false);
    const mayCheck =
        (filters.stage === 'waiting' && can('expenses.approve')) ||
        (filters.stage === 'reversal_waiting' && can('reversals.approve'));
    const review = useReview(mayCheck ? entries.data.map(({ id }) => id) : [], props.review?.entry.id);
    const wanted = (changes: Partial<Filters> = {}) =>
        Object.fromEntries(
            Object.entries({ ...filters, ...typed, ...changes }).filter(([, value]) => value !== ''),
        ) as Record<string, string>;
    const show = (changes: Partial<Filters>, order = sort) =>
        router.get(
            '/transactions',
            { ...wanted(changes), ...(order === USUAL ? {} : { sort: order }) },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const sorting = { sort, onSort: (order: string) => show({}, order) };
    const showSoon = useDebouncedCallback((changes: Partial<Filters>) => show(changes), 400);
    const type = (name: keyof typeof typed) => (event: { currentTarget: { value: string } }) => {
        const { value } = event.currentTarget;
        setTyped((before) => ({ ...before, [name]: value }));
        showSoon({ [name]: value });
    };
    const choose = (name: keyof Filters) => (value: string | null) => show({ [name]: value ?? '' });
    const clear = (...names: (keyof Filters)[]) => {
        const empty = Object.fromEntries(names.map((name) => [name, '']));
        // A word that is still being typed must not come back.
        showSoon.cancel();
        setTyped((before) => ({ ...before, ...empty }));
        show(empty);
    };
    const clearAll = () => clear('search', 'from', 'to', 'type', ...more);
    const chips = chipsOf(props, clear);
    const hidden = more.filter((name) => filters[name] !== '').length;

    return (
        <>
            <PageHeader title={t('Income and expenses')} section={t('Accounts and finance')}>
                {can('income.create') && (
                    <Button onClick={() => setWriting('income')} leftSection={<IconPlus size={18} aria-hidden />}>
                        {t('Add income')}
                    </Button>
                )}
                {can('expenses.create') && (
                    <Button
                        onClick={() => setWriting('expense')}
                        color="orange"
                        leftSection={<IconMinus size={18} aria-hidden />}
                    >
                        {t('Add expense')}
                    </Button>
                )}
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
            </PageHeader>
            <Paper>
                <Box p="md" pb={0} className="no-print">
                    <SegmentedControl
                        className={classes.types}
                        aria-label={t('Type')}
                        value={filters.type}
                        onChange={choose('type')}
                        data={[
                            { value: '', label: t('All') },
                            { value: 'income', label: t('Income') },
                            { value: 'expense', label: t('Money spent') },
                            { value: 'transfer', label: t('Transfer') },
                        ]}
                    />
                </Box>
                <Group p="md" align="flex-end" className="filters no-print">
                    <TextInput
                        aria-label={t('Search')}
                        placeholder={t('Name, number or description')}
                        leftSection={<IconSearch size={18} aria-hidden />}
                        w={{ base: '100%', xs: 300 }}
                        value={typed.search}
                        onChange={type('search')}
                    />
                    <PeriodChoice from={filters.from} to={filters.to} onChange={show} />
                    <SortSelect
                        phoneOnly
                        {...sorting}
                        data={[
                            { value: '-date', label: t('Newest first') },
                            { value: 'date', label: t('Oldest first') },
                            { value: '-amount', label: t('Largest amount first') },
                            { value: 'amount', label: t('Smallest amount first') },
                        ]}
                    />
                    <Button
                        variant="subtle"
                        leftSection={<IconAdjustmentsHorizontal size={18} aria-hidden />}
                        aria-expanded={open}
                        onClick={() => setOpen(!open)}
                    >
                        {t('More filters')}
                        {hidden > 0 && ` · ${formatNumber(hidden)}`}
                    </Button>
                </Group>
                <Collapse expanded={open}>
                    <SimpleGrid cols={{ base: 1, xs: 2, md: 4 }} px="md" pb="md">
                        <Select
                            label={t('Status')}
                            clearable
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
                        <Select
                            label={t('Category')}
                            searchable
                            clearable
                            value={filters.category || null}
                            onChange={choose('category')}
                            data={(['income', 'expense'] as const).map((kind) => ({
                                group: kind === 'income' ? t('Income') : t('Money spent'),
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
                            label={t('How was it paid?')}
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
                {chips.length > 0 && (
                    <Box px="md" pb="md">
                        <FilterChips chips={chips} onClear={clearAll} />
                    </Box>
                )}
                <Group gap="xl" px="md" pb="sm">
                    <Total label={t('Income')} amount={totals.income} />
                    <Total label={t('Money spent')} amount={totals.expense} />
                </Group>
                {entries.data.length === 0 ? (
                    <EmptyState
                        text={t('Nothing was found.')}
                        action={
                            chips.length > 0 && (
                                <Button variant="light" onClick={clearAll}>
                                    {t('Clear all filters')}
                                </Button>
                            )
                        }
                    />
                ) : (
                    <EntryTable entries={entries.data} sorting={sorting} onCheck={mayCheck ? review.open : undefined} />
                )}
                <ListFooter list={entries} />
            </Paper>
            <Text size="sm" c="dimmed" mt="sm">
                {t('Totals of what this list shows. Drafts and transfers do not count.')}
            </Text>
            {review.isOpen && <EntryReview review={review} details={props.review} />}
            {writing && form && (
                <EntryForm
                    key={turn}
                    kind={writing}
                    entry={null}
                    choices={form}
                    requestKey={request_key}
                    onClose={() => setWriting(null)}
                    onAgain={() => setTurn(turn + 1)}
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

/** The chosen filters in words. The type is seen in the buttons already. */
function chipsOf({ filters, choices, member }: Props, clear: (...names: (keyof Filters)[]) => void): Chip[] {
    const named = (items: Choice[], id: string) => {
        const item = items.find((one) => String(one.id) === id);

        return item ? nameOf(item) : '–';
    };
    const plain = (items: { id: number; name: string }[], id: string) =>
        items.find((one) => String(one.id) === id)?.name ?? '–';
    const { from, to } = filters;
    const period = periods().find((one) => one.from === from && one.to === to)?.label;
    const words: [names: (keyof Filters)[], label: string, value: string][] = [
        [['from', 'to'], t('Period'), period ?? `${from ? formatDate(from) : '…'} – ${to ? formatDate(to) : '…'}`],
        [['stage'], t('Status'), labelOf(stageLabels, filters.stage)],
        [['category'], t('Category'), named(choices.categories, filters.category)],
        [['account'], t('Account'), named(choices.accounts, filters.account)],
        [['method'], t('How was it paid?'), named(choices.methods, filters.method)],
        [['fund'], t('Fund'), named(choices.funds, filters.fund)],
        [['activity'], t('Activity'), plain(choices.activities, filters.activity)],
        [['min'], t('Smallest amount'), formatMoney(filters.min)],
        [['max'], t('Largest amount'), formatMoney(filters.max)],
        [['member'], t('Member'), member ? nameOf(member) : '–'],
        [['user'], t('Written by'), plain(choices.users, filters.user)],
    ];

    return [
        ...(filters.search ? [{ label: t('Search'), value: filters.search, onRemove: () => clear('search') }] : []),
        ...words
            .filter(([names]) => names.some((name) => filters[name] !== ''))
            .map(([names, label, value]) => ({ label, value, onRemove: () => clear(...names) })),
    ];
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
