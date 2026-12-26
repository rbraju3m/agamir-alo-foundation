import { Link, router, usePage } from '@inertiajs/react';
import { Alert, Anchor, Button, Group, Menu, Paper, Select, SimpleGrid, Table, Text } from '@mantine/core';
import { IconDownload, IconPrinter } from '@tabler/icons-react';
import { useState } from 'react';

import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { MemberSelect } from '@/components/MemberSelect';
import { PageHeader } from '@/components/PageHeader';
import {
    formatDate,
    formatDateTime,
    formatDigits,
    formatMoney,
    formatMonth,
    formatNumber,
    nameOf,
    t,
    today,
} from '@/lib/i18n';
import { openRow } from '@/lib/openRow';
import type { MemberSummary } from '@/types';

type Kind = 'text' | 'code' | 'number' | 'money' | 'date' | 'month';
type Cell = string | number | null;
type Filter = { name: string; label: string; value: string } & (
    | { kind: 'date' }
    | { kind: 'choice'; options: { value: string; label: string }[] }
    | { kind: 'member'; member: MemberSummary | null }
);
type Props = {
    group: 'members' | 'activities' | 'fees' | 'finance';
    name: string;
    reports: { name: string; title: string }[];
    filters: Filter[];
    columns: { title: string; kind: Kind }[];
    rows: { cells: Cell[]; href?: string | null; style?: 'heading' | 'total' }[];
    total: Cell[] | null;
    note: string | null;
    has_more: boolean;
    may_export: boolean;
};

const titles = {
    members: t('Member reports'),
    activities: t('Activity reports'),
    fees: t('Fee reports'),
    finance: t('Finance reports'),
};

const show = (value: Cell, kind: Kind): string => {
    if (value === null || value === '') {
        return '';
    }

    switch (kind) {
        case 'money':
            return formatMoney(String(value));
        case 'number':
            return formatNumber(Number(value));
        case 'date':
            return formatDate(String(value));
        case 'month':
            return formatMonth(String(value));
        case 'code':
            return formatDigits(String(value));
        default:
            return String(value);
    }
};

/** First and last day of common periods, for one click. */
const periods = () => {
    const [year, month] = today().split('-').map(Number) as [number, number];
    const day = (y: number, m: number, d: number) => new Date(Date.UTC(y, m, d)).toISOString().slice(0, 10);

    return [
        { label: t('This month'), from: day(year, month - 1, 1), to: today() },
        { label: t('Previous month'), from: day(year, month - 2, 1), to: day(year, month - 1, 0) },
        { label: t('This year'), from: day(year, 0, 1), to: today() },
        { label: t('Last year'), from: day(year - 1, 0, 1), to: day(year - 1, 11, 31) },
    ];
};

