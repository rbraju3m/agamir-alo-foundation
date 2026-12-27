import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Group,
    Menu,
    Paper,
    Select,
    SimpleGrid,
    Stack,
    Table,
    Text,
    Textarea,
    Title,
} from '@mantine/core';
import { notifications } from '@mantine/notifications';
import { IconCalendarOff, IconPencil, IconPlus, IconTrash, IconUserShare } from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { ConfirmModal } from '@/components/ConfirmModal';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { EndModal } from '@/components/EndModal';
import { FormModal } from '@/components/FormModal';
import { MoreMenu } from '@/components/MoreMenu';
import { RowButton, RowMenu } from '@/components/RowButton';
import { MemberName } from '@/components/MemberName';
import { MemberSelect } from '@/components/MemberSelect';
import { PageHeader } from '@/components/PageHeader';
import { PersonCard } from '@/components/PersonCard';
import { StatusBadge } from '@/components/StatusBadge';
import { dateField, textField } from '@/lib/form';
import { formatNumber, formatPeriod, nameOf, t, today } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary, Named } from '@/types';

import { CommitteeForm, type Committee } from './CommitteeForm';

type Position = Named & { id: number; duty: string | null; is_exclusive: boolean };
type Place = {
    id: number;
    member: MemberSummary;
    position: Position;
    started_on: string;
    ended_on: string | null;
    end_reason: string | null;
    notes: string | null;
};
type Props = {
    committee: Committee;
    places: Place[];
    positions: Position[];
    will_end: { name_bn: string; name_en: string | null } | null;
};
type Open =
    'edit' | 'add' | 'start' | 'end' | 'delete' | { replace: Place } | { end: Place } | { remove: Place } | null;

