import { Link } from '@inertiajs/react';
import { Anchor, Group, SimpleGrid, Stack, Text } from '@mantine/core';

import { Card } from '@/components/Card';
import { Facts } from '@/components/Facts';
import { formatDate, formatDateTime, formatDigits, formatPeriod, nameOf, t } from '@/lib/i18n';
import { genderLabels, labelOf } from '@/lib/labels';
import { useAuth } from '@/lib/useAuth';
import type { Ability } from '@/types';

import type { MemberPage, Responsibility } from './types';

const pages = {
    committee: { href: '/committees', ability: 'committees.view' },
    team: { href: '/teams', ability: 'teams.view' },
    advisor: { href: '/advisors', ability: 'advisors.view' },
} satisfies Record<Responsibility['kind'], { href: string; ability: Ability }>;

/** Who the member is, how to reach them and what they are responsible for. */
export function DetailsTab({ member, login, responsibilities, past }: MemberPage) {
    const address = (kind: 'present' | 'permanent') =>
        [member[`${kind}_village`], member[`${kind}_post`], member[`${kind}_thana`], member[`${kind}_district`]]
            .filter(Boolean)
            .join(', ');

    return (
        <SimpleGrid cols={{ base: 1, lg: 2 }}>
            <Card title={t('Details')}>
                <Facts
                    short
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
                                [formatDateTime(member.approved_at), member.approved_by].filter(Boolean).join(' · '),
                        ],
                        ...(login ? [] : [[t('Signs in as'), member.user] satisfies [string, string | null]]),
                        [t('Notes'), member.notes],
                    ]}
                />
            </Card>
            <Card title={t('Contact')}>
                <Facts
                    short
                    facts={[
                        [t('Mobile number'), member.mobile && formatDigits(member.mobile)],
                        [t('Second mobile number'), member.alt_mobile && formatDigits(member.alt_mobile)],
                        [t('Email'), member.email],
                        [t('Present address'), address('present')],
                        [t('Permanent address'), address('permanent')],
                        [
                            t('Emergency contact'),
                            [member.emergency_name, member.emergency_mobile && formatDigits(member.emergency_mobile)]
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
        </SimpleGrid>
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
