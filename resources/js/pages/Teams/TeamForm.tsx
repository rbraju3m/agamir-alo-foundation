import { useForm } from '@inertiajs/react';
import { Group, NumberInput, SimpleGrid, Textarea, TextInput } from '@mantine/core';

import { DateField } from '@/components/DateField';
import { FormModal } from '@/components/FormModal';
import { dateField, textField } from '@/lib/form';
import { t, today } from '@/lib/i18n';
import type { Named } from '@/types';

export type Team = Named & {
    id: number;
    name_bn: string;
    name_en: string | null;
    status: 'forming' | 'active' | 'inactive';
    size: number;
    formed_on: string;
    description: string | null;
    notes: string | null;
};

type Props = { team: Team | null; defaultSize?: number; onClose: () => void };

export function TeamForm({ team, defaultSize = 5, onClose }: Props) {
    const form = useForm({
        name_bn: team?.name_bn ?? '',
        name_en: team?.name_en ?? '',
        size: (team?.size ?? defaultSize) as number | string,
        formed_on: (team?.formed_on ?? today()) as string | null,
        description: team?.description ?? '',
        notes: team?.notes ?? '',
    });

    return (
        <FormModal
            title={team ? t('Edit team') : t('Add team')}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.submit(team ? 'put' : 'post', team ? `/teams/${team.id}` : '/teams', {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <SimpleGrid cols={{ base: 1, xs: 2 }}>
                <TextInput {...textField(form, 'name_bn', 'Name in Bangla')} required data-autofocus />
                <TextInput {...textField(form, 'name_en', 'Name in English')} />
            </SimpleGrid>
            <Group grow align="flex-start">
                <NumberInput
                    label={t('Size')}
                    description={t('The most people it can have, with the leader.')}
                    inputWrapperOrder={['label', 'input', 'description', 'error']}
                    required
                    min={1}
                    max={500}
                    allowDecimal={false}
                    value={form.data.size}
                    onChange={(size) => form.setData('size', size)}
                    error={form.errors.size}
                />
                <DateField {...dateField(form, 'formed_on', 'Formed on')} required maxDate={today()} />
            </Group>
            <Textarea {...textField(form, 'description', 'Description')} autosize minRows={2} />
            <Textarea {...textField(form, 'notes', 'Notes')} autosize minRows={2} />
        </FormModal>
    );
}
