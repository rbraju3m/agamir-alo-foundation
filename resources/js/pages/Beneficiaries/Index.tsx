import { Link, router } from '@inertiajs/react';
import { Anchor, Button, Group, Paper, Table, TextInput } from '@mantine/core';
import { useDebouncedCallback } from '@mantine/hooks';
import { IconPlus, IconSearch } from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { EmptyState } from '@/components/EmptyState';
import { ListFooter } from '@/components/ListFooter';
import { PageHeader } from '@/components/PageHeader';
import { formatDigits, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { Paginated } from '@/types';

import { PersonForm, type Person } from './PersonForm';

type Props = { people: Paginated<Pick<Person, 'id' | 'name' | 'mobile' | 'address'>>; search: string };

export default function Beneficiaries({ people, search }: Props) {
    const { can } = useAuth();
    const [adding, setAdding] = useState(false);
    const [typed, setTyped] = useState(search);
    const searchSoon = useDebouncedCallback(
        (value: string) =>
            router.get('/beneficiaries', value ? { search: value } : {}, { preserveState: true, replace: true }),
        300,
    );

    return (
        <>
            <PageHeader title={t('People we help')} section={t('Accounts and finance')}>
                {can('beneficiaries.manage') && (
                    <Button leftSection={<IconPlus size={18} aria-hidden />} onClick={() => setAdding(true)}>
                        {t('Add person')}
                    </Button>
                )}
            </PageHeader>
            <Paper>
                <Group p="md">
                    <TextInput
                        aria-label={t('Search')}
                        placeholder={t('Type a name or mobile')}
                        leftSection={<IconSearch size={18} aria-hidden />}
                        w={{ base: '100%', xs: 320 }}
                        value={typed}
                        onChange={(event) => {
                            setTyped(event.currentTarget.value);
                            searchSoon(event.currentTarget.value);
                        }}
                    />
                </Group>
                {people.data.length === 0 ? (
                    <EmptyState text={t('Nobody was found.')} />
                ) : (
                    <PhoneTable minWidth={560}>
                        <Table highlightOnHover>
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>{t('Name')}</Table.Th>
                                    <Table.Th>{t('Mobile number')}</Table.Th>
                                    <Table.Th>{t('Address')}</Table.Th>
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {people.data.map((person) => (
                                    <Table.Tr key={person.id}>
                                        <Table.Td>
                                            <Anchor
                                                component={Link}
                                                href={`/beneficiaries/${person.id}`}
                                                fw={600}
                                                c="inherit"
                                            >
                                                {person.name}
                                            </Anchor>
                                        </Table.Td>
                                        <Table.Td>{person.mobile ? formatDigits(person.mobile) : '–'}</Table.Td>
                                        <Table.Td>{person.address ?? '–'}</Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </PhoneTable>
                )}
                <ListFooter list={people} />
            </Paper>
            {adding && <PersonForm person={null} onClose={() => setAdding(false)} />}
        </>
    );
}
