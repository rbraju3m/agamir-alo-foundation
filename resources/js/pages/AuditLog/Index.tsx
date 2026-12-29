import { router } from '@inertiajs/react';
import { Badge, Box, Button, Group, Modal, Paper, Select, Table, Text } from '@mantine/core';
import { DateInput } from '@mantine/dates';
import { useState } from 'react';

import { AuditDetails, eventColors, subjectOf, type Log } from '@/components/AuditDetails';
import { EmptyState } from '@/components/EmptyState';
import { FilterChips } from '@/components/FilterChips';
import { PhoneTable } from '@/components/PhoneTable';
import { ListFooter } from '@/components/ListFooter';
import { PageHeader } from '@/components/PageHeader';
import { formatDate, formatDateTime, t } from '@/lib/i18n';
import { eventLabels, labelOf, moduleLabels } from '@/lib/labels';
import type { Paginated } from '@/types';

type Filters = { from: string | null; to: string | null; module: string | null; user: string | null };
type Props = { logs: Paginated<Log>; filters: Filters; modules: string[]; users: { id: number; name: string }[] };

export default function AuditLog({ logs, filters, modules, users }: Props) {
    const [open, setOpen] = useState<Log | null>(null);
    const show = (changes: Partial<Filters>) => {
        const wanted = Object.entries({ ...filters, ...changes }).filter(([, value]) => value !== null);
        router.get('/audit-log', Object.fromEntries(wanted), { preserveState: true, replace: true });
    };
    const clearAll = () => show({ from: null, to: null, module: null, user: null });
    const chips = (
        [
            ['from', t('From'), filters.from && formatDate(filters.from)],
            ['to', t('To'), filters.to && formatDate(filters.to)],
            ['module', t('Part of the system'), filters.module && labelOf(moduleLabels, filters.module)],
            [
                'user',
                t('User'),
                filters.user && (users.find(({ id }) => String(id) === String(filters.user))?.name ?? '–'),
            ],
        ] as const
    ).flatMap(([name, label, value]) => (value ? [{ label, value, onRemove: () => show({ [name]: null }) }] : []));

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
                {chips.length > 0 && (
                    <Box px="md" pb="md">
                        <FilterChips chips={chips} onClear={clearAll} />
                    </Box>
                )}
                {logs.data.length === 0 ? (
                    <EmptyState
                        text={t('Nothing was recorded for this choice.')}
                        action={
                            chips.length > 0 && (
                                <Button variant="light" onClick={clearAll}>
                                    {t('Clear all filters')}
                                </Button>
                            )
                        }
                    />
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
                                            <Badge color={eventColors[log.event] ?? 'blue'}>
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
                {open && <AuditDetails log={open} />}
            </Modal>
        </>
    );
}
