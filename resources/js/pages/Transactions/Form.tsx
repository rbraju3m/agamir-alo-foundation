import { Link, useForm } from '@inertiajs/react';
import { Alert, Anchor, FileInput, Select, Textarea, TextInput } from '@mantine/core';
import { IconBuildingStore, IconHeartHandshake, IconUser, IconUserHeart } from '@tabler/icons-react';
import { useState } from 'react';

import { AmountInput } from '@/components/AmountInput';
import { ChoiceTiles } from '@/components/ChoiceTiles';
import { DateChoice } from '@/components/DateChoice';
import { DoneWindow } from '@/components/DoneWindow';
import { MemberSelect } from '@/components/MemberSelect';
import { MoreDetails } from '@/components/MoreDetails';
import { PlaceStep, tilesOf } from '@/components/PlaceStep';
import { Review } from '@/components/Review';
import { SearchSelect } from '@/components/SearchSelect';
import { StepForm } from '@/components/StepForm';
import { textField } from '@/lib/form';
import { formatDate, formatDigits, formatMoney, nameOf, t, today } from '@/lib/i18n';
import { fromPaisa, toPaisa } from '@/lib/money';
import { useAuth } from '@/lib/useAuth';
import { useLastPlace } from '@/lib/useLastPlace';
import type { Choice, MemberSummary } from '@/types';

type Person = { id: number; name: string; mobile: string | null };
type Activity = { id: number; name: string; starts_on: string; budget: string | null; spent: string };
export type Draft = {
    id: number;
    code: string;
    transaction_date: string;
    amount: string;
    category_id: number;
    financial_account_id: number;
    payment_method_id: number;
    fund_id: number;
    activity_id: number | null;
    member_id: number | null;
    member: MemberSummary | null;
    beneficiary_id: number | null;
    beneficiary: Person | null;
    party_name: string | null;
    reference_no: string | null;
    description: string | null;
    was_approved: boolean;
};
/** What App\Services\EntryForm offers. Null for someone who writes neither income nor expenses. */
export type EntryChoices = {
    categories: (Choice & { type: 'income' | 'expense' })[];
    accounts: Choice[];
    methods: Choice[];
    funds: Choice[];
    activities: Activity[] | null;
};
type Props = {
    kind: 'income' | 'expense';
    entry: Draft | null;
    choices: EntryChoices;
    /** For a new entry, so that sending it twice saves it once. */
    requestKey?: string;
    /** Chosen already, for an expense that is written on the page of an activity. */
    activityId?: number;
    onClose: () => void;
    /** Opens a new, empty form after one was saved. */
    onAgain?: () => void;
};

const named = (items: Choice[], id: string | null) => {
    const item = items.find((one) => String(one.id) === id);

    return item && nameOf(item);
};

