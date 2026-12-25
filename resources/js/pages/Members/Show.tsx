import { Link, useForm } from '@inertiajs/react';
import {
    ActionIcon,
    Alert,
    Anchor,
    Avatar,
    Badge,
    Button,
    FileInput,
    Group,
    SimpleGrid,
    Stack,
    Text,
    TextInput,
    Timeline,
    Tooltip,
} from '@mantine/core';
import { useMediaQuery } from '@mantine/hooks';
import { IconFile, IconMail, IconPhone, IconPencil, IconPlus, IconPrinter, IconTrash } from '@tabler/icons-react';
import { useState } from 'react';

import { Card } from '@/components/Card';
import { ConfirmModal } from '@/components/ConfirmModal';
import { EntryTable } from '@/components/EntryTable';
import { Facts } from '@/components/Facts';
import { FormModal } from '@/components/FormModal';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { Sunrise } from '@/components/Sunrise';
import { textField } from '@/lib/form';
import {
    formatDate,
    formatPeriod,
    formatDateTime,
    formatDigits,
    formatMoney,
    formatNumber,
    nameOf,
    t,
} from '@/lib/i18n';
import { genderLabels, labelOf, statusLabels } from '@/lib/labels';
import { useAuth } from '@/lib/useAuth';
import type { Ability, Entry, MemberStatus, Named } from '@/types';

import { MemberForm, type MemberTypes } from './Form';
import { LoginCard, type Login } from './LoginCard';
import { DecisionForm, StatusForm } from './StatusForms';
import type { MemberDetails } from './types';

export type Responsibility = {
    kind: 'committee' | 'advisor' | 'team';
    id: number | null;
    place: string;
    place_bn: string;
    role: string;
    role_bn: string;
    started_on: string;
    ended_on: string | null;
};
type Document = { id: number; title: string; mime: string; size: number; added_at: string };
type StatusChange = {
    id: number;
    from: MemberStatus | null;
    to: MemberStatus;
    on: string;
    reason: string | null;
    hearing_note: string | null;
    by: string | null;
};
type Props = {
    member: MemberDetails & {
        type: Named;
        has_nid: boolean;
        approved_by: string | null;
        approved_at: string | null;
        user: string | null;
        imported: boolean;
    };
    types: MemberTypes;
    /** Null for someone who may not see users. */
    login: Login | null;
    /** Null for someone who may not see activities. */
    activities:
        | {
              id: number;
              name: string;
              starts_on: string;
              status: string;
              duty: string | null;
              participated: boolean | null;
          }[]
        | null;
    next_statuses: MemberStatus[];
    responsibilities: Responsibility[];
    past: Responsibility[];
    status_history: StatusChange[];
    type_history: { id: number; to: Named; on: string; by: string | null }[];
    documents: Document[] | null;
    contributions: { total: string; entries: Entry[] } | null;
    fees: { owed: string; months: number } | null;
};

const pages = {
    committee: { href: '/committees', ability: 'committees.view' },
    team: { href: '/teams', ability: 'teams.view' },
    advisor: { href: '/advisors', ability: 'advisors.view' },
} satisfies Record<Responsibility['kind'], { href: string; ability: Ability }>;

