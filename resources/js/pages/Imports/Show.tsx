import { Link, router, useForm } from '@inertiajs/react';
import {
    Alert,
    Anchor,
    Button,
    Checkbox,
    Group,
    Paper,
    SegmentedControl,
    Select,
    SimpleGrid,
    Stack,
    Table,
    Text,
    Textarea,
    TextInput,
} from '@mantine/core';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { ConfirmModal } from '@/components/ConfirmModal';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { FormModal } from '@/components/FormModal';
import { ListFooter } from '@/components/ListFooter';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { textField } from '@/lib/form';
import { formatDate, formatDigits, formatNumber, t, today } from '@/lib/i18n';
import { fieldLabels, labelOf, statusLabels } from '@/lib/labels';
import { useAuth } from '@/lib/useAuth';
import type { MemberStatus, Paginated } from '@/types';

type Values = Record<string, string | null>;
type Row = {
    id: number;
    row_no: number;
    cleaned: Values;
    status: string;
    errors: Record<string, string>;
    skip_reason: string | null;
    member_id: number | null;
};
type Batch = {
    id: number;
    name: string;
    status: 'uploaded' | 'checked' | 'accepted' | 'reversed' | 'discarded';
    rows: number;
    headers: string[];
    mapping: Record<string, number>;
    defaults: Values;
};
type Props = {
    batch: Batch;
    sample: string[][];
    fields: string[];
    types: string[];
    counts: Record<string, number>;
    rows: Paginated<Row>;
    filter: string;
};

const memberStatuses: MemberStatus[] = ['active', 'pending', 'inactive', 'suspended', 'resigned', 'deceased'];
const rowStatuses = ['error', 'duplicate', 'valid', 'skipped', 'imported'];

