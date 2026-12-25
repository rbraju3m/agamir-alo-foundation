import { useForm } from '@inertiajs/react';
import {
    ActionIcon,
    Alert,
    Button,
    Group,
    Progress,
    SegmentedControl,
    Select,
    SimpleGrid,
    Stack,
    Table,
    Text,
    TextInput,
    Timeline,
    Tooltip,
} from '@mantine/core';
import { IconChecklist, IconPencil, IconPlus, IconTrash } from '@tabler/icons-react';
import { useState } from 'react';

import { Card } from '@/components/Card';
import { ConfirmModal } from '@/components/ConfirmModal';
import { EntryTable } from '@/components/EntryTable';
import { Facts } from '@/components/Facts';
import { FileList, type FileInfo } from '@/components/FileList';
import { FormModal } from '@/components/FormModal';
import { MemberName } from '@/components/MemberName';
import { MemberSelect } from '@/components/MemberSelect';
import { PageHeader } from '@/components/PageHeader';
import { PhoneTable } from '@/components/PhoneTable';
import { StatusBadge } from '@/components/StatusBadge';
import { textField } from '@/lib/form';
import { formatDateTime, formatDigits, formatMoney, formatNumber, formatPeriod, nameOf, t } from '@/lib/i18n';
import { eventLabels, labelOf } from '@/lib/labels';
import { toPaisa } from '@/lib/money';
import { useAuth } from '@/lib/useAuth';
import type { Entry, MemberSummary } from '@/types';

import { ActivityForm } from './ActivityForm';
import type { Activity, ActivityChoices } from './types';

type Person = { id: number; member: MemberSummary; duty: string | null; participated: boolean | null };
type Props = ActivityChoices & {
    activity: Activity;
    people: Person[];
    files: FileInfo[];
    expenses: Entry[] | null;
    has_expenses: boolean;
    history: { id: number; event: string; at: string; by: string | null }[];
};

