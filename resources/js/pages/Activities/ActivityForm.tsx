import { useForm } from '@inertiajs/react';
import { MultiSelect, Select, SimpleGrid, Textarea, TextInput } from '@mantine/core';

import { AmountInput } from '@/components/AmountInput';
import { DateField } from '@/components/DateField';
import { FormModal } from '@/components/FormModal';
import { dateField, textField } from '@/lib/form';
import { nameOf, t, today } from '@/lib/i18n';
import { labelOf, statusLabels } from '@/lib/labels';

import type { Activity, ActivityChoices, ActivityStatus } from './types';

const statuses: ActivityStatus[] = ['planned', 'ongoing', 'completed', 'cancelled'];

type Props = ActivityChoices & { activity: Activity | null; onClose: () => void };

export function ActivityForm({ activity, types, teams, onClose }: Props) {
    const ids = (which: (team: Activity['teams'][number]) => boolean) =>
        activity?.teams.filter(which).map((team) => String(team.id)) ?? [];
    const form = useForm({
        name: activity?.name ?? '',
        activity_type_id: activity ? String(activity.activity_type_id) : (null as string | null),
        starts_on: (activity?.starts_on ?? today()) as string | null,
        ends_on: activity?.ends_on ?? null,
        location: activity?.location ?? '',
        estimated_budget: activity?.estimated_budget?.replace(/\.00$/, '') ?? '',
        status: (activity?.status ?? 'planned') as string,
        description: activity?.description ?? '',
        notes: activity?.notes ?? '',
        responsible_teams: ids((team) => team.is_responsible),
        teams: ids((team) => !team.is_responsible),
    });
    // One that was made inactive stays where it is, but is not offered again.
    const choices = teams
        .filter((team) => team.is_active || activity?.teams.some(({ id }) => id === team.id))
        .map((team) => ({ value: String(team.id), label: nameOf(team) }));

    return (
        <FormModal
            title={activity ? t('Edit activity') : t('Add activity')}
            size="xl"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.submit(activity ? 'put' : 'post', activity ? `/activities/${activity.id}` : '/activities', {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <TextInput {...textField(form, 'name', 'Name')} required maxLength={200} data-autofocus />
            <SimpleGrid cols={{ base: 1, xs: 2 }}>
                <Select
                    label={t('Activity type')}
                    required
                    allowDeselect={false}
                    data={types
                        .filter((type) => type.is_active || type.id === activity?.activity_type_id)
                        .map((type) => ({ value: String(type.id), label: nameOf(type) }))}
                    value={form.data.activity_type_id}
                    onChange={(id) => form.setData('activity_type_id', id)}
                    error={form.errors.activity_type_id}
                />
                <Select
                    label={t('Status')}
                    required
                    allowDeselect={false}
                    data={statuses.map((status) => ({ value: status, label: labelOf(statusLabels, status) }))}
                    value={form.data.status}
                    onChange={(status) => form.setData('status', status ?? 'planned')}
                    error={form.errors.status}
                />
                <DateField {...dateField(form, 'starts_on', 'Starts on')} required />
                <DateField
                    {...dateField(form, 'ends_on', 'Ends on')}
                    description={t('Leave empty for a single day.')}
                    clearable
                    minDate={form.data.starts_on ?? undefined}
                />
                <TextInput {...textField(form, 'location', 'Place')} maxLength={200} />
                <AmountInput
                    {...textField(form, 'estimated_budget', 'Estimated budget')}
                    description={t('You are warned when the expenses go above it.')}
                />
                <MultiSelect
                    label={t('Responsible teams')}
                    searchable
                    clearable
                    data={choices.filter((team) => !form.data.teams.includes(team.value))}
                    value={form.data.responsible_teams}
                    onChange={(value) => form.setData('responsible_teams', value)}
                    error={form.errors.responsible_teams}
                />
                <MultiSelect
                    label={t('Other teams that help')}
                    searchable
                    clearable
                    data={choices.filter((team) => !form.data.responsible_teams.includes(team.value))}
                    value={form.data.teams}
                    onChange={(value) => form.setData('teams', value)}
                    error={form.errors.teams}
                />
            </SimpleGrid>
            <Textarea {...textField(form, 'description', 'Description')} autosize minRows={2} maxLength={5000} />
            <Textarea {...textField(form, 'notes', 'Notes')} autosize minRows={2} maxLength={5000} />
        </FormModal>
    );
}
