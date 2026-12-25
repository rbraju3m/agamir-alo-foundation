import { router, useForm, usePage } from '@inertiajs/react';
import {
    Box,
    Button,
    Checkbox,
    FileInput,
    Group,
    Image,
    SimpleGrid,
    Stack,
    Switch,
    Text,
    Textarea,
    TextInput,
} from '@mantine/core';
import { IconPencil } from '@tabler/icons-react';
import { useState } from 'react';

import { Card } from '@/components/Card';
import { Facts } from '@/components/Facts';
import { FormModal } from '@/components/FormModal';
import { PageHeader } from '@/components/PageHeader';
import { formatDigits, t, type Text as Label } from '@/lib/i18n';

type Settings = {
    name_bn: string;
    name_en: string;
    address_bn: string | null;
    address_en: string | null;
    mobile: string | null;
    email: string | null;
    registration_no: string | null;
};

type Parts = { activities: boolean; meetings: boolean };

export default function Organization({ settings, parts }: { settings: Settings; parts: Parts }) {
    const { organization } = usePage().props;
    const [editing, setEditing] = useState(false);

    return (
        <>
            <PageHeader title={t('Foundation details')} section={t('Settings')}>
                <Button leftSection={<IconPencil size={18} aria-hidden />} onClick={() => setEditing(true)}>
                    {t('Edit')}
                </Button>
            </PageHeader>
            <Box maw={860}>
                <Card title={settings.name_bn}>
                    <Facts
                        facts={[
                            [
                                t('Logo'),
                                organization.logo && (
                                    <Image src={organization.logo} alt={t('Logo')} w={64} h={64} fit="contain" />
                                ),
                            ],
                            [t('Name in English'), settings.name_en],
                            [t('Address in Bangla'), settings.address_bn],
                            [t('Address in English'), settings.address_en],
                            [t('Phone'), settings.mobile && formatDigits(settings.mobile)],
                            [t('Email'), settings.email],
                            [t('Registration number'), settings.registration_no],
                        ]}
                    />
                </Card>
                <Box mt="md">
                    <PartsCard parts={parts} />
                </Box>
            </Box>
            {editing && <DetailsForm settings={settings} onClose={() => setEditing(false)} />}
        </>
    );
}

/** What the foundation does not need is switched off, and comes back as it was. */
function PartsCard({ parts }: { parts: Parts }) {
    const [saving, setSaving] = useState(false);
    const names: Record<keyof Parts, [label: string, text: string]> = {
        activities: [t('Activities'), t('Programmes, their budget and who took part, and the reports about them.')],
        meetings: [t('Meetings'), t('Committee meetings, attendance and who was absent twice in a row.')],
    };

    return (
        <Card title={t('Parts in use')}>
            <Text c="dimmed" mb="md">
                {t('A part that is off is hidden from everyone. Nothing is deleted, and it can be switched on again.')}
            </Text>
            <Stack>
                {(Object.keys(names) as (keyof Parts)[]).map((part) => (
                    <Switch
                        key={part}
                        label={names[part][0]}
                        description={names[part][1]}
                        checked={parts[part]}
                        disabled={saving}
                        onChange={(event) =>
                            router.put(
                                '/settings/parts',
                                { ...parts, [part]: event.currentTarget.checked },
                                {
                                    preserveScroll: true,
                                    onStart: () => setSaving(true),
                                    onFinish: () => setSaving(false),
                                },
                            )
                        }
                    />
                ))}
            </Stack>
        </Card>
    );
}

function DetailsForm({ settings, onClose }: { settings: Settings; onClose: () => void }) {
    const { organization } = usePage().props;
    const form = useForm<{ [Field in keyof Settings]: string } & { logo: File | null; remove_logo: boolean }>({
        name_bn: settings.name_bn,
        name_en: settings.name_en,
        address_bn: settings.address_bn ?? '',
        address_en: settings.address_en ?? '',
        mobile: settings.mobile ?? '',
        email: settings.email ?? '',
        registration_no: settings.registration_no ?? '',
        logo: null,
        remove_logo: false,
    });
    const field = (name: keyof Settings, label: Label) => ({
        label: t(label),
        value: form.data[name],
        onChange: (event: { currentTarget: { value: string } }) => form.setData(name, event.currentTarget.value),
        error: form.errors[name],
    });

    return (
        <FormModal
            title={t('Foundation details')}
            size="xl"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post('/settings', { preserveScroll: true, onSuccess: onClose })}
        >
            <SimpleGrid cols={{ base: 1, sm: 2 }}>
                <TextInput {...field('name_bn', 'Name in Bangla')} required />
                <TextInput {...field('name_en', 'Name in English')} required />
                <Textarea {...field('address_bn', 'Address in Bangla')} autosize minRows={2} />
                <Textarea {...field('address_en', 'Address in English')} autosize minRows={2} />
                <TextInput {...field('mobile', 'Phone')} inputMode="tel" />
                <TextInput {...field('email', 'Email')} type="email" />
                <TextInput {...field('registration_no', 'Registration number')} />
            </SimpleGrid>
            <Group align="flex-end">
                {organization.logo && (
                    <Image src={organization.logo} alt={t('Logo')} w={64} h={64} fit="contain" radius="md" />
                )}
                <FileInput
                    flex={1}
                    label={t('Logo')}
                    description={t('PNG, JPG or WebP, up to 2 MB.')}
                    placeholder={t('Choose a file')}
                    accept="image/png,image/jpeg,image/webp"
                    clearable
                    value={form.data.logo}
                    onChange={(file) => form.setData('logo', file)}
                    error={form.errors.logo}
                />
            </Group>
            {organization.logo && (
                <Checkbox
                    label={t('Remove the logo')}
                    checked={form.data.remove_logo}
                    onChange={(event) => form.setData('remove_logo', event.currentTarget.checked)}
                />
            )}
        </FormModal>
    );
}