export default function ActivityPage(props: Props) {
    const { activity, people, files, expenses, has_expenses, types, teams, history } = props;
    const { can } = useAuth();
    const [open, setOpen] = useState<'edit' | 'delete' | 'add' | 'mark' | null>(null);
    const [removing, setRemoving] = useState<Person | null>(null);
    const mayChange = can('activities.manage');
    const url = `/activities/${activity.id}`;
    const close = () => setOpen(null);
    const budget = activity.estimated_budget === null ? null : (toPaisa(activity.estimated_budget) ?? 0);
    const spent = toPaisa(activity.spent) ?? 0;

    return (
        <>
            <PageHeader title={activity.name} section={t('Activities')}>
                {mayChange && (
                    <>
                        {!has_expenses && (
                            <Button variant="outline" color="red" onClick={() => setOpen('delete')}>
                                {t('Delete')}
                            </Button>
                        )}
                        <Button leftSection={<IconPencil size={18} aria-hidden />} onClick={() => setOpen('edit')}>
                            {t('Edit')}
                        </Button>
                    </>
                )}
            </PageHeader>
            <Stack>
                {activity.over_budget && (
                    <Alert color="orange">{t('The activity has cost more than its budget.')}</Alert>
                )}
                <SimpleGrid cols={{ base: 1, lg: 2 }}>
                    <Card title={t('Details')} action={<StatusBadge status={activity.status} />}>
                        <Facts
                            facts={[
                                [t('Number'), formatDigits(activity.code)],
                                [t('Activity type'), nameOf(activity.type)],
                                [t('Date'), formatPeriod(activity.starts_on, activity.ends_on)],
                                [t('Place'), activity.location],
                                [
                                    t('Responsible teams'),
                                    activity.teams
                                        .filter((team) => team.is_responsible)
                                        .map(nameOf)
                                        .join(', '),
                                ],
                                [
                                    t('Other teams that help'),
                                    activity.teams
                                        .filter((team) => !team.is_responsible)
                                        .map(nameOf)
                                        .join(', '),
                                ],
                                [t('Description'), activity.description],
                                [t('Notes'), activity.notes],
                            ]}
                        />
                    </Card>
                    <Stack>
                        <Card title={t('Budget and cost')}>
                            <Facts
                                facts={[
                                    [
                                        t('Estimated budget'),
                                        activity.estimated_budget && formatMoney(activity.estimated_budget),
                                    ],
                                    [
                                        t('Cost so far'),
                                        <Text key="spent" span fw={650}>
                                            {formatMoney(activity.spent)}
                                        </Text>,
                                    ],
                                ]}
                            />
                            {budget !== null && budget > 0 && (
                                <Progress
                                    mt="sm"
                                    value={Math.min(100, (spent / budget) * 100)}
                                    color={activity.over_budget ? 'orange' : undefined}
                                    aria-label={t('Budget and cost')}
                                />
                            )}
                        </Card>
                        <FileList
                            title={t('Papers and pictures')}
                            files={files}
                            url={`${url}/attachments`}
                            mayAdd={mayChange}
                            mayDelete={mayChange}
                        />
                    </Stack>
                </SimpleGrid>
                <Card
                    title={t('People (:count)', { count: formatNumber(people.length) })}
                    action={
                        mayChange && (
                            <Group gap="xs" className="no-print">
                                {people.length > 0 && (
                                    <Button
                                        variant="light"
                                        size="xs"
                                        leftSection={<IconChecklist size={16} aria-hidden />}
                                        onClick={() => setOpen('mark')}
                                    >
                                        {t('Who took part')}
                                    </Button>
                                )}
                                <Button
                                    variant="light"
                                    size="xs"
                                    leftSection={<IconPlus size={16} aria-hidden />}
                                    onClick={() => setOpen('add')}
                                >
                                    {t('Add')}
                                </Button>
                            </Group>
                        )
                    }
                >
                    {people.length === 0 ? (
                        <Text c="dimmed">{t('Nobody has been added yet.')}</Text>
                    ) : (
                        <PhoneTable minWidth={560}>
                            <Table>
                                <Table.Thead>
                                    <Table.Tr>
                                        <Table.Th>{t('Member')}</Table.Th>
                                        <Table.Th>{t('Duty')}</Table.Th>
                                        <Table.Th>{t('Took part')}</Table.Th>
                                        {mayChange && <Table.Th />}
                                    </Table.Tr>
                                </Table.Thead>
                                <Table.Tbody>
                                    {people.map((person) => (
                                        <Table.Tr key={person.id}>
                                            <Table.Td>
                                                <MemberName member={person.member} warn />
                                            </Table.Td>
                                            <Table.Td>{person.duty ?? '–'}</Table.Td>
                                            <Table.Td>
                                                {person.participated === null
                                                    ? t('Not marked')
                                                    : person.participated
                                                      ? t('Yes')
                                                      : t('No')}
                                            </Table.Td>
                                            {mayChange && (
                                                <Table.Td ta="right">
                                                    <Tooltip label={t('Remove')}>
                                                        <ActionIcon
                                                            variant="subtle"
                                                            color="red"
                                                            aria-label={`${t('Remove')}: ${nameOf(person.member)}`}
                                                            onClick={() => setRemoving(person)}
                                                        >
                                                            <IconTrash size={18} />
                                                        </ActionIcon>
                                                    </Tooltip>
                                                </Table.Td>
                                            )}
                                        </Table.Tr>
                                    ))}
                                </Table.Tbody>
                            </Table>
                        </PhoneTable>
                    )}
                </Card>
                {expenses && (
                    <Card title={t('Expenses')}>
                        {expenses.length === 0 ? (
                            <Text c="dimmed">
                                {t('No expense yet. Choose this activity when you write an expense.')}
                            </Text>
                        ) : (
                            <EntryTable entries={expenses} />
                        )}
                    </Card>
                )}
                {history.length > 0 && (
                    <Card title={t('What happened')}>
                        <Timeline bulletSize={14} lineWidth={2} active={0}>
                            {history.map((line) => (
                                <Timeline.Item key={line.id} title={labelOf(eventLabels, line.event)}>
                                    <Text size="sm" c="dimmed">
                                        {[formatDateTime(line.at), line.by].filter(Boolean).join(' · ')}
                                    </Text>
                                </Timeline.Item>
                            ))}
                        </Timeline>
                    </Card>
                )}
            </Stack>
            {open === 'edit' && <ActivityForm activity={activity} types={types} teams={teams} onClose={close} />}
            {open === 'add' && <PeopleForm url={url} teams={teams} onClose={close} />}
            {open === 'mark' && <ParticipationForm url={url} people={people} onClose={close} />}
            <ConfirmModal
                title={t('Delete activity')}
                text={t('Delete “:name” with its list of people and files? This cannot be undone.', {
                    name: activity.name,
                })}
                button={t('Delete')}
                action={open === 'delete' ? { method: 'delete', url } : null}
                onClose={close}
            />
            <ConfirmModal
                title={t('Remove')}
                text={t('Remove :name from this activity?', { name: removing ? nameOf(removing.member) : '' })}
                button={t('Remove')}
                action={removing && { method: 'delete', url: `${url}/members/${removing.id}` }}
                onClose={() => setRemoving(null)}
            />
        </>
    );
}

