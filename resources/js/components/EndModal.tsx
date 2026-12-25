import { useForm } from '@inertiajs/react';
import { Text, Textarea } from '@mantine/core';

import { dateField, textField } from '@/lib/form';
import { t, today } from '@/lib/i18n';

import { DateField } from './DateField';
import { FormModal } from './FormModal';

type Props = { title: string; text: string; url: string; button?: string; onClose: () => void };

/** Asks for the last day and the reason, for anything that ends but stays in the history. */
export function EndModal({ title, text, url, button = t('End'), onClose }: Props) {
    const form = useForm({ ended_on: today() as string | null, reason: '' });

    return (
        <FormModal
            title={title}
            size="md"
            button={button}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(url, { preserveScroll: true, onSuccess: onClose })}
        >
            <Text>{text}</Text>
            <DateField {...dateField(form, 'ended_on', 'Last day')} required maxDate={today()} />
            <Textarea {...textField(form, 'reason', 'Reason')} autosize minRows={2} />
        </FormModal>
    );
}