export default function ImportPage(props: Props) {
    const { batch, counts, rows, filter } = props;
    const [mapping, setMapping] = useState(batch.status === 'uploaded');
    const [open, setOpen] = useState<'accept' | 'undo' | 'discard' | { edit: Row } | { skip: Row } | null>(null);
    const close = () => setOpen(null);
    const url = `/imports/members/${batch.id}`;
    const waiting = batch.status === 'uploaded' || batch.status === 'checked';
    const problems = (counts.error ?? 0) + (counts.duplicate ?? 0);
    const chosen = open !== null && typeof open === 'object' ? open : null;

    return (
        <>
            <PageHeader title={batch.name} section={t('Import members')}>
                {waiting && (
                    <Button variant="outline" color="red" onClick={() => setOpen('discard')}>
                        {t('Discard file')}
                    </Button>
                )}
                {batch.status === 'uploaded' && (
                    <Button onClick={() => setMapping(true)}>{t('Choose the columns')}</Button>
                )}
                {batch.status === 'checked' && (
                    <>
                        <Button variant="default" onClick={() => setMapping(true)}>
                            {t('Change columns')}
                        </Button>
                        <Button disabled={problems > 0 || !counts.valid} onClick={() => setOpen('accept')}>
                            {t('Import :count members', { count: formatNumber(counts.valid ?? 0) })}
                        </Button>
                    </>
                )}
                {batch.status === 'accepted' && (
                    <Button variant="outline" color="red" onClick={() => setOpen('undo')}>
                        {t('Undo import')}
                    </Button>
                )}
            </PageHeader>
            <Stack>
                {batch.status === 'accepted' && (
                    <Alert color="green">
                        {t(':count members were imported from this file.', {
                            count: formatNumber(counts.imported ?? 0),
                        })}
                    </Alert>
                )}
                {batch.status === 'reversed' && <Alert color="gray">{t('This import was undone.')}</Alert>}
                {batch.status === 'discarded' && (
                    <Alert color="gray">{t('This file was discarded, and its rows were deleted.')}</Alert>
                )}
                {batch.status === 'uploaded' && (
                    <Paper>
                        <EmptyState text={t('Say which column is which. Then the rows can be checked.')} />
                    </Paper>
                )}
                {batch.status !== 'uploaded' && batch.status !== 'discarded' && (
                    <>
                        {batch.status === 'checked' && problems > 0 && (
                            <Alert color="orange">
                                {t('Correct or skip :count rows, then the file can be imported.', {
                                    count: formatNumber(problems),
                                })}
                            </Alert>
                        )}
                        <Paper>
                            <Group p="md">
                                <SegmentedControl
                                    aria-label={t('Status')}
                                    value={filter}
                                    onChange={(status) =>
                                        router.get(url, status === '' ? {} : { status }, {
                                            preserveState: true,
                                            replace: true,
                                        })
                                    }
                                    data={[
                                        { value: '', label: `${t('All')} (${formatNumber(batch.rows)})` },
                                        ...rowStatuses
                                            .filter((status) => (counts[status] ?? 0) > 0 || status === filter)
                                            .map((status) => ({
                                                value: status,
                                                label: `${labelOf(statusLabels, status)} (${formatNumber(counts[status] ?? 0)})`,
                                            })),
                                    ]}
                                />
                            </Group>
                            <Rows
                                rows={rows.data}
                                editable={batch.status === 'checked'}
                                onEdit={(row) => setOpen({ edit: row })}
                                onSkip={(row) => setOpen({ skip: row })}
                            />
                            <ListFooter list={rows} />
                        </Paper>
                    </>
                )}
            </Stack>
            {mapping && waiting && <MappingForm {...props} url={url} onDone={() => setMapping(false)} />}
            {chosen && 'edit' in chosen && (
                <RowForm row={chosen.edit} fields={props.fields} types={props.types} url={url} onClose={close} />
            )}
            {chosen && 'skip' in chosen && <SkipForm url={`${url}/rows/${chosen.skip.id}/skip`} onClose={close} />}
            <ConfirmModal
                title={t('Import members')}
                text={t(':count members are added to the register, and :skipped rows are skipped.', {
                    count: formatNumber(counts.valid ?? 0),
                    skipped: formatNumber(counts.skipped ?? 0),
                })}
                button={t('Import')}
                color="green"
                action={open === 'accept' ? { method: 'post', url: `${url}/accept` } : null}
                onClose={close}
            />
            <ConfirmModal
                title={t('Undo import')}
                text={t(
                    'All members from this file are removed again. This works only while they have no other records.',
                )}
                button={t('Undo import')}
                action={open === 'undo' ? { method: 'post', url: `${url}/undo` } : null}
                onClose={close}
            />
            <ConfirmModal
                title={t('Discard file')}
                text={t('The uploaded rows are deleted. The members do not change.')}
                button={t('Discard file')}
                action={open === 'discard' ? { method: 'delete', url } : null}
                onClose={close}
            />
        </>
    );
}

