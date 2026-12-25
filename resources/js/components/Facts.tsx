import { Table } from '@mantine/core';
import type { ReactNode } from 'react';

/** What is known about one record. An empty value shows as a dash. */
export function Facts({ facts }: { facts: [label: string, value: ReactNode][] }) {
    return (
        <Table withRowBorders={false} verticalSpacing={6} horizontalSpacing={0}>
            <Table.Tbody>
                {facts.map(([label, value]) => (
                    <Table.Tr key={label}>
                        <Table.Th w="40%" fw={400} c="dimmed" pr="md" style={{ verticalAlign: 'top' }}>
                            {label}
                        </Table.Th>
                        <Table.Td style={{ whiteSpace: 'pre-line' }}>{value || '–'}</Table.Td>
                    </Table.Tr>
                ))}
            </Table.Tbody>
        </Table>
    );
}
