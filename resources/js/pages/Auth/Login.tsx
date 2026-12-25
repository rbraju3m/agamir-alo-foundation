import { Link, useForm } from '@inertiajs/react';
import { Anchor, Button, Checkbox, Group, PasswordInput, Stack, TextInput } from '@mantine/core';
import { IconLock, IconUser } from '@tabler/icons-react';

import { GuestLayout } from '@/layouts/GuestLayout';
import { t } from '@/lib/i18n';

export default function Login({ status }: { status: string | null }) {
    const form = useForm({ login: '', password: '', remember: false });

    return (
        <GuestLayout title={t('Sign in')} status={status}>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/login', { onError: () => form.reset('password') });
                }}
            >
                <Stack>
                    <TextInput
                        label={t('Email or mobile number')}
                        leftSection={<IconUser size={20} aria-hidden />}
                        autoComplete="username"
                        autoFocus
                        required
                        size="md"
                        value={form.data.login}
                        onChange={(event) => form.setData('login', event.currentTarget.value)}
                        error={form.errors.login}
                    />
                    <PasswordInput
                        label={t('Password')}
                        leftSection={<IconLock size={20} aria-hidden />}
                        autoComplete="current-password"
                        required
                        size="md"
                        value={form.data.password}
                        onChange={(event) => form.setData('password', event.currentTarget.value)}
                        error={form.errors.password}
                    />
                    <Group justify="space-between">
                        <Checkbox
                            label={t('Stay signed in')}
                            checked={form.data.remember}
                            onChange={(event) => form.setData('remember', event.currentTarget.checked)}
                        />
                        <Anchor component={Link} href="/forgot-password" size="sm">
                            {t('Forgot your password?')}
                        </Anchor>
                    </Group>
                    <Button type="submit" size="md" loading={form.processing}>
                        {t('Sign in')}
                    </Button>
                </Stack>
            </form>
        </GuestLayout>
    );
}
