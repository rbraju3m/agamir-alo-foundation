import { router, useForm } from '@inertiajs/react';
import {
    ActionIcon,
    Alert,
    Button,
    Checkbox,
    Group,
    Paper,
    SegmentedControl,
    Stack,
    Table,
    Text,
    Title,
    Tooltip,
} from '@mantine/core';
import { IconCalendarOff, IconPencil, IconPlus } from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { ConfirmModal } from '@/components/ConfirmModal';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { EndModal } from '@/components/EndModal';
import { FormModal } from '@/components/FormModal';
import { MemberName } from '@/components/MemberName';
import { MemberSelect } from '@/components/MemberSelect';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { dateField } from '@/lib/form';
import { formatDate, formatPeriod, formatNumber, nameOf, t, today } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary } from '@/types';

import { TeamForm, type Team } from './TeamForm';

type Place = {
    id: number;
    member: MemberSummary;
    role: 'leader' | 'member';
    started_on: string;
    ended_on: string | null;
    end_reason: string | null;
};
type Open = 'edit' | 'add' | 'leader' | 'activate' | 'deactivate' | Place | null;

export default function TeamPage({ team, places }: { team: Team; places: Place[] }) {
    const { can } = useAuth();
    const [open, setOpen] = useState<Open>(null);
    const close = () => setOpen(null);
    const manage = can('teams.manage');
    const url = `/teams/${team.id}`;
    const now = places.filter((place) => place.ended_on === null);
    const leader = now.find((place) => place.role === 'leader');
    const groups = [
        { title: t('People now'), rows: now },
        { title: t('Earlier'), rows: places.filter((place) => place.ended_on !== null) },
    ].filter((group) => group.rows.length > 0);

    return (
        <>
            <PageHeader title={nameOf(team)} section={t('Teams')}>
                {manage && (
                    <>
                        <Button
                            variant="default"
                            leftSection={<IconPencil size={18} aria-hidden />}
                            onClick={() => setOpen('edit')}
                        >
                            {t('Edit')}
                        </Button>
                        {team.status === 'inactive' ? (
                            <Button onClick={() => router.post(`${url}/reopen`)}>{t('Open again')}</Button>
                        ) : (
                            <>
                                <Button variant="outline" color="red" onClick={() => setOpen('deactivate')}>
                                    {t('Deactivate')}
                                </Button>
                                {leader && (
                                    <Button variant="default" onClick={() => setOpen('leader')}>
                                        {t('Change leader')}
                                    </Button>
                                )}
                                <Button
                                    variant={team.status === 'forming' ? 'light' : 'filled'}
                                    leftSection={<IconPlus size={18} aria-hidden />}
                                    onClick={() => setOpen('add')}
                                >
                                    {t('Add member')}
                                </Button>
                                {team.status === 'forming' && (
                                    <Button onClick={() => setOpen('activate')}>{t('Activate')}</Button>
                                )}
                            </>
                        )}
                    </>
                )}
            </PageHeader>
            <Stack>
                <Paper p="lg">
                    <Group gap="lg">
                        <StatusBadge status={team.status} />
                        <Text>
                            {t(':count of :size people', {
                                count: formatNumber(now.length),
                                size: formatNumber(team.size),
                            })}
                        </Text>
                        <Text>{t('Formed on :date', { date: formatDate(team.formed_on) })}</Text>
                    </Group>
                    {team.description && <Text mt="sm">{team.description}</Text>}
                    {team.notes && (
                        <Text mt="sm" c="dimmed">
                            {team.notes}
                        </Text>
                    )}
                </Paper>
                {team.status !== 'inactive' && leader?.member.status !== 'active' && (
                    <Alert color="yellow">{t('This team needs a leader who is an active member.')}</Alert>
                )}
                {groups.length === 0 && (
                    <Paper>
                        <EmptyState text={t('Nobody is in this team yet.')} />
                    </Paper>
                )}
                {groups.map((group) => (
                    <Paper key={group.title}>
                        <Title order={2} size="h4" px="md" pt="md">
                            {group.title}
                        </Title>
                        <PhoneTable minWidth={600}>
                            <Table>
                                <Table.Thead>
                                    <Table.Tr>
                                        <Table.Th>{t('Name')}</Table.Th>
                                        <Table.Th>{t('Role in the team')}</Table.Th>
                                        <Table.Th>{t('Period')}</Table.Th>
                                        <Table.Th />
                                    </Table.Tr>
                                </Table.Thead>
                                <Table.Tbody>
                                    {group.rows.map((place) => (
                                        <Table.Tr key={place.id}>
                                            <Table.Td>
                                                <MemberName member={place.member} warn={place.ended_on === null} />
                                            </Table.Td>
                                            <Table.Td fw={place.role === 'leader' ? 600 : undefined}>
                                                {place.role === 'leader' ? t('Leader') : t('Member')}
                                            </Table.Td>
                                            <Table.Td>
                                                {formatPeriod(place.started_on, place.ended_on, t('now'))}
                                                {place.end_reason && (
                                                    <Text size="sm" c="dimmed">
                                                        {place.end_reason}
                                                    </Text>
                                                )}
                                            </Table.Td>
                                            <Table.Td ta="right">
                                                {manage &&
                                                    place.ended_on === null &&
                                                    !(place.role === 'leader' && team.status === 'active') && (
                                                        <Tooltip label={t('End')}>
                                                            <ActionIcon
                                                                variant="subtle"
                                                                color="red"
                                                                aria-label={`${t('End')}: ${nameOf(place.member)}`}
                                                                onClick={() => setOpen(place)}
                                                            >
                                                                <IconCalendarOff size={18} />
                                                            </ActionIcon>
                                                        </Tooltip>
                                                    )}
                                            </Table.Td>
                                        </Table.Tr>
                                    ))}
                                </Table.Tbody>
                            </Table>
                        </PhoneTable>
                    </Paper>
                ))}
            </Stack>
            {open === 'edit' && <TeamForm team={team} onClose={close} />}
            {open === 'add' && <PlaceForm url={`${url}/assign`} needsLeader={!leader} onClose={close} />}
            {open === 'leader' && leader && <LeaderForm url={`${url}/leader`} old={leader} onClose={close} />}
            {open === 'deactivate' && (
                <EndModal
                    title={t('Deactivate team')}
                    text={t('Everyone leaves the team on this day. Its history stays, and it can be opened again.')}
                    button={t('Deactivate')}
                    url={`${url}/deactivate`}
                    onClose={close}
                />
            )}
            {open !== null && typeof open === 'object' && (
                <EndModal
                    title={t('End assignment')}
                    text={nameOf(open.member)}
                    url={`${url}/places/${open.id}/end`}
                    onClose={close}
                />
            )}
            <ConfirmModal
                title={t('Activate team')}
                text={t('An active team always keeps a leader.')}
                button={t('Activate')}
                color="green"
                action={open === 'activate' ? { method: 'post', url: `${url}/activate` } : null}
                onClose={close}
            />
        </>
    );
}

