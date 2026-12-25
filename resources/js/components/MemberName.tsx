import { Link } from '@inertiajs/react';
import { Anchor, Avatar, Group, Text } from '@mantine/core';

import { formatDigits, nameOf, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary } from '@/types';

import { StatusBadge } from './StatusBadge';

/** A member in a list. `warn` points out someone who is not active but still holds a place. */
export function MemberName({ member, warn = false }: { member: MemberSummary; warn?: boolean }) {
    const { can } = useAuth();
    const name = nameOf(member);

    return (
        <Group gap="sm" wrap="nowrap">
            <Avatar src={member.photo} name={name} color="initials" radius="xl" alt="" />
            <div>
                {can('members.view') ? (
                    <Anchor component={Link} href={`/members/${member.id}`} fw={600} c="inherit">
                        {name}
                    </Anchor>
                ) : (
                    <Text fw={600}>{name}</Text>
                )}
                <Group gap={6}>
                    <Text size="sm" c="dimmed">
                        {t('No. :number', { number: formatDigits(String(member.member_no)) })}
                    </Text>
                    {warn && member.status !== 'active' && <StatusBadge status={member.status} />}
                </Group>
            </div>
        </Group>
    );
}
