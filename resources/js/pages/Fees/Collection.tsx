import { Link, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Anchor,
    Avatar,
    Box,
    Button,
    Grid,
    Group,
    Paper,
    SegmentedControl,
    Select,
    SimpleGrid,
    Stack,
    Text,
    TextInput,
} from '@mantine/core';
import { IconCircleCheck, IconSearch, IconUsers } from '@tabler/icons-react';
import { useState } from 'react';

import { AmountInput } from '@/components/AmountInput';
import { Card } from '@/components/Card';
import { DateField } from '@/components/DateField';
import { DoneWindow } from '@/components/DoneWindow';
import { EmptyState } from '@/components/EmptyState';
import { FeeMonths } from '@/components/FeeMonths';
import { FormModal } from '@/components/FormModal';
import { NoAccount } from '@/components/NoAccount';
import { PageHeader } from '@/components/PageHeader';
import { PartyName } from '@/components/PartyName';
import { WhatsAppButton } from '@/components/SendReceipt';
import { dateField } from '@/lib/form';
import { formatDigits, formatMoney, formatMonth, formatNumber, nameOf, t, today } from '@/lib/i18n';
import { fromPaisa, toPaisa } from '@/lib/money';
import type { Received } from '@/lib/receipt';
import { useAuth } from '@/lib/useAuth';
import type { Choice, MemberSummary } from '@/types';

import classes from './Collection.module.css';
import { NotSetUp } from './NotSetUp';
import { TakeFee } from './TakeFee';

export type Payer = MemberSummary & {
    owed: string;
    months: number;
    /** The oldest and the newest unpaid month. */
    first: string | null;
    last: string | null;
    /** The fee of the next month, or null when the member will owe nothing. */
    fee: string | null;
    /** What is unpaid of the oldest month, or the fee of the next one for someone who owes nothing. */
    one: string | null;
};
type Props = {
    members: Payer[];
    only: number | null;
    saved: Received[];
    /** Chosen for the payments just saved, so they need not be chosen again. */
    last: { transaction_date: string; financial_account_id: number; payment_method_id: number } | null;
    accounts: Choice[];
    methods: Choice[];
    gifts: Choice[];
    request_key: string;
    is_set_up: boolean;
};
type Line = { amount: string; reference_no: string };

/** Long lists stay quick when only a part is drawn. The search finds the rest. */
const SHOWN = 50;
/** The columns: side by side on a wide screen, two by two on a phone. */
const spans = [
    { base: 6, sm: 3 },
    { base: 6, sm: 4 },
    { base: 7, sm: 3 },
    { base: 5, sm: 2 },
];
const LINE = { borderTop: '1px solid var(--mantine-color-default-border)' };
const fits = (member: Payer, search: string) =>
    formatDigits(`${member.member_no} ${member.name} ${member.name_bn ?? ''}`.toLowerCase()).includes(
        formatDigits(search.trim().toLowerCase()),
    );
/** As a Select wants it, and only if it can still be chosen. */
const idOf = (items: Choice[], id: number | undefined) => (items.some((item) => item.id === id) ? String(id) : null);

