import { Link } from '@inertiajs/react';
import { Anchor, Badge, Button, Group, Modal, Paper, Table, Text, Title } from '@mantine/core';
import { useState } from 'react';

import { AuditDetails, eventColors, subjectOf, type Log } from '@/components/AuditDetails';
import { EmptyState } from '@/components/EmptyState';
import { Facts } from '@/components/Facts';
import { ListFooter } from '@/components/ListFooter';
import { PageHeader } from '@/components/PageHeader';
import { PhoneTable } from '@/components/PhoneTable';
import { deviceOf, SignInState, systemOf, type SignIn } from '@/components/SignInParts';
import { formatDateTime, t } from '@/lib/i18n';
import { eventLabels, labelOf, moduleLabels } from '@/lib/labels';
import { placeOf } from '@/lib/nav';
import type { Paginated } from '@/types';

type Visit = { at: string; path: string; subject: string | null };
type Step = { key: string } & ({ visit: Visit; change: null } | { visit: null; change: Log });
type Props = { sign_in: SignIn & { user_agent: string | null; is_remembered: boolean }; steps: Paginated<Step> };

/** What people call a page. One that is not in the menu keeps its address. */
const pageOf = (path: string) => (path === '/account' ? t('My account') : (placeOf(path)?.label ?? path));
const isFile = (path: string) => /\/(documents|attachments)\//.test(path);

export default function SignInPage({ sign_in, steps }: Props) {
    const [open, setOpen] = useState<Log | null>(null);

    return (
        <>
            <PageHeader title={sign_in.user ?? '–'} section={t('Sign-ins and activity')}>
                <Button component={Link} href={`/sign-ins?user=${sign_in.user_id}`} variant="default">
                    {t('All sign-ins of this person')}
                </Button>
            </PageHeader>
            <Paper p="md" mb="lg">
                <Facts
                    facts={[
                        [t('Now'), <SignInState key="state" state={sign_in.state} />],
                        [t('Device'), deviceOf(sign_in).name],
                        [t('System and browser'), systemOf(sign_in)],
                        [t('IP address'), sign_in.ip],
                        [
                            t('Signed in at'),
                            formatDateTime(sign_in.at) +
                                (sign_in.is_remembered ? ` (${t('by itself, as they chose to stay signed in')})` : ''),
                        ],
                        [t('Last seen'), formatDateTime(sign_in.last_seen_at)],
                        [t('Signed out at'), sign_in.ended_at && formatDateTime(sign_in.ended_at)],
                        [
                            t('What the browser says about itself'),
                            <Text key="agent" size="sm" c="dimmed" style={{ overflowWrap: 'anywhere' }}>
                                {sign_in.user_agent ?? '–'}
                            </Text>,
                        ],
                    ]}
                />
            </Paper>
            <Paper>
                <Title order={2} size="h4" p="md">
                    {t('What they did')}
                </Title>
                {steps.data.length === 0 ? (
                    <EmptyState text={t('Nothing was recorded for this choice.')} />
                ) : (
                    <PhoneTable minWidth={640}>
                        <Table highlightOnHover>
                            <Table.Thead>
                                <Table.Tr>
                                    <Table.Th>{t('Time')}</Table.Th>
                                    <Table.Th>{t('What happened')}</Table.Th>
                                    <Table.Th>{t('Where')}</Table.Th>
                                    <Table.Th />
                                </Table.Tr>
                            </Table.Thead>
                            <Table.Tbody>
                                {steps.data.map(({ key, visit, change }) =>
                                    visit ? (
                                        <Table.Tr key={key}>
                                            <Table.Td>{formatDateTime(visit.at)}</Table.Td>
                                            <Table.Td>
                                                <Badge color="gray" variant="light">
                                                    {isFile(visit.path) ? t('Opened a file') : t('Opened a page')}
                                                </Badge>
                                            </Table.Td>
                                            <Table.Td>
                                                {isFile(visit.path) ? (
                                                    pageOf(visit.path)
                                                ) : (
                                                    <Anchor component={Link} href={visit.path} c="inherit">
                                                        {pageOf(visit.path)}
                                                    </Anchor>
                                                )}
                                                {visit.subject && (
                                                    <Text size="sm" c="dimmed">
                                                        {visit.subject}
                                                    </Text>
                                                )}
                                            </Table.Td>
                                            <Table.Td />
                                        </Table.Tr>
                                    ) : (
                                        <Table.Tr key={key}>
                                            <Table.Td>{formatDateTime(change.at)}</Table.Td>
                                            <Table.Td>
                                                <Badge color={eventColors[change.event] ?? 'blue'}>
                                                    {labelOf(eventLabels, change.event)}
                                                </Badge>
                                            </Table.Td>
                                            <Table.Td>
                                                {subjectOf(change)}
                                                <Text size="sm" c="dimmed">
                                                    {labelOf(moduleLabels, change.module)}
                                                </Text>
                                            </Table.Td>
                                            <Table.Td ta="right">
                                                <Group justify="flex-end">
                                                    <Button
                                                        variant="subtle"
                                                        size="compact-sm"
                                                        aria-label={`${t('Details')}: ${labelOf(eventLabels, change.event)}, ${subjectOf(change)}`}
                                                        onClick={() => setOpen(change)}
                                                    >
                                                        {t('Details')}
                                                    </Button>
                                                </Group>
                                            </Table.Td>
                                        </Table.Tr>
                                    ),
                                )}
                            </Table.Tbody>
                        </Table>
                    </PhoneTable>
                )}
                <ListFooter list={steps} />
            </Paper>
            <Modal
                opened={open !== null}
                onClose={() => setOpen(null)}
                title={open ? labelOf(eventLabels, open.event) : ''}
                size="lg"
            >
                {open && <AuditDetails log={open} linked={false} />}
            </Modal>
        </>
    );
}
