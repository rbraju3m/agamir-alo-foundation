import { Link } from '@inertiajs/react';
import { Anchor, Button, Paper, Table } from '@mantine/core';
import { IconPlus } from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { EmptyState } from '@/components/EmptyState';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { formatPeriod, formatNumber, nameOf, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';

import { CommitteeForm, type Committee } from './CommitteeForm';

export default function Committees({ committees }: { committees: (Committee & { people: number })[] }) {
    const { can } = useAuth();
    const [adding, setAdding] = useState(false);

    return (
        <>
            <PageHeader title={t('Committees')} section={t('Organization')}>
                {can('committees.manage') && (
                    <Button leftSection={<IconPlus size={18} aria-hidden />} onClick={() => setAdding(true)}>
                        {t('Add committee')}
                    </Button>
                )}
            </PageHeader>
            <Paper>
                {committees.length === 0 ? (
                    <EmptyState text={t('There are no committees yet.')} />
                ) : (
                    <PhoneTable minWidth={680}>
                        <Table highlightOnHover>
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>{t('Name')}</Table.Th>
                                    <Table.Th>{t('Type')}</Table.Th>
                                    <Table.Th>{t('Period')}</Table.Th>
                                    <Table.Th>{t('People')}</Table.Th>
                                    <Table.Th>{t('Status')}</Table.Th>
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {committees.map((committee) => (
                                    <Table.Tr key={committee.id}>
                                        <Table.Td>
                                            <Anchor
                                                component={Link}
                                                href={`/committees/${committee.id}`}
                                                fw={600}
                                                c="inherit"
                                            >
                                                {nameOf(committee)}
                                            </Anchor>
                                        </Table.Td>
                                        <Table.Td>
                                            {committee.type === 'executive'
                                                ? t('Executive committee')
                                                : t('Sub-committee')}
                                        </Table.Td>
                                        <Table.Td>{formatPeriod(committee.starts_on, committee.ends_on)}</Table.Td>
                                        <Table.Td>{formatNumber(committee.people)}</Table.Td>
                                        <Table.Td>
                                            <StatusBadge status={committee.status} />
                                        </Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </PhoneTable>
                )}
            </Paper>
            {adding && <CommitteeForm committee={null} onClose={() => setAdding(false)} />}
        </>
    );
}
