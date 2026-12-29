import { useForm } from '@inertiajs/react';
import { Alert, List, Select, Textarea } from '@mantine/core';

import { DateField } from '@/components/DateField';
import { FormModal } from '@/components/FormModal';
import { dateField, textField } from '@/lib/form';
import { nameOf, t, today } from '@/lib/i18n';
import { labelOf, statusLabels } from '@/lib/labels';
import type { MemberStatus } from '@/types';

import type { Responsibility } from './types';

type StatusProps = { id: number; next: MemberStatus[]; responsibilities: Responsibility[]; onClose: () => void };

export function StatusForm({ id, next, responsibilities, onClose }: StatusProps) {
    const form = useForm({
        status: null as MemberStatus | null,
        effective_on: today() as string | null,
        reason: '',
        hearing_note: '',
    });
    const { status } = form.data;
    const leaves = status === 'resigned' || status === 'deceased';

    return (
        <FormModal
            title={t('Change status')}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(`/members/${id}/status`, { preserveScroll: true, onSuccess: onClose })}
        >
            <Select
                label={t('New status')}
                required
                data={next.map((value) => ({ value, label: labelOf(statusLabels, value) }))}
                value={status}
                onChange={(value) => form.setData('status', value as MemberStatus | null)}
                error={form.errors.status}
            />
            {responsibilities.length > 0 && status !== null && status !== 'active' && (
                <Alert
                    color="orange"
                    title={
                        leaves
                            ? t('These places will end on the same day:')
                            : t('This member keeps these places. Decide about each one:')
                    }
                >
                    <List size="sm">
                        {responsibilities.map((item, index) => (
                            <List.Item key={index}>
                                {nameOf({ name: item.place, name_bn: item.place_bn })}:{' '}
                                {nameOf({ name: item.role, name_bn: item.role_bn })}
                            </List.Item>
                        ))}
                    </List>
                </Alert>
            )}
            <DateField {...dateField(form, 'effective_on', 'Date')} required maxDate={today()} />
            <Textarea
                {...textField(form, 'reason', 'Reason')}
                required={status === 'suspended' || status === 'resigned'}
                autosize
                minRows={2}
            />
            {status === 'suspended' && (
                <Textarea
                    {...textField(form, 'hearing_note', 'What the member said in their defence')}
                    description={t('The membership policy gives every member this right.')}
                    required
                    autosize
                    minRows={3}
                />
            )}
        </FormModal>
    );
}

export function DecisionForm({ id, approve, onClose }: { id: number; approve: boolean; onClose: () => void }) {
    const form = useForm({ effective_on: today() as string | null, reason: '' });

    return (
        <FormModal
            title={approve ? t('Approve member') : t('Reject application')}
            button={approve ? t('Approve') : t('Reject')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.post(`/members/${id}/${approve ? 'approve' : 'reject'}`, {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <DateField {...dateField(form, 'effective_on', 'Date of the decision')} required maxDate={today()} />
            <Textarea
                {...textField(form, 'reason', approve ? 'Notes' : 'Reason')}
                required={!approve}
                autosize
                minRows={2}
            />
        </FormModal>
    );
}
