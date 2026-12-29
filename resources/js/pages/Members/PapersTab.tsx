import { useForm } from '@inertiajs/react';
import { Anchor, Button, FileInput, Group, SimpleGrid, Stack, Text, TextInput } from '@mantine/core';
import { IconFile, IconPlus, IconTrash } from '@tabler/icons-react';
import { useState } from 'react';

import { Card } from '@/components/Card';
import { ConfirmModal } from '@/components/ConfirmModal';
import { FormModal } from '@/components/FormModal';
import { RowButton } from '@/components/RowButton';
import { textField } from '@/lib/form';
import { formatDateTime, formatNumber, t } from '@/lib/i18n';

import { LoginCard } from './LoginCard';
import type { Document, MemberPage } from './types';

/** The papers of a member, and the account with which they sign in. */
export function PapersTab({ member, documents, login }: MemberPage) {
    return (
        <SimpleGrid cols={{ base: 1, lg: 2 }}>
            {documents && <Documents id={member.id} documents={documents} />}
            {login && <LoginCard login={login} member={member} />}
        </SimpleGrid>
    );
}

function Documents({ id, documents }: { id: number; documents: Document[] }) {
    const [adding, setAdding] = useState(false);
    const [deleting, setDeleting] = useState<Document | null>(null);

    return (
        <Card
            title={t('Documents')}
            action={
                <Button
                    className="no-print"
                    variant="subtle"
                    size="compact-sm"
                    leftSection={<IconPlus size={16} aria-hidden />}
                    onClick={() => setAdding(true)}
                >
                    {t('Add')}
                </Button>
            }
        >
            {documents.length === 0 && <Text c="dimmed">{t('No documents yet.')}</Text>}
            <Stack gap="sm">
                {documents.map((document) => (
                    <Group key={document.id} justify="space-between" wrap="nowrap">
                        <Group gap="sm" wrap="nowrap">
                            <IconFile size={20} aria-hidden />
                            <div>
                                <Anchor href={`/members/${id}/documents/${document.id}`} target="_blank" fw={600}>
                                    {document.title}
                                </Anchor>
                                <Text size="sm" c="dimmed">
                                    {formatDateTime(document.added_at)} ·{' '}
                                    {t(':size KB', { size: formatNumber(Math.ceil(document.size / 1024)) })}
                                </Text>
                            </div>
                        </Group>
                        <RowButton
                            label={t('Delete')}
                            of={document.title}
                            icon={IconTrash}
                            color="red"
                            onClick={() => setDeleting(document)}
                        />
                    </Group>
                ))}
            </Stack>
            {adding && <DocumentForm id={id} onClose={() => setAdding(false)} />}
            <ConfirmModal
                title={t('Delete document')}
                text={t('Delete “:name” and its file? This cannot be undone.', { name: deleting?.title ?? '' })}
                button={t('Delete')}
                action={deleting && { method: 'delete', url: `/members/${id}/documents/${deleting.id}` }}
                onClose={() => setDeleting(null)}
            />
        </Card>
    );
}

function DocumentForm({ id, onClose }: { id: number; onClose: () => void }) {
    const form = useForm({ title: '', file: null as File | null });

    return (
        <FormModal
            title={t('Add document')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(`/members/${id}/documents`, { preserveScroll: true, onSuccess: onClose })}
        >
            <TextInput {...textField(form, 'title', 'What it is')} required data-autofocus />
            <FileInput
                label={t('File')}
                description={t('PDF, PNG, JPG or WebP, up to 10 MB.')}
                placeholder={t('Choose a file')}
                accept="application/pdf,image/png,image/jpeg,image/webp"
                required
                value={form.data.file}
                onChange={(file) => form.setData('file', file)}
                error={form.errors.file}
            />
        </FormModal>
    );
}
