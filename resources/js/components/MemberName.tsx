import { Link } from '@inertiajs/react';
import { Anchor, Avatar, Group, Text } from '@mantine/core';

import { formatDigits, nameOf } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary } from '@/types';

import { StatusBadge } from './StatusBadge';

/** A member in a list, with their place in it when `serial` is given. `warn` points out someone who is not active but still holds a place. */
export function MemberName({
    member,
    serial,
    warn = false,
}: {
    member: MemberSummary;
    serial?: number;
    warn?: boolean;
}) {
    const { can } = useAuth();
    const name = nameOf(member);

    return (
        <Group gap="sm" wrap="nowrap">
            {serial !== undefined && (
                <Text c="dimmed" miw="1.6em">
                    {formatDigits(String(serial))}.
                </Text>
            )}
            <Avatar src={member.photo} name={name} color="initials" radius="xl" alt="" />
            <div>
                {can('members.view') ? (
                    <Anchor component={Link} href={`/members/${member.id}`} fw={600} c="inherit">
                        {name}
                    </Anchor>
                ) : (
                    <Text fw={600}>{name}</Text>
                )}
                {warn && member.status !== 'active' && <StatusBadge status={member.status} />}
            </div>
        </Group>
    );
}
