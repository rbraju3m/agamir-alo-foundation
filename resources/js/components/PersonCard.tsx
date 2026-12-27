import { Link } from '@inertiajs/react';
import { Anchor, Avatar, Group, Paper, Text } from '@mantine/core';
import type { ReactNode } from 'react';

import { formatDigits, nameOf } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary } from '@/types';

import classes from './PersonCard.module.css';
import { StatusBadge } from './StatusBadge';

type Props = {
    member: MemberSummary;
    /** The place in the list. */
    serial?: number;
    /** Under the name. */
    note?: string;
    /** In the corner, such as a menu. */
    corner?: ReactNode;
    /** Always, or only for someone who is not active. */
    status?: 'always' | 'warn';
    children?: ReactNode;
};

/** One person, as a card that opens their page. */
export function PersonCard({ member, serial, note, corner, status = 'warn', children }: Props) {
    const { can } = useAuth();
    const name = nameOf(member);
    const title = serial === undefined ? name : `${formatDigits(String(serial))}. ${name}`;
    const opens = can('members.view');

    return (
        <Paper p="md" className={opens ? `${classes.card} lift` : classes.card}>
            <Group wrap="nowrap" align="flex-start" gap="md">
                <Avatar src={member.photo} name={name} color="initials" size={56} radius="xl" alt="" />
                <div style={{ flex: 1, minWidth: 0 }}>
                    {opens ? (
                        <Anchor
                            component={Link}
                            href={`/members/${member.id}`}
                            className={classes.name}
                            fw={650}
                            c="inherit"
                            underline="never"
                        >
                            {title}
                        </Anchor>
                    ) : (
                        <Text fw={650}>{title}</Text>
                    )}
                    {note && (
                        <Text size="sm" c="dimmed">
                            {note}
                        </Text>
                    )}
                    {(status === 'always' || member.status !== 'active') && <StatusBadge status={member.status} />}
                </div>
                {corner && <div className={classes.above}>{corner}</div>}
            </Group>
            {children && <div className={classes.above}>{children}</div>}
        </Paper>
    );
}
