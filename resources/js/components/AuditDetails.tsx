import { Link } from '@inertiajs/react';
import { Button, Stack, Table, Text } from '@mantine/core';

import { formatDateTime, t, type Text as Label } from '@/lib/i18n';
import { fieldLabels, labelOf, showValue } from '@/lib/labels';

type Values = Record<string, unknown> | null;
export type Log = {
    id: number;
    at: string;
    user: string | null;
    event: string;
    module: string;
    subject: string | null;
    old: Values;
    new: Values;
    reason: string | null;
    ip: string | null;
    /** The time they signed in, and on what. Lines from before this was recorded have none. */
    sign_in: number | null;
    device: string | null;
};
export const eventColors: Record<string, string> = { created: 'green', deleted: 'red', sign_in_failed: 'red' };

/** Settings are logged under their key rather than a name. */
const settingLabels: Record<string, Label> = {
    organization: 'Foundation details',
    teams: 'Teams',
    books: 'Finished months',
    fees: 'Fee rates',
};
export const subjectOf = (log: Log) =>
    log.module === 'settings' ? labelOf(settingLabels, log.subject ?? '') : (log.subject ?? '–');

/** All that one line of the audit log says. */
export function AuditDetails({ log, linked = true }: { log: Log; linked?: boolean }) {
    const fields = [...new Set([...Object.keys(log.old ?? {}), ...Object.keys(log.new ?? {})])];

    return (
        <Stack>
            <Text>
                {subjectOf(log)} · {log.user ?? t('System')} · {formatDateTime(log.at)}
                {log.ip && ` · ${log.ip}`}
            </Text>
            {log.device && <Text c="dimmed">{log.device}</Text>}
            {linked && log.sign_in !== null && (
                <Button component={Link} href={`/sign-ins/${log.sign_in}`} variant="light" w="fit-content">
                    {t('What else they did then')}
                </Button>
            )}
            {log.reason && <Text>{t('Reason: :reason', { reason: log.reason })}</Text>}
            {fields.length > 0 && (
                <Table withTableBorder>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>{t('Field')}</Table.Th>
                            <Table.Th>{t('Before')}</Table.Th>
                            <Table.Th>{t('After')}</Table.Th>
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {fields.map((field) => (
                            <Table.Tr key={field}>
                                <Table.Td>{labelOf(fieldLabels, field)}</Table.Td>
                                <Table.Td>{showValue(log.old?.[field], field)}</Table.Td>
                                <Table.Td>{showValue(log.new?.[field], field)}</Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            )}
        </Stack>
    );
}
