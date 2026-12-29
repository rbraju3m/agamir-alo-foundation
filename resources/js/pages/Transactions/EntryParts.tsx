import { Link } from '@inertiajs/react';
import { Anchor, Text, Timeline } from '@mantine/core';
import type { ReactNode } from 'react';

import { Facts } from '@/components/Facts';
import { FeeMonths } from '@/components/FeeMonths';
import type { FileInfo } from '@/components/FileList';
import { PartyName } from '@/components/PartyName';
import { formatDate, formatDateTime, formatDigits, nameOf, t } from '@/lib/i18n';
import { eventLabels, labelOf } from '@/lib/labels';
import { useAuth } from '@/lib/useAuth';
import type { Entry, FeeMonth } from '@/types';

import type { Draft, EntryChoices } from './Form';

export type Reference = { id: number; code: string };
export type ReversalRequest = {
    id: number;
    reason: string;
    status: 'waiting' | 'approved' | 'refused';
    by: string | null;
    at: string;
    decided_by: string | null;
    decided_at: string | null;
    note: string | null;
    is_mine: boolean;
};
/** What TransactionController::details() sends. */
export type EntryDetails = {
    entry: Entry & {
        return_reason: string | null;
        cancel_reason: string | null;
        approved_by: string | null;
        twin: Entry | null;
        reverses: Reference | null;
        reversal: Reference | null;
        has_receipt: boolean;
        is_historical: boolean;
        months: FeeMonth[];
        over_budget: boolean;
    };
    files: FileInfo[] | null;
    requests: ReversalRequest[];
    form: EntryChoices | null;
    draft: Draft | null;
    may_approve: boolean;
    reversal_overdraws: boolean;
    history: { id: number; event: string; at: string; by: string | null; reason: string | null }[];
};
/** All that was written about an entry. Its page and the panel for approval show the same. */
export function EntryFacts({ entry }: { entry: EntryDetails['entry'] }) {
    const { can } = useAuth();
    const isIncome = entry.type === 'income';

    return (
        <Facts
            short
            facts={[
                [t('Date'), formatDate(entry.date)],
                ...(entry.document
                    ? [
                          [isIncome ? t('Receipt number') : t('Voucher number'), formatDigits(entry.document)] as [
                              string,
                              string,
                          ],
                      ]
                    : []),
                ...(entry.category
                    ? ([
                          [t('Category'), nameOf(entry.category)],
                          [isIncome ? t('Received from') : t('Paid to'), <PartyName key="party" party={entry.party} />],
                          [t('Payment method'), entry.method && nameOf(entry.method)],
                      ] as [string, string][])
                    : []),
                ...(entry.months.length > 0
                    ? ([[t('Months'), <FeeMonths key="months" months={entry.months} />]] as [string, ReactNode][])
                    : []),
                [t('Account'), nameOf(entry.account)],
                ...(entry.twin
                    ? ([
                          [
                              entry.twin.type === 'transfer_in' ? t('To account') : t('From account'),
                              nameOf(entry.twin.account),
                          ],
                      ] as [string, string][])
                    : []),
                [t('Fund'), nameOf(entry.fund)],
                ...(entry.activity
                    ? ([
                          [
                              t('Activity'),
                              can('activities.view') ? (
                                  <Anchor key="activity" component={Link} href={`/activities/${entry.activity.id}`}>
                                      {entry.activity.name}
                                  </Anchor>
                              ) : (
                                  entry.activity.name
                              ),
                          ],
                      ] as [string, ReactNode][])
                    : []),
                [t('bKash, cheque or bill number'), entry.reference_no],
                [t('Description'), entry.description],
                ...(entry.is_historical
                    ? [
                          [
                              t('From old records'),
                              t('Written in the old books, so it has no receipt or voucher number.'),
                          ] as [string, string],
                      ]
                    : []),
                ...(entry.approved_by ? [[t('Approved by'), entry.approved_by] as [string, string]] : []),
            ]}
        />
    );
}

/** What happened to an entry, the newest first. */
export function EntryHistory({ history }: { history: EntryDetails['history'] }) {
    return (
        <Timeline bulletSize={14} lineWidth={2} active={0}>
            {history.map((line) => (
                <Timeline.Item key={line.id} title={labelOf(eventLabels, line.event)}>
                    <Text size="sm" c="dimmed">
                        {[formatDateTime(line.at), line.by].filter(Boolean).join(' · ')}
                    </Text>
                    {line.reason && <Text size="sm">{line.reason}</Text>}
                </Timeline.Item>
            ))}
        </Timeline>
    );
}
