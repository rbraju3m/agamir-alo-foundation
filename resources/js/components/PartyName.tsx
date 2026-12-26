import { Link } from '@inertiajs/react';
import { Anchor, Text } from '@mantine/core';

import { nameOf, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { Entry } from '@/types';

/** The same as PartyName, only as words. */
export const partyText = (party: Entry['party']): string =>
    party === null ? '' : party.kind === 'hidden' ? t('A person who received help') : nameOf(party);

/** Who paid or received. */
export function PartyName({ party }: { party: Entry['party'] }) {
    const { can } = useAuth();

    if (party === null) {
        return <>–</>;
    }

    if (party.kind === 'hidden') {
        return (
            <Text span inherit c="dimmed" fs="italic">
                {t('A person who received help')}
            </Text>
        );
    }

    const href =
        party.kind === 'member' && can('members.view')
            ? `/members/${party.id}`
            : party.kind === 'beneficiary'
              ? `/beneficiaries/${party.id}`
              : null;

    return href ? (
        <Anchor component={Link} href={href} c="inherit" inherit>
            {nameOf(party)}
        </Anchor>
    ) : (
        <>{nameOf(party)}</>
    );
}
