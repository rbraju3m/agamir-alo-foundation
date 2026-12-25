import { useForm } from '@inertiajs/react';
import { Group, Select, SimpleGrid, Textarea, TextInput } from '@mantine/core';

import { DateField } from '@/components/DateField';
import { FormModal } from '@/components/FormModal';
import { dateField, textField } from '@/lib/form';
import { t, today } from '@/lib/i18n';
import type { Named } from '@/types';

export type Committee = Named & {
    id: number;
    name_bn: string;
    name_en: string | null;
    type: 'executive' | 'sub';
    status: 'draft' | 'active' | 'ended';
    starts_on: string;
    ends_on: string | null;
    description: string | null;
    notes: string | null;
};

export function CommitteeForm({ committee, onClose }: { committee: Committee | null; onClose: () => void }) {
    const form = useForm({
        name_bn: committee?.name_bn ?? '',
        name_en: committee?.name_en ?? '',
        type: committee?.type ?? 'executive',
        starts_on: (committee?.starts_on ?? today()) as string | null,
        ends_on: committee?.ends_on ?? null,
        description: committee?.description ?? '',
        notes: committee?.notes ?? '',
    });

    return (
        <FormModal
            title={committee ? t('Edit committee') : t('Add committee')}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.submit(committee ? 'put' : 'post', committee ? `/committees/${committee.id}` : '/committees', {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <SimpleGrid cols={{ base: 1, xs: 2 }}>
                <TextInput {...textField(form, 'name_bn', 'Name in Bangla')} required data-autofocus />
                <TextInput {...textField(form, 'name_en', 'Name in English')} />
            </SimpleGrid>
            <Select
                label={t('Type')}
                required
                allowDeselect={false}
                disabled={committee !== null && committee.status !== 'draft'}
                data={[
                    { value: 'executive', label: t('Executive committee') },
                    { value: 'sub', label: t('Sub-committee') },
                ]}
                value={form.data.type}
                onChange={(type) => form.setData('type', type === 'sub' ? 'sub' : 'executive')}
                error={form.errors.type}
            />
            <Group grow align="flex-start">
                <DateField
                    {...dateField(form, 'starts_on', 'Starts on')}
                    required
                    disabled={committee?.status === 'ended'}
                />
                <DateField
                    {...dateField(form, 'ends_on', 'Ends on')}
                    clearable
                    disabled={committee?.status === 'ended'}
                />
            </Group>
            <Textarea {...textField(form, 'description', 'Description')} autosize minRows={2} />
            <Textarea {...textField(form, 'notes', 'Notes')} autosize minRows={2} />
        </FormModal>
    );
}
