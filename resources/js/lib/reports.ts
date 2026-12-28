import {
    IconArrowsExchange,
    IconAward,
    IconBook,
    IconCalendarStats,
    IconCalendarX,
    IconCash,
    IconChartBar,
    IconCoins,
    IconFileDescription,
    IconHeart,
    IconHistory,
    IconList,
    IconListDetails,
    IconPigMoney,
    IconReceipt,
    IconScale,
    IconSitemap,
    IconTable,
    IconTags,
    IconTrendingDown,
    IconTrendingUp,
    IconUserCheck,
    IconUserExclamation,
    IconUserHeart,
    IconUsers,
    IconUsersGroup,
    type Icon,
} from '@tabler/icons-react';

import type { Text } from './i18n';

type Look = { icon: Icon; color: string; text: Text };

/** The picture of each report, and in one sentence what it answers. By the group and name of its address. */
const looks: Record<string, Look> = {
    'fees/dues': { icon: IconUserExclamation, color: 'red', text: 'How much each member owes.' },
    'fees/dues-months': { icon: IconCalendarX, color: 'orange', text: 'How much is unpaid of each month.' },
    'fees/dues-all': { icon: IconListDetails, color: 'grape', text: 'Every member with every month they owe.' },
    'fees/register': { icon: IconTable, color: 'blue', text: 'All members and twelve months in one table.' },
    'fees/payments': { icon: IconCash, color: 'green', text: 'Who paid fees, when and how much.' },
    'fees/history': { icon: IconCalendarStats, color: 'teal', text: 'What was due and what came in, month by month.' },
    'finance/statement': {
        icon: IconFileDescription,
        color: 'green',
        text: 'What came in and went out, and what is left.',
    },
    'finance/monthly': {
        icon: IconCalendarStats,
        color: 'teal',
        text: 'Income, expense and cash of each month, with the details of every amount.',
    },
    'finance/income': { icon: IconTrendingUp, color: 'blue', text: 'All money that came in, one by one.' },
    'finance/expense': { icon: IconTrendingDown, color: 'orange', text: 'All money that was spent, one by one.' },
    'finance/cashbook': { icon: IconBook, color: 'grape', text: 'Money in and out each day, with the balance.' },
    'finance/entries': { icon: IconTags, color: 'teal', text: 'Income and expenses, grouped as you choose.' },
    'finance/summary': { icon: IconChartBar, color: 'indigo', text: 'The totals of each month and year.' },
    'finance/position': { icon: IconScale, color: 'pink', text: 'How much money there is, and where.' },
    'finance/accounts': { icon: IconArrowsExchange, color: 'blue', text: 'What came into and left each account.' },
    'finance/funds': { icon: IconPigMoney, color: 'green', text: 'What came into and left each fund.' },
    'finance/contributions': { icon: IconUserHeart, color: 'red', text: 'How much each member has given.' },
    'members/list': { icon: IconUsers, color: 'green', text: 'The names and details of all members.' },
    'members/by-status': { icon: IconUserCheck, color: 'blue', text: 'How many are active, waiting or inactive.' },
    'members/by-type': { icon: IconTags, color: 'orange', text: 'How many members there are of each type.' },
    'members/advisors': { icon: IconAward, color: 'grape', text: 'The advisors of now and earlier.' },
    'members/committee': { icon: IconSitemap, color: 'teal', text: 'Who holds which position.' },
    'members/teams': { icon: IconUsersGroup, color: 'indigo', text: 'Who is in which team.' },
    'activities/list': { icon: IconHeart, color: 'pink', text: 'All activities with their dates.' },
    'activities/participation': { icon: IconHistory, color: 'blue', text: 'Which member took part in what.' },
    'activities/budget': { icon: IconCoins, color: 'orange', text: 'What was planned and what it cost.' },
};

export const lookOf = (group: string, name: string): Look | { icon: Icon; color: string; text?: undefined } =>
    looks[`${group}/${name}`] ?? { icon: name.includes('list') ? IconList : IconReceipt, color: 'green' };
