import { Link, useForm } from '@inertiajs/react';
import { Anchor, Button, Checkbox, Stack, TextInput } from '@mantine/core';
import { IconEye, IconEyeOff, IconLock, IconUser } from '@tabler/icons-react';
import { useState } from 'react';

import { GuestLayout } from '@/layouts/GuestLayout';
import { t } from '@/lib/i18n';

export default function Login({ status, phone }: { status: string | null; phone: string | null }) {
    const form = useForm({ login: '', password: '', remember: false });
    const [shown, setShown] = useState(false);

    return (
        <GuestLayout title={t('Sign in')} status={status} phone={phone}>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/login', { onError: () => form.reset('password') });
                }}
            >
                <Stack>
                    <TextInput
                        label={t('Email or mobile number')}
                        leftSection={<IconUser size={24} aria-hidden />}
                        autoComplete="username"
                        autoCapitalize="none"
                        autoFocus
                        required
                        size="lg"
                        value={form.data.login}
                        onChange={(event) => form.setData('login', event.currentTarget.value)}
                        error={form.errors.login}
                    />
                    <div>
                        <TextInput
                            label={t('Password')}
                            type={shown ? 'text' : 'password'}
                            leftSection={<IconLock size={24} aria-hidden />}
                            autoComplete="current-password"
                            autoCapitalize="none"
                            required
                            size="lg"
                            value={form.data.password}
                            onChange={(event) => form.setData('password', event.currentTarget.value)}
                            error={form.errors.password}
                        />
                        <Button
                            variant="subtle"
                            mt={4}
                            px="xs"
                            leftSection={
                                shown ? <IconEyeOff size={22} aria-hidden /> : <IconEye size={22} aria-hidden />
                            }
                            onClick={() => setShown(!shown)}
                        >
                            {shown ? t('Hide the password') : t('Show the password')}
                        </Button>
                    </div>
                    <Checkbox
                        label={t('Stay signed in')}
                        checked={form.data.remember}
                        onChange={(event) => form.setData('remember', event.currentTarget.checked)}
                    />
                    <Button type="submit" size="xl" fz="lg" loading={form.processing}>
                        {t('Sign in')}
                    </Button>
                    <Anchor component={Link} href="/forgot-password" ta="center" py={6}>
                        {t('Forgot your password?')}
                    </Anchor>
                </Stack>
            </form>
        </GuestLayout>
    );
}