export default function CommitteePage({ committee, places, positions, will_end }: Props) {
    const { can } = useAuth();
    const [open, setOpen] = useState<Open>(null);
    const close = () => setOpen(null);
    const manage = can('committees.manage');
    const draft = committee.status === 'draft';
    const earlier = committee.ends_on !== null && committee.ends_on < today();
    const url = `/committees/${committee.id}`;
    const chosen = open !== null && typeof open === 'object' ? open : null;
    const now = places.filter((place) => place.ended_on === null);
    const past = places.filter((place) => place.ended_on !== null);
    const groups =
        past.length === 0 ? [] : [{ title: committee.status === 'ended' ? null : t('Earlier members'), rows: past }];
    const startText = earlier
        ? t('Its dates are over, so it goes to the history. The current committee does not change.')
        : will_end
          ? t('“:name” ends on the day this one starts, and everyone in it leaves their position.', {
                name: nameOf({ name: will_end.name_en ?? will_end.name_bn, name_bn: will_end.name_bn }),
            })
          : t('The committee becomes active with the people in the list.');

    return (
        <>
            <PageHeader title={nameOf(committee)} section={t('Committees')}>
                {manage && (
                    <>
                        <Button
                            variant={draft ? 'light' : 'filled'}
                            leftSection={<IconPlus size={18} aria-hidden />}
                            onClick={() => setOpen('add')}
                        >
                            {t('Add member')}
                        </Button>
                        {draft && (
                            <Button onClick={() => setOpen('start')}>
                                {earlier ? t('Save to history') : t('Start committee')}
                            </Button>
                        )}
                        <MoreMenu>
                            <Menu.Item leftSection={<IconPencil size={18} />} onClick={() => setOpen('edit')}>
                                {t('Edit')}
                            </Menu.Item>
                            {draft && (
                                <Menu.Item
                                    color="red"
                                    leftSection={<IconTrash size={18} />}
                                    onClick={() => setOpen('delete')}
                                >
                                    {t('Delete draft')}
                                </Menu.Item>
                            )}
                            {committee.status === 'active' && (
                                <Menu.Item
                                    color="red"
                                    leftSection={<IconCalendarOff size={18} />}
                                    onClick={() => setOpen('end')}
                                >
                                    {t('End committee')}
                                </Menu.Item>
                            )}
                        </MoreMenu>
                    </>
                )}
            </PageHeader>
            <Stack>
                <Paper p="lg">
                    <Group gap="lg">
                        <StatusBadge status={committee.status} />
                        <Text>{committee.type === 'executive' ? t('Executive committee') : t('Sub-committee')}</Text>
                        <Text>{formatPeriod(committee.starts_on, committee.ends_on)}</Text>
                    </Group>
                    {committee.description && <Text mt="sm">{committee.description}</Text>}
                    {committee.notes && (
                        <Text mt="sm" c="dimmed">
                            {committee.notes}
                        </Text>
                    )}
                </Paper>
                {draft && (
                    <Alert color="yellow">
                        {t('This is a draft. Choose a position for everyone and check the dates, then start it.')}
                    </Alert>
                )}
                {places.length === 0 && (
                    <Paper>
                        <EmptyState text={t('Nobody is in this committee yet.')} />
                    </Paper>
                )}
                {now.length > 0 && (
                    <Stack gap="sm">
                        <Title order={2} size="h4">
                            {t('Members')} ({formatNumber(now.length)})
                        </Title>
                        <SimpleGrid cols={{ base: 1, sm: 2, xl: 3 }}>
                            {now.map((place, index) => (
                                <PersonCard
                                    key={place.id}
                                    member={place.member}
                                    serial={index + 1}
                                    corner={
                                        manage && (
                                            <PlaceActions place={place} status={committee.status} onOpen={setOpen} />
                                        )
                                    }
                                >
                                    {draft && manage ? (
                                        <PositionSelect place={place} positions={positions} url={url} />
                                    ) : (
                                        <Badge mt="sm" size="lg">
                                            {nameOf(place.position)}
                                        </Badge>
                                    )}
                                    {place.position.duty && (
                                        <Text size="sm" mt="xs">
                                            {place.position.duty}
                                        </Text>
                                    )}
                                    <Text size="sm" c="dimmed" mt="xs">
                                        {formatPeriod(place.started_on, place.ended_on, draft ? undefined : t('now'))}
                                    </Text>
                                    {place.notes && <Text size="sm">{place.notes}</Text>}
                                </PersonCard>
                            ))}
                        </SimpleGrid>
                    </Stack>
                )}
                {groups.map((group) => (
                    <Paper key={group.title ?? 'all'}>
                        {group.title && (
                            <Title order={2} size="h4" px="md" pt="md">
                                {group.title}
                            </Title>
                        )}
                        <PhoneTable minWidth={680}>
                            <Table>
                                <Table.Thead>
                                    <Table.Tr>
                                        <Table.Th w="26%">{t('Position')}</Table.Th>
                                        <Table.Th>{t('Name')}</Table.Th>
                                        <Table.Th>{t('Period')}</Table.Th>
                                    </Table.Tr>
                                </Table.Thead>
                                <Table.Tbody>
                                    {group.rows.map((place, index) => (
                                        <Table.Tr key={place.id}>
                                            <Table.Td fw={600}>{nameOf(place.position)}</Table.Td>
                                            <Table.Td>
                                                <MemberName member={place.member} serial={index + 1} />
                                            </Table.Td>
                                            <Table.Td>
                                                {formatPeriod(place.started_on, place.ended_on)}
                                                {[place.end_reason, place.notes].filter(Boolean).map((text) => (
                                                    <Text key={text} size="sm" c="dimmed">
                                                        {text}
                                                    </Text>
                                                ))}
                                            </Table.Td>
                                        </Table.Tr>
                                    ))}
                                </Table.Tbody>
                            </Table>
                        </PhoneTable>
                    </Paper>
                ))}
            </Stack>
            {open === 'edit' && <CommitteeForm committee={committee} onClose={close} />}
            {open === 'add' && (
                <PlaceForm committee={committee} earlier={earlier} positions={positions} onClose={close} />
            )}
            {open === 'end' && (
                <EndModal
                    title={t('End committee')}
                    text={t(
                        'Everyone in it leaves their position on the same day. The committee stays in the history.',
                    )}
                    url={`${url}/end`}
                    onClose={close}
                />
            )}
            {chosen && 'end' in chosen && (
                <EndModal
                    title={t('End assignment')}
                    text={`${nameOf(chosen.end.member)}: ${nameOf(chosen.end.position)}`}
                    url={`${url}/places/${chosen.end.id}/end`}
                    onClose={close}
                />
            )}
            {chosen && 'replace' in chosen && (
                <ReplaceForm
                    place={chosen.replace}
                    url={`${url}/places/${chosen.replace.id}/replace`}
                    onClose={close}
                />
            )}
            <ConfirmModal
                title={earlier ? t('Save to history') : t('Start committee')}
                text={startText}
                button={earlier ? t('Save to history') : t('Start committee')}
                color="green"
                action={open === 'start' ? { method: 'post', url: `${url}/start` } : null}
                onClose={close}
            />
            <ConfirmModal
                title={t('Delete draft')}
                text={t('The draft and its list of people are deleted. The members themselves stay.')}
                button={t('Delete')}
                action={open === 'delete' ? { method: 'delete', url } : null}
                onClose={close}
            />
            <ConfirmModal
                title={t('Remove')}
                text={
                    chosen && 'remove' in chosen
                        ? `${nameOf(chosen.remove.member)}: ${nameOf(chosen.remove.position)}`
                        : ''
                }
                button={t('Remove')}
                action={
                    chosen && 'remove' in chosen ? { method: 'delete', url: `${url}/places/${chosen.remove.id}` } : null
                }
                onClose={close}
            />
        </>
    );
}