export default function Collection(props: Props) {
    const { members, only, saved, last, accounts, methods, gifts, request_key, is_set_up } = props;
    const { flash } = usePage().props;
    const { can } = useAuth();
    const [search, setSearch] = useState('');
    const [limit, setLimit] = useState(SHOWN);
    /** Whose payment is being written: one member, or everyone who came at once. */
    const [paying, setPaying] = useState<number | 'all' | null>(saved.length === 0 ? only : null);
    // Only right after saving, not when the address is opened again later.
    const [told, setTold] = useState(saved.length === 0 || flash.success === null);
    const owing = members.filter((member) => member.months > 0);
    const [show, setShow] = useState(owing.length > 0 ? 'owing' : 'all');
    // Someone who is looked for is found among all, because they may want to pay in advance.
    const found = (show === 'owing' && search.trim() === '' ? owing : members).filter((member) => fits(member, search));
    const payer = members.find((member) => member.id === paying);
    const single = saved.length === 1 ? saved[0] : undefined;
    /** One person, who gave a donation with the fee. */
    const donation = saved.length === 2 ? saved.find((entry) => entry.months.length === 0) : undefined;
    const fee = donation ? saved.find((entry) => entry.months.length > 0) : single;

    return (
        <>
            <PageHeader title={t('Take fees')} section={t('Accounts and finance')}>
                {members.length > 0 && (
                    <Button
                        variant="default"
                        leftSection={<IconUsers size={18} aria-hidden />}
                        onClick={() => setPaying('all')}
                    >
                        {t('Take from several members')}
                    </Button>
                )}
            </PageHeader>
            {!is_set_up && <NotSetUp />}
            {only !== null && !members.some((member) => member.id === only) && (
                <Alert color="yellow" mb="md">
                    {t('This member has no monthly fee to pay.')}
                </Alert>
            )}
            {saved.length > 0 && <Saved entries={saved} />}
            <Paper>
                {members.length === 0 ? (
                    <EmptyState text={t('No member has a monthly fee to pay.')} />
                ) : (
                    <>
                        <Group p="md" className="filters">
                            <Search value={search} onChange={setSearch} />
                            {owing.length > 0 && (
                                <SegmentedControl
                                    className="whole-line"
                                    aria-label={t('Show')}
                                    value={search.trim() === '' ? show : 'all'}
                                    onChange={(value) => {
                                        setSearch('');
                                        setShow(value);
                                    }}
                                    data={[
                                        { value: 'owing', label: `${t('Owes')} · ${formatNumber(owing.length)}` },
                                        { value: 'all', label: `${t('All')} · ${formatNumber(members.length)}` },
                                    ]}
                                />
                            )}
                        </Group>
                        {found.length === 0 && <EmptyState text={t('Nobody was found.')} />}
                        {found.slice(0, limit).map((member) => (
                            // The button takes a key press, and a tap anywhere in the line does the same.
                            <Group
                                key={member.id}
                                px="md"
                                py="sm"
                                style={LINE}
                                wrap="nowrap"
                                className={classes.line}
                                onClick={() => setPaying(member.id)}
                            >
                                <Avatar
                                    className={classes.face}
                                    src={member.photo}
                                    name={nameOf(member)}
                                    color="initials"
                                    size={48}
                                    radius="xl"
                                    alt=""
                                />
                                <SimpleGrid cols={{ base: 1, sm: 2 }} spacing="xs" verticalSpacing={0} flex={1}>
                                    <PayerName member={member} />
                                    <Owes member={member} />
                                </SimpleGrid>
                                <Button style={{ flex: 'none' }} aria-label={`${t('Take fee')}: ${nameOf(member)}`}>
                                    {t('Take fee')}
                                </Button>
                            </Group>
                        ))}
                        {found.length > limit && <More onClick={() => setLimit(limit + SHOWN)} />}
                    </>
                )}
            </Paper>
            {(gifts.length > 0 || can('income.create')) && (
                <Text size="sm" c="dimmed" mt="md">
                    {gifts.length > 0
                        ? t(
                              'When someone gives more than the fee, write the whole amount. Then choose whether the extra is a donation.',
                          )
                        : t('Write a donation as separate income. It gets its own receipt.')}
                </Text>
            )}
            {paying !== null && accounts.length === 0 && <NoAccount onClose={() => setPaying(null)} />}
            {paying === 'all' && accounts.length > 0 && <PaymentForm {...props} onClose={() => setPaying(null)} />}
            {payer && accounts.length > 0 && (
                <TakeFee
                    member={payer}
                    accounts={accounts}
                    methods={methods}
                    gifts={gifts}
                    day={last?.transaction_date}
                    requestKey={request_key}
                    onClose={() => setPaying(null)}
                />
            )}
            {!told && (
                <DoneWindow
                    title={
                        fee
                            ? donation
                                ? t('The fee and the donation have been taken')
                                : t('The fee has been taken')
                            : t(':count payments have been saved.', { count: formatNumber(saved.length) })
                    }
                    amount={formatMoney(fromPaisa(saved.reduce((sum, entry) => sum + (toPaisa(entry.amount) ?? 0), 0)))}
                    text={fee?.party?.kind === 'member' ? nameOf(fee.party) : undefined}
                    link={
                        fee && {
                            label: donation
                                ? `${t('Receipt of the fee')}: ${formatMoney(fee.amount)}`
                                : t('See the receipt'),
                            href: `/transactions/${fee.id}/receipt`,
                        }
                    }
                    second={
                        donation && {
                            label: `${t('Receipt of the donation')}: ${formatMoney(donation.amount)}`,
                            href: `/transactions/${donation.id}/receipt`,
                        }
                    }
                    send={fee && <WhatsAppButton entries={donation ? [fee, donation] : [fee]} size="lg" />}
                    again={{ label: t('Take from someone else'), onClick: () => setTold(true) }}
                    onClose={() => setTold(true)}
                />
            )}
        </>
    );
}

