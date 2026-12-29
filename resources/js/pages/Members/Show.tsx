import { Link, router, usePage } from '@inertiajs/react';
import { Alert, Avatar, Badge, Button, Group, Menu, Stack, Tabs, Text } from '@mantine/core';
import { useMediaQuery } from '@mantine/hooks';
import {
    IconCalendarStats,
    IconCash,
    IconFile,
    IconHistory,
    IconMail,
    IconPencil,
    IconPhone,
    IconPrinter,
    IconRefresh,
    IconUser,
} from '@tabler/icons-react';
import { useState } from 'react';

import { MoreMenu } from '@/components/MoreMenu';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { Sunrise } from '@/components/Sunrise';
import { formatDigits, formatMoney, formatNumber, nameOf, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';

import { DetailsTab } from './DetailsTab';
import { MemberForm } from './Form';
import { HistoryTab } from './HistoryTab';
import { MoneyTab } from './MoneyTab';
import { PapersTab } from './PapersTab';
import { DecisionForm, StatusForm } from './StatusForms';
import classes from './Show.module.css';
import type { MemberPage } from './types';

/** Once the menu is gone, so that it is not on the paper. */
const printPage = () => window.setTimeout(() => window.print(), 300);

export default function MemberProfile(props: MemberPage) {
    const { member, types, login, next_statuses, responsibilities, documents, contributions, fees, may_pay } = props;
    const { can } = useAuth();
    const [open, setOpen] = useState<'edit' | 'status' | 'approve' | 'reject' | null>(null);
    const close = () => setOpen(null);
    const isPhone = useMediaQuery('(max-width: 36em)');
    const pending = member.status === 'pending';
    const name = nameOf(member);
    // What someone may not see has no tab. Paper has all of them below each other.
    const tabs = [
        { name: 'details', label: t('Details'), icon: IconUser, content: <DetailsTab {...props} /> },
        ...(fees || contributions
            ? [{ name: 'money', label: t('Fees and donations'), icon: IconCash, content: <MoneyTab {...props} /> }]
            : []),
        { name: 'history', label: t('History'), icon: IconHistory, content: <HistoryTab {...props} /> },
        ...(documents || login
            ? [
                  {
                      name: 'papers',
                      label: documents && login ? t('Documents and login') : documents ? t('Documents') : t('Login'),
                      icon: IconFile,
                      content: <PapersTab {...props} />,
                  },
              ]
            : []),
    ];
    const { url } = usePage();
    const asked = new URLSearchParams(url.split('?')[1]).get('tab');
    const tab = tabs.find((one) => one.name === asked)?.name ?? 'details';
    // In the address, so that the same tab is open after saving and after coming back.
    const show = (value: string) =>
        router.replace({
            url: value === 'details' ? `/members/${member.id}` : `/members/${member.id}?tab=${value}`,
            preserveScroll: true,
            preserveState: true,
        });
    return (
        <>
            <PageHeader title={name} section={t('Members')}>
                {pending && can('members.approve') && (
                    <>
                        <Button onClick={() => setOpen('approve')}>{t('Approve')}</Button>
                        <Button variant="outline" color="red" onClick={() => setOpen('reject')}>
                            {t('Reject')}
                        </Button>
                    </>
                )}
                {can('members.update') && (
                    <Button
                        onClick={() => setOpen('edit')}
                        variant="default"
                        leftSection={<IconPencil size={18} aria-hidden />}
                    >
                        {t('Edit')}
                    </Button>
                )}
                <MoreMenu>
                    {!pending && next_statuses.length > 0 && can('members.change_status') && (
                        <Menu.Item leftSection={<IconRefresh size={20} />} onClick={() => setOpen('status')}>
                            {t('Change status')}
                        </Menu.Item>
                    )}
                    <Menu.Item leftSection={<IconPrinter size={20} />} onClick={printPage}>
                        {t('Print')}
                    </Menu.Item>
                </MoreMenu>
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
                            {fees && fees.months > 0 && (
                                <Text mt="xs" fw={600}>
                                    {t('Owes :amount for :count months.', {
                                        amount: formatMoney(fees.owed),
                                        count: formatNumber(fees.months),
                                    })}
                                </Text>
                            )}
                        </div>
                    </Group>
                    <Group gap="sm" mt="lg" className={`${classes.actions} no-print`}>
                        {may_pay && (
                            <Button
                                component={Link}
                                href={`/fees/collection?member=${member.id}`}
                                color="gold.4"
                                c="black"
                                leftSection={<IconCash size={20} aria-hidden />}
                            >
                                {t('Take fee')}
                            </Button>
                        )}
                        {member.mobile && (
                            <Button
                                component="a"
                                href={`tel:${member.mobile}`}
                                variant="white"
                                leftSection={<IconPhone size={20} aria-hidden />}
                            >
                                {t('Call')}
                            </Button>
                        )}
                        {fees && (
                            <Button
                                component={Link}
                                href={`/fees/members/${member.id}`}
                                variant="white"
                                leftSection={<IconCalendarStats size={20} aria-hidden />}
                            >
                                {t('Fee history')}
                            </Button>
                        )}
                        {member.email && (
                            <Button
                                component="a"
                                href={`mailto:${member.email}`}
                                variant="white"
                                leftSection={<IconMail size={20} aria-hidden />}
                            >
                                {t('Send email')}
                            </Button>
                        )}
                    </Group>
                </Sunrise>
                {responsibilities.length > 0 && member.status !== 'active' && (
                    <Alert color="orange">
                        {t('This member is not active but still holds places. Decide about each one.')}
                    </Alert>
                )}
                <Tabs
                    value={tab}
                    onChange={(value) => show(value ?? 'details')}
                    keepMountedMode="display-none"
                    classNames={{ list: classes.tabs, panel: classes.panel }}
                >
                    <Tabs.List className="no-print">
                        {tabs.map(({ name, label, icon: Picture }) => (
                            <Tabs.Tab key={name} value={name} leftSection={<Picture size={20} aria-hidden />}>
                                {label}
                            </Tabs.Tab>
                        ))}
                    </Tabs.List>
                    {tabs.map(({ name, content }) => (
                        <Tabs.Panel key={name} value={name} pt="md">
                            {content}
                        </Tabs.Panel>
                    ))}
                </Tabs>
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
