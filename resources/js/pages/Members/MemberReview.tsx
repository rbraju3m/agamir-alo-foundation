import { Link } from '@inertiajs/react';
import { Anchor, Avatar, Button, Group, Stack, Text } from '@mantine/core';
import { IconCheck, IconX } from '@tabler/icons-react';
import { useState } from 'react';

import { Facts } from '@/components/Facts';
import { ReviewPanel } from '@/components/ReviewPanel';
import { formatDate, formatDateTime, formatDigits, nameOf, t } from '@/lib/i18n';
import type { Review } from '@/lib/useReview';
import type { MemberSummary, Named } from '@/types';

import { DecisionForm } from './StatusForms';

type Text = string | null;
/** What MemberController::review() sends. */
export type Applicant = MemberSummary & {
    type: Named;
    father_name: Text;
    mother_name: Text;
    date_of_birth: Text;
    occupation: Text;
    mobile: Text;
    present_village: Text;
    present_post: Text;
    present_thana: Text;
    present_district: Text;
    joined_on: string;
    notes: Text;
    has_nid: boolean;
    added_by: Text;
    added_at: Text;
};

/** Everyone who wants to become a member, one after the other. */
export function MemberReview({ review, member }: { review: Review; member: Applicant | null | undefined }) {
    const [approve, setApprove] = useState<boolean | null>(null);
    const shown = member && member.id === review.id ? member : null;

    return (
        <ReviewPanel
            review={review}
            actions={
                <>
                    <Button
                        size="lg"
                        leftSection={<IconCheck size={22} aria-hidden />}
                        onClick={() => setApprove(true)}
                    >
                        {t('Approve')}
                    </Button>
                    <Button
                        size="lg"
                        variant="outline"
                        color="red"
                        leftSection={<IconX size={22} aria-hidden />}
                        onClick={() => setApprove(false)}
                    >
                        {t('Reject')}
                    </Button>
                </>
            }
        >
            {shown && (
                <Stack>
                    <Group wrap="nowrap">
                        <Avatar src={shown.photo} name={nameOf(shown)} color="initials" size={84} radius="50%" alt="" />
                        <div>
                            <Text fz="xl" fw={700} lh={1.35}>
                                {nameOf(shown)}
                            </Text>
                            <Text c="dimmed">{nameOf(shown.type)}</Text>
                        </div>
                    </Group>
                    <Facts
                        facts={[
                            [t("Father's name"), shown.father_name],
                            [t("Mother's name"), shown.mother_name],
                            [t('Mobile number'), shown.mobile && formatDigits(shown.mobile)],
                            [
                                t('Present address'),
                                [shown.present_village, shown.present_post, shown.present_thana, shown.present_district]
                                    .filter(Boolean)
                                    .join(', '),
                            ],
                            [t('Date of birth'), shown.date_of_birth && formatDate(shown.date_of_birth)],
                            [t('Occupation'), shown.occupation],
                            [t('NID number'), shown.has_nid ? t('Recorded') : null],
                            [t('Joined on'), formatDate(shown.joined_on)],
                            [t('Notes'), shown.notes],
                            [
                                t('Added by'),
                                [shown.added_by, shown.added_at && formatDateTime(shown.added_at)]
                                    .filter(Boolean)
                                    .join(' · '),
                            ],
                        ]}
                    />
                    <Anchor component={Link} href={`/members/${shown.id}`} fw={600}>
                        {t('Open the whole page')}
                    </Anchor>
                    {approve !== null && (
                        <DecisionForm id={shown.id} approve={approve} onClose={() => setApprove(null)} />
                    )}
                </Stack>
            )}
        </ReviewPanel>
    );
}
