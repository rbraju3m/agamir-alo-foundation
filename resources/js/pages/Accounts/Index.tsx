import { Link, useForm } from '@inertiajs/react';
import { Anchor, Badge, Button, Group, Paper, SimpleGrid, Stack, Table, Text, ThemeIcon, Title } from '@mantine/core';
import {
    IconBuildingBank,
    IconCash,
    IconDeviceMobile,
    IconFileText,
    IconLock,
    IconPencil,
    IconPlus,
} from '@tabler/icons-react';
import { useState } from 'react';

import { Card } from '@/components/Card';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { FormModal } from '@/components/FormModal';
import { PageHeader } from '@/components/PageHeader';
import classes from '@/components/PersonCard.module.css';
import { StatusBadge } from '@/components/StatusBadge';
import { dateField } from '@/lib/form';
import { formatDate, formatMoney, nameOf, t } from '@/lib/i18n';
import { accountTypeLabels, labelOf } from '@/lib/labels';
import { useAuth } from '@/lib/useAuth';
import { useAsked } from '@/lib/useAsked';
import type { Choice } from '@/types';

import { AccountForm, type Account } from './AccountForm';
import { AccountNumber } from './AccountNumber';

type Fund = Choice & { is_active: boolean; is_restricted: boolean; balance: string };
type Props = { accounts: Account[]; funds: Fund[]; total: string; locked_until: string | null };

const pictures: Record<string, { icon: typeof IconCash; color: string }> = {
    cash: { icon: IconCash, color: 'green' },
    bank: { icon: IconBuildingBank, color: 'blue' },
    mobile: { icon: IconDeviceMobile, color: 'grape' },
};

function AccountPicture({ type }: { type: string }) {
    const { icon: Picture, color } = pictures[type] ?? { icon: IconCash, color: 'green' };

    return (
        <ThemeIcon size={48} radius="xl" color={color} aria-hidden>
            <Picture size={27} stroke={1.8} />
        </ThemeIcon>
    );
}

const colorOf = (amount: string) => (amount.startsWith('-') ? 'red' : undefined);

export default function Accounts({ accounts, funds, total, locked_until }: Props) {
    const { can } = useAuth();
    const [editing, setEditing] = useState<Account | 'new' | null>(
        useAsked() !== null && can('accounts.manage') ? 'new' : null,
    );
    const [locking, setLocking] = useState(false);

    return (
        <>
            <PageHeader title={t('Accounts')} section={t('Accounts and finance')}>
                {can('accounts.manage') && (
                    <Button leftSection={<IconPlus size={18} aria-hidden />} onClick={() => setEditing('new')}>
                        {t('Add account')}
                    </Button>
                )}
            </PageHeader>
            <Stack>
                <Paper p="lg">
                    <Text c="dimmed">{t('Money in all accounts')}</Text>
                    <Text fz={34} fw={700} lh={1.3} c={colorOf(total)}>
                        {formatMoney(total)}
                    </Text>
                </Paper>
                {accounts.length === 0 ? (
                    <Paper>
                        <EmptyState text={t('Add the cash box, bank accounts and mobile wallets of the foundation.')} />
                    </Paper>
                ) : (
                    <SimpleGrid cols={{ base: 1, sm: 2, lg: 3 }}>
                        {accounts.map((account) => (
                            <Paper key={account.id} p="lg" className={`${classes.card} lift`}>
                                <Group justify="space-between" align="flex-start" wrap="nowrap">
                                    <Group wrap="nowrap">
                                        <AccountPicture type={account.type} />
                                        <Title order={2} size="h4">
                                            <Anchor
                                                component={Link}
                                                href={`/accounts/${account.id}/statement`}
                                                className={classes.name}
                                                c="inherit"
                                                inherit
                                                underline="never"
                                            >
                                                {nameOf(account)}
                                            </Anchor>
                                        </Title>
                                    </Group>
                                    {!account.is_active && <StatusBadge status="inactive" />}
                                </Group>
                                <Text size="sm" c="dimmed" mt="xs">
                                    {[labelOf(accountTypeLabels, account.type), account.provider]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </Text>
                                {account.identifier && (
                                    <div className={classes.above}>
                                        <AccountNumber id={account.id} masked={account.identifier} />
                                    </div>
                                )}
                                <Text fz={26} fw={700} my="xs" c={colorOf(account.balance)}>
                                    {formatMoney(account.balance)}
                                </Text>
                                <Group gap="xs" className={classes.above}>
                                    <Button
                                        component={Link}
                                        href={`/accounts/${account.id}/statement`}
                                        variant="light"
                                        size="xs"
                                        leftSection={<IconFileText size={16} aria-hidden />}
                                    >
                                        {t('Statement')}
                                    </Button>
                                    {can('accounts.manage') && (
                                        <Button
                                            variant="subtle"
                                            size="xs"
                                            leftSection={<IconPencil size={16} aria-hidden />}
                                            onClick={() => setEditing(account)}
                                        >
                                            {t('Edit')}
                                        </Button>
                                    )}
                                </Group>
                            </Paper>
                        ))}
                    </SimpleGrid>
                )}
                <SimpleGrid cols={{ base: 1, lg: 2 }}>
                    <Card title={t('Funds')}>
                        <Table horizontalSpacing={0}>
                            <Table.Tbody>
                                {funds
                                    .filter((fund) => fund.is_active || fund.balance !== '0.00')
                                    .map((fund) => (
                                        <Table.Tr key={fund.id}>
                                            <Table.Td>
                                                <Group gap="xs">
                                                    {nameOf(fund)}
                                                    {fund.is_restricted && <Badge>{t('Only for its purpose')}</Badge>}
                                                </Group>
                                            </Table.Td>
                                            <Table.Td ta="right" fw={600} c={colorOf(fund.balance)}>
                                                {formatMoney(fund.balance)}
                                            </Table.Td>
                                        </Table.Tr>
                                    ))}
                            </Table.Tbody>
                        </Table>
                    </Card>
                    <Card
                        title={t('Finished months')}
                        action={
                            can('books.lock') && (
                                <Button
                                    variant="subtle"
                                    size="compact-sm"
                                    leftSection={<IconLock size={16} aria-hidden />}
                                    onClick={() => setLocking(true)}
                                >
                                    {t('Change')}
                                </Button>
                            )
                        }
                    >
                        <Text>
                            {locked_until
                                ? t('Locked until :date. Nothing can be added or changed up to that day.', {
                                      date: formatDate(locked_until),
                                  })
                                : t('No month is locked.')}
                        </Text>
                    </Card>
                </SimpleGrid>
            </Stack>
            {editing && (
                <AccountForm
                    account={editing === 'new' ? null : editing}
                    funds={funds}
                    onClose={() => setEditing(null)}
                />
            )}
            {locking && <LockForm until={locked_until} onClose={() => setLocking(false)} />}
        </>
    );
}

function LockForm({ until, onClose }: { until: string | null; onClose: () => void }) {
    const form = useForm({ locked_until: until });

    return (
        <FormModal
            title={t('Finished months')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.put('/books/lock', { preserveScroll: true, onSuccess: onClose })}
        >
            <Text>
                {t(
                    'Lock a month after its accounts were checked and reported. Leave the date empty to open everything.',
                )}
            </Text>
            <DateField {...dateField(form, 'locked_until', 'Locked until')} clearable data-autofocus />
        </FormModal>
    );
}
