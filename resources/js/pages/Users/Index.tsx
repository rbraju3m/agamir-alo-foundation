import { Link, router } from '@inertiajs/react';
import {
    ActionIcon,
    Badge,
    Button,
    Group,
    Paper,
    SegmentedControl,
    Table,
    Text,
    TextInput,
    Tooltip,
} from '@mantine/core';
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
                                            <Group gap={6}>
                                                {user.name}
                                                {user.is_owner && <Badge color="gold">{t('Software owner')}</Badge>}
                                            </Group>
                                            {user.member && (
                                                <Text size="sm" c="dimmed">
                                                    {t('Member no. :number', {
                                                        number: formatDigits(String(user.member.member_no)),
                                                    })}
                                                </Text>
                                            )}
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
                                                {can('audit.view') && (
                                                    <Tooltip label={t('Sign-ins and activity')}>
                                                        <ActionIcon
                                                            component={Link}
                                                            href={`/sign-ins?user=${user.id}`}
                                                            variant="subtle"
                                                            aria-label={`${t('Sign-ins and activity')}: ${user.name}`}
                                                        >
                                                            <IconHistory size={18} />
                                                        </ActionIcon>
                                                    </Tooltip>
                                                )}
                                                {can('users.manage') && user.may_manage && (
                                                    <>
                                                        <Tooltip label={t('Edit')}>
                                                            <ActionIcon
                                                                variant="subtle"
                                                                aria-label={`${t('Edit')}: ${user.name}`}
                                                                onClick={() => setEditing(user)}
                                                            >
                                                                <IconPencil size={18} />
                                                            </ActionIcon>
                                                        </Tooltip>
                                                        {user.id !== viewer?.id && !user.is_owner && (
                                                            <Tooltip
                                                                label={user.is_active ? t('Deactivate') : t('Activate')}
                                                            >
                                                                <ActionIcon
                                                                    variant="subtle"
                                                                    color={user.is_active ? 'red' : 'green'}
                                                                    aria-label={`${user.is_active ? t('Deactivate') : t('Activate')}: ${user.name}`}
                                                                    onClick={() =>
                                                                        user.is_active
                                                                            ? setLeaving(user)
                                                                            : router.post(
                                                                                  `/users/${user.id}/activate`,
                                                                                  {},
                                                                                  { preserveScroll: true },
                                                                              )
                                                                    }
                                                                >
                                                                    {user.is_active ? (
                                                                        <IconUserOff size={18} />
                                                                    ) : (
                                                                        <IconUserCheck size={18} />
                                                                    )}
                                                                </ActionIcon>
                                                            </Tooltip>
                                                        )}
                                                    </>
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