export default function Report(props: Props) {
    const { group, name, reports, filters, columns, rows, total, note, has_more, may_export } = props;
    const { organization } = usePage().props;
    const title = reports.find((report) => report.name === name)?.title ?? '';
    const values = (changes: Record<string, string> = {}) => ({
        ...Object.fromEntries(filters.filter(({ value }) => value !== '').map((filter) => [filter.name, filter.value])),
        ...changes,
    });
    const go = (report: string, changes: Record<string, string>) =>
        router.get(`/reports/${group}/${report}`, values(changes), { preserveState: true, preserveScroll: true });
    const hasPeriod = filters.some((filter) => filter.name === 'from');
    const isUsual = periods().some(({ from, to }) => from === values().from && to === values().to);
    /** Someone wants to write the dates. */
    const [choosing, setChoosing] = useState(false);
    const isRight = (kind: Kind | undefined) => kind === 'money' || kind === 'number';
    const line = (cells: Cell[], href?: string | null) =>
        cells.map((cell, index) => {
            const kind = columns[index]?.kind ?? 'text';
            const text = show(cell, kind);
            // The name of the row, or its number when it has none, opens the record.
            const opens = href && text !== '' && index === cells.findIndex((_, at) => columns[at]?.kind === 'text');

            return (
                <Table.Td key={index} ta={isRight(kind) ? 'right' : undefined}>
                    {opens ? (
                        <Anchor component={Link} href={href} c="inherit" fw={600}>
                            {text}
                        </Anchor>
                    ) : (
                        text
                    )}
                </Table.Td>
            );
        });

    return (
        <>
            <PageHeader title={title} section={titles[group]}>
                <Button
                    variant="default"
                    leftSection={<IconPrinter size={18} aria-hidden />}
                    onClick={() => window.print()}
                >
                    {t('Print or save as PDF')}
                </Button>
                {may_export && (
                    <Menu>
                        <Menu.Target>
                            <Button variant="default" leftSection={<IconDownload size={18} aria-hidden />}>
                                {t('Download')}
                            </Button>
                        </Menu.Target>
                        <Menu.Dropdown>
                            {(['xlsx', 'csv'] as const).map((format) => (
                                <Menu.Item
                                    key={format}
                                    component="a"
                                    href={`/reports/${group}/${name}?${new URLSearchParams(values({ format }))}`}
                                >
                                    {format === 'xlsx' ? 'Excel' : 'CSV'}
                                </Menu.Item>
                            ))}
                        </Menu.Dropdown>
                    </Menu>
                )}
            </PageHeader>
            <div className="print-only">
                <Text fw={700}>{nameOf({ name: organization.name_en, name_bn: organization.name_bn })}</Text>
                {filters
                    .filter((filter) => filter.value !== '')
                    .map((filter) => (
                        <Text key={filter.name} size="sm" span mr="md">
                            {filter.label}: {describe(filter)}
                        </Text>
                    ))}
                <Text size="sm">{t('Printed: :time', { time: formatDateTime(new Date().toISOString()) })}</Text>
            </div>
            <Paper>
                {hasPeriod && (
                    <SimpleGrid
                        cols={{ base: 2, sm: 3, lg: 5 }}
                        spacing="xs"
                        p={{ base: 'xs', xs: 'md' }}
                        pb={0}
                        className="no-print"
                    >
                        {periods().map(({ label, from, to }) => {
                            const isShown = !choosing && from === values().from && to === values().to;

                            return (
                                <Button
                                    key={label}
                                    variant={isShown ? 'filled' : 'light'}
                                    aria-pressed={isShown}
                                    px={4}
                                    fz={{ base: 'sm', xs: 'md' }}
                                    onClick={() => {
                                        setChoosing(false);
                                        go(name, { from, to });
                                    }}
                                >
                                    {label}
                                </Button>
                            );
                        })}
                        <Button
                            variant={choosing || !isUsual ? 'filled' : 'light'}
                            aria-pressed={choosing || !isUsual}
                            px={4}
                            fz={{ base: 'sm', xs: 'md' }}
                            onClick={() => setChoosing(true)}
                        >
                            {t('Other dates')}
                        </Button>
                    </SimpleGrid>
                )}
                <Group p="md" align="flex-end" className="no-print">
                    <Select
                        label={t('Report')}
                        allowDeselect={false}
                        w={{ base: '100%', xs: 270 }}
                        data={reports.map((report) => ({ value: report.name, label: report.title }))}
                        value={name}
                        // Another report keeps the period.
                        onChange={(report) =>
                            report &&
                            router.get(
                                `/reports/${group}/${report}`,
                                Object.fromEntries(
                                    Object.entries(values()).filter(([key]) => ['from', 'to'].includes(key)),
                                ),
                            )
                        }
                    />
                    {(hasPeriod && isUsual && !choosing
                        ? filters.filter((filter) => !['from', 'to'].includes(filter.name))
                        : filters
                    ).map((filter) => (
                        <FilterField
                            key={`${name}-${filter.name}`}
                            filter={filter}
                            onChange={(value) => go(name, { [filter.name]: value })}
                        />
                    ))}
                </Group>
                {has_more && (
                    <Alert color="yellow" mx="md" mb="md">
                        {t('Only the first :count rows are shown here. The downloaded file has all of them.', {
                            count: formatNumber(rows.length),
                        })}
                    </Alert>
                )}
                {rows.length === 0 ? (
                    <EmptyState text={t('There is nothing to report for this choice.')} />
                ) : (
                    <Table.ScrollContainer minWidth={columns.length > 4 ? 760 : 360} onClick={openRow}>
                        <Table highlightOnHover verticalSpacing="xs">
                            <Table.Thead>
                                <Table.Tr>
                                    {columns.map((column) => (
                                        <Table.Th key={column.title} ta={isRight(column.kind) ? 'right' : undefined}>
                                            {column.title}
                                        </Table.Th>
                                    ))}
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {rows.map((row, index) => (
                                    <Table.Tr
                                        key={index}
                                        fw={row.style ? 650 : undefined}
                                        bg={row.style === 'heading' ? 'var(--mantine-primary-color-light)' : undefined}
                                    >
                                        {line(row.cells, row.href)}
                                    </Table.Tr>
                                ))}
                            </Table.Tbody>
                            {total && (
                                <Table.Tfoot>
                                    <Table.Tr fw={700}>{line(total)}</Table.Tr>
                                </Table.Tfoot>
                            )}
                        </Table>
                    </Table.ScrollContainer>
                )}
                {note && (
                    <Text size="sm" c="dimmed" p="md">
                        {note}
                    </Text>
                )}
            </Paper>
        </>
    );
}

const describe = (filter: Filter) => {
    switch (filter.kind) {
        case 'date':
            return formatDate(filter.value);
        case 'member':
            return filter.member ? nameOf(filter.member) : '';
        default:
            return filter.options.find((option) => option.value === filter.value)?.label ?? '';
    }
};

function FilterField({ filter, onChange }: { filter: Filter; onChange: (value: string) => void }) {
    switch (filter.kind) {
        case 'date':
            return (
                <DateField
                    label={filter.label}
                    w={150}
                    value={filter.value}
                    onChange={(value) => value && onChange(value)}
                />
            );
        case 'member':
            return (
                <MemberSelect
                    label={filter.label}
                    all
                    initial={filter.member}
                    value={filter.member?.id ?? null}
                    onChange={(id) => onChange(id === null ? '' : String(id))}
                />
            );
        default:
            return (
                <Select
                    label={filter.label}
                    allowDeselect={false}
                    searchable={filter.options.length > 10}
                    w={{ base: '100%', xs: 200 }}
                    data={filter.options}
                    value={filter.value}
                    onChange={(value) => onChange(value ?? '')}
                />
            );
    }
}
