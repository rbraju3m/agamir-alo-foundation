import { Link } from '@inertiajs/react';
import { Anchor, Badge, Group, Table, Text } from '@mantine/core';

import { formatDate, formatDigits, formatMoney, nameOf, t } from '@/lib/i18n';
import { entryTypeLabels, labelOf, stageLabels } from '@/lib/labels';
import type { Entry } from '@/types';

import { PartyName } from './PartyName';
import { PhoneTable } from './PhoneTable';
import { StatusBadge } from './StatusBadge';

type Props = {
    entries: (Entry & { balance?: string })[];
    /** Columns that would say the same in every row. */
    hide?: ('party' | 'account' | 'stage')[];
    /** The balance after each entry, for a statement. */
    withBalance?: boolean;
};

/** Money that came in is green with a plus, money that went out has a minus. */
export function Effect({ entry }: { entry: Entry }) {
    const out = entry.effect.startsWith('-');
    const counts = entry.stage === 'posted' || entry.stage === 'reversed';

    return (
        <Text span inherit fw={600} c={!counts ? 'dimmed' : out ? undefined : 'green'} style={{ whiteSpace: 'nowrap' }}>
            {out ? '' : '+'}
            {formatMoney(entry.effect)}
        </Text>
    );
}

export function EntryTable({ entries, hide = [], withBalance = false }: Props) {
    const shows = (column: 'party' | 'account' | 'stage') => !hide.includes(column);

    return (
        <PhoneTable minWidth={760}>
            <Table highlightOnHover>
                <Table.Thead>
                    <Table.Tr>
                        <Table.Th>{t('Date')}</Table.Th>
                        <Table.Th>{t('What for')}</Table.Th>
                        {shows('party') && <Table.Th>{t('From or to')}</Table.Th>}
                        {shows('account') && <Table.Th>{t('Account')}</Table.Th>}
                        {shows('stage') && <Table.Th>{t('Status')}</Table.Th>}
                        <Table.Th ta="right">{t('Amount')}</Table.Th>
                        {withBalance && <Table.Th ta="right">{t('Balance')}</Table.Th>}
                    </Table.Tr>
                </Table.Thead>
                <Table.Tbody>
                    {entries.map((entry) => (
                        <Table.Tr key={entry.id}>
                            <Table.Td style={{ whiteSpace: 'nowrap' }}>{formatDate(entry.date)}</Table.Td>
                            <Table.Td>
                                <Group gap={6}>
                                    <Anchor component={Link} href={`/transactions/${entry.id}`} fw={600} c="inherit">
                                        {entry.category ? nameOf(entry.category) : labelOf(entryTypeLabels, entry.type)}
                                    </Anchor>
                                    {entry.is_reversal && <Badge color="gray">{t('Correction')}</Badge>}
                                </Group>
                                <Text size="sm" c="dimmed">
                                    {formatDigits(entry.document ?? entry.code)}
                                    {entry.reference_no && ` · ${entry.reference_no}`}
                                </Text>
                            </Table.Td>
                            {shows('party') && (
                                <Table.Td>
                                    <PartyName party={entry.party} />
                                </Table.Td>
                            )}
                            {shows('account') && <Table.Td>{nameOf(entry.account)}</Table.Td>}
                            {shows('stage') && (
                                <Table.Td>
                                    <StatusBadge status={entry.stage} labels={stageLabels} />
                                </Table.Td>
                            )}
                            <Table.Td ta="right">
                                <Effect entry={entry} />
                            </Table.Td>
                            {withBalance && (
                                <Table.Td ta="right" style={{ whiteSpace: 'nowrap' }}>
                                    {formatMoney(entry.balance ?? '0.00')}
                                </Table.Td>
                            )}
                        </Table.Tr>
                    ))}
                </Table.Tbody>
            </Table>
        </PhoneTable>
    );
}
