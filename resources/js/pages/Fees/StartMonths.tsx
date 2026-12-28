import { useForm } from '@inertiajs/react';
import { Alert, Button, Group, Paper, Stack, Text, TextInput } from '@mantine/core';
import { IconSearch } from '@tabler/icons-react';
import { useState } from 'react';

import { EmptyState } from '@/components/EmptyState';
import { FormModal } from '@/components/FormModal';
import { MonthField } from '@/components/MonthField';
import { formatDigits, formatMonth, formatNumber, nameOf, t } from '@/lib/i18n';
import type { MemberSummary } from '@/types';

export type Start = MemberSummary & {
    fee_from: string | null;
    /** The month after joining, which counts when nothing is chosen. */
    usual: string;
};
type Props = {
    members: Start[];
    /** Nothing is charged before this month, because there is no rate. */
    earliest: string | null;
    onClose: () => void;
};

/** More fields at once would make a phone slow. */
const SHOWN = 30;

/** From which month each member pays. For one member, or for many at once. */
export function StartMonths({ members, earliest, onClose }: Props) {
    const form = useForm({
        months: Object.fromEntries(members.map((member) => [member.id, member.fee_from])) as Record<
            number,
            string | null
        >,
    });
    const [search, setSearch] = useState('');
    const [limit, setLimit] = useState(SHOWN);
    const [all, setAll] = useState<string | null>(null);
    const [sent, setSent] = useState<number[]>([]);
    const { months } = form.data;
    const isOne = members.length === 1;
    const words = search.trim().toLowerCase();
    const found = members.filter((member) =>
        [member.name, member.name_bn, String(member.member_no), formatDigits(String(member.member_no))].some((text) =>
            text?.toLowerCase().includes(words),
        ),
    );
    const changed = members.filter((member) => months[member.id] !== member.fee_from);
    const empty = members.filter((member) => !months[member.id]);
    const isTooEarly = earliest !== null && changed.some((member) => (months[member.id] ?? earliest) < earliest);
    const errors: Partial<Record<string, string>> = form.errors;
    const errorOf = (id: number) => {
        const index = sent.indexOf(id);

        return index < 0 ? undefined : errors[`members.${index}.fee_from`];
    };
    const refused = members.filter((member) => errorOf(member.id) !== undefined);
    const choose = (id: number, month: string | null) => form.setData('months', { ...months, [id]: month });
    const save = () => {
        setSent(changed.map((member) => member.id));
        form.transform(({ months }) => ({
            members: changed.map((member) => ({ member_id: member.id, fee_from: months[member.id] ?? null })),
        }));
        form.put('/fees/start-months', { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <FormModal
            title={t('Which month do fees start?')}
            busy={form.processing}
            disabled={changed.length === 0}
            button={
                isOne || changed.length === 0
                    ? t('Save')
                    : t('Save for :count members', { count: formatNumber(changed.length) })
            }
            onClose={onClose}
            onSubmit={save}
        >
            <Text>
                {t('Choose the first month that is not paid yet. The unpaid fees are then calculated by themselves.')}
            </Text>
            <Alert color="yellow">
                {t(
                    'Do not choose months whose money is already in the opening balance or was written as a donation, or people who paid will show as owing.',
                )}
            </Alert>
            {isTooEarly && (
                <Alert color="orange">
                    {t(
                        'There is no fee rate before :month, so earlier months are not charged. Add a rate for them first.',
                        {
                            month: formatMonth(earliest),
                        },
                    )}
                </Alert>
            )}
            {refused.length > 0 && (
                <Alert color="red" title={t('Nothing was saved. Correct these first.')}>
                    {refused.map((member) => (
                        <Text key={member.id} size="sm">
                            {nameOf(member)}: {errorOf(member.id)}
                        </Text>
                    ))}
                </Alert>
            )}
            {!isOne && (
                <>
                    <Paper p="md" bg="var(--mantine-primary-color-light)">
                        <Group align="flex-end" gap="sm">
                            <MonthField
                                label={t('The same month for many')}
                                value={all}
                                onChange={setAll}
                                style={{ flex: '1 1 12rem' }}
                            />
                            <Button
                                disabled={!all || empty.length === 0}
                                onClick={() =>
                                    form.setData('months', {
                                        ...months,
                                        ...Object.fromEntries(empty.map((member) => [member.id, all])),
                                    })
                                }
                            >
                                {t('Fill in for :count without a month', { count: formatNumber(empty.length) })}
                            </Button>
                        </Group>
                    </Paper>
                    <TextInput
                        aria-label={t('Search')}
                        placeholder={t('Search by name or number')}
                        leftSection={<IconSearch size={18} aria-hidden />}
                        value={search}
                        onChange={(event) => setSearch(event.currentTarget.value)}
                        // Enter here must not save the months.
                        onKeyDown={(event) => event.key === 'Enter' && event.preventDefault()}
                    />
                </>
            )}
            {found.length === 0 && <EmptyState text={t('Nobody was found.')} />}
            <Stack gap="md">
                {found.slice(0, limit).map((member) => (
                    <Group key={member.id} gap="xs" align="center">
                        {!isOne && (
                            <div style={{ flex: '1 1 11rem', minWidth: 0 }}>
                                <Text fw={600}>{nameOf(member)}</Text>
                                <Text size="sm" c="dimmed">
                                    {t('No. :number', { number: formatDigits(String(member.member_no)) })}
                                </Text>
                            </div>
                        )}
                        <MonthField
                            aria-label={`${t('First month')}: ${nameOf(member)}`}
                            label={isOne ? t('First month') : undefined}
                            placeholder={t('After joining: :month', { month: formatMonth(member.usual) })}
                            clearable
                            style={{ flex: '1 1 14rem' }}
                            value={months[member.id] ?? null}
                            onChange={(month) => choose(member.id, month)}
                            error={errorOf(member.id)}
                        />
                    </Group>
                ))}
            </Stack>
            {found.length > limit && (
                <Button variant="default" onClick={() => setLimit(limit + SHOWN)}>
                    {t('Show more')}
                </Button>
            )}
        </FormModal>
    );
}
