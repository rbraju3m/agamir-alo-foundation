import { router } from '@inertiajs/react';
import { Badge, Button, Group, Modal, Paper, Select, Stack, Table, Text } from '@mantine/core';
import { DateInput } from '@mantine/dates';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { EmptyState } from '@/components/EmptyState';
import { ListFooter } from '@/components/ListFooter';
import { PageHeader } from '@/components/PageHeader';
import { formatDateTime, t, type Text as Label } from '@/lib/i18n';
import { eventLabels, fieldLabels, labelOf, moduleLabels, showValue } from '@/lib/labels';
import type { Paginated } from '@/types';

type Values = Record<string, unknown> | null;
type Log = {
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
};
type Filters = { from: string | null; to: string | null; module: string | null; user: string | null };
type Props = { logs: Paginated<Log>; filters: Filters; modules: string[]; users: { id: number; name: string }[] };

const colors: Record<string, string> = { created: 'green', deleted: 'red', sign_in_failed: 'red' };

/** Settings are logged under their key rather than a name. */
const settingLabels: Record<string, Label> = {
    organization: 'Foundation details',
    teams: 'Teams',
    books: 'Finished months',
    fees: 'Fee rates',
};
const subjectOf = (log: Log) =>
    log.module === 'settings' ? labelOf(settingLabels, log.subject ?? '') : (log.subject ?? '–');

export default function AuditLog({ logs, filters, modules, users }: Props) {
    const [open, setOpen] = useState<Log | null>(null);
    const show = (changes: Partial<Filters>) => {
        const wanted = Object.entries({ ...filters, ...changes }).filter(([, value]) => value !== null);
        router.get('/audit-log', Object.fromEntries(wanted), { preserveState: true, replace: true });
    };

    return (
        <>
            <PageHeader title={t('Audit log')} section={t('Administration')} />
            <Paper>
                <Group p="md" align="flex-end" className="filters">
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
                    <Select
                        label={t('Part of the system')}
                        placeholder={t('All')}
                        clearable
                        data={modules.map((module) => ({ value: module, label: labelOf(moduleLabels, module) }))}
                        value={filters.module}
                        onChange={(module) => show({ module })}
                    />
                    <Select
                        label={t('User')}
                        placeholder={t('All')}
                        clearable
                        searchable
                        data={users.map((user) => ({ value: String(user.id), label: user.name }))}
                        value={filters.user === null ? null : String(filters.user)}
                        onChange={(user) => show({ user })}
                    />
                </Group>
                {logs.data.length === 0 ? (
                    <EmptyState text={t('Nothing was recorded for this choice.')} />
                ) : (
                    <PhoneTable minWidth={760}>
                        <Table highlightOnHover>
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>{t('Time')}</Table.Th>
                                    <Table.Th>{t('User')}</Table.Th>
                                    <Table.Th>{t('What happened')}</Table.Th>
                                    <Table.Th>{t('Record')}</Table.Th>
                                    <Table.Th />
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {logs.data.map((log) => (
                                    <Table.Tr key={log.id}>
                                        <Table.Td>{formatDateTime(log.at)}</Table.Td>
                                        <Table.Td>{log.user ?? t('System')}</Table.Td>
                                        <Table.Td>
                                            <Badge color={colors[log.event] ?? 'blue'}>
                                                {labelOf(eventLabels, log.event)}
                                            </Badge>
                                        </Table.Td>
                                        <Table.Td>
                                            {subjectOf(log)}
                                            <Text size="sm" c="dimmed">
                                                {labelOf(moduleLabels, log.module)}
                                            </Text>
                                        </Table.Td>
                                        <Table.Td ta="right">
                                            <Button
                                                variant="subtle"
                                                size="compact-sm"
                                                aria-label={`${t('Details')}: ${labelOf(eventLabels, log.event)}, ${subjectOf(log)}`}
                                                onClick={() => setOpen(log)}
                                            >
                                                {t('Details')}
                                            </Button>
                                        </Table.Td>
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                        </Table>
                    </PhoneTable>
                )}
                <ListFooter list={logs} />
            </Paper>
            <Modal
                opened={open !== null}
                onClose={() => setOpen(null)}
                title={open ? labelOf(eventLabels, open.event) : ''}
                size="lg"
            >
                {open && <Details log={open} />}
            </Modal>
        </>
    );
}

function Details({ log }: { log: Log }) {
    const fields = [...new Set([...Object.keys(log.old ?? {}), ...Object.keys(log.new ?? {})])];

    return (
        <Stack>
            <Text>
                {subjectOf(log)} · {log.user ?? t('System')} · {formatDateTime(log.at)}
                {log.ip && ` · ${log.ip}`}
            </Text>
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
