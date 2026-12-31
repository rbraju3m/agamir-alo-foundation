import { Link, router, usePage } from '@inertiajs/react';
import { Alert, Anchor, Button, Group, Menu, Modal, Paper, Select, SimpleGrid, Table, Text } from '@mantine/core';
import { IconDownload, IconFileTypePdf, IconPrinter, IconShare } from '@tabler/icons-react';
import { useMediaQuery } from '@mantine/hooks';
import { Fragment, useState } from 'react';

import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { Figure } from '@/components/Figure';
import { MemberSelect } from '@/components/MemberSelect';
import { PageHeader } from '@/components/PageHeader';
import { PdfViewer } from '@/components/PdfViewer';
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
import { groupTitles } from '@/lib/labels';
import type { MonthInShort } from '@/lib/monthPicture';
import { openRow } from '@/lib/openRow';
import { periods } from '@/lib/periods';
import type { MemberSummary } from '@/types';

import { AmountDetails, DetailLines, DetailTotal, type Detail } from './AmountDetails';
import { ReportCards } from './ReportCards';
import { ShareMonth } from './ShareMonth';

type Kind = 'text' | 'code' | 'number' | 'money' | 'date' | 'month' | 'fee' | 'serial';
type Cell = string | number | null;
type Filter = { name: string; label: string; value: string } & (
    | { kind: 'date' }
    | { kind: 'choice'; options: { value: string; label: string }[] }
    | { kind: 'member'; member: MemberSummary | null }
);
type Row = {
    cells: Cell[];
    href?: string | null;
    style?: 'heading' | 'total';
    /** What the amounts are made of, by the place of their column. */
    details?: Record<string, Detail>;
};
type Props = {
    group: keyof typeof groupTitles;
    name: string;
    reports: { name: string; title: string }[];
    filters: Filter[];
    columns: { title: string; kind: Kind }[];
    rows: Row[];
    total: Cell[] | null;
    note: string | null;
    figures: { label: string; value: string | number; kind: Kind }[];
    has_more: boolean;
    may_export: boolean;
    /** Of the monthly cash report, once a month was chosen to share. */
    shared_month?: MonthInShort | null;
};

const show = (value: Cell, kind: Kind): string => {
    if (value === null || value === '') {
        return '';
    }

    // The word "Total" stands in the first column, which can be one of months.
    if ((kind === 'date' || kind === 'month') && !/^\d{4}-/.test(String(value))) {
        return String(value);
    }

    switch (kind) {
        case 'money':
            return formatMoney(String(value));
        case 'number':
            return formatNumber(Number(value));
        // Below zero is still unpaid, and nothing at all was waived.
        case 'fee':
            return Number(value) === 0 ? '–' : formatMoney(String(value)).replace('৳', '');
        case 'date':
            return formatDate(String(value));
        case 'month':
            return formatMonth(String(value));
        case 'code':
        case 'serial':
            return formatDigits(String(value));
        default:
            return String(value);
    }
};

