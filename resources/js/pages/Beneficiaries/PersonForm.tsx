import { useForm } from '@inertiajs/react';
import { SimpleGrid, Textarea, TextInput } from '@mantine/core';

import { FormModal } from '@/components/FormModal';
import { textField } from '@/lib/form';
import { t } from '@/lib/i18n';

export type Person = {
    id: number;
    name: string;
    mobile: string | null;
    address: string | null;
    nid: string | null;
    notes: string | null;
};

export function PersonForm({ person, onClose }: { person: Person | null; onClose: () => void }) {
    const form = useForm({
        name: person?.name ?? '',
        mobile: person?.mobile ?? '',
        address: person?.address ?? '',
        nid: person?.nid ?? '',
        notes: person?.notes ?? '',
    });

    return (
        <FormModal
            title={person ? t('Edit person') : t('Add person')}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.submit(person ? 'put' : 'post', person ? `/beneficiaries/${person.id}` : '/beneficiaries', {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <TextInput {...textField(form, 'name', 'Name')} required data-autofocus />
            <SimpleGrid cols={{ base: 1, xs: 2 }}>
                <TextInput {...textField(form, 'mobile', 'Mobile number')} inputMode="tel" />
                <TextInput {...textField(form, 'nid', 'NID number')} inputMode="numeric" autoComplete="off" />
            </SimpleGrid>
            <TextInput {...textField(form, 'address', 'Address')} />
            <Textarea {...textField(form, 'notes', 'Notes')} autosize minRows={2} />
        </FormModal>
    );
}