/** For a meeting where many pay at once: one table for everyone. */
function PaymentForm({ members, last, accounts, methods, request_key, onClose }: Props & { onClose: () => void }) {
    const [search, setSearch] = useState('');
    const [limit, setLimit] = useState(SHOWN);
    const [sent, setSent] = useState<number[]>([]);
    const form = useForm({
        transaction_date: (last?.transaction_date ?? today()) as string | null,
        financial_account_id: idOf(
            accounts,
            last?.financial_account_id ?? (accounts.length === 1 ? accounts[0]?.id : undefined),
        ),
        payment_method_id: idOf(methods, last?.payment_method_id ?? methods[0]?.id),
        request_key,
        lines: {} as Record<number, Line>,
    });
    const errors = form.errors as Record<string, string>;
    const filled = members.filter((member) => (form.data.lines[member.id]?.amount ?? '').trim() !== '');
    const total = filled.reduce((sum, member) => sum + (toPaisa(form.data.lines[member.id]?.amount ?? '') ?? 0), 0);
    const found = members.filter((member) => fits(member, search));
    const write = (id: number, changes: Partial<Line>) =>
        form.setData((data) => ({
            ...data,
            lines: { ...data.lines, [id]: { ...(data.lines[id] ?? { amount: '', reference_no: '' }), ...changes } },
        }));
    const errorOf = (id: number) => {
        const index = sent.indexOf(id);

        return index < 0
            ? undefined
            : (errors[`payments.${index}.amount`] ??
                  errors[`payments.${index}.member_id`] ??
                  errors[`payments.${index}.reference_no`]);
    };
    // A refused member may be outside the part that is shown.
    const refused = members.filter((member) => errorOf(member.id) !== undefined);
    const save = () => {
        setSent(filled.map((member) => member.id));
        form.transform(({ lines, ...data }) => ({
            ...data,
            payments: filled.map((member) => ({ member_id: member.id, ...lines[member.id] })),
        }));
        // After saving, the page starts anew with a new key. After a refusal, what was typed stays.
        form.post('/fees/collection', { preserveState: 'errors', onSuccess: onClose });
    };

    return (
        <FormModal
            title={t('Take fees')}
            size="60rem"
            button={
                filled.length > 1
                    ? t('Save :count payments', { count: formatNumber(filled.length) })
                    : t('Save payment')
            }
            busy={form.processing}
            disabled={filled.length === 0}
            onClose={onClose}
            onSubmit={save}
        >
            {(errors.request_key ?? errors.payments) && (
                <Alert color="red">{errors.request_key ?? errors.payments}</Alert>
            )}
            {refused.length > 0 && (
                <Alert color="red" title={t('Nothing was saved. Correct these first.')}>
                    {refused.map((member) => (
                        <Text key={member.id} size="sm">
                            {nameOf(member)}: {errorOf(member.id)}
                        </Text>
                    ))}
                </Alert>
            )}
            <SimpleGrid cols={{ base: 1, xs: 3 }}>
                <DateField {...dateField(form, 'transaction_date', 'Date')} required maxDate={today()} />
                <Select
                    label={t('Received in account')}
                    required
                    data={accounts.map((item) => ({ value: String(item.id), label: nameOf(item) }))}
                    value={form.data.financial_account_id}
                    onChange={(id) => form.setData('financial_account_id', id)}
                    error={form.errors.financial_account_id}
                />
                <Select
                    label={t('How was it paid?')}
                    required
                    data={methods.map((item) => ({ value: String(item.id), label: nameOf(item) }))}
                    value={form.data.payment_method_id}
                    onChange={(id) => form.setData('payment_method_id', id)}
                    error={form.errors.payment_method_id}
                />
            </SimpleGrid>
            <Group justify="space-between">
                <Search value={search} onChange={setSearch} />
                <Text size="sm" c="dimmed">
                    {t('Money pays the oldest month first.')}
                </Text>
            </Group>
            {found.length === 0 ? (
                <EmptyState text={t('Nobody was found.')} />
            ) : (
                <div>
                    <Grid px="md" pb="xs" visibleFrom="sm">
                        {[t('Member'), t('Unpaid'), t('Amount received'), t('bKash, cheque or bill number')].map(
                            (title, index) => (
                                <Grid.Col key={title} span={spans[index]}>
                                    <Text size="sm" fw={600}>
                                        {title}
                                    </Text>
                                </Grid.Col>
                            ),
                        )}
                    </Grid>
                    {found.slice(0, limit).map((member) => (
                        <PayerRow
                            key={member.id}
                            member={member}
                            line={form.data.lines[member.id]}
                            error={errorOf(member.id)}
                            onChange={(changes) => write(member.id, changes)}
                        />
                    ))}
                </div>
            )}
            {found.length > limit && <More onClick={() => setLimit(limit + SHOWN)} />}
            {filled.length > 0 && (
                <Text ta="right" fw={700} aria-live="polite">
                    {t(':count members', { count: formatNumber(filled.length) })}: {formatMoney(fromPaisa(total))}
                </Text>
            )}
        </FormModal>
    );
}

