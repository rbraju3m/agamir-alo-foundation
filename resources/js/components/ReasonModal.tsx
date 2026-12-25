import { useForm } from '@inertiajs/react';
import { Alert, Text, Textarea } from '@mantine/core';

import { textField } from '@/lib/form';

import { FormModal } from './FormModal';

type Props = { title: string; text: string; url: string; button: string; onClose: () => void };

/** Asks why, before something that needs a reason. */
export function ReasonModal({ title, text, url, button, onClose }: Props) {
    const form = useForm({ reason: '' });
    const { reason, ...others } = form.errors as Record<string, string>;
    const refused = Object.values(others)[0];

    return (
        <FormModal
            title={title}
            size="md"
            button={button}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(url, { preserveScroll: true, onSuccess: onClose })}
        >
            {refused && <Alert color="red">{refused}</Alert>}
            <Text>{text}</Text>
            <Textarea
                {...textField(form, 'reason', 'Reason')}
                error={reason}
                required
                autosize
                minRows={2}
                maxLength={500}
                data-autofocus
            />
        </FormModal>
    );
}
