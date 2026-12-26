import { Button, Table } from '@mantine/core';
import { useState, type ReactNode } from 'react';

import { formatNumber, t } from '@/lib/i18n';

type Props = {
    facts: [label: string, value: ReactNode][];
    /** Leaves out what is empty until someone asks for it. Paper always has all of it. */
    short?: boolean;
};

/** What is known about one record. An empty value shows as a dash. */
export function Facts({ facts, short = false }: Props) {
    const [all, setAll] = useState(!short);
    const empty = facts.filter(([, value]) => !value).length;

    return (
        <>
            <Table withRowBorders={false} verticalSpacing={6} horizontalSpacing={0}>
                <Table.Tbody>
                    {facts.map(([label, value]) => (
                        <Table.Tr key={label} className={all || value ? undefined : 'paper-only'}>
                            <Table.Th w="40%" fw={400} c="dimmed" pr="md" style={{ verticalAlign: 'top' }}>
                                {label}
                            </Table.Th>
                            <Table.Td style={{ whiteSpace: 'pre-line' }}>{value || '–'}</Table.Td>
                        </Table.Tr>
                    ))}
                </Table.Tbody>
            </Table>
            {short && empty > 0 && (
                <Button
                    variant="subtle"
                    size="sm"
                    mt="xs"
                    ml="-xs"
                    px="xs"
                    className="no-print"
                    aria-expanded={all}
                    onClick={() => setAll(!all)}
                >
                    {all ? t('Hide what is empty') : t('Show :count empty lines', { count: formatNumber(empty) })}
                </Button>
            )}
        </>
    );
}