function MappingForm({ batch, sample, fields, types, url, onDone }: Props & { url: string; onDone: () => void }) {
    const form = useForm({
        mapping: Object.fromEntries(fields.map((field) => [field, batch.mapping[field] ?? null])) as Record<
            string,
            number | null
        >,
        defaults: {
            member_type: batch.defaults.member_type ?? types[0] ?? null,
            status: batch.defaults.status ?? 'active',
            joined_on: batch.defaults.joined_on ?? null,
        },
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const setDefault = (name: keyof typeof form.data.defaults, value: string | null) =>
        form.setData((data) => ({ ...data, defaults: { ...data.defaults, [name]: value } }));
    const columns = batch.headers.map((header, index) => ({
        value: String(index),
        label: header || t('Column :number', { number: formatNumber(index + 1) }),
    }));

    return (
        <FormModal
            title={t('Which column is which?')}
            size="xl"
            button={t('Check the rows')}
            busy={form.processing}
            onClose={onDone}
            onSubmit={() => form.put(url + '/mapping', { onSuccess: onDone })}
        >
            <Text size="sm" c="dimmed">
                {t('Columns with a known title are already chosen. Leave out what the file does not have.')}
            </Text>
            {errors.mapping && (
                <Alert color="red" mb="md">
                    {errors.mapping}
                </Alert>
            )}
            <SimpleGrid cols={{ base: 1, xs: 2, sm: 3 }}>
                {fields.map((field) => {
                    const column = form.data.mapping[field] ?? null;
                    const examples = sample.map((row) => row[column ?? -1]).filter(Boolean);

                    return (
                        <Select
                            key={field}
                            label={labelOf(fieldLabels, field)}
                            description={examples.join(', ') || undefined}
                            inputWrapperOrder={['label', 'input', 'description', 'error']}
                            placeholder="–"
                            clearable
                            searchable
                            data={columns}
                            value={column === null ? null : String(column)}
                            onChange={(value) =>
                                form.setData((data) => ({
                                    ...data,
                                    mapping: {
                                        ...data.mapping,
                                        [field]: value === null ? null : Number(value),
                                    },
                                }))
                            }
                            error={errors[`mapping.${field}`]}
                        />
                    );
                })}
            </SimpleGrid>
            <Text fw={650} fz="lg">
                {t('What to use when a row leaves it empty')}
            </Text>
            <SimpleGrid cols={{ base: 1, sm: 3 }}>
                <Select
                    label={t('Member type')}
                    clearable
                    data={types}
                    value={form.data.defaults.member_type}
                    onChange={(value) => setDefault('member_type', value)}
                    error={errors['defaults.member_type']}
                />
                <Select
                    label={t('Status')}
                    clearable
                    data={memberStatuses.map((status) => ({
                        value: status,
                        label: labelOf(statusLabels, status),
                    }))}
                    value={form.data.defaults.status}
                    onChange={(value) => setDefault('status', value)}
                    error={errors['defaults.status']}
                />
                <DateField
                    label={t('Joined on')}
                    clearable
                    maxDate={today()}
                    value={form.data.defaults.joined_on}
                    onChange={(value) => setDefault('joined_on', value)}
                    error={errors['defaults.joined_on']}
                />
            </SimpleGrid>
            {batch.status === 'checked' && (
                <Alert color="orange">{t('Corrections and skipped rows start again.')}</Alert>
            )}
        </FormModal>
    );
}

type RowsProps = { rows: Row[]; editable: boolean; onEdit: (row: Row) => void; onSkip: (row: Row) => void };

function Rows({ rows, editable, onEdit, onSkip }: RowsProps) {
    const { can } = useAuth();

    if (rows.length === 0) {
        return <EmptyState text={t('There are no rows here.')} />;
    }

    const date = (value: string | null | undefined) =>
        value && /^\d{4}-\d\d-\d\d$/.test(value) ? formatDate(value) : value;

    return (
        <PhoneTable minWidth={960}>
            <Table highlightOnHover>
                <Table.Thead>
                    <Table.Tr>
                        <Table.Th>{t('Row')}</Table.Th>
                        <Table.Th>{t('Member number')}</Table.Th>
                        <Table.Th>{t('Name')}</Table.Th>
                        <Table.Th>{t('Mobile number')}</Table.Th>
                        <Table.Th>{t('Joined on')}</Table.Th>
                        <Table.Th>{t('Status')}</Table.Th>
                        <Table.Th />
                    </Table.Tr>
                </Table.Thead>
                <Table.Tbody>
                    {rows.map((row) => (
                        <Table.Tr key={row.id}>
                            <Table.Td>{formatNumber(row.row_no)}</Table.Td>
                            <Table.Td>
                                {row.cleaned.member_no ? formatDigits(row.cleaned.member_no) : t('Next')}
                            </Table.Td>
                            <Table.Td>
                                {row.member_id !== null && can('members.view') ? (
                                    <Anchor component={Link} href={`/members/${row.member_id}`} fw={600} c="inherit">
                                        {row.cleaned.name_bn}
                                    </Anchor>
                                ) : (
                                    <Text fw={600}>{row.cleaned.name_bn ?? '–'}</Text>
                                )}
                                <Text size="sm" c="dimmed">
                                    {row.cleaned.member_type}
                                </Text>
                            </Table.Td>
                            <Table.Td>{row.cleaned.mobile ? formatDigits(row.cleaned.mobile) : '–'}</Table.Td>
                            <Table.Td>{date(row.cleaned.joined_on) ?? '–'}</Table.Td>
                            <Table.Td>
                                <StatusBadge status={row.status} />
                                {row.skip_reason && <Text size="sm">{row.skip_reason}</Text>}
                                {Object.entries(row.errors).map(([field, error]) => (
                                    <Text key={field} size="sm" c="red.8">
                                        {error}
                                    </Text>
                                ))}
                            </Table.Td>
                            <Table.Td>
                                {editable && (
                                    <Group gap={4} justify="flex-end" wrap="nowrap">
                                        <Button
                                            variant="subtle"
                                            size="compact-sm"
                                            aria-label={`${t('Correct')}: ${row.row_no}`}
                                            onClick={() => onEdit(row)}
                                        >
                                            {t('Correct')}
                                        </Button>
                                        {row.status !== 'skipped' && (
                                            <Button
                                                variant="subtle"
                                                color="red"
                                                size="compact-sm"
                                                aria-label={`${t('Skip')}: ${row.row_no}`}
                                                onClick={() => onSkip(row)}
                                            >
                                                {t('Skip')}
                                            </Button>
                                        )}
                                    </Group>
                                )}
                            </Table.Td>
                        </Table.Tr>
                    ))}
                </Table.Tbody>
            </Table>
        </PhoneTable>
    );
}

type RowFormProps = { row: Row; fields: string[]; types: string[]; url: string; onClose: () => void };

function RowForm({ row, fields, types, url, onClose }: RowFormProps) {
    const form = useForm({
        values: Object.fromEntries(fields.map((field) => [field, row.cleaned[field] ?? ''])),
        confirmed: false,
    });
    const set = (field: string, value: string) =>
        form.setData((data) => ({ ...data, values: { ...data.values, [field]: value } }));

    return (
        <FormModal
            title={t('Row :number', { number: formatNumber(row.row_no) })}
            size="xl"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.put(`${url}/rows/${row.id}`, { preserveScroll: true, onSuccess: onClose })}
        >
            <SimpleGrid cols={{ base: 1, xs: 2, sm: 3 }}>
                {fields.map((field) => {
                    const common = {
                        label: labelOf(fieldLabels, field),
                        value: form.data.values[field] ?? '',
                        error: row.errors[field],
                    };

                    if (field === 'member_type' || field === 'status') {
                        const data =
                            field === 'member_type'
                                ? types
                                : memberStatuses.map((status) => ({
                                      value: status,
                                      label: labelOf(statusLabels, status),
                                  }));

                        return (
                            <Select key={field} {...common} data={data} onChange={(value) => set(field, value ?? '')} />
                        );
                    }

                    return (
                        <TextInput
                            key={field}
                            {...common}
                            onChange={(event) => set(field, event.currentTarget.value)}
                        />
                    );
                })}
            </SimpleGrid>
            {row.status === 'duplicate' && (
                <Checkbox
                    label={t('This is another person. Add them anyway.')}
                    checked={form.data.confirmed}
                    onChange={(event) => form.setData('confirmed', event.currentTarget.checked)}
                />
            )}
        </FormModal>
    );
}

function SkipForm({ url, onClose }: { url: string; onClose: () => void }) {
    const form = useForm({ reason: '' });

    return (
        <FormModal
            title={t('Skip row')}
            button={t('Skip')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(url, { preserveScroll: true, onSuccess: onClose })}
        >
            <Textarea
                {...textField(form, 'reason', 'Reason')}
                description={t('It stays with the file, so everyone can see why.')}
                required
                data-autofocus
                autosize
                minRows={2}
            />
        </FormModal>
    );
}
