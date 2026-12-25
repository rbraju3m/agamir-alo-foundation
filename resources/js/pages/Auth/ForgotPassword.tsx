import { Link, useForm } from '@inertiajs/react';
import { Anchor, Button, Stack, TextInput } from '@mantine/core';

import { GuestLayout } from '@/layouts/GuestLayout';
import { t } from '@/lib/i18n';

export default function ForgotPassword({ status }: { status: string | null }) {
    const form = useForm({ email: '' });

    return (
        <GuestLayout
            title={t('Forgot your password?')}
            text={t('We will email you a link to choose a new one. If you have no email here, ask an administrator.')}
            status={status}
        >
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/forgot-password');
                }}
            >
                <Stack>
                    <TextInput
                        label={t('Email')}
                        type="email"
                        autoComplete="email"
                        required
                        size="md"
                        value={form.data.email}
                        onChange={(event) => form.setData('email', event.currentTarget.value)}
                        error={form.errors.email}
                    />
                    <Button type="submit" size="md" loading={form.processing}>
                        {t('Email me the link')}
                    </Button>
                    <Anchor component={Link} href="/login" ta="center" size="sm">
                        {t('Back to sign in')}
                    </Anchor>
                </Stack>
            </form>
        </GuestLayout>
    );
}