export default function Report(props: Props) {
    const { group, name, reports, filters, columns, rows, total, note, figures, has_more, may_export, shared_month } =
        props;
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
    const shown =
        hasPeriod && isUsual && !choosing ? filters.filter((filter) => !['from', 'to'].includes(filter.name)) : filters;
    const isMonthly = group === 'finance' && name === 'monthly' && rows.length > 0;
    const [sharing, setSharing] = useState(false);
    const [viewing, setViewing] = useState<'table' | 'details' | null>(null);
    /** A file can be the table as it stands here, or have under each row what its amounts are made of. */
    const hasDetails = rows.some((row) => row.details);
    /** The row whose amounts are looked at on a phone, which has no mouse. */
    const [opened, setOpened] = useState<Row | null>(null);
    // Twelve months beside each other need every bit of room.
    const isWide = columns.length > 8;
    const isPhone = useMediaQuery('(max-width: 48em)', undefined, { getInitialValueInEffect: false });
    const isRight = (kind: Kind | undefined) => kind === 'money' || kind === 'number' || kind === 'fee';
    const file = (format: string, detailed = false) =>
        `/reports/${group}/${name}?${new URLSearchParams(values({ format, ...(detailed ? { details: '1' } : {}) }))}`;
    // The name of a row opens its record. A row without a name opens from its first cell.
    const opener = Math.max(
        0,
        columns.findIndex(({ kind }) => kind === 'text'),
    );
    const texts = (cells: Cell[]) => cells.map((cell, index) => show(cell, columns[index]?.kind ?? 'text'));
    const line = (cells: Cell[], href?: string | null, details?: Row['details']) =>
        cells.map((cell, index) => {
            const kind = columns[index]?.kind ?? 'text';
            const text = show(cell, kind);
            const opens = href && text !== '' && index === opener;
            const detail = details?.[index];
            const isOwed = kind === 'fee' && String(cell).startsWith('-');

            return (
                <Table.Td
                    key={index}
                    ta={isRight(kind) ? 'right' : undefined}
                    c={isOwed ? 'red' : undefined}
                    fw={isOwed ? 600 : undefined}
                >
                    {opens ? (
                        <Anchor component={Link} href={href} c="inherit" fw={600}>
                            {text}
                        </Anchor>
                    ) : detail ? (
                        <AmountDetails
                            text={text}
                            title={`${columns[index]?.title} · ${texts(cells)[0]}`}
                            detail={detail}
                        />
                    ) : (
                        text
                    )}
                </Table.Td>
            );
        });

    return (
        <>
            <PageHeader title={title} section={t(groupTitles[group])}>
                {may_export && !hasDetails && (
                    <Button leftSection={<IconFileTypePdf size={20} aria-hidden />} onClick={() => setViewing('table')}>
                        {t('View PDF')}
                    </Button>
                )}
                {may_export && hasDetails && (
                    <Menu>
                        <Menu.Target>
                            <Button leftSection={<IconFileTypePdf size={20} aria-hidden />}>{t('View PDF')}</Button>
                        </Menu.Target>
                        <Menu.Dropdown>
                            <Menu.Item onClick={() => setViewing('table')}>{t('Only the table')}</Menu.Item>
                            <Menu.Item onClick={() => setViewing('details')}>{t('With details')}</Menu.Item>
                        </Menu.Dropdown>
                    </Menu>
                )}
                {isMonthly && (
                    <Button
                        variant={may_export ? 'default' : 'filled'}
                        leftSection={<IconShare size={18} aria-hidden />}
                        onClick={() => setSharing(true)}
                    >
                        {t('Share a month')}
                    </Button>
                )}
                <Button
                    visibleFrom="sm"
                    variant="default"
                    leftSection={<IconPrinter size={18} aria-hidden />}
                    onClick={() => window.print()}
                >
                    {t('Print')}
                </Button>
                {may_export && (
                    <Menu>
                        <Menu.Target>
                            <Button variant="default" leftSection={<IconDownload size={18} aria-hidden />}>
                                {t('Download')}
                            </Button>
                        </Menu.Target>
                        <Menu.Dropdown>
                            {(hasDetails ? [false, true] : [false]).map((detailed) => (
                                <Fragment key={String(detailed)}>
                                    {hasDetails && (
                                        <Menu.Label>{detailed ? t('With details') : t('Only the table')}</Menu.Label>
                                    )}
                                    {(['pdf', 'xlsx', 'csv'] as const).map((format) => (
                                        <Menu.Item key={format} component="a" href={file(format, detailed)}>
                                            {{ pdf: 'PDF', xlsx: 'Excel', csv: 'CSV' }[format]}
                                        </Menu.Item>
                                    ))}
                                </Fragment>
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
            {sharing && (
                <ShareMonth
                    months={rows.map(({ cells }) => String(cells[0]))}
                    found={shared_month ?? null}
                    onClose={() => setSharing(false)}
                />
            )}
            {viewing && (
                <PdfViewer
                    url={file('pdf', viewing === 'details')}
                    title={title}
                    fileName={`${group}-${name}${viewing === 'details' ? '-details' : ''}-${today()}.pdf`}
                    onClose={() => setViewing(null)}
                />
            )}
            <Modal
                opened={opened !== null}
                onClose={() => setOpened(null)}
                closeOnClickOutside
                title={opened && texts(opened.cells)[0]}
            >
                {columns.map(({ title }, index) => {
                    const detail = opened?.details?.[index];

                    return (
                        detail && (
                            <section key={title} style={{ marginBottom: '1.5rem' }}>
                                <Text fw={700}>{title}</Text>
                                <DetailLines detail={detail} />
                                <DetailTotal detail={detail} />
                            </section>
                        )
                    );
                })}
            </Modal>
            {figures.length > 0 && (
                <SimpleGrid cols={{ base: 2, md: figures.length }} spacing="sm" mb="md" className="even">
                    {figures.map(({ label, value, kind }) => (
                        <Figure key={label} label={label} value={show(value, kind)} />
                    ))}
                </SimpleGrid>
            )}
            <Paper>
                {hasPeriod && (
                    <SimpleGrid
                        cols={{ base: 2, sm: 3, lg: 5 }}
                        spacing="xs"
                        p={{ base: 'xs', xs: 'md' }}
                        pb={0}
                        className="no-print even"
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
                {(!isPhone || shown.length > 0) && (
                    <Group p="md" align="flex-end" className="no-print">
                        {/* On a phone the way back leads to the pictures of all reports. */}
                        {!isPhone && (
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
                        )}
                        {shown.map((filter) => (
                            <FilterField
                                key={`${name}-${filter.name}`}
                                filter={filter}
                                onChange={(value) => go(name, { [filter.name]: value })}
                            />
                        ))}
                    </Group>
                )}
                {has_more && (
                    <Alert color="yellow" mx="md" mb="md">
                        {t('Only the first :count rows are shown here. The downloaded file has all of them.', {
                            count: formatNumber(rows.length),
                        })}
                    </Alert>
                )}
                {rows.length === 0 ? (
                    <EmptyState text={t('There is nothing to report for this choice.')} />
                ) : isPhone && !isWide && columns.length > 3 ? (
                    <ReportCards
                        titles={columns.map((column) => column.title)}
                        main={opener}
                        isNumbered={columns[0]?.kind === 'serial'}
                        amount={columns.map(({ kind }) => kind === 'money' || kind === 'number').lastIndexOf(true)}
                        rows={[
                            ...rows.map((row) => ({
                                ...row,
                                cells: texts(row.cells),
                                onOpen: row.details && (() => setOpened(row)),
                            })),
                            ...(total ? [{ cells: texts(total), style: 'total' as const }] : []),
                        ]}
                    />
                ) : (
                    <Table.ScrollContainer minWidth={isWide ? 940 : columns.length > 4 ? 760 : 360} onClick={openRow}>
                        <Table
                            highlightOnHover
                            verticalSpacing="xs"
                            horizontalSpacing={isWide ? 6 : undefined}
                            fz={isWide ? 'sm' : undefined}
                        >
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
                                        {line(row.cells, row.href, row.details)}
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
