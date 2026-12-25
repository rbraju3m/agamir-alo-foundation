import { useForm } from '@inertiajs/react';
import { ActionIcon, Anchor, Button, FileInput, Group, Stack, Text, Tooltip } from '@mantine/core';
import { IconFile, IconPlus, IconTrash } from '@tabler/icons-react';
import { useState } from 'react';

import { formatNumber, t } from '@/lib/i18n';

import { Card } from './Card';
import { ConfirmModal } from './ConfirmModal';
import { FormModal } from './FormModal';

export type FileInfo = { id: number; name: string; mime: string; size: number };
type Props = {
    title: string;
    /** Null when the user may not know what is there, and `hidden` says why. */
    files: FileInfo[] | null;
    hidden?: string;
    /** Where the files open. */
    url: string;
    /** Where they are added and deleted, when that is another address. */
    changeUrl?: string;
    mayAdd: boolean;
    mayDelete: boolean;
};

/** Papers and pictures that belong to a record. */
export function FileList({ title, files, hidden, url, changeUrl = url, mayAdd, mayDelete }: Props) {
    const [adding, setAdding] = useState(false);
    const [deleting, setDeleting] = useState<FileInfo | null>(null);

    return (
        <Card
            title={title}
            action={
                mayAdd && (
                    <Button
                        className="no-print"
                        variant="subtle"
                        size="compact-sm"
                        leftSection={<IconPlus size={16} aria-hidden />}
                        onClick={() => setAdding(true)}
                    >
                        {t('Add')}
                    </Button>
                )
            }
        >
            {files === null && <Text c="dimmed">{hidden}</Text>}
            {files?.length === 0 && <Text c="dimmed">{t('No files yet.')}</Text>}
            <Stack gap="sm">
                {files?.map((file) => (
                    <Group key={file.id} justify="space-between" wrap="nowrap">
                        <Group gap="sm" wrap="nowrap">
                            <IconFile size={20} aria-hidden style={{ flexShrink: 0 }} />
                            <Anchor href={`${url}/${file.id}`} target="_blank" style={{ overflowWrap: 'anywhere' }}>
                                {file.name}
                            </Anchor>
                            <Text size="sm" c="dimmed" style={{ whiteSpace: 'nowrap' }}>
                                {t(':size KB', { size: formatNumber(Math.ceil(file.size / 1024)) })}
                            </Text>
                        </Group>
                        {mayDelete && (
                            <Tooltip label={t('Delete')}>
                                <ActionIcon
                                    className="no-print"
                                    variant="subtle"
                                    color="red"
                                    aria-label={`${t('Delete')}: ${file.name}`}
                                    onClick={() => setDeleting(file)}
                                >
                                    <IconTrash size={18} />
                                </ActionIcon>
                            </Tooltip>
                        )}
                    </Group>
                ))}
            </Stack>
            {adding && <FileForm title={title} url={changeUrl} onClose={() => setAdding(false)} />}
            <ConfirmModal
                title={t('Delete')}
                text={t('Delete “:name” and its file? This cannot be undone.', { name: deleting?.name ?? '' })}
                button={t('Delete')}
                action={deleting && { method: 'delete', url: `${changeUrl}/${deleting.id}` }}
                onClose={() => setDeleting(null)}
            />
        </Card>
    );
}

function FileForm({ title, url, onClose }: { title: string; url: string; onClose: () => void }) {
    const form = useForm({ files: [] as File[] });

    return (
        <FormModal
            title={title}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(url, { preserveScroll: true, onSuccess: onClose })}
        >
            <FileInput
                label={t('File')}
                description={t('PDF, PNG, JPG or WebP, up to 10 MB.')}
                placeholder={t('Choose files')}
                accept="application/pdf,image/png,image/jpeg,image/webp"
                required
                multiple
                value={form.data.files}
                onChange={(files) => form.setData('files', files)}
                error={Object.values(form.errors)[0]}
            />
        </FormModal>
    );
}
