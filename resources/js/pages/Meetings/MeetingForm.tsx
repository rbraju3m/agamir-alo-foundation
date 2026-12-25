import { useForm } from '@inertiajs/react';
import { Select, SimpleGrid, Textarea, TextInput } from '@mantine/core';

import { DateField } from '@/components/DateField';
import { FormModal } from '@/components/FormModal';
import { dateField, textField } from '@/lib/form';
import { nameOf, t, today } from '@/lib/i18n';
import type { Choice } from '@/types';

export type CommitteeChoice = Choice & { is_active: boolean };
export type Meeting = {
    id: number;
    title: string;
    place: string | null;
    minutes: string | null;
    held_on: string;
    status: 'planned' | 'held' | 'cancelled';
    committee: CommitteeChoice;
};
type Props = { meeting: Meeting | null; committees?: CommitteeChoice[]; onClose: () => void };

/** Plans a meeting, or changes one. Its committee stays the same. */
export function MeetingForm({ meeting, committees = [], onClose }: Props) {
    const active = committees.filter((committee) => committee.is_active);
    const form = useForm({
        committee_id: active[0] ? String(active[0].id) : (null as string | null),
        title: meeting?.title ?? '',
        held_on: (meeting?.held_on ?? today()) as string | null,
        place: meeting?.place ?? '',
        minutes: meeting?.minutes ?? '',
        status: (meeting?.status === 'cancelled' ? 'cancelled' : 'planned') as string,
    });

    return (
        <FormModal
            title={meeting ? t('Edit meeting') : t('Add meeting')}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.submit(meeting ? 'put' : 'post', meeting ? `/meetings/${meeting.id}` : '/meetings', {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            {!meeting && (
                <Select
                    label={t('Committee')}
                    required
                    allowDeselect={false}
                    // Meetings of an ended committee can still be written down.
                    data={committees.map((committee) => ({ value: String(committee.id), label: nameOf(committee) }))}
                    value={form.data.committee_id}
                    onChange={(id) => form.setData('committee_id', id)}
                    error={form.errors.committee_id}
                />
            )}
            <TextInput {...textField(form, 'title', 'Subject')} required maxLength={200} data-autofocus />
            <SimpleGrid cols={{ base: 1, xs: 2 }}>
                <DateField {...dateField(form, 'held_on', 'Date')} required />
                <TextInput {...textField(form, 'place', 'Place')} maxLength={200} />
            </SimpleGrid>
            {meeting && meeting.status !== 'held' && (
                <Select
                    label={t('Status')}
                    allowDeselect={false}
                    data={[
                        { value: 'planned', label: t('Planned') },
                        { value: 'cancelled', label: t('Cancelled') },
                    ]}
                    value={form.data.status}
                    onChange={(status) => form.setData('status', status ?? 'planned')}
                    error={form.errors.status}
                />
            )}
            <Textarea
                {...textField(form, 'minutes', 'Minutes and decisions')}
                autosize
                minRows={4}
                maxRows={14}
                maxLength={20000}
            />
        </FormModal>
    );
}
