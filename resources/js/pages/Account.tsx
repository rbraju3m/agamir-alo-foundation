import { useForm } from '@inertiajs/react';
import {
    Alert,
    Avatar,
    Badge,
    Button,
    Group,
    Paper,
    PasswordInput,
    SimpleGrid,
    Stack,
    Text,
    Title,
} from '@mantine/core';
import { IconCamera, IconKey } from '@tabler/icons-react';
import { useState, type ReactNode } from 'react';

import { AppearanceChoices } from '@/components/AppearancePicker';
import { Card } from '@/components/Card';
import { FormModal } from '@/components/FormModal';
import { NewPasswordFields } from '@/components/NewPasswordFields';
import { PageHeader } from '@/components/PageHeader';
import { PhotoField } from '@/components/PhotoField';
import { formatDigits, nameOf, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { Named } from '@/types';

type Props = {
    account: {
        name: string;
        email: string | null;
        mobile: string | null;
        /** Their own, or else the one of the member. */
        photo: string | null;
        has_own_photo: boolean;
        roles: Named[];
    };
};

export default function Account({ account }: Props) {
    const { user } = useAuth();
    const [open, setOpen] = useState(user?.must_change_password ?? false);
    const [picturing, setPicturing] = useState(false);

    return (
        <>
            <PageHeader title={t('My account')}>
                <Button leftSection={<IconKey size={18} aria-hidden />} onClick={() => setOpen(true)}>
                    {t('Change password')}
                </Button>
            </PageHeader>
            {user?.must_change_password && (
                <Alert color="gold" mb="lg" title={t('Choose your own password')}>
                    {t('Your password is temporary. Change it to start using the system.')}
                </Alert>
            )}
            <SimpleGrid cols={{ base: 1, lg: 2 }} spacing="lg">
                <Paper p="lg">
                    <Title order={2} size="h4" mb="md">
                        {t('Your details')}
                    </Title>
                    <Group mb="md">
                        <Avatar
                            src={account.photo}
                            name={account.name}
                            color="initials"
                            size={84}
                            radius="50%"
                            alt=""
                        />
                        <Button
                            variant="light"
                            leftSection={<IconCamera size={18} aria-hidden />}
                            onClick={() => setPicturing(true)}
                        >
                            {t('Change photo')}
                        </Button>
                    </Group>
                    <Stack gap="sm">
                        <Detail label={t('Name')}>{account.name}</Detail>
                        <Detail label={t('Email')}>{account.email ?? '–'}</Detail>
                        <Detail label={t('Mobile number')}>
                            {account.mobile ? formatDigits(account.mobile) : '–'}
                        </Detail>
                        <Detail label={t('Roles')}>
                            <Group gap={6}>
                                {account.roles.length === 0
                                    ? '–'
                                    : account.roles.map((role) => <Badge key={role.name}>{nameOf(role)}</Badge>)}
                            </Group>
                        </Detail>
                    </Stack>
                    <Text size="sm" c="dimmed" mt="md">
                        {t('Ask an administrator to change your name, email, mobile or roles.')}
                    </Text>
                </Paper>
                <Card title={t('Colours')}>
                    <Text size="sm" c="dimmed" mb="md">
                        {t('Your choice is kept in this browser.')}
                    </Text>
                    <AppearanceChoices />
                </Card>
            </SimpleGrid>
            {open && <PasswordForm onClose={() => setOpen(false)} />}
            {picturing && <PhotoForm account={account} onClose={() => setPicturing(false)} />}
        </>
    );
}

function PhotoForm({ account, onClose }: Props & { onClose: () => void }) {
    const form = useForm({ photo: null as File | null, remove_photo: false });

    return (
        <FormModal
            title={t('Change photo')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post('/account/photo', { preserveScroll: true, onSuccess: onClose })}
        >
            <PhotoField form={form} current={account.photo} removable={account.has_own_photo} size="lg" />
        </FormModal>
    );
}

function PasswordForm({ onClose }: { onClose: () => void }) {
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });

    return (
        <FormModal
            title={t('Change password')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.put('/account/password', { onError: () => form.reset(), onSuccess: onClose })}
        >
            <PasswordInput
                label={t('Current password')}
                autoComplete="current-password"
                required
                data-autofocus
                value={form.data.current_password}
                onChange={(event) => form.setData('current_password', event.currentTarget.value)}
                error={form.errors.current_password}
            />
            <NewPasswordFields
                data={form.data}
                errors={form.errors}
                onChange={(field, value) => form.setData(field, value)}
            />
        </FormModal>
    );
}

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <Text size="sm" c="dimmed">
                {label}
            </Text>
            <Text component="div">{children}</Text>
        </div>
    );
}
