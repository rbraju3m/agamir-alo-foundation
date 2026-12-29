import {
    IconAdjustments,
    IconAward,
    IconBook2,
    IconBuildingBank,
    IconBuildingCommunity,
    IconCalendarExclamation,
    IconCalendarEvent,
    IconCash,
    IconCategory,
    IconCoins,
    IconDevices,
    IconFileImport,
    IconHeart,
    IconHeartHandshake,
    IconHistory,
    IconUserPlus,
    IconTrendingUp,
    IconTrendingDown,
    IconCalendarPlus,
    IconHeartPlus,
    IconHome,
    IconReceipt,
    IconReport,
    IconReportAnalytics,
    IconReportMoney,
    IconReportSearch,
    IconShieldLock,
    IconSitemap,
    IconUserCog,
    IconUsers,
    IconUsersGroup,
    type Icon,
} from '@tabler/icons-react';

import type { Ability } from '@/types';

import { t } from './i18n';

export type NavItem = { label: string; href: string; icon: Icon; ability?: Ability; short?: string };

/** The sidebar. An item shows only to those with its ability. Daily work comes first, and the rest folds away. */
export const navigation: { title: string | null; folds?: boolean; items: NavItem[] }[] = [
    {
        title: null,
        items: [
            { label: t('Dashboard'), short: t('Home'), href: '/dashboard', icon: IconHome },
            { label: t('Take fees'), href: '/fees/collection', icon: IconCash, ability: 'fees.collect' },
            {
                label: t('Income and expenses'),
                short: t('Money'),
                href: '/transactions',
                icon: IconReceipt,
                ability: 'transactions.view',
            },
            { label: t('Members'), href: '/members', icon: IconUsers, ability: 'members.view' },
            { label: t('Who owes fees'), href: '/fees', icon: IconCalendarExclamation, ability: 'fees.view' },
        ],
    },
    {
        title: t('Accounts and finance'),
        folds: true,
        items: [
            { label: t('Accounts'), href: '/accounts', icon: IconBuildingBank, ability: 'accounts.view' },
            {
                label: t('People we help'),
                href: '/beneficiaries',
                icon: IconHeartHandshake,
                ability: 'beneficiaries.view',
            },
        ],
    },
    {
        title: t('Organization'),
        folds: true,
        items: [
            { label: t('Committees'), href: '/committees', icon: IconSitemap, ability: 'committees.view' },
            { label: t('Advisory council'), href: '/advisors', icon: IconAward, ability: 'advisors.view' },
            { label: t('Teams'), href: '/teams', icon: IconUsersGroup, ability: 'teams.view' },
            { label: t('Meetings'), href: '/meetings', icon: IconCalendarEvent, ability: 'meetings.view' },
            { label: t('Activities'), href: '/activities', icon: IconHeart, ability: 'activities.view' },
        ],
    },
    {
        title: t('Reports'),
        folds: true,
        items: [
            {
                label: t('Member reports'),
                href: '/reports/members',
                icon: IconReportAnalytics,
                ability: 'reports.members',
            },
            {
                label: t('Activity reports'),
                href: '/reports/activities',
                icon: IconReport,
                ability: 'reports.activities',
            },
            { label: t('Fee reports'), href: '/reports/fees', icon: IconReportSearch, ability: 'reports.fees' },
            {
                label: t('Finance reports'),
                href: '/reports/finance',
                icon: IconReportMoney,
                ability: 'reports.finance',
            },
        ],
    },
    {
        title: t('Administration'),
        folds: true,
        items: [
            { label: t('Users'), href: '/users', icon: IconUserCog, ability: 'users.view' },
            { label: t('Roles and permissions'), href: '/roles', icon: IconShieldLock, ability: 'roles.manage' },
            { label: t('Import members'), href: '/imports/members', icon: IconFileImport, ability: 'imports.members' },
            { label: t('Sign-ins and activity'), href: '/sign-ins', icon: IconDevices, ability: 'audit.view' },
            { label: t('Audit log'), href: '/audit-log', icon: IconHistory, ability: 'audit.view' },
        ],
    },
    {
        title: t('Settings'),
        folds: true,
        items: [
            {
                label: t('Types, positions and teams'),
                href: '/setup/organization',
                icon: IconAdjustments,
                ability: 'setup.organization',
            },
            {
                label: t('Categories and funds'),
                href: '/setup/finance',
                icon: IconCategory,
                ability: 'setup.finance',
            },
            { label: t('Fee rates'), href: '/setup/fees', icon: IconCoins, ability: 'setup.finance' },
            {
                label: t('Foundation details'),
                href: '/settings',
                icon: IconBuildingCommunity,
                ability: 'settings.manage',
            },
        ],
    },
    { title: null, items: [{ label: t('User guide'), href: '/guide', icon: IconBook2 }] },
];

/** The page of the menu that an address belongs to: the longest one that fits, as one page can lie under another. */
export const placeOf = (path: string): NavItem | undefined =>
    navigation
        .flatMap((group) => group.items)
        .filter(({ href }) => path === href || path.startsWith(`${href}/`))
        .sort((a, b) => b.href.length - a.href.length)[0];

/** What people do most. Each opens the form at once (see useAsked). */
export const actions: { label: string; href: string; icon: Icon; color: string; abilities: Ability[] }[] = [
    { label: t('Take fees'), href: '/fees/collection', icon: IconCash, color: 'green', abilities: ['fees.collect'] },
    {
        label: t('Add income'),
        href: '/transactions?add=income',
        icon: IconTrendingUp,
        color: 'blue',
        abilities: ['transactions.view', 'income.create'],
    },
    {
        label: t('Add expense'),
        href: '/transactions?add=expense',
        icon: IconTrendingDown,
        color: 'orange',
        abilities: ['transactions.view', 'expenses.create'],
    },
    {
        label: t('Add member'),
        href: '/members?add=1',
        icon: IconUserPlus,
        color: 'grape',
        abilities: ['members.view', 'members.create'],
    },
    {
        label: t('Add activity'),
        href: '/activities?add=1',
        icon: IconHeartPlus,
        color: 'pink',
        abilities: ['activities.view', 'activities.manage'],
    },
    {
        label: t('Add meeting'),
        href: '/meetings?add=1',
        icon: IconCalendarPlus,
        color: 'indigo',
        abilities: ['meetings.view', 'meetings.manage'],
    },
];
