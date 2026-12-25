import { Link, useForm } from '@inertiajs/react';
import { Anchor, Button, FileInput, List, Paper, Stack, Table, Text } from '@mantine/core';
import { IconDownload, IconUpload } from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { EmptyState } from '@/components/EmptyState';
import { FormModal } from '@/components/FormModal';
import { ListFooter } from '@/components/ListFooter';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { formatDateTime, formatNumber, t } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Batch = { id: number; name: string; status: string; rows: number; by: string | null; at: string };

export default function Imports({ batches }: { batches: Paginated<Batch> }) {
    const [uploading, setUploading] = useState(false);

    return (
        <>
            <PageHeader title={t('Import members')} section={t('Organization')}>
                <Button
                    component="a"
                    href="/imports/members/template"
                    variant="default"
                    leftSection={<IconDownload size={18} aria-hidden />}
                >
                    {t('Empty Excel file')}
                </Button>
                <Button leftSection={<IconUpload size={18} aria-hidden />} onClick={() => setUploading(true)}>
                    {t('Upload')}
                </Button>
            </PageHeader>
            <Stack>
                <Paper>
                    {batches.data.length === 0 ? (
                        <EmptyState text={t('No file has been uploaded yet.')} />
                    ) : (
                        <PhoneTable minWidth={640}>
                            <Table highlightOnHover>
                                <Table.Thead>
                                    <Table.Tr>
                                        <Table.Th>{t('File')}</Table.Th>
                                        <Table.Th>{t('Rows')}</Table.Th>
                                        <Table.Th>{t('Uploaded')}</Table.Th>
                                        <Table.Th>{t('Status')}</Table.Th>
                                    </Table.Tr>
                                </Table.Thead>
                                <Table.Tbody>
                                    {batches.data.map((batch) => (
                                        <Table.Tr key={batch.id}>
                                            <Table.Td>
                                                <Anchor
                                                    component={Link}
                                                    href={`/imports/members/${batch.id}`}
                                                    fw={600}
                                                    c="inherit"
                                                >
                                                    {batch.name}
                                                </Anchor>
                                            </Table.Td>
                                            <Table.Td>{formatNumber(batch.rows)}</Table.Td>
                                            <Table.Td>
                                                {formatDateTime(batch.at)}
                                                <Text size="sm" c="dimmed">
                                                    {batch.by}
                                                </Text>
                                            </Table.Td>
                                            <Table.Td>
                                                <StatusBadge status={batch.status} />
                                            </Table.Td>
                                        </Table.Tr>
                                    ))}
                                </Table.Tbody>
                            </Table>
                        </PhoneTable>
                    )}
                    <ListFooter list={batches} />
                </Paper>
            </Stack>
            {uploading && <UploadForm onClose={() => setUploading(false)} />}
        </>
    );
}

function UploadForm({ onClose }: { onClose: () => void }) {
    const form = useForm({ file: null as File | null });

    return (
        <FormModal
            title={t('Import members')}
            button={t('Upload')}
            busy={form.processing}
            disabled={form.data.file === null}
            onClose={onClose}
            onSubmit={() => form.post('/imports/members')}
        >
            <List size="sm" type="ordered">
                <List.Item>{t('Upload an Excel or CSV file. Its first row holds the column titles.')}</List.Item>
                <List.Item>{t('Say which column is which, and look at the rows that have a problem.')}</List.Item>
                <List.Item>{t('Accept. Nothing is added to the members before that.')}</List.Item>
            </List>
            <FileInput
                label={t('File')}
                description={t('Up to 2,000 rows and 10 MB.')}
                placeholder={t('Choose a file')}
                accept=".xlsx,.csv"
                clearable
                required
                value={form.data.file}
                onChange={(file) => form.setData('file', file)}
                error={form.errors.file}
            />
        </FormModal>
    );
}
