import {
    IconArrowBackUp,
    IconBan,
    IconCalendarExclamation,
    IconCircleCheck,
    IconClockExclamation,
    IconEraser,
    IconReceipt,
    IconUserCheck,
    IconUserPlus,
    IconUserX,
    type Icon,
} from '@tabler/icons-react';

import { partyText } from '@/components/PartyName';
import type { Notice } from '@/types';

import { formatDate, formatMoney, formatNumber, nameOf, t, type Text } from './i18n';

type Look = [icon: Icon, color: string, text: Text];

/** The kinds of App\Services\Notices. Orange waits for the reader, green is good news, red and grey are not. */
const looks: Record<string, Look> = {
    'expense.approve': [IconClockExclamation, 'orange', ':name sent an expense for approval.'],
    'expense.approved': [IconCircleCheck, 'green', ':name approved an expense of yours.'],
    'expense.post': [IconReceipt, 'orange', 'An expense was approved and can be posted now.'],
    'expense.returned': [IconArrowBackUp, 'red', ':name returned an expense of yours.'],
    'income.post': [IconReceipt, 'orange', ':name wrote income that still has to be posted.'],
    'entry.posted': [IconCircleCheck, 'green', ':name posted an entry of yours.'],
    'entry.cancelled': [IconBan, 'red', ':name cancelled an entry of yours.'],
    'entry.reversed': [IconEraser, 'red', ':name reversed an entry of yours.'],
    'reversal.approve': [IconEraser, 'orange', ':name asks to reverse an entry.'],
    'reversal.approved': [IconCircleCheck, 'green', ':name approved the reversal you asked for.'],
    'reversal.refused': [IconBan, 'red', ':name refused the reversal you asked for.'],
    'member.approve': [IconUserPlus, 'orange', ':name added a new member, who waits for approval.'],
    'member.approved': [IconUserCheck, 'green', ':name approved a member you added.'],
    'member.rejected': [IconUserX, 'red', ':name rejected a member you added.'],
    'members.approve': [IconUserPlus, 'orange', ':name imported members. Waiting for approval: :count'],
    'remind.expenses': [IconClockExclamation, 'orange', 'Expenses waiting for you since before today: :count'],
    'remind.reversals': [IconEraser, 'orange', 'Reversals waiting for you since before today: :count'],
    'remind.members': [IconUserPlus, 'orange', 'New members waiting since before today: :count'],
    'remind.meetings': [IconCalendarExclamation, 'orange', 'Missed two meetings in a row: :count'],
    'remind.fees': [IconCalendarExclamation, 'orange', 'Members with unpaid monthly fees: :count'],
};

type Told = { icon: Icon; color: string; text: string; lines: string[]; people: string[] };

/** A notice in the language of the reader. */
export function tell({ kind, actor, entry, member, reason, waits }: Notice): Told {
    const [icon, color, text] = looks[kind] ?? [IconCircleCheck, 'gray', 'This has been dealt with.'];
    const isReminder = kind.startsWith('remind.');
    const people = (waits?.people ?? []).map((person) =>
        [nameOf(person), person.amount && formatMoney(person.amount)].filter(Boolean).join(' · '),
    );
    const more = (waits?.count ?? 0) - people.length;

    if (isReminder && !waits?.count) {
        return { icon: IconCircleCheck, color: 'gray', text: t('This has been dealt with.'), lines: [], people: [] };
    }

    const lines = [
        entry &&
            [formatMoney(entry.amount), entry.category && nameOf(entry.category), partyText(entry.party)]
                .filter(Boolean)
                .join(' · '),
        entry && `${formatDate(entry.date)} · ${entry.code}`,
        member && nameOf(member),
        reason && t('Reason: :reason', { reason }),
        waits?.total && `${t('Total')}: ${formatMoney(waits.total)}`,
        !entry && !member && !waits && t('You can no longer see the details.'),
    ].filter((line): line is string => Boolean(line));

    return {
        icon,
        color,
        text: t(text, { name: actor ?? t('Someone'), count: formatNumber(waits?.count ?? 0) }),
        lines,
        people:
            people.length > 0 && more > 0 ? [...people, t('and :count more', { count: formatNumber(more) })] : people,
    };
}
