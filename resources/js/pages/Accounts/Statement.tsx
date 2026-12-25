import { router, useForm } from '@inertiajs/react';
import { Button, Group, Paper, Stack, Table, Text, Textarea } from '@mantine/core';
import { IconPrinter, IconScale } from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { AmountInput } from '@/components/AmountInput';
import { Card } from '@/components/Card';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { EntryTable } from '@/components/EntryTable';
import { FormModal } from '@/components/FormModal';
import { PageHeader } from '@/components/PageHeader';
import { dateField, textField } from '@/lib/form';
import { formatDate, formatMoney, formatPeriod, nameOf, t, today } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { Entry, Named } from '@/types';

import { AccountNumber } from './AccountNumber';

type Reconciliation = {
    id: number;
    as_of: string;
    statement_balance: string;
    book_balance: string;
    difference: string;
    reason: string | null;
    by: string | null;
};
type Props = {
    account: Named & { id: number; opened_on: string; identifier: string | null };
    from: string;
    to: string;
    opening: string;
    closing: string;
    rows: (Entry & { balance: string })[];
    reconciliations: Reconciliation[];
};

export default function Statement({ account, from, to, opening, closing, rows, reconciliations }: Props) {
    const { can } = useAuth();
    const [comparing, setComparing] = useState(false);
    const show = (changes: { from?: string | null; to?: string | null }) =>
        router.get(
            `/accounts/${account.id}/statement`,
            { from, to, ...changes },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    return (
        <>
            <PageHeader title={t('Statement of :name', { name: nameOf(account) })} section={t('Accounts')}>
                <Button
                    variant="default"
                    leftSection={<IconPrinter size={18} aria-hidden />}
                    onClick={() => window.print()}
                >
                    {t('Print')}
                </Button>
                {can('accounts.reconcile') && (
                    <Button leftSection={<IconScale size={18} aria-hidden />} onClick={() => setComparing(true)}>
                        {t('Compare balance')}
                    </Button>
                )}
            </PageHeader>
            <Stack>
                <Paper>
                    <Group justify="space-between" p="md" align="flex-end">
                        <Group className="no-print">
                            <DateField
                                label={t('From')}
                                w={160}
                                value={from}
                                minDate={account.opened_on}
                                maxDate={today()}
                                onChange={(date) => show({ from: date })}
                            />
                            <DateField
                                label={t('To')}
                                w={160}
                                value={to}
                                minDate={account.opened_on}
                                maxDate={today()}
                                onChange={(date) => show({ to: date })}
                            />
                        </Group>
                        <div>
                            {account.identifier && <AccountNumber id={account.id} masked={account.identifier} />}
                            <Text fw={600}>{formatPeriod(from, to)}</Text>
                        </div>
                    </Group>
                    <Line label={t('Balance at the start')} amount={opening} />
                    {rows.length === 0 ? (
                        <EmptyState text={t('No money moved in this time.')} />
                    ) : (
                        <EntryTable entries={rows} hide={['account', 'stage']} withBalance />
                    )}
                    <Line label={t('Balance at the end')} amount={closing} />
                </Paper>
                <Card title={t('Compared with a statement')}>
                    {reconciliations.length === 0 ? (
                        <Text c="dimmed">{t('Nobody has compared this account yet.')}</Text>
                    ) : (
                        <PhoneTable minWidth={640}>
                            <Table>
                                <Table.Thead>
                                    <Table.Tr>
                                        <Table.Th>{t('Date')}</Table.Th>
                                        <Table.Th ta="right">{t('Statement or counted cash')}</Table.Th>
                                        <Table.Th ta="right">{t('Balance in the system')}</Table.Th>
                                        <Table.Th ta="right">{t('Difference')}</Table.Th>
                                        <Table.Th>{t('Reason')}</Table.Th>
                                    </Table.Tr>
                                </Table.Thead>
                                <Table.Tbody>
                                    {reconciliations.map((record) => (
                                        <Table.Tr key={record.id}>
                                            <Table.Td>
                                                {formatDate(record.as_of)}
                                                <Text size="sm" c="dimmed">
                                                    {record.by}
                                                </Text>
                                            </Table.Td>
                                            <Table.Td ta="right">{formatMoney(record.statement_balance)}</Table.Td>
                                            <Table.Td ta="right">{formatMoney(record.book_balance)}</Table.Td>
                                            <Table.Td
                                                ta="right"
                                                fw={600}
                                                c={record.difference === '0.00' ? 'green' : 'red'}
                                            >
                                                {formatMoney(record.difference)}
                                            </Table.Td>
                                            <Table.Td>{record.reason ?? '–'}</Table.Td>
                                        </Table.Tr>
                                    ))}
                                </Table.Tbody>
                            </Table>
                        </PhoneTable>
                    )}
                </Card>
            </Stack>
            {comparing && <CompareForm id={account.id} onClose={() => setComparing(false)} />}
        </>
    );
}

function Line({ label, amount }: { label: string; amount: string }) {
    return (
        <Group justify="space-between" px="md" py="sm" bg="var(--mantine-primary-color-light)">
            <Text fw={600}>{label}</Text>
            <Text fw={700} c={amount.startsWith('-') ? 'red' : undefined}>
                {formatMoney(amount)}
            </Text>
        </Group>
    );
}

function CompareForm({ id, onClose }: { id: number; onClose: () => void }) {
    const form = useForm({ as_of: today() as string | null, statement_balance: '', reason: '' });

    return (
        <FormModal
            title={t('Compare balance')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(`/accounts/${id}/reconciliations`, { preserveScroll: true, onSuccess: onClose })}
        >
            <Text>{t('Write what the bank statement says, or the cash you counted. This changes no money.')}</Text>
            <DateField {...dateField(form, 'as_of', 'At the end of')} required maxDate={today()} />
            <AmountInput
                {...textField(form, 'statement_balance', 'Statement or counted cash')}
                required
                data-autofocus
            />
            <Textarea
                {...textField(form, 'reason', 'Reason')}
                description={t('Needed only when the amounts are different.')}
                autosize
                minRows={2}
                maxLength={500}
            />
        </FormModal>
    );
}