export default function MemberProfile(props: Props) {
    const {
        member,
        types,
        login,
        activities,
        next_statuses,
        responsibilities,
        past,
        status_history,
        type_history,
        documents,
        contributions,
        fees,
    } = props;
    const { can } = useAuth();
    const [open, setOpen] = useState<'edit' | 'status' | 'approve' | 'reject' | null>(null);
    const close = () => setOpen(null);
    const isPhone = useMediaQuery('(max-width: 36em)');
    const pending = member.status === 'pending';
    const name = nameOf(member);
    const address = (kind: 'present' | 'permanent') =>
        [member[`${kind}_village`], member[`${kind}_post`], member[`${kind}_thana`], member[`${kind}_district`]]
            .filter(Boolean)
            .join(', ');

    return (
        <>
            <PageHeader title={name} section={t('Members')}>
                <Button
                    variant="default"
                    leftSection={<IconPrinter size={18} aria-hidden />}
                    onClick={() => window.print()}
                >
                    {t('Print')}
                </Button>
                {can('members.update') && (
                    <Button
                        onClick={() => setOpen('edit')}
                        variant="default"
                        leftSection={<IconPencil size={18} aria-hidden />}
                    >
                        {t('Edit')}
                    </Button>
                )}
                {pending && can('members.approve') && (
                    <>
                        <Button variant="outline" color="red" onClick={() => setOpen('reject')}>
                            {t('Reject')}
                        </Button>
                        <Button onClick={() => setOpen('approve')}>{t('Approve')}</Button>
                    </>
                )}
                {!pending && next_statuses.length > 0 && can('members.change_status') && (
                    <Button onClick={() => setOpen('status')}>{t('Change status')}</Button>
                )}
            </PageHeader>
            <Stack>
                <Sunrise p={{ base: 'md', sm: 'xl' }}>
                    <Group gap="lg" wrap="nowrap" align="center">
                        <Avatar
                            src={member.photo}
                            name={name}
                            size={isPhone ? 72 : 112}
                            radius="50%"
                            alt={name}
                            color="initials"
                            variant="white"
                            bd="3px solid gold.4"
                            style={{ flex: 'none' }}
                        />
                        <div>
                            <Text fw={700} fz={{ base: 'xl', sm: 28 }} lh={1.3}>
                                {member.name_bn}
                            </Text>
                            {member.name_en && <Text opacity={0.85}>{member.name_en}</Text>}
                            <Group gap="xs" mt="sm">
                                <StatusBadge status={member.status} />
                                <Badge variant="white">
                                    {t('Member no. :number', { number: formatDigits(String(member.member_no)) })}
                                </Badge>
                                <Badge variant="white">{nameOf(member.type)}</Badge>
                                {member.imported && <Badge variant="white">{t('From old records')}</Badge>}
                            </Group>
                            {(member.mobile || member.email) && (
                                <Group gap="xs" mt="md" className="no-print">
                                    {member.mobile && (
                                        <Button
                                            component="a"
                                            href={`tel:${member.mobile}`}
                                            size="xs"
                                            variant="white"
                                            leftSection={<IconPhone size={16} aria-hidden />}
                                        >
                                            {t('Call')}
                                        </Button>
                                    )}
                                    {member.email && (
                                        <Button
                                            component="a"
                                            href={`mailto:${member.email}`}
                                            size="xs"
                                            variant="white"
                                            leftSection={<IconMail size={16} aria-hidden />}
                                        >
                                            {t('Send email')}
                                        </Button>
                                    )}
                                </Group>
                            )}
                        </div>
                    </Group>
                </Sunrise>
                {responsibilities.length > 0 && member.status !== 'active' && (
                    <Alert color="orange">
                        {t('This member is not active but still holds places. Decide about each one.')}
                    </Alert>
                )}
                <SimpleGrid cols={{ base: 1, lg: 2 }}>
                    <Card title={t('Details')}>
                        <Facts
                            facts={[
                                [t("Father's name"), member.father_name],
                                [t("Mother's name"), member.mother_name],
                                [t('Date of birth'), member.date_of_birth && formatDate(member.date_of_birth)],
                                [t('Gender'), member.gender && labelOf(genderLabels, member.gender)],
                                [t('Occupation'), member.occupation],
                                [
                                    t('NID number'),
                                    member.nid ? formatDigits(member.nid) : member.has_nid ? t('Recorded') : null,
                                ],
                                [t('Joined on'), formatDate(member.joined_on)],
                                [
                                    t('Approved'),
                                    member.approved_at &&
                                        [formatDateTime(member.approved_at), member.approved_by]
                                            .filter(Boolean)
                                            .join(' · '),
                                ],
                                ...(login ? [] : [[t('Signs in as'), member.user] satisfies [string, string | null]]),
                                [t('Notes'), member.notes],
                            ]}
                        />
                    </Card>
                    <Card title={t('Contact')}>
                        <Facts
                            facts={[
                                [t('Mobile number'), member.mobile && formatDigits(member.mobile)],
                                [t('Second mobile number'), member.alt_mobile && formatDigits(member.alt_mobile)],
                                [t('Email'), member.email],
                                [t('Present address'), address('present')],
                                [t('Permanent address'), address('permanent')],
                                [
                                    t('Emergency contact'),
                                    [
                                        member.emergency_name,
                                        member.emergency_mobile && formatDigits(member.emergency_mobile),
                                    ]
                                        .filter(Boolean)
                                        .join(' · '),
                                ],
                            ]}
                        />
                    </Card>
                    <Card title={t('Responsibilities')}>
                        {responsibilities.length + past.length === 0 ? (
                            <Text c="dimmed">{t('No committee, council or team yet.')}</Text>
                        ) : (
                            <Stack gap="sm">
                                {[...responsibilities, ...past].map((item, index) => (
                                    <ResponsibilityLine key={index} item={item} />
                                ))}
                            </Stack>
                        )}
                    </Card>
                    {login && <LoginCard login={login} member={member} />}
                    {documents && <Documents id={member.id} documents={documents} />}
                    <Card title={t('Status history')}>
                        <Timeline bulletSize={14} lineWidth={2} active={0}>
                            {status_history.map((change) => (
                                <Timeline.Item key={change.id} title={labelOf(statusLabels, change.to)}>
                                    <Text size="sm" c="dimmed">
                                        {[formatDate(change.on), change.by].filter(Boolean).join(' · ')}
                                    </Text>
                                    {change.reason && <Text size="sm">{change.reason}</Text>}
                                    {change.hearing_note && (
                                        <Text size="sm">{t('Defence: :note', { note: change.hearing_note })}</Text>
                                    )}
                                </Timeline.Item>
                            ))}
                        </Timeline>
                    </Card>
                    <Card title={t('Type history')}>
                        <Timeline bulletSize={14} lineWidth={2} active={0}>
                            {type_history.map((change) => (
                                <Timeline.Item key={change.id} title={nameOf(change.to)}>
                                    <Text size="sm" c="dimmed">
                                        {[formatDate(change.on), change.by].filter(Boolean).join(' · ')}
                                    </Text>
                                </Timeline.Item>
                            ))}
                        </Timeline>
                    </Card>
                </SimpleGrid>
                {activities && activities.length > 0 && (
                    <Card title={t('Activities')}>
                        <Stack gap="sm">
                            {activities.map((activity) => (
                                <Group key={activity.id} justify="space-between">
                                    <div>
                                        <Anchor component={Link} href={`/activities/${activity.id}`} fw={600}>
                                            {activity.name}
                                        </Anchor>
                                        <Text size="sm" c="dimmed">
                                            {[formatDate(activity.starts_on), activity.duty]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </Text>
                                    </div>
                                    <Group gap="md">
                                        {activity.participated !== null && (
                                            <Text size="sm">
                                                {activity.participated ? t('Took part') : t('Did not take part')}
                                            </Text>
                                        )}
                                        <StatusBadge status={activity.status} />
                                    </Group>
                                </Group>
                            ))}
                        </Stack>
                    </Card>
                )}
                {fees && (
                    <Card
                        title={t('Monthly fees')}
                        action={
                            <Anchor component={Link} href={`/fees/members/${member.id}`} className="no-print" size="sm">
                                {t('See all')}
                            </Anchor>
                        }
                    >
                        <Text>
                            {fees.months === 0
                                ? t('Owes nothing')
                                : t('Owes :amount for :count months.', {
                                      amount: formatMoney(fees.owed),
                                      count: formatNumber(fees.months),
                                  })}
                        </Text>
                    </Card>
                )}
                {contributions && (
                    <Card
                        title={t('Contributions')}
                        action={<Text fw={650}>{t('Total: :count', { count: formatMoney(contributions.total) })}</Text>}
                    >
                        {contributions.entries.length === 0 ? (
                            <Text c="dimmed">{t('Nothing has been recorded yet.')}</Text>
                        ) : (
                            <>
                                <EntryTable entries={contributions.entries} hide={['party']} />
                                <Anchor
                                    component={Link}
                                    href={`/transactions?member=${member.id}`}
                                    className="no-print"
                                    size="sm"
                                >
                                    {t('See all')}
                                </Anchor>
                            </>
                        )}
                    </Card>
                )}
            </Stack>
            {open === 'edit' && <MemberForm member={member} types={types} onClose={close} />}
            {open === 'status' && (
                <StatusForm id={member.id} next={next_statuses} responsibilities={responsibilities} onClose={close} />
            )}
            {(open === 'approve' || open === 'reject') && (
                <DecisionForm id={member.id} approve={open === 'approve'} onClose={close} />
            )}
        </>
    );
}

function ResponsibilityLine({ item }: { item: Responsibility }) {
    const { can } = useAuth();
    const place = nameOf({ name: item.place, name_bn: item.place_bn });
    const { href, ability } = pages[item.kind];

    return (
        <Group justify="space-between" wrap="nowrap" align="flex-start">
            <div>
                <Text fw={600}>{nameOf({ name: item.role, name_bn: item.role_bn })}</Text>
                {can(ability) ? (
                    <Anchor component={Link} size="sm" href={item.id === null ? href : `${href}/${item.id}`}>
                        {place}
                    </Anchor>
                ) : (
                    <Text size="sm">{place}</Text>
                )}
            </div>
            <Text size="sm" c="dimmed" ta="right">
                {formatPeriod(item.started_on, item.ended_on, t('now'))}
            </Text>
        </Group>
    );
}

function Documents({ id, documents }: { id: number; documents: Document[] }) {
    const [adding, setAdding] = useState(false);
    const [deleting, setDeleting] = useState<Document | null>(null);

    return (
        <Card
            title={t('Documents')}
            action={
                <Button
                    className="no-print"
                    variant="subtle"
                    size="compact-sm"
                    leftSection={<IconPlus size={16} aria-hidden />}
                    onClick={() => setAdding(true)}
                >
                    {t('Add')}
                </Button>
            }
        >
            {documents.length === 0 && <Text c="dimmed">{t('No documents yet.')}</Text>}
            <Stack gap="sm">
                {documents.map((document) => (
                    <Group key={document.id} justify="space-between" wrap="nowrap">
                        <Group gap="sm" wrap="nowrap">
                            <IconFile size={20} aria-hidden />
                            <div>
                                <Anchor href={`/members/${id}/documents/${document.id}`} target="_blank" fw={600}>
                                    {document.title}
                                </Anchor>
                                <Text size="sm" c="dimmed">
                                    {formatDateTime(document.added_at)} ·{' '}
                                    {t(':size KB', { size: formatNumber(Math.ceil(document.size / 1024)) })}
                                </Text>
                            </div>
                        </Group>
                        <Tooltip label={t('Delete')}>
                            <ActionIcon
                                className="no-print"
                                variant="subtle"
                                color="red"
                                aria-label={`${t('Delete')}: ${document.title}`}
                                onClick={() => setDeleting(document)}
                            >
                                <IconTrash size={18} />
                            </ActionIcon>
                        </Tooltip>
                    </Group>
                ))}
            </Stack>
            {adding && <DocumentForm id={id} onClose={() => setAdding(false)} />}
            <ConfirmModal
                title={t('Delete document')}
                text={t('Delete “:name” and its file? This cannot be undone.', { name: deleting?.title ?? '' })}
                button={t('Delete')}
                action={deleting && { method: 'delete', url: `/members/${id}/documents/${deleting.id}` }}
                onClose={() => setDeleting(null)}
            />
        </Card>
    );
}

function DocumentForm({ id, onClose }: { id: number; onClose: () => void }) {
    const form = useForm({ title: '', file: null as File | null });

    return (
        <FormModal
            title={t('Add document')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(`/members/${id}/documents`, { preserveScroll: true, onSuccess: onClose })}
        >
            <TextInput {...textField(form, 'title', 'What it is')} required data-autofocus />
            <FileInput
                label={t('File')}
                description={t('PDF, PNG, JPG or WebP, up to 10 MB.')}
                placeholder={t('Choose a file')}
                accept="application/pdf,image/png,image/jpeg,image/webp"
                required
                value={form.data.file}
                onChange={(file) => form.setData('file', file)}
                error={form.errors.file}
            />
        </FormModal>
    );
}
