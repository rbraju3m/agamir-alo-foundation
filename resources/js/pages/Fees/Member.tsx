import { Link, useForm } from '@inertiajs/react';
import {
    Alert,
    Anchor,
    Badge,
    Button,
    Group,
    Menu,
    Modal,
    SimpleGrid,
    Stack,
    Table,
    Text,
    Textarea,
} from '@mantine/core';
import { IconCalendarOff, IconCalendarPlus, IconCash, IconPrinter } from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { Card } from '@/components/Card';
import { ConfirmModal } from '@/components/ConfirmModal';
import { Facts } from '@/components/Facts';
import { FeeCalendar } from '@/components/FeeCalendar';
import { MoreMenu } from '@/components/MoreMenu';
import { FeeMonths } from '@/components/FeeMonths';
import { Figure } from '@/components/Figure';
import { FormModal } from '@/components/FormModal';
import { MonthField } from '@/components/MonthField';
import { PageHeader } from '@/components/PageHeader';
import { ReasonModal } from '@/components/ReasonModal';
import { StatusBadge } from '@/components/StatusBadge';
import { dateField, textField } from '@/lib/form';
import { formatDate, formatDigits, formatMoney, formatMonth, formatNumber, nameOf, t } from '@/lib/i18n';
import { dueLabels, stageLabels } from '@/lib/labels';
import { useAuth } from '@/lib/useAuth';
import type { Entry, FeeMonth } from '@/types';

import { StartMonths, type Start } from './StartMonths';

type Due = {
    id: number;
    month: string;
    amount: string;
    paid: string;
    unpaid: string;
    waive_reason: string | null;
    state: 'paid' | 'partial' | 'unpaid' | 'waived';
};
type Exemption = { id: number; from: string; to: string | null; reason: string; by: string | null };
type Props = {
    member: Start;
    first_month: string;
    earliest: string | null;
    owed: string;
    paid: string;
    not_charged: number;
    dues: Due[];
    payments: (Entry & { months: FeeMonth[] })[];
    exemptions: Exemption[];
};

