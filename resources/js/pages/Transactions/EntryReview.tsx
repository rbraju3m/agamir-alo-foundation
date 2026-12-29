import { Link } from '@inertiajs/react';
import { Alert, Anchor, Button, Group, Paper, Stack, Text, Title } from '@mantine/core';
import { IconArrowBackUp, IconCheck, IconX } from '@tabler/icons-react';
import { useState } from 'react';

import { ConfirmModal } from '@/components/ConfirmModal';
import { Effect } from '@/components/EntryTable';
import { FileList } from '@/components/FileList';
import { partyText } from '@/components/PartyName';
import { ReasonModal } from '@/components/ReasonModal';
import { ReviewPanel } from '@/components/ReviewPanel';
import { StatusBadge } from '@/components/StatusBadge';
import { formatDate, formatDateTime, formatMoney, nameOf, t } from '@/lib/i18n';
import { entryTypeLabels, labelOf, stageLabels } from '@/lib/labels';
import { useAuth } from '@/lib/useAuth';
import type { Review } from '@/lib/useReview';

import { EntryFacts, EntryHistory, type EntryDetails } from './EntryParts';

/**
 * Expenses and reversals that wait, one after the other. The addresses and the rules are those of the page of the
 * entry: nobody approves what they wrote themselves, and an approved expense still has to be posted.
 */
export function EntryReview({ review, details }: { review: Review; details: EntryDetails | null | undefined }) {
    const { can } = useAuth();
    const [asking, setAsking] = useState<'approve' | 'return' | 'reverse' | 'refuse' | null>(null);
    const shown = details && details.entry.id === review.id ? details : null;

    if (!shown) {
        return (
            <ReviewPanel review={review} actions={null}>
                {null}
            </ReviewPanel>
        );
    }

    const { entry, files, requests, may_approve, reversal_overdraws, history } = shown;
    const amount = formatMoney(entry.amount);
    const request = requests.find(({ status }) => status === 'waiting');
    const isExpense = entry.stage === 'waiting' && can('expenses.approve');
    const isReversal = request !== undefined && can('reversals.approve');
    const isOwn = (isExpense && !may_approve) || (isReversal && request.is_mine);
    const close = () => setAsking(null);

    return (
        <ReviewPanel
            review={review}
            actions={
                <>
                    {isExpense && may_approve && (
                        <Button
                            size="lg"
                            leftSection={<IconCheck size={22} aria-hidden />}
                            onClick={() => setAsking('approve')}
                        >
                            {t('Approve')}
                        </Button>
                    )}
                    {isExpense && (
                        <Button
                            size="lg"
                            variant="outline"
                            color="red"
                            leftSection={<IconArrowBackUp size={22} aria-hidden />}
                            onClick={() => setAsking('return')}
                        >
                            {t('Return')}
                        </Button>
                    )}
                    {isReversal && !request.is_mine && (
                        <Button
                            size="lg"
                            leftSection={<IconCheck size={22} aria-hidden />}
                            onClick={() => setAsking('reverse')}
                        >
                            {t('Approve reversal')}
                        </Button>
                    )}
                    {isReversal && (
                        <Button
                            size="lg"
                            variant="outline"
                            color="red"
                            leftSection={<IconX size={22} aria-hidden />}
                            onClick={() => setAsking('refuse')}
                        >
                            {t('Refuse')}
                        </Button>
                    )}
                </>
            }
        >
            <Stack>
                {isOwn && (
                    <Alert color="yellow">
                        {isExpense
                            ? t('Someone else must approve this expense, because you wrote or submitted it.')
                            : t('Someone else must approve what you asked for.')}
                    </Alert>
                )}
                {entry.over_budget && isExpense && (
                    <Alert color="orange">{t('With this expense, the activity costs more than its budget.')}</Alert>
                )}
                {request && (
                    <Alert color="orange" title={t('Reversal waiting for approval')}>
                        <Text size="sm">{request.reason}</Text>
                        <Text size="sm" c="dimmed">
                            {[request.by, formatDateTime(request.at)].filter(Boolean).join(' · ')}
                        </Text>
                    </Alert>
                )}
                <Paper p="md" bg="var(--mantine-color-default-hover)" shadow="none">
                    <Group justify="space-between">
                        <Text c="dimmed">{labelOf(entryTypeLabels, entry.type)}</Text>
                        <StatusBadge status={entry.stage} labels={stageLabels} />
                    </Group>
                    <Text fz={34} lh={1.3}>
                        <Effect entry={entry} />
                    </Text>
                    <Text fz="lg" fw={600} mt={4}>
                        {entry.category && nameOf(entry.category)}
                    </Text>
                    <Text c="dimmed">
                        {[partyText(entry.party), nameOf(entry.account), formatDate(entry.date)]
                            .filter(Boolean)
                            .join(' · ')}
                    </Text>
                </Paper>
                <section>
                    <Title order={3} size="h5" mb="xs">
                        {t('Details')}
                    </Title>
                    <EntryFacts entry={entry} />
                </section>
                {(files === null || files.length > 0) && (
                    <FileList
                        title={t('Bills or slips')}
                        files={files}
                        hidden={t('Only those who may see people we help can open these.')}
                        url={`/transactions/${entry.id}/attachments`}
                        mayAdd={false}
                        mayDelete={false}
                    />
                )}
                {history.length > 0 && (
                    <section>
                        <Title order={3} size="h5" mb="sm">
                            {t('What happened')}
                        </Title>
                        <EntryHistory history={history} />
                    </section>
                )}
                <Anchor component={Link} href={`/transactions/${entry.id}`} fw={600}>
                    {t('Open the whole page')}
                </Anchor>
            </Stack>
            <ConfirmModal
                stays
                title={asking === 'reverse' ? t('Approve reversal') : t('Approve')}
                text={
                    asking !== 'reverse'
                        ? t('Approve this expense of :amount?', { amount })
                        : reversal_overdraws
                          ? t(
                                'The account no longer has this money. After the reversal its balance will be below zero.',
                            )
                          : t('An opposite entry of :amount will be posted today. Both stay in the books.', { amount })
                }
                button={asking === 'reverse' ? t('Approve reversal') : t('Approve')}
                color={asking === 'reverse' ? 'red' : 'green'}
                action={
                    asking === 'approve'
                        ? { method: 'post', url: `/expenses/${entry.id}/approve` }
                        : asking === 'reverse' && request
                          ? { method: 'post', url: `/reversal-requests/${request.id}/approve` }
                          : null
                }
                onClose={close}
            />
            {asking === 'return' && (
                <ReasonModal
                    title={t('Return expense')}
                    text={t('Write what must be corrected.')}
                    url={`/expenses/${entry.id}/return`}
                    button={t('Return')}
                    onClose={close}
                />
            )}
            {asking === 'refuse' && request && (
                <ReasonModal
                    title={t('Refuse reversal')}
                    text={t('The entry stays as it is.')}
                    url={`/reversal-requests/${request.id}/refuse`}
                    button={t('Refuse')}
                    onClose={close}
                />
            )}
        </ReviewPanel>
    );
}
