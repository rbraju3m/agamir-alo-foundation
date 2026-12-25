import { useForm, usePage } from '@inertiajs/react';
import { Alert, Button, Group, SimpleGrid, Text, Textarea } from '@mantine/core';
import { TimeInput } from '@mantine/dates';
import { IconTool } from '@tabler/icons-react';
import { useState } from 'react';

import { dateField, textField } from '@/lib/form';
import { formatDate, formatDateTime, t, today } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';

import { ConfirmModal } from './ConfirmModal';
import { DateField } from './DateField';
import { FormModal } from './FormModal';

/** Until when, as it was written: a day, or a day with a time in Bangladesh. */
const untilText = (until: string) => {
    const [day = '', time] = until.split(' ');

    return time ? formatDateTime(`${day}T${time}:00+06:00`) : formatDate(day);
};

/** What people read on the sign-in page while they cannot work. */
export function MaintenanceNotice() {
    const { maintenance } = usePage().props;

    return (
        maintenance && (
            <Alert color="orange" icon={<IconTool aria-hidden />} title={t('The system is under maintenance.')} mb="md">
                <Text size="sm">{maintenance.message ?? t('Please come back a little later.')}</Text>
                {maintenance.until && (
                    <Text size="sm">{t('Expected back: :time', { time: untilText(maintenance.until) })}</Text>
                )}
            </Alert>
        )
    );
}

/** Reminds a Super Admin that nobody else can work now. */
export function MaintenanceBanner() {
    const { maintenance } = usePage().props;
    const { user } = useAuth();
    const [open, setOpen] = useState<'change' | 'stop' | null>(null);

    if (!maintenance || !user?.is_super_admin) {
        return null;
    }

    return (
        <>
            <Alert color="red" icon={<IconTool aria-hidden />} mb="lg" className="no-print">
                <Group justify="space-between">
                    <Text size="sm" fw={600}>
                        {t('Maintenance mode is on. Only Super Admins can work now.')}
                        {maintenance.until && ` ${t('Expected back: :time', { time: untilText(maintenance.until) })}`}
                    </Text>
                    <Group gap="xs">
                        <Button size="xs" variant="default" onClick={() => setOpen('change')}>
                            {t('Change')}
                        </Button>
                        <Button size="xs" color="red" onClick={() => setOpen('stop')}>
                            {t('Turn off')}
                        </Button>
                    </Group>
                </Group>
            </Alert>
            {open === 'change' && <MaintenanceForm onClose={() => setOpen(null)} />}
            <ConfirmModal
                title={t('Turn off maintenance mode')}
                text={t('Everyone can sign in and work again.')}
                button={t('Turn off')}
                color="green"
                action={open === 'stop' ? { method: 'delete', url: '/maintenance' } : null}
                onClose={() => setOpen(null)}
            />
        </>
    );
}

export function MaintenanceForm({ onClose }: { onClose: () => void }) {
    const { maintenance } = usePage().props;
    const [day, time] = maintenance?.until?.split(' ') ?? [];
    const form = useForm({
        message: maintenance?.message ?? '',
        until_date: (day ?? null) as string | null,
        until_time: time ?? '',
    });

    return (
        <FormModal
            title={t('Maintenance mode')}
            button={maintenance ? t('Save') : t('Turn on')}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.put('/maintenance', { preserveScroll: true, onSuccess: onClose })}
        >
            <Text size="sm">
                {t('Everyone except Super Admins is signed out and cannot sign in until you turn it off.')}
            </Text>
            <Textarea
                {...textField(form, 'message', 'Message for the others')}
                placeholder={t('Please come back a little later.')}
                autosize
                minRows={2}
                maxLength={500}
                data-autofocus
            />
            <SimpleGrid cols={{ base: 1, xs: 2 }}>
                <DateField {...dateField(form, 'until_date', 'Expected back on')} clearable minDate={today()} />
                <TimeInput {...textField(form, 'until_time', 'Time')} />
            </SimpleGrid>
        </FormModal>
    );
}