export default function MemberFees(props: Props) {
    const { member, first_month, earliest, owed, paid, not_charged, dues, payments, exemptions } = props;
    const { can } = useAuth();
    const [starting, setStarting] = useState(false);
    const [exempting, setExempting] = useState(false);
    const [ending, setEnding] = useState<Exemption | null>(null);
    const [opened, setOpened] = useState<Due | null>(null);
    const [waiving, setWaiving] = useState<Due | null>(null);
    const [restoring, setRestoring] = useState<Due | null>(null);
    const name = nameOf(member);

    return (
        <>
            <PageHeader title={name} section={t('Monthly fees')}>
                {can('fees.collect') && (
                    <Button
                        component={Link}
                        href={`/fees/collection?member=${member.id}`}
                        leftSection={<IconCash size={18} aria-hidden />}
                    >
                        {t('Take fees')}
                    </Button>
                )}
                <MoreMenu>
                    <Menu.Item leftSection={<IconPrinter size={18} />} onClick={() => window.print()}>
                        {t('Print')}
                    </Menu.Item>
                    {can('fees.exempt') && (
                        <Menu.Item leftSection={<IconCalendarPlus size={18} />} onClick={() => setStarting(true)}>
                            {t('First month of fees')}
                        </Menu.Item>
                    )}
                    {can('fees.exempt') && (
                        <Menu.Item leftSection={<IconCalendarOff size={18} />} onClick={() => setExempting(true)}>
                            {t('Exempt from fees')}
                        </Menu.Item>
                    )}
                </MoreMenu>
            </PageHeader>
            <Stack>
                <Group gap="sm">
                    <Badge>{t('Member no. :number', { number: formatDigits(String(member.member_no)) })}</Badge>
                    <StatusBadge status={member.status} />
                    {can('members.view') && (
                        <Anchor component={Link} href={`/members/${member.id}`} size="sm" className="no-print">
                            {t('Open the profile')}
                        </Anchor>
                    )}
                </Group>
                <SimpleGrid cols={2} spacing="sm">
                    <Figure label={t('Owes now')} value={formatMoney(owed)} tone={owed === '0.00' ? 'green' : 'red'} />
                    <Figure label={t('Fees paid in all')} value={formatMoney(paid)} />
                </SimpleGrid>
                {not_charged > 0 && (
                    <Alert color="yellow">
                        {t(':count months are not charged yet, so they are missing here. They are added every night.', {
                            count: formatNumber(not_charged),
                        })}
                    </Alert>
                )}
                <Card title={t('Months')}>
                    <Text mb="md">{t('Fees start in :month.', { month: formatMonth(first_month) })}</Text>
                    {dues.length === 0 ? (
                        <Text c="dimmed">{t('No month has been charged yet.')}</Text>
                    ) : (
                        <>
                            <FeeCalendar months={dues} onOpen={setOpened} />
                            <div className="paper-only">
                                <Table>
                                    <Table.Thead>
                                        <Table.Tr>
                                            <Table.Th>{t('Month')}</Table.Th>
                                            <Table.Th>{t('Status')}</Table.Th>
                                            <Table.Th ta="right">{t('Fee')}</Table.Th>
                                            <Table.Th ta="right">{t('Paid')}</Table.Th>
                                            <Table.Th ta="right">{t('Unpaid')}</Table.Th>
                                        </Table.Tr>
                                    </Table.Thead>
                                    <Table.Tbody>
                                        {dues.map((due) => (
                                            <Table.Tr key={due.id}>
                                                <Table.Td>{formatMonth(due.month)}</Table.Td>
                                                <Table.Td>
                                                    <StatusBadge status={due.state} labels={dueLabels} />
                                                    {due.waive_reason && (
                                                        <Text size="sm" c="dimmed">
                                                            {due.waive_reason}
                                                        </Text>
                                                    )}
                                                </Table.Td>
                                                <Table.Td ta="right">{formatMoney(due.amount)}</Table.Td>
                                                <Table.Td ta="right">{formatMoney(due.paid)}</Table.Td>
                                                <Table.Td ta="right" fw={600}>
                                                    {formatMoney(due.unpaid)}
                                                </Table.Td>
                                            </Table.Tr>
                                        ))}
                                    </Table.Tbody>
                                </Table>
                            </div>
                        </>
                    )}
                </Card>
                <Card title={t('Payments')}>
                    {payments.length === 0 ? (
                        <Text c="dimmed">{t('Nothing has been recorded yet.')}</Text>
                    ) : (
                        <PhoneTable minWidth={620}>
                            <Table>
                                <Table.Thead>
                                    <Table.Tr>
                                        <Table.Th>{t('Date')}</Table.Th>
                                        <Table.Th>{t('Receipt')}</Table.Th>
                                        <Table.Th>{t('Months')}</Table.Th>
                                        <Table.Th>{t('Status')}</Table.Th>
                                        <Table.Th ta="right">{t('Amount')}</Table.Th>
                                    </Table.Tr>
                                </Table.Thead>
                                <Table.Tbody>
                                    {payments.map((entry) => (
                                        <Table.Tr key={entry.id}>
                                            <Table.Td style={{ whiteSpace: 'nowrap' }}>
                                                {formatDate(entry.date)}
                                            </Table.Td>
                                            <Table.Td>
                                                <Anchor component={Link} href={`/transactions/${entry.id}/receipt`}>
                                                    {formatDigits(entry.document ?? entry.code)}
                                                </Anchor>
                                            </Table.Td>
                                            <Table.Td>
                                                <FeeMonths months={entry.months} />
                                            </Table.Td>
                                            <Table.Td>
                                                <StatusBadge status={entry.stage} labels={stageLabels} />
                                            </Table.Td>
                                            <Table.Td
                                                ta="right"
                                                fw={600}
                                                td={entry.stage === 'reversed' ? 'line-through' : undefined}
                                            >
                                                {formatMoney(entry.amount)}
                                            </Table.Td>
                                        </Table.Tr>
                                    ))}
                                </Table.Tbody>
                            </Table>
                        </PhoneTable>
                    )}
                </Card>
                {exemptions.length > 0 && (
                    <Card title={t('Exemptions')}>
                        <Stack gap="sm">
                            {exemptions.map((exemption) => (
                                <Group key={exemption.id} justify="space-between" align="flex-start">
                                    <div>
                                        <Text fw={600}>
                                            {formatMonth(exemption.from)} –{' '}
                                            {exemption.to ? formatMonth(exemption.to) : t('no end')}
                                        </Text>
                                        <Text size="sm">{exemption.reason}</Text>
                                        {exemption.by && (
                                            <Text size="sm" c="dimmed">
                                                {exemption.by}
                                            </Text>
                                        )}
                                    </div>
                                    {can('fees.exempt') && (
                                        <Button
                                            className="no-print"
                                            variant="subtle"
                                            size="compact-sm"
                                            onClick={() => setEnding(exemption)}
                                        >
                                            {t('Change the end')}
                                        </Button>
                                    )}
                                </Group>
                            ))}
                        </Stack>
                    </Card>
                )}
            </Stack>
            {starting && <StartMonths members={[member]} earliest={earliest} onClose={() => setStarting(false)} />}
            {opened && (
                <Modal opened onClose={() => setOpened(null)} size="sm" title={formatMonth(opened.month)}>
                    <Stack>
                        <Facts
                            facts={[
                                [t('Status'), <StatusBadge key="status" status={opened.state} labels={dueLabels} />],
                                [t('Fee'), formatMoney(opened.amount)],
                                [t('Paid'), formatMoney(opened.paid)],
                                [t('Unpaid'), formatMoney(opened.unpaid)],
                                ...(opened.waive_reason
                                    ? [[t('Reason'), opened.waive_reason] as [string, string]]
                                    : []),
                            ]}
                        />
                        {can('fees.exempt') && opened.state !== 'paid' && (
                            <Button
                                size="lg"
                                variant="light"
                                onClick={() => {
                                    setOpened(null);
                                    (opened.state === 'waived' ? setRestoring : setWaiving)(opened);
                                }}
                            >
                                {opened.state === 'waived' ? t('Charge again') : t('Waive')}
                            </Button>
                        )}
                        <Button size="lg" variant="default" onClick={() => setOpened(null)}>
                            {t('Close')}
                        </Button>
                    </Stack>
                </Modal>
            )}
            {exempting && <ExemptForm id={member.id} onClose={() => setExempting(false)} />}
            {ending && <EndForm exemption={ending} onClose={() => setEnding(null)} />}
            {waiving && (
                <ReasonModal
                    title={t('Waive :month', { month: formatMonth(waiving.month) })}
                    text={t(':amount will not be asked for any more. It counts as neither income nor expense.', {
                        amount: formatMoney(waiving.unpaid),
                    })}
                    url={`/fees/dues/${waiving.id}/waive`}
                    button={t('Waive')}
                    onClose={() => setWaiving(null)}
                />
            )}
            <ConfirmModal
                title={t('Charge again')}
                text={t('The fee for :month will be due again.', {
                    month: restoring ? formatMonth(restoring.month) : '',
                })}
                button={t('Charge again')}
                color="green"
                action={restoring && { method: 'post', url: `/fees/dues/${restoring.id}/restore` }}
                onClose={() => setRestoring(null)}
            />
        </>
    );
}

