import { Link, useForm } from '@inertiajs/react';
import { Alert, Anchor, Button, FileInput, Select, SimpleGrid, Text, Textarea, TextInput } from '@mantine/core';

import { AmountInput } from '@/components/AmountInput';
import { DateField } from '@/components/DateField';
import { FormModal } from '@/components/FormModal';
import { MemberSelect } from '@/components/MemberSelect';
import { SearchSelect } from '@/components/SearchSelect';
import { dateField, textField } from '@/lib/form';
import { formatDate, formatDigits, formatMoney, nameOf, t, today, type Text as Label } from '@/lib/i18n';
import { fromPaisa, toPaisa } from '@/lib/money';
import { useAuth } from '@/lib/useAuth';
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
};

const only = (items: Choice[]) => (items.length === 1 && items[0] ? String(items[0].id) : null);

/** Writes or changes a draft of income or an expense. */
export function EntryForm({ kind, entry, choices, requestKey, activityId, onClose }: Props) {
    const { can } = useAuth();
    const isIncome = kind === 'income';
    const { accounts, methods, funds, activities } = choices;
    const categories = choices.categories.filter((category) => category.type === kind);
    // Something that was made inactive since cannot be kept, so the box is empty and asks for another.
    const kept = (items: Choice[], id: number | undefined) =>
        id !== undefined && items.some((item) => item.id === id) ? String(id) : null;
    const form = useForm({
        transaction_date: (entry?.transaction_date ?? today()) as string | null,
        amount: entry?.amount.replace(/\.00$/, '') ?? '',
        category_id: kept(categories, entry?.category_id),
        financial_account_id: entry ? kept(accounts, entry.financial_account_id) : only(accounts),
        payment_method_id: entry ? kept(methods, entry.payment_method_id) : methods[0] ? String(methods[0].id) : null,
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
    const base = isIncome ? '/income' : '/expenses';
    const send = (andContinue: boolean) => {
        form.transform((data) => ({ ...data, continue: andContinue }));
        form.post(entry ? `${base}/${entry.id}` : base, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: onClose,
        });
    };
    const chosen = isIncome ? form.data.member_id : form.data.beneficiary_id;
    const canContinue = !entry && (isIncome ? can('income.post') : true);
    const fileError = Object.entries(form.errors as Record<string, string>).find(([name]) => name.startsWith('files'));
    const title = entry
        ? `${isIncome ? t('Edit income') : t('Edit expense')} ${formatDigits(entry.code)}`
        : isIncome
          ? t('Add income')
          : t('Add expense');
    const activity = activities?.find(({ id }) => id === form.data.activity_id);
    // Drafts are not part of what was spent, so this one is added. It only warns: the approver decides (rule V3).
    const left =
        activity?.budget == null
            ? null
            : (toPaisa(activity.budget) ?? 0) - (toPaisa(activity.spent) ?? 0) - (toPaisa(form.data.amount) ?? 0);
    const select = (
        name: 'category_id' | 'financial_account_id' | 'payment_method_id' | 'fund_id',
        label: Label,
        items: Choice[],
        description?: Label,
    ) => (
        <Select
            label={t(label)}
            description={description && t(description)}
            required
            searchable={items.length > 8}
            allowDeselect={false}
            data={items.map((item) => ({ value: String(item.id), label: nameOf(item) }))}
            value={form.data[name]}
            onChange={(id) => form.setData(name, id)}
            error={form.errors[name]}
        />
    );

    return (
        <FormModal
            title={title}
            size="xl"
            button={canContinue ? (isIncome ? t('Save and post') : t('Send for approval')) : t('Save draft')}
            extra={
                canContinue && (
                    <Button variant="light" onClick={() => send(false)} loading={form.processing}>
                        {t('Save draft')}
                    </Button>
                )
            }
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => send(canContinue)}
        >
            {form.errors.request_key && <Alert color="red">{form.errors.request_key}</Alert>}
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
            {entry?.was_approved && (
                <Alert color="yellow">{t('If you change this expense, it must be sent for approval again.')}</Alert>
            )}
            <SimpleGrid cols={{ base: 1, sm: 2 }}>
                <AmountInput {...textField(form, 'amount', 'Amount')} required size="lg" data-autofocus />
                <DateField {...dateField(form, 'transaction_date', 'Date')} required size="lg" maxDate={today()} />
                {select('category_id', 'Category', categories)}
                {select(
                    'fund_id',
                    'Fund',
                    funds,
                    isIncome ? 'Choose Zakat when the money was given as Zakat.' : 'Whose purpose this expense serves.',
                )}
                {isIncome ? (
                    can('members.view') || can('income.create') ? (
                        <MemberSelect
                            label={t('Member who paid')}
                            description={t('Leave empty when it was not a member.')}
                            all
                            initial={entry?.member}
                            value={form.data.member_id}
                            onChange={(id) => form.setData('member_id', id)}
                            error={form.errors.member_id}
                        />
                    ) : null
                ) : (
                    can('beneficiaries.view') && (
                        <SearchSelect<Person>
                            label={t('Person who received help')}
                            description={t('Leave empty for a shop or anyone else.')}
                            placeholder={t('Type a name or mobile')}
                            url="/beneficiaries/choices"
                            labelFor={(person) =>
                                person.name + (person.mobile ? ` – ${formatDigits(person.mobile)}` : '')
                            }
                            initial={entry?.beneficiary}
                            value={form.data.beneficiary_id}
                            onChange={(id) => form.setData('beneficiary_id', id)}
                            error={form.errors.beneficiary_id}
                        />
                    )
                )}
                {chosen === null && (
                    <TextInput
                        {...textField(form, 'party_name', isIncome ? 'Name of the giver' : 'Paid to')}
                        description={isIncome ? t('Printed on the receipt.') : t('Printed on the voucher.')}
                        maxLength={150}
                    />
                )}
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
                        value={form.data.activity_id === null ? null : String(form.data.activity_id)}
                        onChange={(id) => form.setData('activity_id', id === null ? null : Number(id))}
                        error={form.errors.activity_id}
                    />
                )}
                {select('payment_method_id', 'Payment method', methods)}
                {select('financial_account_id', isIncome ? 'Kept in account' : 'Paid from account', accounts)}
                <TextInput
                    {...textField(form, 'reference_no', 'Reference number')}
                    description={t('Such as a bKash, cheque or bill number.')}
                    maxLength={100}
                />
                <FileInput
                    label={t('Bills or slips')}
                    description={t('PDF, PNG, JPG or WebP, up to 10 MB.')}
                    placeholder={t('Choose files')}
                    accept="application/pdf,image/png,image/jpeg,image/webp"
                    multiple
                    clearable
                    value={form.data.files}
                    onChange={(files) => form.setData('files', files)}
                    error={fileError?.[1]}
                />
            </SimpleGrid>
            {left !== null && (
                <Alert color={left < 0 ? 'orange' : 'gray'}>
                    <Text size="sm">
                        {left < 0
                            ? t('With this expense, the activity costs :amount more than its budget.', {
                                  amount: formatMoney(fromPaisa(-left)),
                              })
                            : t('After this expense, :amount of the budget is left.', {
                                  amount: formatMoney(fromPaisa(left)),
                              })}
                    </Text>
                </Alert>
            )}
            <Textarea {...textField(form, 'description', 'Description')} autosize minRows={2} maxLength={500} />
        </FormModal>
    );
}