function PlaceForm({ url, needsLeader, onClose }: { url: string; needsLeader: boolean; onClose: () => void }) {
    const form = useForm({
        member_id: null as number | null,
        role: needsLeader ? 'leader' : 'member',
        started_on: today() as string | null,
    });

    return (
        <FormModal
            title={t('Add member')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(url, { preserveScroll: true, onSuccess: onClose })}
        >
            <MemberSelect
                label={t('Member')}
                required
                value={form.data.member_id}
                onChange={(id) => form.setData('member_id', id)}
                error={form.errors.member_id}
            />
            {needsLeader && (
                <SegmentedControl
                    aria-label={t('Role in the team')}
                    value={form.data.role}
                    onChange={(role) => form.setData('role', role)}
                    data={[
                        { value: 'leader', label: t('Leader') },
                        { value: 'member', label: t('Member') },
                    ]}
                />
            )}
            <DateField {...dateField(form, 'started_on', 'From')} required maxDate={today()} />
        </FormModal>
    );
}

function LeaderForm({ url, old, onClose }: { url: string; old: Place; onClose: () => void }) {
    const form = useForm({
        member_id: null as number | null,
        started_on: today() as string | null,
        old_stays: old.member.status === 'active',
    });

    return (
        <FormModal
            title={t('Change leader')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(url, { preserveScroll: true, onSuccess: onClose })}
        >
            <Text>{t('Leader now: :name', { name: nameOf(old.member) })}</Text>
            <MemberSelect
                label={t('New leader')}
                required
                value={form.data.member_id}
                onChange={(id) => form.setData('member_id', id)}
                error={form.errors.member_id ?? (form.errors as Partial<Record<string, string>>).ended_on}
            />
            <DateField {...dateField(form, 'started_on', 'Day of the change')} required maxDate={today()} />
            <Checkbox
                label={t('The old leader stays in the team as a member')}
                disabled={old.member.status !== 'active'}
                checked={form.data.old_stays}
                onChange={(event) => form.setData('old_stays', event.currentTarget.checked)}
            />
        </FormModal>
    );
}