function Search({ value, onChange }: { value: string; onChange: (value: string) => void }) {
    return (
        <TextInput
            aria-label={t('Search')}
            placeholder={t('Search by name or number')}
            leftSection={<IconSearch size={18} aria-hidden />}
            w={{ base: '100%', xs: 300 }}
            value={value}
            onChange={(event) => onChange(event.currentTarget.value)}
            // Enter here must not save the payments.
            onKeyDown={(event) => event.key === 'Enter' && event.preventDefault()}
        />
    );
}

function More({ onClick }: { onClick: () => void }) {
    return (
        <Group justify="center" p="md">
            <Button variant="default" onClick={onClick}>
                {t('Show more')}
            </Button>
        </Group>
    );
}

function PayerName({ member }: { member: Payer }) {
    return (
        <div>
            <Text fw={600}>{nameOf(member)}</Text>
            <Text size="sm" c="dimmed">
                {t('No. :number', { number: formatDigits(String(member.member_no)) })}
            </Text>
        </div>
    );
}

function Owes({ member }: { member: Payer }) {
    const { first, last } = member;

    return first && last ? (
        <Group gap="0 0.5rem" align="baseline">
            <Text fw={700}>{formatMoney(member.owed)}</Text>
            <Text size="sm" c="dimmed">
                {first === last ? (
                    formatMonth(first)
                ) : (
                    <>
                        <span className="wide-only">
                            {`${formatMonth(first)} – ${formatMonth(last)} (${t(':count months', { count: formatNumber(member.months) })})`}
                        </span>
                        <span className="phone-only">{t(':count months', { count: formatNumber(member.months) })}</span>
                    </>
                )}
            </Text>
        </Group>
    ) : (
        <Group gap={6} c="green" wrap="nowrap">
            <IconCircleCheck size={20} aria-hidden />
            <Text fw={600}>{t('Owes nothing')}</Text>
        </Group>
    );
}

