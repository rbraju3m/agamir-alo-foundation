import {
    IconCalendarExclamation,
    IconCalendarStats,
    IconCash,
    IconCircleCheck,
    IconClockCheck,
    IconDots,
    IconHandFinger,
    IconHome,
    IconMenu2,
    IconPencil,
    IconPhone,
    IconReceipt,
    IconScale,
    IconSearch,
    IconTrendingDown,
    IconTrendingUp,
    IconUserPlus,
    type Icon,
} from '@tabler/icons-react';

import { t } from './i18n';

/** The topic of the user guide (pages/Guide/content.ts) about a page, by its address. */
export const guide: Record<string, string> = {
    '/dashboard': 'home',
    '/notifications': 'notices',
    '/account': 'account',
    '/fees/collection': 'take-fee',
    '/fees': 'who-owes',
    '/transactions': 'entries',
    '/members': 'members',
    '/accounts': 'accounts',
    '/beneficiaries': 'people-we-help',
    '/committees': 'committees',
    '/advisors': 'advisors',
    '/teams': 'teams',
    '/meetings': 'meetings',
    '/activities': 'activities',
    '/users': 'users',
    '/roles': 'roles',
    '/imports/members': 'import',
    '/audit-log': 'log',
    '/sign-ins': 'log',
    '/setup/fees': 'setup',
    '/setup/finance': 'setup',
    '/setup/organization': 'setup',
    '/settings': 'foundation',
    '/reports/members': 'reports',
    '/reports/activities': 'reports',
    '/reports/fees': 'reports',
    '/reports/finance': 'reports',
};

/** How to do the daily work, in a few steps with a picture each. By the address of the page. */
export const help: Record<string, [icon: Icon, text: string][]> = {
    '/dashboard': [
        [IconHandFinger, t('Tap the picture of the work you want to do.')],
        [IconMenu2, t('Everything else is in the menu.')],
        [IconSearch, t('To find a member or a receipt, tap the magnifying glass above.')],
        [IconHome, t('Tap Home to come back here at any time.')],
    ],
    '/fees/collection': [
        [IconSearch, t('Find the member by name or number.')],
        [IconCash, t('Tap "Take fee" beside the name.')],
        [IconHandFinger, t('Tap how much they gave and how.')],
        [IconReceipt, t('Check everything and save. Then you can print or show the receipt.')],
    ],
    '/fees': [
        [IconCalendarExclamation, t('This list shows who has not paid, and how much.')],
        [IconCalendarStats, t('Tap a name to see every month.')],
        [IconCash, t('When someone pays, tap "Take fees".')],
    ],
    '/transactions': [
        [IconTrendingUp, t('When money comes in, tap "Add income".')],
        [IconTrendingDown, t('When money is spent, tap "Add expense".')],
        [IconClockCheck, t('An expense counts only after someone else has approved it.')],
        [IconReceipt, t('Tap a line of the list to see all of it.')],
    ],
    '/members': [
        [IconSearch, t('Write a name or number to find someone.')],
        [IconUserPlus, t('Tap "Add member" for a new member. Only the name is required.')],
        [IconDots, t('The three dots beside a name show what you can do.')],
        [IconPhone, t('You can call the member from there too.')],
    ],
    '/accounts': [
        [IconCash, t('Here you see how much money is where, such as in hand, in the bank or in bKash.')],
        [IconPencil, t('Tap "Statement" to see every line that came and went.')],
        [IconScale, t('Count the money now and then, and compare it with what is written here.')],
        [IconCircleCheck, t('If both are the same, everything is right.')],
    ],
};
