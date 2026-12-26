import { useForm } from '@inertiajs/react';
import { Alert, Text, TextInput } from '@mantine/core';
import { IconCalendarCheck, IconCalendarStats, IconPencil } from '@tabler/icons-react';
import { useState } from 'react';

import { AmountInput } from '@/components/AmountInput';
import { ChoiceTiles } from '@/components/ChoiceTiles';
import { DateChoice } from '@/components/DateChoice';
import { MoreDetails } from '@/components/MoreDetails';
import { PlaceStep } from '@/components/PlaceStep';
import { Review } from '@/components/Review';
import { StepForm } from '@/components/StepForm';
import { formatDate, formatDigits, formatMoney, formatMonth, formatNumber, nameOf, t, today } from '@/lib/i18n';
import { fromPaisa, toPaisa } from '@/lib/money';
import { useLastPlace } from '@/lib/useLastPlace';
import type { Choice } from '@/types';

import type { Payer } from './Collection';

type Props = {
    member: Payer;
    accounts: Choice[];
    methods: Choice[];
    /** The day of the payment that was saved just before. */
    day?: string;
    requestKey: string;
    onClose: () => void;
};

const plain = (amount: string) => amount.replace(/\.00$/, '');
const named = (items: Choice[], id: string | null) => items.find((item) => String(item.id) === id);

/** Takes the fee of one member in three small steps. It saves the same way as the form for several members. */
export function TakeFee({ member, accounts, methods, day, requestKey, onClose }: Props) {
    const { place, remember } = useLastPlace(accounts, methods);
    const { months, first, last, one } = member;
    const [way, setWay] = useState<string | null>(one !== null && months <= 1 ? 'one' : null);
    const form = useForm({
        amount: way === 'one' && one ? plain(one) : '',
        reference_no: '',
        transaction_date: (day ?? today()) as string | null,
        financial_account_id: place.account,
        payment_method_id: place.method,
        request_key: requestKey,
    });
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const paisa = toPaisa(data.amount) ?? 0;
    const extra = paisa - (toPaisa(member.owed) ?? 0);
    const account = named(accounts, data.financial_account_id);
    const method = named(methods, data.payment_method_id);
    const span = first && last ? `${formatMonth(first)} – ${formatMonth(last)}` : '';
    const period =
        first === null || paisa === 0 ? null : way === 'one' ? formatMonth(first) : way === 'all' ? span : null;
    const choose = (chosen: string) => {
        setWay(chosen);
        form.setData('amount', chosen === 'one' ? plain(one ?? '') : chosen === 'all' ? plain(member.owed) : '');
    };
    const save = () => {
        form.transform(({ amount, reference_no, ...rest }) => ({
            ...rest,
            payments: [{ member_id: member.id, amount, reference_no }],
        }));
        form.post('/fees/collection', {
            preserveState: 'errors',
            onSuccess: () => {
                remember({ account: data.financial_account_id, method: data.payment_method_id });
                onClose();
            },
        });
    };

    return (
        <StepForm
            title={`${t('Take fee')}: ${nameOf(member)}`}
            busy={form.processing}
            errors={errors}
            button={t('Save payment')}
            onClose={onClose}
            onSave={save}
            steps={[
                {
                    question: t('How much did they give?'),
                    fields: ['payments.0.amount', 'payments.0.member_id'],
                    problem:
                        way === null
                            ? t('Tap one of these.')
                            : paisa === 0 && t('Write the amount in numbers, such as 500.'),
                    content: (
                        <>
                            <Text>
                                {t('No. :number', { number: formatDigits(String(member.member_no)) })} ·{' '}
                                {nameOf(member)}
                                {months > 0 && ` · ${t('Unpaid')}: ${formatMoney(member.owed)}`}
                            </Text>
                            <ChoiceTiles
                                label={t('Tap one')}
                                items={[
                                    ...(one === null
                                        ? []
                                        : [
                                              {
                                                  value: 'one',
                                                  label: `${t('One month')}: ${formatMoney(one)}`,
                                                  note: first ? formatMonth(first) : t('In advance'),
                                                  icon: IconCalendarCheck,
                                              },
                                          ]),
                                    ...(months > 1
                                        ? [
                                              {
                                                  value: 'all',
                                                  label: `${t('All that is unpaid')}: ${formatMoney(member.owed)}`,
                                                  note: t(':count months', { count: formatNumber(months) }),
                                                  icon: IconCalendarStats,
                                              },
                                          ]
                                        : []),
                                    { value: 'other', label: t('Another amount'), icon: IconPencil },
                                ]}
                                value={way}
                                onChange={choose}
                                error={way === 'other' ? undefined : errors['payments.0.amount']}
                            />
                            {way === 'other' && (
                                <AmountInput
                                    label={t('Amount received')}
                                    size="xl"
                                    autoFocus
                                    value={data.amount}
                                    onChange={(event) => form.setData('amount', event.currentTarget.value)}
                                    error={errors['payments.0.amount']}
                                />
                            )}
                            {errors['payments.0.member_id'] && (
                                <Alert color="red">{errors['payments.0.member_id']}</Alert>
                            )}
                        </>
                    ),
                },
                {
                    question: t('How did the money come?'),
                    fields: ['payment_method_id', 'financial_account_id'],
                    problem:
                        method === undefined
                            ? t('Tap how it was paid.')
                            : account === undefined && t('Tap where the money is kept.'),
                    content: (
                        <PlaceStep
                            accounts={accounts}
                            methods={methods}
                            account={data.financial_account_id}
                            method={data.payment_method_id}
                            accountLabel={t('Where is the money kept?')}
                            onAccount={(id) => form.setData('financial_account_id', id)}
                            onMethod={(id) => form.setData('payment_method_id', id)}
                            errors={errors}
                        />
                    ),
                },
                {
                    question: t('Is everything right?'),
                    fields: ['transaction_date', 'payments.0.reference_no', 'request_key'],
                    problem: data.transaction_date === null && t('Choose the day.'),
                    content: (
                        <>
                            {errors.request_key && <Alert color="red">{errors.request_key}</Alert>}
                            <Review
                                title={t(':name gave this money', { name: nameOf(member) })}
                                amount={formatMoney(fromPaisa(paisa))}
                                facts={[
                                    ...(period ? [[t('For'), period] as [string, string]] : []),
                                    ...(months > 0 && extra > 0
                                        ? [[t('In advance'), formatMoney(fromPaisa(extra))] as [string, string]]
                                        : []),
                                    [t('How it was paid'), method && nameOf(method)],
                                    [t('Kept in'), account && nameOf(account)],
                                    [t('On the day'), data.transaction_date && formatDate(data.transaction_date)],
                                ]}
                            />
                            <DateChoice
                                value={data.transaction_date}
                                onChange={(date) => form.setData('transaction_date', date)}
                                error={errors.transaction_date}
                            />
                            <MoreDetails hasError={errors['payments.0.reference_no'] !== undefined}>
                                <TextInput
                                    label={t('bKash, cheque or bill number')}
                                    maxLength={100}
                                    value={data.reference_no}
                                    onChange={(event) => form.setData('reference_no', event.currentTarget.value)}
                                    error={errors['payments.0.reference_no']}
                                />
                            </MoreDetails>
                        </>
                    ),
                },
            ]}
        />
    );
}
