import { useForm } from '@inertiajs/react';
import { Alert, Fieldset, Select, SimpleGrid, Switch, Text, Textarea, TextInput } from '@mantine/core';

import { AmountInput } from '@/components/AmountInput';
import { DateField } from '@/components/DateField';
import { FormModal } from '@/components/FormModal';
import { dateField, textField } from '@/lib/form';
import { nameOf, t, today } from '@/lib/i18n';
import { accountTypeLabels, labelOf } from '@/lib/labels';
import type { Choice, Named } from '@/types';

export type Account = Named & {
    id: number;
    name_bn: string;
    name_en: string | null;
    type: string;
    provider: string | null;
    identifier: string | null;
    opened_on: string;
    is_active: boolean;
    notes: string | null;
    balance: string;
    openings: Record<string, string>;
};
type Props = { account: Account | null; funds: (Choice & { is_active: boolean })[]; onClose: () => void };

export function AccountForm({ account, funds, onClose }: Props) {
    const shown = funds.filter((fund) => fund.is_active || account?.openings[fund.id]);
    const form = useForm({
        name_bn: account?.name_bn ?? '',
        name_en: account?.name_en ?? '',
        type: account?.type ?? 'cash',
        provider: account?.provider ?? '',
        identifier: '',
        opened_on: (account?.opened_on ?? today()) as string | null,
        is_active: account?.is_active ?? true,
        notes: account?.notes ?? '',
        openings: Object.fromEntries(
            shown.map((fund) => [String(fund.id), account?.openings[fund.id]?.replace(/\.00$/, '') ?? '']),
        ) as Record<string, string>,
    });
    const errors = form.errors as Record<string, string>;

    return (
        <FormModal
            title={account ? t('Edit account') : t('Add account')}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.submit(account ? 'put' : 'post', account ? `/accounts/${account.id}` : '/accounts', {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <SimpleGrid cols={{ base: 1, xs: 2 }}>
                <TextInput {...textField(form, 'name_bn', 'Name in Bangla')} required data-autofocus />
                <TextInput {...textField(form, 'name_en', 'Name in English')} />
                <Select
                    label={t('Type')}
                    required
                    allowDeselect={false}
                    data={Object.keys(accountTypeLabels).map((type) => ({
                        value: type,
                        label: labelOf(accountTypeLabels, type),
                    }))}
                    value={form.data.type}
                    onChange={(type) => type && form.setData('type', type)}
                    error={errors.type}
                />
                {form.data.type !== 'cash' && (
                    <>
                        <TextInput {...textField(form, 'provider', 'Bank or service')} />
                        <TextInput
                            {...textField(form, 'identifier', 'Account number')}
                            description={account?.identifier ? t('Leave empty to keep the present one.') : undefined}
                            placeholder={account?.identifier ?? undefined}
                            autoComplete="off"
                        />
                    </>
                )}
            </SimpleGrid>
            <Fieldset legend={t('Opening balance')}>
                <Text size="sm" c="dimmed" mb="sm">
                    {t('What the account held at the start of this day. Entries before it are not possible.')}
                </Text>
                {errors.openings && (
                    <Alert color="red" mb="sm">
                        {errors.openings}
                    </Alert>
                )}
                <SimpleGrid cols={{ base: 1, xs: 2 }}>
                    <DateField {...dateField(form, 'opened_on', 'Opened on')} required maxDate={today()} />
                    {shown.map((fund) => (
                        <AmountInput
                            key={fund.id}
                            label={nameOf(fund)}
                            value={form.data.openings[fund.id] ?? ''}
                            onChange={(event) =>
                                form.setData('openings', {
                                    ...form.data.openings,
                                    [fund.id]: event.currentTarget.value,
                                })
                            }
                            error={errors[`openings.${fund.id}`]}
                        />
                    ))}
                </SimpleGrid>
            </Fieldset>
            <Textarea {...textField(form, 'notes', 'Notes')} autosize minRows={2} />
            <Switch
                label={t('Active')}
                description={t('An account can be made inactive when it is empty.')}
                checked={form.data.is_active}
                onChange={(event) => form.setData('is_active', event.currentTarget.checked)}
                error={errors.is_active}
            />
        </FormModal>
    );
}