function PeopleForm({ url, teams, onClose }: { url: string; teams: Props['teams']; onClose: () => void }) {
    const [kind, setKind] = useState<'member' | 'team'>('member');
    const form = useForm({ member_id: null as number | null, team_id: null as string | null, duty: '' });

    return (
        <FormModal
            title={t('Add people')}
            size="md"
            button={t('Add')}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(`${url}/members`, { preserveScroll: true, onSuccess: onClose })}
        >
            <SegmentedControl
                fullWidth
                aria-label={t('Who')}
                value={kind}
                onChange={(value) => {
                    setKind(value as typeof kind);
                    form.setData((data) => ({ ...data, member_id: null, team_id: null }));
                }}
                data={[
                    { value: 'member', label: t('One member') },
                    { value: 'team', label: t('A whole team') },
                ]}
            />
            {kind === 'member' ? (
                <MemberSelect
                    label={t('Member')}
                    required
                    value={form.data.member_id}
                    onChange={(id) => form.setData('member_id', id)}
                    error={form.errors.member_id}
                />
            ) : (
                <Select
                    label={t('Team')}
                    description={t('Everyone who is in the team now is added. Those already here stay as they are.')}
                    required
                    searchable
                    data={teams
                        .filter((team) => team.is_active)
                        .map((team) => ({ value: String(team.id), label: nameOf(team) }))}
                    value={form.data.team_id}
                    onChange={(id) => form.setData('team_id', id)}
                    error={form.errors.team_id}
                />
            )}
            <TextInput
                {...textField(form, 'duty', 'Duty')}
                description={t('Such as giving out food or keeping the list.')}
                maxLength={150}
            />
        </FormModal>
    );
}

function ParticipationForm({ url, people, onClose }: { url: string; people: Person[]; onClose: () => void }) {
    const form = useForm({
        people: people.map(({ id, duty, participated }) => ({ id, duty: duty ?? '', participated })),
    });
    const errors = form.errors as Record<string, string>;
    const change = (id: number, changes: Partial<(typeof form.data.people)[number]>) =>
        form.setData((data) => ({
            ...data,
            people: data.people.map((person) => (person.id === id ? { ...person, ...changes } : person)),
        }));

    return (
        <FormModal
            title={t('Who took part')}
            size="xl"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.put(`${url}/participation`, { preserveScroll: true, onSuccess: onClose })}
        >
            {Object.values(errors)[0] && <Alert color="red">{Object.values(errors)[0]}</Alert>}
            <Group justify="flex-end">
                <Button
                    variant="light"
                    size="xs"
                    onClick={() =>
                        form.setData((data) => ({
                            ...data,
                            people: data.people.map((person) => ({ ...person, participated: true })),
                        }))
                    }
                >
                    {t('Everyone took part')}
                </Button>
            </Group>
            {people.map(({ id, member }, index) => {
                const person = form.data.people[index];

                return (
                    <SimpleGrid key={id} cols={{ base: 1, sm: 3 }} spacing="sm">
                        <MemberName member={member} />
                        <TextInput
                            aria-label={`${t('Duty')}: ${nameOf(member)}`}
                            placeholder={t('Duty')}
                            maxLength={150}
                            value={person?.duty ?? ''}
                            onChange={(event) => change(id, { duty: event.currentTarget.value })}
                        />
                        <SegmentedControl
                            aria-label={`${t('Took part')}: ${nameOf(member)}`}
                            value={person?.participated == null ? '' : person.participated ? '1' : '0'}
                            onChange={(value) => change(id, { participated: value === '' ? null : value === '1' })}
                            data={[
                                { value: '1', label: t('Yes') },
                                { value: '0', label: t('No') },
                                { value: '', label: t('Not marked') },
                            ]}
                        />
                    </SimpleGrid>
                );
            })}
        </FormModal>
    );
}
