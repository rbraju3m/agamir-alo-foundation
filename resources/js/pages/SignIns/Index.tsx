import { Link, router } from '@inertiajs/react';
import { Anchor, Group, Paper, Select, Table, Text } from '@mantine/core';
import { DateInput } from '@mantine/dates';

import { EmptyState } from '@/components/EmptyState';
import { ListFooter } from '@/components/ListFooter';
import { PageHeader } from '@/components/PageHeader';
import { PhoneTable } from '@/components/PhoneTable';
import { deviceOf, SignInState, systemOf, type SignIn } from '@/components/SignInParts';
import { formatDateTime, t } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Filters = { from: string | null; to: string | null; user: string | null };
type Props = { sign_ins: Paginated<SignIn>; filters: Filters; users: { id: number; name: string }[] };

export default function SignIns({ sign_ins, filters, users }: Props) {
    const show = (changes: Partial<Filters>) => {
        const wanted = Object.entries({ ...filters, ...changes }).filter(([, value]) => value !== null);
        router.get('/sign-ins', Object.fromEntries(wanted), { preserveState: true, replace: true });
    };

    return (
        <>
            <PageHeader title={t('Sign-ins and activity')} section={t('Administration')} />
            <Paper>
                <Group p="md" align="flex-end" className="filters">
                    <Select
                        label={t('User')}
                        placeholder={t('All')}
                        clearable
                        searchable
                        data={users.map((user) => ({ value: String(user.id), label: user.name }))}
                        value={filters.user === null ? null : String(filters.user)}
                        onChange={(user) => show({ user })}
                    />
                    <DateInput
                        label={t('From')}
                        valueFormat="DD/MM/YYYY"
                        clearable
                        w={150}
                        value={filters.from}
                        onChange={(from) => show({ from })}
                    />
                    <DateInput
                        label={t('To')}
                        valueFormat="DD/MM/YYYY"
                        clearable
                        w={150}
                        value={filters.to}
                        onChange={(to) => show({ to })}
                    />
                </Group>
                {sign_ins.data.length === 0 ? (
                    <EmptyState text={t('Nobody signed in in this time.')} />
                ) : (
                    <PhoneTable minWidth={820}>
                        <Table highlightOnHover>
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>{t('User')}</Table.Th>
                                    <Table.Th>{t('Device')}</Table.Th>
                                    <Table.Th>{t('IP address')}</Table.Th>
                                    <Table.Th>{t('Signed in at')}</Table.Th>
                                    <Table.Th>{t('Last seen')}</Table.Th>
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {sign_ins.data.map((one) => {
                                    const device = deviceOf(one);

                                    return (
                                        <Table.Tr key={one.id}>
                                            <Table.Td>
                                                <Anchor
                                                    component={Link}
                                                    href={`/sign-ins/${one.id}`}
                                                    c="inherit"
                                                    fw={600}
                                                >
                                                    {one.user ?? '–'}
                                                </Anchor>
                                            </Table.Td>
                                            <Table.Td>
                                                <Group gap="xs" wrap="nowrap">
                                                    <device.icon size={22} style={{ flex: 'none' }} aria-hidden />
                                                    <div>
                                                        {device.name}
                                                        <Text size="sm" c="dimmed">
                                                            {systemOf(one)}
                                                        </Text>
                                                    </div>
                                                </Group>
                                            </Table.Td>
                                            <Table.Td>{one.ip ?? '–'}</Table.Td>
                                            <Table.Td>{formatDateTime(one.at)}</Table.Td>
                                            <Table.Td>
                                                <div>
                                                    {formatDateTime(one.last_seen_at)}
                                                    <br />
                                                    <SignInState state={one.state} />
                                                </div>
                                            </Table.Td>
                                        </Table.Tr>
                                    );
                                })}
                            </Table.Tbody>
                        </Table>
                    </PhoneTable>
                )}
                <ListFooter list={sign_ins} />
            </Paper>
        </>
    );
}