/** Chosen on the card itself, because a new committee needs one for everybody. */
function PositionSelect({ place, positions, url }: { place: Place; positions: Position[]; url: string }) {
    const [saving, setSaving] = useState(false);

    return (
        <Select
            mt="sm"
            aria-label={`${t('Position')}: ${nameOf(place.member)}`}
            allowDeselect={false}
            disabled={saving}
            data={positions.map((position) => ({ value: String(position.id), label: nameOf(position) }))}
            value={String(place.position.id)}
            onChange={(id) =>
                router.put(
                    `${url}/places/${place.id}`,
                    { position_id: Number(id) },
                    {
                        preserveScroll: true,
                        preserveState: true,
                        onStart: () => setSaving(true),
                        onFinish: () => setSaving(false),
                        onError: (errors) =>
                            notifications.show({ color: 'red', message: Object.values(errors)[0] ?? '' }),
                    },
                )
            }
        />
    );
}

function PlaceActions({
    place,
    status,
    onOpen,
}: {
    place: Place;
    status: Committee['status'];
    onOpen: (open: Open) => void;
}) {
    if (status === 'draft') {
        return (
            <RowButton
                label={t('Remove')}
                of={nameOf(place.member)}
                color="red"
                icon={IconTrash}
                onClick={() => onOpen({ remove: place })}
            />
        );
    }

    return (
        status === 'active' && (
            <RowMenu of={nameOf(place.member)}>
                <Menu.Item leftSection={<IconUserShare size={18} />} onClick={() => onOpen({ replace: place })}>
                    {t('Give the position to someone else')}
                </Menu.Item>
                <Menu.Item
                    color="red"
                    leftSection={<IconCalendarOff size={18} />}
                    onClick={() => onOpen({ end: place })}
                >
                    {t('End assignment')}
                </Menu.Item>
            </RowMenu>
        )
    );
}

type PlaceFormProps = { committee: Committee; earlier: boolean; positions: Position[]; onClose: () => void };

function PlaceForm({ committee, earlier, positions, onClose }: PlaceFormProps) {
    const past = earlier || committee.status === 'ended';
    const form = useForm({
        member_id: null as number | null,
        position_id: null as string | null,
        started_on: (committee.status === 'active' && !past ? today() : committee.starts_on) as string | null,
        ended_on: (committee.status === 'ended' ? committee.ends_on : null) as string | null,
        notes: '',
    });

    return (
        <FormModal
            title={t('Add member')}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.post(`/committees/${committee.id}/assign`, { preserveScroll: true, onSuccess: onClose })
            }
        >
            <MemberSelect
                label={t('Member')}
                required
                all={past}
                value={form.data.member_id}
                onChange={(id) => form.setData('member_id', id)}
                error={form.errors.member_id}
            />
            <Select
                label={t('Position')}
                required
                searchable
                data={positions.map((position) => ({ value: String(position.id), label: nameOf(position) }))}
                value={form.data.position_id}
                onChange={(id) => form.setData('position_id', id)}
                error={form.errors.position_id}
            />
            <Group grow align="flex-start">
                <DateField {...dateField(form, 'started_on', 'From')} required />
                <DateField
                    {...dateField(form, 'ended_on', 'To')}
                    required={committee.status === 'ended'}
                    clearable
                    maxDate={today()}
                />
            </Group>
            <Textarea {...textField(form, 'notes', 'Notes')} autosize minRows={2} />
        </FormModal>
    );
}

function ReplaceForm({ place, url, onClose }: { place: Place; url: string; onClose: () => void }) {
    const form = useForm({ member_id: null as number | null, ended_on: today() as string | null, reason: '' });

    return (
        <FormModal
            title={t('Replace')}
            button={t('Replace')}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(url, { preserveScroll: true, onSuccess: onClose })}
        >
            <Text>
                {nameOf(place.position)}: {nameOf(place.member)}
            </Text>
            <MemberSelect
                label={t('New holder')}
                required
                value={form.data.member_id}
                onChange={(id) => form.setData('member_id', id)}
                error={form.errors.member_id ?? (form.errors as Partial<Record<string, string>>).position_id}
            />
            <DateField {...dateField(form, 'ended_on', 'Day of the change')} required maxDate={today()} />
            <Textarea {...textField(form, 'reason', 'Reason')} autosize minRows={2} />
        </FormModal>
    );
}