function ExemptForm({ id, onClose }: { id: number; onClose: () => void }) {
    const form = useForm({ from_month: null as string | null, to_month: null as string | null, reason: '' });

    return (
        <FormModal
            title={t('Exempt from fees')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(`/fees/members/${id}/exemptions`, { preserveScroll: true, onSuccess: onClose })}
        >
            <Text size="sm" c="dimmed">
                {t('Unpaid fees of these months are waived. Money that was already paid stays as it is.')}
            </Text>
            <SimpleGrid cols={{ base: 1, xs: 2 }}>
                <MonthField {...dateField(form, 'from_month', 'First month')} required />
                <MonthField {...dateField(form, 'to_month', 'Last month')} clearable placeholder={t('no end')} />
            </SimpleGrid>
            <Textarea {...textField(form, 'reason', 'Reason')} required autosize minRows={2} maxLength={500} />
        </FormModal>
    );
}

function EndForm({ exemption, onClose }: { exemption: Exemption; onClose: () => void }) {
    const form = useForm({ to_month: exemption.to });

    return (
        <FormModal
            title={t('Change the end')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.post(`/fees/exemptions/${exemption.id}/end`, { preserveScroll: true, onSuccess: onClose })
            }
        >
            <Text size="sm" c="dimmed">
                {t('Months after this one are charged again. Months that were already waived stay waived.')}
            </Text>
            <MonthField {...dateField(form, 'to_month', 'Last month')} required minDate={exemption.from} />
        </FormModal>
    );
}
