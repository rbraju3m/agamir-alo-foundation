import { useForm } from '@inertiajs/react';
import { Alert, Button, Stack } from '@mantine/core';

import { NewPasswordFields } from '@/components/NewPasswordFields';
import { GuestLayout } from '@/layouts/GuestLayout';
import { t } from '@/lib/i18n';

export default function ResetPassword({ email, token }: { email: string; token: string }) {
    const form = useForm({ email, token, password: '', password_confirmation: '' });

    return (
        <GuestLayout title={t('Choose a new password')} text={email}>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/reset-password');
                }}
            >
                <Stack>
                    {form.errors.email && <Alert color="red">{form.errors.email}</Alert>}
                    <NewPasswordFields
                        data={form.data}
                        errors={form.errors}
                        onChange={(field, value) => form.setData(field, value)}
                    />
                    <Button type="submit" size="md" loading={form.processing}>
                        {t('Save the new password')}
                    </Button>
                </Stack>
            </form>
        </GuestLayout>
    );
}
