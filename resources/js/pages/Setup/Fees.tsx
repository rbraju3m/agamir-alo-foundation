import { useForm } from '@inertiajs/react';
import { Alert, Button, Checkbox, NumberInput, Select, Stack, Switch, Table, Text } from '@mantine/core';
import { IconPencil, IconPlus, IconTrash } from '@tabler/icons-react';
import { useState } from 'react';

import { AmountInput } from '@/components/AmountInput';
import { Card } from '@/components/Card';
import { ConfirmModal } from '@/components/ConfirmModal';
import { Facts } from '@/components/Facts';
import { FormModal } from '@/components/FormModal';
import { MonthField } from '@/components/MonthField';
import { PageHeader } from '@/components/PageHeader';
import { RowButton } from '@/components/RowButton';
import { dateField, textField } from '@/lib/form';
import { formatMoney, formatMonth, formatNumber, nameOf, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { Choice } from '@/types';

type Rate = { id: number; member_type_id: number; from: string; is_applicable: boolean; amount: string };
type Props = { settings: { start_month: string | null; max_advance: number }; types: Choice[]; rates: Rate[] };

export default function FeeSetup({ settings, types, rates }: Props) {
    const { can } = useAuth();
    const [adding, setAdding] = useState(false);
    const [deleting, setDeleting] = useState<Rate | null>(null);
    const [editing, setEditing] = useState(false);

    return (
        <>
            <PageHeader title={t('Fee rates')} section={t('Settings')} />
            <Stack maw={960}>
                <Card
                    title={t('When fees are charged')}
                    action={
                        <Button
                            variant="light"
                            leftSection={<IconPencil size={18} aria-hidden />}
                            onClick={() => setEditing(true)}
                        >
                            {t('Edit')}
                        </Button>
                    }
                >
                    <Facts
                        facts={[
                            [
                                t('First month that is charged'),
                                settings.start_month
                                    ? formatMonth(settings.start_month)
                                    : t('Not chosen yet, so nobody is charged.'),
                            ],
                            [t('Months people may pay ahead'), formatNumber(settings.max_advance)],
                        ]}
                    />
                    {can('fees.exempt') && (
                        <Text size="sm" c="dimmed" mt="md">
                            {t(
                                'This month counts for everyone. To give one member another month, press “First month of fees” on the page “Who owes fees”.',
                            )}
                        </Text>
                    )}
                </Card>
                <Card
                    title={t('Fee for each type of member')}
                    action={
                        <Button
                            variant="light"
                            leftSection={<IconPlus size={18} aria-hidden />}
                            onClick={() => setAdding(true)}
                        >
                            {t('Add rate')}
                        </Button>
                    }
                >
                    <Text size="sm" c="dimmed" mb="md">
                        {t(
                            'When the fee changes, add a new rate with the month it starts. Months that were already charged keep their amount.',
                        )}
                    </Text>
                    <Stack gap="lg">
                        {types.map((type) => (
                            <div key={type.id}>
                                <Text fw={600}>{nameOf(type)}</Text>
                                {rates.some((rate) => rate.member_type_id === type.id) ? (
                                    <Table>
                                        <Table.Tbody>
                                            {rates
                                                .filter((rate) => rate.member_type_id === type.id)
                                                .map((rate) => (
                                                    <Table.Tr key={rate.id}>
                                                        <Table.Td>
                                                            {t('From :month', { month: formatMonth(rate.from) })}
                                                        </Table.Td>
                                                        <Table.Td ta="right" fw={600}>
                                                            {rate.is_applicable
                                                                ? t(':amount a month', {
                                                                      amount: formatMoney(rate.amount),
                                                                  })
                                                                : t('No fee')}
                                                        </Table.Td>
                                                        <Table.Td w={56}>
                                                            <RowButton
                                                                label={t('Delete')}
                                                                of={`${nameOf(type)}, ${formatMonth(rate.from)}`}
                                                                icon={IconTrash}
                                                                color="red"
                                                                onClick={() => setDeleting(rate)}
                                                            />
                                                        </Table.Td>
                                                    </Table.Tr>
                                                ))}
                                        </Table.Tbody>
                                    </Table>
                                ) : (
                                    <Text size="sm" c="dimmed">
                                        {t('No rate, so no fee is charged.')}
                                    </Text>
                                )}
                            </div>
                        ))}
                    </Stack>
                </Card>
            </Stack>
            {editing && <TimeForm settings={settings} onClose={() => setEditing(false)} />}
            {adding && <RateForm types={types} onClose={() => setAdding(false)} />}
            <ConfirmModal
                title={t('Delete rate')}
                text={t(
                    'Months charged with this rate are removed too. This is refused once one of them was paid or waived.',
                )}
                button={t('Delete')}
                action={deleting && { method: 'delete', url: `/setup/fee-rates/${deleting.id}` }}
                onClose={() => setDeleting(null)}
            />
        </>
    );
}

function TimeForm({ settings, onClose }: { settings: Props['settings']; onClose: () => void }) {
    const { can } = useAuth();
    const form = useForm({
        start_month: settings.start_month,
        max_advance: settings.max_advance as number | string,
        for_all: true,
    });
    const isNew = form.data.start_month !== null && form.data.start_month !== settings.start_month;

    return (
        <FormModal
            title={t('When fees are charged')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.put('/setup/fees', { preserveScroll: true, onSuccess: onClose })}
        >
            <MonthField
                {...dateField(form, 'start_month', 'First month that is charged')}
                description={t('Everyone pays from this month. Leave it empty to charge nobody.')}
                clearable
            />
            {isNew && can('fees.exempt') && (
                <>
                    <Checkbox
                        label={t('Set this month for all members')}
                        description={t('Members with a different month of their own keep it.')}
                        checked={form.data.for_all}
                        onChange={(event) => form.setData('for_all', event.currentTarget.checked)}
                    />
                    <Alert color="yellow">
                        {t(
                            'Do not choose months whose money is already in the opening balance, or people who paid will show as owing.',
                        )}
                    </Alert>
                </>
            )}
            <NumberInput
                label={t('Months people may pay ahead')}
                required
                min={0}
                max={60}
                allowDecimal={false}
                value={form.data.max_advance}
                onChange={(value) => form.setData('max_advance', value)}
                error={form.errors.max_advance}
            />
        </FormModal>
    );
}

function RateForm({ types, onClose }: { types: Choice[]; onClose: () => void }) {
    const form = useForm({
        member_type_id: null as string | null,
        effective_from: null as string | null,
        is_applicable: true,
        amount: '',
    });

    return (
        <FormModal
            title={t('Add rate')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post('/setup/fee-rates', { preserveScroll: true, onSuccess: onClose })}
        >
            <Select
                label={t('Member type')}
                required
                data={types.map((type) => ({ value: String(type.id), label: nameOf(type) }))}
                value={form.data.member_type_id}
                onChange={(id) => form.setData('member_type_id', id)}
                error={form.errors.member_type_id}
            />
            <MonthField {...dateField(form, 'effective_from', 'First month of this rate')} required />
            <Switch
                label={t('Members of this type pay a fee')}
                checked={form.data.is_applicable}
                onChange={(event) => form.setData('is_applicable', event.currentTarget.checked)}
            />
            {form.data.is_applicable && <AmountInput {...textField(form, 'amount', 'Fee for one month')} required />}
        </FormModal>
    );
}
