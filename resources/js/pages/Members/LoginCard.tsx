import { router } from '@inertiajs/react';
import { Alert, Avatar, Badge, Button, Group, Stack, Text } from '@mantine/core';
import { IconKey, IconPencil } from '@tabler/icons-react';
import { useState } from 'react';

import { Card } from '@/components/Card';
import { ConfirmModal } from '@/components/ConfirmModal';
import type { FoundMember } from '@/components/MemberSelect';
import { formatDigits, nameOf, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';

import { UserForm, type RoleChoice, type User } from '../Users/UserForm';

export type Login = { user: User | null; roles: RoleChoice[] };

/** Makes a member a user of the system, with the roles they need. */
export function LoginCard({ login, member }: { login: Login; member: FoundMember }) {
    const { user: viewer, can } = useAuth();
    const [editing, setEditing] = useState(false);
    const [asking, setAsking] = useState(false);
    const { user, roles } = login;
    const mayManage = can('users.manage') && (user === null || user.may_manage);

    return (
        <Card
            title={t('Login account')}
            action={
                user &&
                mayManage && (
                    <Group gap="xs" className="no-print">
                        {user.id !== viewer?.id && !user.is_owner && (
                            <Button
                                variant="subtle"
                                size="compact-sm"
                                color={user.is_active ? 'red' : undefined}
                                onClick={() =>
                                    user.is_active
                                        ? setAsking(true)
                                        : router.post(`/users/${user.id}/activate`, {}, { preserveScroll: true })
                                }
                            >
                                {user.is_active ? t('Deactivate') : t('Activate')}
                            </Button>
                        )}
                        <Button
                            variant="subtle"
                            size="compact-sm"
                            leftSection={<IconPencil size={16} aria-hidden />}
                            onClick={() => setEditing(true)}
                        >
                            {t('Edit')}
                        </Button>
                    </Group>
                )
            }
        >
            {user ? (
                <Stack gap="sm">
                    <Group gap="sm">
                        <Avatar src={user.photo} name={user.name} color="initials" radius="xl" alt="" />
                        <Text fw={600}>{user.name}</Text>
                        <Badge color={user.is_active ? 'green' : 'gray.5'} variant="dot">
                            {user.is_active ? t('Active') : t('Inactive')}
                        </Badge>
                    </Group>
                    <Text size="sm" c="dimmed">
                        {[user.mobile && formatDigits(user.mobile), user.email].filter(Boolean).join(' · ')}
                    </Text>
                    <Group gap={6}>
                        {user.roles.length === 0 ? (
                            <Text size="sm">{t('No role yet, so this user can only sign in.')}</Text>
                        ) : (
                            user.roles.map((role) => <Badge key={role.id}>{nameOf(role)}</Badge>)
                        )}
                    </Group>
                    {user.is_active && member.status !== 'active' && (
                        <Alert color="orange">{t('This member is not active but can still sign in.')}</Alert>
                    )}
                </Stack>
            ) : (
                <Stack gap="sm" align="flex-start">
                    <Text c="dimmed">{t('This member cannot sign in.')}</Text>
                    {mayManage && (
                        <Button
                            className="no-print"
                            variant="light"
                            leftSection={<IconKey size={18} aria-hidden />}
                            onClick={() => setEditing(true)}
                        >
                            {t('Give a login account')}
                        </Button>
                    )}
                </Stack>
            )}
            {editing && <UserForm user={user} member={member} roles={roles} onDone={() => setEditing(false)} />}
            <ConfirmModal
                title={t('Deactivate user')}
                text={t(':name will be signed out and cannot sign in again until activated. Their records stay.', {
                    name: user?.name ?? '',
                })}
                button={t('Deactivate')}
                action={asking && user ? { method: 'post', url: `/users/${user.id}/deactivate` } : null}
                onClose={() => setAsking(false)}
            />
        </Card>
    );
}
