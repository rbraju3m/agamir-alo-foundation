import { Link, router } from '@inertiajs/react';
import { Avatar, Badge, Button, Group, Menu, Paper, SegmentedControl, Table, Text, TextInput } from '@mantine/core';
import { useDebouncedCallback } from '@mantine/hooks';
import { IconHistory, IconPencil, IconPlus, IconSearch, IconUserCheck, IconUserOff } from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { ConfirmModal } from '@/components/ConfirmModal';
import { EmptyState } from '@/components/EmptyState';
import { ListFooter } from '@/components/ListFooter';
import { PageHeader } from '@/components/PageHeader';
import { formatDigits, nameOf, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { Paginated } from '@/types';

import { UserForm, type RoleChoice, type User } from './UserForm';
import { RowButton, RowMenu } from '@/components/RowButton';

type Props = { users: Paginated<User>; filters: { search: string; status: string }; roles: RoleChoice[] };

export default function Users({ users, filters, roles }: Props) {
    const { user: viewer, can } = useAuth();
    const [editing, setEditing] = useState<User | 'new' | null>(null);
    const [leaving, setLeaving] = useState<User | null>(null);
    const [search, setSearch] = useState(filters.search);
    const show = (changes: Partial<Props['filters']>) => {
        const wanted = Object.entries({ ...filters, search, ...changes }).filter(([, value]) => value !== '');
        router.get('/users', Object.fromEntries(wanted), { preserveState: true, replace: true });
    };
    /** Nobody can switch off themselves or the owner. */
    const mayStop = (user: User) => can('users.manage') && user.may_manage && user.id !== viewer?.id && !user.is_owner;
    const searchSoon = useDebouncedCallback((value: string) => show({ search: value }), 300);

    return (
        <>
            <PageHeader title={t('Users')} section={t('Administration')}>
                {can('users.manage') && (
                    <Button leftSection={<IconPlus size={18} aria-hidden />} onClick={() => setEditing('new')}>
                        {t('Add user')}
                    </Button>
                )}
            </PageHeader>
            <Paper>
                <Group p="md" justify="space-between">
                    <TextInput
                        aria-label={t('Search')}
                        placeholder={t('Search by name, email or mobile')}
                        leftSection={<IconSearch size={18} aria-hidden />}
                        w={{ base: '100%', xs: 320 }}
                        value={search}
                        onChange={(event) => {
                            setSearch(event.currentTarget.value);
                            searchSoon(event.currentTarget.value);
                        }}
                    />
                    <SegmentedControl
                        aria-label={t('Status')}
                        value={filters.status}
                        onChange={(status) => show({ status })}
                        data={[
                            { value: '', label: t('All') },
                            { value: 'active', label: t('Active') },
                            { value: 'inactive', label: t('Inactive') },
                        ]}
                    />
                </Group>
                {users.data.length === 0 ? (
                    <EmptyState text={t('No users were found.')} />
                ) : (
                    <PhoneTable minWidth={720}>
                        <Table highlightOnHover>
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>{t('Name')}</Table.Th>
                                    <Table.Th>{t('Contact')}</Table.Th>
                                    <Table.Th>{t('Roles')}</Table.Th>
                                    <Table.Th>{t('Status')}</Table.Th>
                                    <Table.Th />
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {users.data.map((user) => (
                                    <Table.Tr key={user.id}>
                                        <Table.Td fw={600}>
                                            <Group gap="sm" wrap="nowrap">
                                                <Avatar
                                                    src={user.photo}
                                                    name={user.name}
                                                    color="initials"
                                                    radius="xl"
                                                    alt=""
                                                />
                                                <div>
                                                    <Group gap={6}>
                                                        {user.name}
                                                        {user.is_owner && (
                                                            <Badge color="gold">{t('Software owner')}</Badge>
                                                        )}
                                                    </Group>
                                                    {user.member && (
                                                        <Text size="sm" c="dimmed">
                                                            {t('Member')}
                                                        </Text>
                                                    )}
                                                </div>
                                            </Group>
                                        </Table.Td>
                                        <Table.Td>
                                            {user.mobile && <Text size="sm">{formatDigits(user.mobile)}</Text>}
                                            {user.email && (
                                                <Text size="sm" c="dimmed">
                                                    {user.email}
                                                </Text>
                                            )}
                                        </Table.Td>
                                        <Table.Td>
                                            <Group gap={6}>
                                                {user.roles.length === 0
                                                    ? '–'
                                                    : user.roles.map((role) => (
                                                          <Badge key={role.id}>{nameOf(role)}</Badge>
                                                      ))}
                                            </Group>
                                        </Table.Td>
                                        <Table.Td>
                                            <Badge color={user.is_active ? 'green' : 'gray.5'} variant="dot">
                                                {user.is_active ? t('Active') : t('Inactive')}
                                            </Badge>
                                        </Table.Td>
                                        <Table.Td>
                                            <Group gap={4} justify="flex-end" wrap="nowrap">
                                                {can('users.manage') && user.may_manage && (
                                                    <RowButton
                                                        label={t('Edit')}
                                                        of={user.name}
                                                        icon={IconPencil}
                                                        onClick={() => setEditing(user)}
                                                    />
                                                )}
                                                {(can('audit.view') || mayStop(user)) && (
                                                    <RowMenu of={user.name}>
                                                        {can('audit.view') && (
                                                            <Menu.Item
                                                                component={Link}
                                                                href={`/sign-ins?user=${user.id}`}
                                                                leftSection={<IconHistory size={18} />}
                                                            >
                                                                {t('Sign-ins and activity')}
                                                            </Menu.Item>
                                                        )}
                                                        {mayStop(user) &&
                                                            (user.is_active ? (
                                                                <Menu.Item
                                                                    color="red"
                                                                    leftSection={<IconUserOff size={18} />}
                                                                    onClick={() => setLeaving(user)}
                                                                >
                                                                    {t('Deactivate')}
                                                                </Menu.Item>
                                                            ) : (
                                                                <Menu.Item
                                                                    leftSection={<IconUserCheck size={18} />}
                                                                    onClick={() =>
                                                                        router.post(
                                                                            `/users/${user.id}/activate`,
                                                                            {},
                                                                            { preserveScroll: true },
                                                                        )
                                                                    }
                                                                >
                                                                    {t('Activate')}
                                                                </Menu.Item>
                                                            ))}
                                                    </RowMenu>
                                                )}
                                            </Group>
                                        </Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </PhoneTable>
                )}
                <ListFooter list={users} />
            </Paper>
            {editing && (
                <UserForm user={editing === 'new' ? null : editing} roles={roles} onDone={() => setEditing(null)} />
            )}
            <ConfirmModal
                title={t('Deactivate user')}
                text={t(':name will be signed out and cannot sign in again until activated. Their records stay.', {
                    name: leaving?.name ?? '',
                })}
                button={t('Deactivate')}
                action={leaving && { method: 'post', url: `/users/${leaving.id}/deactivate` }}
                onClose={() => setLeaving(null)}
            />
        </>
    );
}
