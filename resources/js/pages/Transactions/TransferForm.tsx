import { useForm } from '@inertiajs/react';
import { Alert, Select, SimpleGrid, Text, Textarea, TextInput } from '@mantine/core';

import { AmountInput } from '@/components/AmountInput';
import { DateField } from '@/components/DateField';
import { FormModal } from '@/components/FormModal';
import { NoAccount } from '@/components/NoAccount';
import { dateField, textField } from '@/lib/form';
import { nameOf, t, today } from '@/lib/i18n';
import type { Choice } from '@/types';

type Props = { accounts: Choice[]; funds: Choice[]; requestKey: string; onClose: () => void };

/** Moves money from one account to another, such as cash that goes to the bank. */
export function TransferForm({ accounts, funds, requestKey, onClose }: Props) {
    const form = useForm({
        transaction_date: today() as string | null,
        amount: '',
        from_account_id: null as string | null,
        to_account_id: null as string | null,
        fund_id: funds[0] ? String(funds[0].id) : null,
        reference_no: '',
        description: '',
        request_key: requestKey,
    });
    const data = accounts.map((account) => ({ value: String(account.id), label: nameOf(account) }));

    if (accounts.length === 0) {
        return <NoAccount onClose={onClose} />;
    }

    return (
        <FormModal
            title={t('Move money between accounts')}
            button={t('Move money')}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post('/transfers', { preserveScroll: true, onSuccess: onClose })}
        >
            <Text size="sm" c="dimmed">
                {t('This is neither income nor expense. Write a bank or cash-out charge as a separate expense.')}
            </Text>
            {form.errors.request_key && <Alert color="red">{form.errors.request_key}</Alert>}
            <SimpleGrid cols={{ base: 1, xs: 2 }}>
                <Select
                    label={t('From account')}
                    required
                    data={data}
                    value={form.data.from_account_id}
                    onChange={(id) => form.setData('from_account_id', id)}
                    error={form.errors.from_account_id}
                />
                <Select
                    label={t('To account')}
                    required
                    data={data.filter(({ value }) => value !== form.data.from_account_id)}
                    value={form.data.to_account_id}
                    onChange={(id) => form.setData('to_account_id', id)}
                    error={form.errors.to_account_id}
                />
                <AmountInput {...textField(form, 'amount', 'Amount')} required />
                <DateField {...dateField(form, 'transaction_date', 'Date')} required maxDate={today()} />
                <Select
                    label={t('Fund')}
                    required
                    allowDeselect={false}
                    data={funds.map((fund) => ({ value: String(fund.id), label: nameOf(fund) }))}
                    value={form.data.fund_id}
                    onChange={(id) => form.setData('fund_id', id)}
                    error={form.errors.fund_id}
                />
                <TextInput {...textField(form, 'reference_no', 'bKash, cheque or bill number')} />
            </SimpleGrid>
            <Textarea {...textField(form, 'description', 'Description')} autosize minRows={2} maxLength={500} />
        </FormModal>
    );
}