/** Writes or changes a draft of income or an expense, one question at a time. */
export function EntryForm({ kind, entry, choices, requestKey, activityId, onClose, onAgain }: Props) {
    const { can } = useAuth();
    const isIncome = kind === 'income';
    const { accounts, methods, funds, activities } = choices;
    const { place, remember } = useLastPlace(accounts, methods);
    const categories = choices.categories.filter((category) => category.type === kind);
    // Something that was made inactive since cannot be kept, so it is asked again.
    const kept = (items: Choice[], id: number | undefined) =>
        id !== undefined && items.some((item) => item.id === id) ? String(id) : null;
    const form = useForm({
        transaction_date: (entry?.transaction_date ?? today()) as string | null,
        amount: entry?.amount.replace(/\.00$/, '') ?? '',
        category_id: kept(categories, entry?.category_id),
        financial_account_id: entry ? kept(accounts, entry.financial_account_id) : place.account,
        payment_method_id: entry ? kept(methods, entry.payment_method_id) : place.method,
        fund_id: entry ? kept(funds, entry.fund_id) : funds[0] ? String(funds[0].id) : null,
        activity_id: entry?.activity_id ?? activityId ?? null,
        member_id: entry?.member_id ?? null,
        beneficiary_id: entry?.beneficiary_id ?? null,
        party_name: entry?.party_name ?? '',
        reference_no: entry?.reference_no ?? '',
        description: entry?.description ?? '',
        files: [] as File[],
        request_key: requestKey ?? null,
    });
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const hasPeople = isIncome ? can('members.view') || can('income.create') : can('beneficiaries.view');
    const [isPerson, setIsPerson] = useState(
        hasPeople && (isIncome ? entry?.member_id != null : entry?.beneficiary_id != null),
    );
    /** The name for the last step, because the form holds only the number. */
    const [person, setPerson] = useState(entry?.member ? nameOf(entry.member) : (entry?.beneficiary?.name ?? ''));
    const [done, setDone] = useState<{ message: string; href: string | null } | null>(null);
    const base = isIncome ? '/income' : '/expenses';
    const canContinue = !entry && (isIncome ? can('income.post') : true);
    const send = (andContinue: boolean) => {
        form.transform((values) => ({ ...values, continue: andContinue }));
        form.post(entry ? `${base}/${entry.id}` : base, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: ({ props: { flash } }) => {
                remember({ account: data.financial_account_id, method: data.payment_method_id });

                if (entry) {
                    onClose();
                } else {
                    setDone({
                        message: flash.success ?? t('Saved.'),
                        href: flash.link && isIncome && andContinue ? `${flash.link}/receipt` : flash.link,
                    });
                }
            },
        });
    };
    const chosen = isIncome ? data.member_id : data.beneficiary_id;
    const who = isPerson ? person : data.party_name.trim();
    const fileError = Object.entries(errors).find(([name]) => name.startsWith('files'))?.[1];
    const title = entry
        ? `${isIncome ? t('Edit income') : t('Edit expense')} ${formatDigits(entry.code)}`
        : isIncome
          ? t('Add income')
          : t('Add expense');
    const paisa = toPaisa(data.amount) ?? 0;
    const amount = formatMoney(fromPaisa(paisa));
    const activity = activities?.find(({ id }) => id === data.activity_id);
    // Drafts are not part of what was spent, so this one is added. It only warns: the approver decides (rule V3).
    const left =
        activity?.budget == null ? null : (toPaisa(activity.budget) ?? 0) - (toPaisa(activity.spent) ?? 0) - paisa;

    if (done) {
        return (
            <DoneWindow
                title={done.message}
                amount={amount}
                text={[who, named(categories, data.category_id)].filter(Boolean).join(' · ')}
                link={
                    done.href
                        ? {
                              label: done.href.endsWith('/receipt') ? t('See the receipt') : t('See it'),
                              href: done.href,
                          }
                        : null
                }
                again={onAgain && { label: t('Write another one'), onClick: onAgain }}
                onClose={onClose}
            />
        );
    }

    return (
        <StepForm
            title={title}
            busy={form.processing}
            errors={errors}
            button={canContinue ? (isIncome ? t('Save and post') : t('Send for approval')) : t('Save')}
            extra={canContinue ? { label: t('Save draft'), onClick: () => send(false) } : undefined}
            startAtEnd={entry !== null}
            onClose={onClose}
            onSave={() => send(canContinue)}
            steps={[
                {
                    question: isIncome ? t('How much money came in?') : t('How much was spent?'),
                    fields: ['amount', 'category_id'],
                    problem:
                        paisa === 0
                            ? t('Write the amount in numbers, such as 500.')
                            : data.category_id === null && t('Tap what the money was for.'),
                    content: (
                        <>
                            {accounts.length === 0 && (
                                <Alert color="yellow">
                                    {t('There is no active account yet, so there is nowhere to keep the money.')}{' '}
                                    {can('accounts.view') && (
                                        <Anchor component={Link} href="/accounts">
                                            {t('Accounts')}
                                        </Anchor>
                                    )}
                                </Alert>
                            )}
                            <AmountInput {...textField(form, 'amount', 'Amount')} size="xl" data-autofocus />
                            <ChoiceTiles
                                label={t('What was the money for?')}
                                items={tilesOf(categories)}
                                value={data.category_id}
                                onChange={(id) => form.setData('category_id', id)}
                                error={errors.category_id}
                            />
                        </>
                    ),
                },
                {
                    question: isIncome ? t('Who gave it, and when?') : t('Who got it, and when?'),
                    fields: ['member_id', 'beneficiary_id', 'party_name', 'transaction_date'],
                    problem:
                        isPerson && chosen === null
                            ? t('Choose the person, or tap "Someone else".')
                            : data.transaction_date === null && t('Choose the day.'),
                    content: (
                        <>
                            {hasPeople && (
                                <ChoiceTiles
                                    label={isIncome ? t('Who gave it?') : t('Who got it?')}
                                    items={[
                                        isIncome
                                            ? { value: 'person', label: t('A member'), icon: IconUserHeart }
                                            : {
                                                  value: 'person',
                                                  label: t('Someone we help'),
                                                  icon: IconHeartHandshake,
                                              },
                                        isIncome
                                            ? { value: 'other', label: t('Someone else'), icon: IconUser }
                                            : {
                                                  value: 'other',
                                                  label: t('A shop or someone else'),
                                                  icon: IconBuildingStore,
                                              },
                                    ]}
                                    value={isPerson ? 'person' : 'other'}
                                    onChange={(value) => {
                                        setIsPerson(value === 'person');
                                        // Only one of them can be on the receipt.
                                        form.setData((values) => ({
                                            ...values,
                                            ...(value === 'person'
                                                ? { party_name: '' }
                                                : { member_id: null, beneficiary_id: null }),
                                        }));
                                    }}
                                />
                            )}
                            {!isPerson ? (
                                <TextInput
                                    {...textField(form, 'party_name', isIncome ? 'Name of the giver' : 'Paid to')}
                                    description={isIncome ? t('Printed on the receipt.') : t('Printed on the voucher.')}
                                    size="lg"
                                    maxLength={150}
                                />
                            ) : isIncome ? (
                                <MemberSelect
                                    label={t('Member who paid')}
                                    all
                                    initial={entry?.member}
                                    value={data.member_id}
                                    onChange={(id) => form.setData('member_id', id)}
                                    onChosen={(member) => setPerson(nameOf(member))}
                                    error={errors.member_id}
                                />
                            ) : (
                                <SearchSelect<Person>
                                    label={t('Person who received help')}
                                    placeholder={t('Type a name or mobile')}
                                    url="/beneficiaries/choices"
                                    labelFor={(found) =>
                                        found.name + (found.mobile ? ` – ${formatDigits(found.mobile)}` : '')
                                    }
                                    initial={entry?.beneficiary}
                                    value={data.beneficiary_id}
                                    onChange={(id) => form.setData('beneficiary_id', id)}
                                    onFound={(found) => setPerson(found.name)}
                                    error={errors.beneficiary_id}
                                />
                            )}
                            <DateChoice
                                value={data.transaction_date}
                                onChange={(date) => form.setData('transaction_date', date)}
                                error={errors.transaction_date}
                            />
                        </>
                    ),
                },
                {
                    question: isIncome ? t('How did the money come?') : t('How was the money given?'),
                    fields: ['payment_method_id', 'financial_account_id'],
                    problem:
                        data.payment_method_id === null
                            ? t('Tap how it was paid.')
                            : data.financial_account_id === null &&
                              (isIncome ? t('Tap where the money is kept.') : t('Tap where the money came from.')),
                    content: (
                        <PlaceStep
                            accounts={accounts}
                            methods={methods}
                            account={data.financial_account_id}
                            method={data.payment_method_id}
                            accountLabel={
                                isIncome ? t('Where is the money kept?') : t('Where was the money taken from?')
                            }
                            onAccount={(id) => form.setData('financial_account_id', id)}
                            onMethod={(id) => form.setData('payment_method_id', id)}
                            errors={errors}
                        />
                    ),
                },
                {
                    question: t('Is everything right?'),
                    fields: ['fund_id', 'reference_no', 'files', 'activity_id', 'description', 'request_key'],
                    problem: data.fund_id === null && t('Tap which fund the money belongs to.'),
                    content: (
                        <>
                            {errors.request_key && <Alert color="red">{errors.request_key}</Alert>}
                            {entry?.was_approved && (
                                <Alert color="yellow">
                                    {t('If you change this expense, it must be sent for approval again.')}
                                </Alert>
                            )}
                            <Review
                                title={isIncome ? t('Money that came in') : t('Money that was spent')}
                                amount={amount}
                                facts={[
                                    [t('What for'), named(categories, data.category_id)],
                                    [isIncome ? t('Who gave it') : t('Who got it'), who],
                                    [t('On the day'), data.transaction_date && formatDate(data.transaction_date)],
                                    [t('How it was paid'), named(methods, data.payment_method_id)],
                                    [
                                        isIncome ? t('Kept in') : t('Taken from'),
                                        named(accounts, data.financial_account_id),
                                    ],
                                ]}
                            />
                            <ChoiceTiles
                                label={
                                    isIncome
                                        ? t('Which fund is the money for? Zakat goes to the Zakat fund.')
                                        : t('Which fund was the money taken from?')
                                }
                                items={tilesOf(funds)}
                                value={data.fund_id}
                                onChange={(id) => form.setData('fund_id', id)}
                                error={errors.fund_id}
                            />
                            {left !== null && (
                                <Alert color={left < 0 ? 'orange' : 'gray'}>
                                    {left < 0
                                        ? t('With this expense, the activity costs :amount more than its budget.', {
                                              amount: formatMoney(fromPaisa(-left)),
                                          })
                                        : t('After this expense, :amount of the budget is left.', {
                                              amount: formatMoney(fromPaisa(left)),
                                          })}
                                </Alert>
                            )}
                            <MoreDetails
                                opened={Boolean(data.reference_no || data.description || data.activity_id)}
                                hasError={Boolean(
                                    errors.reference_no ?? errors.description ?? errors.activity_id ?? fileError,
                                )}
                            >
                                {!isIncome && activities && (
                                    <Select
                                        label={t('Activity')}
                                        description={t('What the money was spent for. Leave empty for ordinary costs.')}
                                        searchable
                                        clearable
                                        data={activities.map((item) => ({
                                            value: String(item.id),
                                            label: `${item.name} (${formatDate(item.starts_on)})`,
                                        }))}
                                        value={data.activity_id === null ? null : String(data.activity_id)}
                                        onChange={(id) => form.setData('activity_id', id === null ? null : Number(id))}
                                        error={errors.activity_id}
                                    />
                                )}
                                <TextInput
                                    {...textField(form, 'reference_no', 'bKash, cheque or bill number')}
                                    maxLength={100}
                                />
                                <FileInput
                                    label={t('Picture of the bill or slip')}
                                    description={t('PDF, PNG, JPG or WebP, up to 10 MB.')}
                                    placeholder={t('Choose files')}
                                    accept="application/pdf,image/png,image/jpeg,image/webp"
                                    multiple
                                    clearable
                                    value={data.files}
                                    onChange={(files) => form.setData('files', files)}
                                    error={fileError}
                                />
                                <Textarea
                                    {...textField(form, 'description', 'Description')}
                                    autosize
                                    minRows={2}
                                    maxLength={500}
                                />
                            </MoreDetails>
                        </>
                    ),
                },
            ]}
        />
    );
}
