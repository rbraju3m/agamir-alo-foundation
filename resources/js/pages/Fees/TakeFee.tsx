import { useForm } from '@inertiajs/react';
import { Alert, Select, Text, TextInput } from '@mantine/core';
import { IconCalendarCheck, IconCalendarPlus, IconCalendarStats, IconPencil } from '@tabler/icons-react';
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
    /** What the money beyond the fee can be. Empty for someone who may not write income. */
    gifts: Choice[];
    /** The day of the payment that was saved just before. */
    day?: string;
    requestKey: string;
    onClose: () => void;
};

const plain = (amount: string) => amount.replace(/\.00$/, '');
const named = (items: Choice[], id: string | null) => items.find((item) => String(item.id) === id);

/** Takes the fee of one member in three small steps. It saves the same way as the form for several members. */
export function TakeFee({ member, accounts, methods, gifts, day, requestKey, onClose }: Props) {
    const { place, remember } = useLastPlace(accounts, methods);
    const { months, first, last, one } = member;
    const [way, setWay] = useState<string | null>(one !== null && months <= 1 ? 'one' : null);
    /** What the money beyond the fee is for. */
    const [split, setSplit] = useState<string | null>(null);
    const [gift, setGift] = useState<string | null>(gifts[0] ? String(gifts[0].id) : null);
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
    const owed = toPaisa(member.owed) ?? 0;
    const single = toPaisa(one ?? '') ?? 0;
    const isMore = way === 'other' && gifts.length > 0 && paisa > Math.max(owed, single);
    const fee = isMore && split === 'owed' ? owed : isMore && split === 'one' ? single : paisa;
    const donation = paisa - fee;
    const extra = fee - owed;
    const parts = (month: string | null, part: number) =>
        `${month ? formatMonth(month) : t('Fee')}: ${formatMoney(fromPaisa(part))} + ${t('Donation')}: ${formatMoney(fromPaisa(paisa - part))}`;
    const account = named(accounts, data.financial_account_id);
    const method = named(methods, data.payment_method_id);
    const span = first && last ? `${formatMonth(first)} – ${formatMonth(last)}` : '';
    const period =
        first === null || paisa === 0
            ? null
            : way === 'one' || (isMore && split === 'one')
              ? formatMonth(first)
              : way === 'all' || (isMore && split === 'owed')
                ? span
                : null;
    const choose = (chosen: string) => {
        setWay(chosen);
        setSplit(null);
        form.setData('amount', chosen === 'one' ? plain(one ?? '') : chosen === 'all' ? plain(member.owed) : '');
    };
    const save = () => {
        form.transform(({ amount, reference_no, ...rest }) => ({
            ...rest,
            payments: [
                donation > 0
                    ? {
                          member_id: member.id,
                          amount: fromPaisa(fee),
                          reference_no,
                          donation: fromPaisa(donation),
                          donation_category_id: gift,
                      }
                    : { member_id: member.id, amount, reference_no },
            ],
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
                ...(isMore
                    ? [
                          {
                              question: t('What is the extra money for?'),
                              fields: ['payments.0.donation'],
                              problem: split === null && t('Tap one of these.'),
                              content: (
                                  <>
                                      <Text>
                                          {t(':name gave this money', { name: nameOf(member) })}:{' '}
                                          {formatMoney(fromPaisa(paisa))}
                                      </Text>
                                      <ChoiceTiles
                                          label={t('Tap one')}
                                          items={[
                                              ...(single > 0 && single !== owed
                                                  ? [
                                                        {
                                                            value: 'one',
                                                            label: t('Only one month, the extra is a donation'),
                                                            note: parts(first, single),
                                                            icon: IconCalendarCheck,
                                                        },
                                                    ]
                                                  : []),
                                              ...(owed > 0
                                                  ? [
                                                        {
                                                            value: 'owed',
                                                            label: t('All unpaid fees, the extra is a donation'),
                                                            note: parts(null, owed),
                                                            icon: IconCalendarStats,
                                                        },
                                                    ]
                                                  : []),
                                              {
                                                  value: 'advance',
                                                  label: t('All of it is fees, also of coming months'),
                                                  note: `${t('Fee')}: ${formatMoney(fromPaisa(paisa))}`,
                                                  icon: IconCalendarPlus,
                                              },
                                          ]}
                                          value={split}
                                          onChange={setSplit}
                                          error={errors['payments.0.donation']}
                                      />
                                  </>
                              ),
                          },
                      ]
                    : []),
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
                    fields: [
                        'transaction_date',
                        'payments.0.reference_no',
                        'payments.0.donation_category_id',
                        'category_id',
                        'request_key',
                    ],
                    problem: data.transaction_date === null && t('Choose the day.'),
                    content: (
                        <>
                            {errors.request_key && <Alert color="red">{errors.request_key}</Alert>}
                            <Review
                                title={t(':name gave this money', { name: nameOf(member) })}
                                amount={formatMoney(fromPaisa(paisa))}
                                facts={[
                                    ...(donation > 0
                                        ? [
                                              [t('Fee'), formatMoney(fromPaisa(fee))] as [string, string],
                                              [t('Donation'), formatMoney(fromPaisa(donation))] as [string, string],
                                          ]
                                        : []),
                                    ...(period
                                        ? [[donation > 0 ? t('Months') : t('For'), period] as [string, string]]
                                        : []),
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
                            <MoreDetails
                                hasError={
                                    (errors['payments.0.reference_no'] ??
                                        errors['payments.0.donation_category_id'] ??
                                        errors.category_id) !== undefined
                                }
                            >
                                {donation > 0 && (
                                    <Select
                                        label={t('Category of the donation')}
                                        allowDeselect={false}
                                        data={gifts.map((item) => ({ value: String(item.id), label: nameOf(item) }))}
                                        value={gift}
                                        onChange={setGift}
                                        error={errors['payments.0.donation_category_id'] ?? errors.category_id}
                                    />
                                )}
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