type RowProps = {
    member: Payer;
    line: Line | undefined;
    error?: string;
    onChange: (changes: Partial<Line>) => void;
};

function PayerRow({ member, line, error, onChange }: RowProps) {
    const owed = toPaisa(member.owed) ?? 0;
    const paisa = toPaisa(line?.amount ?? '');
    const extra = paisa === null ? 0 : paisa - owed;
    const suggestion = owed > 0 ? fromPaisa(owed) : member.fee;
    const hint =
        extra > 0
            ? member.fee === null
                ? t(':amount more than is owed', { amount: formatMoney(fromPaisa(extra)) })
                : t(':amount in advance', { amount: formatMoney(fromPaisa(extra)) })
            : undefined;

    return (
        <Box px="md" py="sm" style={LINE}>
            <Grid>
                <Grid.Col span={spans[0]}>
                    <PayerName member={member} />
                </Grid.Col>
                <Grid.Col span={spans[1]}>
                    <Owes member={member} />
                </Grid.Col>
                <Grid.Col span={spans[2]}>
                    <AmountInput
                        aria-label={`${t('Amount received')}: ${nameOf(member)}`}
                        value={line?.amount ?? ''}
                        onChange={(event) => onChange({ amount: event.currentTarget.value })}
                        description={error ? undefined : hint}
                        error={error}
                        inputWrapperOrder={['input', 'description', 'error']}
                        rightSectionWidth={84}
                        rightSection={
                            !line?.amount && suggestion ? (
                                <Button
                                    variant="subtle"
                                    size="compact-sm"
                                    aria-label={`${t('Fill in :amount', { amount: formatMoney(suggestion) })}: ${nameOf(member)}`}
                                    onClick={() => onChange({ amount: suggestion.replace(/\.00$/, '') })}
                                >
                                    {formatMoney(suggestion)}
                                </Button>
                            ) : null
                        }
                    />
                </Grid.Col>
                <Grid.Col span={spans[3]}>
                    <TextInput
                        aria-label={`${t('bKash, cheque or bill number')}: ${nameOf(member)}`}
                        placeholder={t('bKash, cheque or bill number')}
                        maxLength={100}
                        value={line?.reference_no ?? ''}
                        onChange={(event) => onChange({ reference_no: event.currentTarget.value })}
                    />
                </Grid.Col>
            </Grid>
        </Box>
    );
}

/** What was just saved, with the receipts to print. */
function Saved({ entries }: { entries: Props['saved'] }) {
    return (
        <Stack mb="md">
            <Card title={t('Payments just saved')}>
                <Stack gap="sm">
                    {entries.map((entry) => (
                        <Group key={entry.id} justify="space-between" gap="xs">
                            <div>
                                <Text fw={600}>
                                    <PartyName party={entry.party} />
                                </Text>
                                <Text size="sm" c="dimmed">
                                    {entry.months.length > 0 ? (
                                        <FeeMonths months={entry.months} />
                                    ) : (
                                        entry.category && nameOf(entry.category)
                                    )}
                                </Text>
                            </div>
                            <Group gap="md">
                                <Text fw={600}>{formatMoney(entry.amount)}</Text>
                                <Anchor component={Link} href={`/transactions/${entry.id}/receipt`}>
                                    {t('Receipt')} {formatDigits(entry.document ?? '')}
                                </Anchor>
                            </Group>
                        </Group>
                    ))}
                </Stack>
            </Card>
        </Stack>
    );
}
