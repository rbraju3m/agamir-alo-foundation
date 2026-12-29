import { Head, Link } from '@inertiajs/react';
import {
    Anchor,
    Badge,
    Button,
    Group,
    Paper,
    Progress,
    SegmentedControl,
    SimpleGrid,
    Stack,
    Text,
    ThemeIcon,
    Title,
    UnstyledButton,
    VisuallyHidden,
} from '@mantine/core';
import { useLocalStorage, useMediaQuery } from '@mantine/hooks';
import {
    IconAward,
    IconCalendarExclamation,
    IconCash,
    IconChevronDown,
    IconChevronRight,
    IconChevronUp,
    IconCircle,
    IconCircleCheckFilled,
    IconHeart,
    IconTrendingDown,
    IconTrendingUp,
    IconUsers,
    IconUsersGroup,
} from '@tabler/icons-react';
import { useState, type ReactNode } from 'react';

import { BigButton, BigButtons } from '@/components/BigButton';
import { Card } from '@/components/Card';
import { CountUp } from '@/components/CountUp';
import { BarList, ColumnChart } from '@/components/Chart';
import { EntryTable } from '@/components/EntryTable';
import { Figure } from '@/components/Figure';
import { HelpButton } from '@/components/HelpButton';
import { MemberName } from '@/components/MemberName';
import { StatusBadge } from '@/components/StatusBadge';
import { Sunrise } from '@/components/Sunrise';
import {
    formatDate,
    formatDateTime,
    formatDay,
    formatDigits,
    formatMoney,
    formatMonth,
    formatMonthShort,
    formatNumber,
    nameOf,
    t,
    today,
} from '@/lib/i18n';
import { eventLabels, labelOf, moduleLabels } from '@/lib/labels';
import { fromPaisa, toPaisa } from '@/lib/money';
import { wholeOf } from '@/lib/periods';
import { actions, navigation } from '@/lib/nav';
import { useAuth } from '@/lib/useAuth';
import type { Entry, MemberSummary, Named } from '@/types';

import classes from './Dashboard.module.css';

type Sums = { income: string; expense: string };
type Part = Sums & { part: string };
type ByCategory = Named & { id: number; amount: string };
const stepLabels = {
    details: t('Write the address and phone of the foundation'),
    accounts: t('Add the accounts that hold the money'),
    fees: t('Set the monthly fee and its first month'),
    committee: t('Choose the positions of the committee and start it'),
    users: t('Give the people who will work here a login'),
};
/** What App\Services\Dashboard sends. Null is a part that the user may not see. */
type Props = {
    steps: { name: keyof typeof stepLabels; href: string; is_done: boolean }[] | null;
    members: {
        total: number;
        active: number;
        inactive: number;
        suspended: number;
        pending: number;
        types: (Named & { id: number; count: number })[];
        recent: (MemberSummary & { joined_on: string })[];
    } | null;
    committee:
        | (Named & {
              id: number;
              ends_on: string | null;
              people: { id: number; member: MemberSummary; position: Named }[];
          })
        | null;
    advisors: number | null;
    teams: { total: number; active: number; without_leader: number } | null;
    accounts: { total: string; list: (Named & { id: number; amount: string })[] } | null;
    money: {
        all: Sums;
        month: Sums;
        months: Part[];
        years: Part[];
        income_by: ByCategory[];
        expense_by: ByCategory[];
    } | null;
    waiting: { expenses: number; reversals: number } | null;
    fees: {
        owed: string;
        members: number;
        month: string;
        months: { part: string; amount: string }[];
        /** The category of the fees, or null for someone who may not see the entries. */
        category: number | null;
    } | null;
    activities: {
        ongoing: number;
        planned: number;
        recent: { id: number; name: string; starts_on: string; status: string }[];
    } | null;
    reminders: number | null;
    recent: Entry[] | null;
    changes: { id: number; module: string; event: string; label: string | null; at: string }[] | null;
};

const IN = 'var(--chart-in)';
const OUT = 'var(--chart-out)';
const MAIN = 'var(--mantine-primary-color-filled)';
/** More bars than this are hard to read, so the smallest are added up. */
const BARS = 7;

/** The entries that a column or a line of a chart is made of. */
const entriesOf = (filters: Record<string, string | number>) =>
    `/transactions?${new URLSearchParams(Object.entries(filters).map(([name, value]) => [name, String(value)]))}`;

const bars = (items: ByCategory[]) => {
    const rest = items.slice(BARS).reduce((sum, item) => sum + (toPaisa(item.amount) ?? 0), 0);

    return [
        ...items.slice(0, BARS).map((item) => ({
            key: item.id as string | number,
            name: nameOf(item),
            value: toPaisa(item.amount) ?? 0,
            text: formatMoney(item.amount),
            href: entriesOf({ category: item.id, ...wholeOf(today().slice(0, 4)) }),
        })),
        ...(rest > 0 ? [{ key: 'rest', name: t('All others'), value: rest, text: formatMoney(fromPaisa(rest)) }] : []),
    ];
};

export default function Dashboard(props: Props) {
    const { members, committee, teams, accounts, money, waiting, fees, activities, reminders, steps } = props;
    const { can } = useAuth();
    // A computer has room for every figure and chart. On a phone they would be a long way to scroll.
    const isWide = useMediaQuery('(min-width: 62em)', true, { getInitialValueInEffect: false });
    const [more, setMore] = useLocalStorage({
        key: 'dashboard-more',
        defaultValue: false,
        getInitialValueInEffect: false,
    });
    const isEmpty = [members, committee, teams, accounts, money, fees, activities].every((part) => part === null);

    return (
        <>
            <Head title={t('Dashboard')} />
            <Stack gap="lg">
                <Welcome total={accounts?.total} />
                <Daily />
                <Waiting members={members} waiting={waiting} teams={teams} reminders={reminders} />
                <MoneyFigures money={money} fees={fees} />
                {steps && <Steps steps={steps} />}
                {!isEmpty && !isWide && (
                    <Button
                        variant="default"
                        size="lg"
                        fullWidth
                        className="no-print"
                        aria-expanded={more}
                        rightSection={more ? <IconChevronUp size={22} /> : <IconChevronDown size={22} />}
                        onClick={() => setMore(!more)}
                    >
                        {more ? t('See less') : t('See more')}
                    </Button>
                )}
                {(isWide || more) && <Details {...props} />}
                {isEmpty && (
                    <Links
                        items={navigation
                            .flatMap((group) => group.items)
                            .filter((item) => item.ability && can(item.ability))}
                    />
                )}
            </Stack>
        </>
    );
}

/** The money of this month, beside that of the month before. A month that has just begun makes no fair percentage. */
function MoneyFigures({ money, fees }: Pick<Props, 'money' | 'fees'>) {
    const before = (amount: string | undefined) =>
        t('Previous month: :amount', { amount: formatMoney(amount ?? '0.00') });

    return (
        (money || fees) && (
            <Section title={t('Money')}>
                {money && (
                    <>
                        <Figure
                            label={t('Income this month')}
                            value={formatMoney(money.month.income)}
                            note={
                                <>
                                    <div>{before(money.months.at(-2)?.income)}</div>
                                    <div>{t('So far: :amount', { amount: formatMoney(money.all.income) })}</div>
                                </>
                            }
                            icon={IconTrendingUp}
                            href={entriesOf({ type: 'income', ...wholeOf(today().slice(0, 7)) })}
                        />
                        <Figure
                            label={t('Expenses this month')}
                            value={formatMoney(money.month.expense)}
                            note={
                                <>
                                    <div>{before(money.months.at(-2)?.expense)}</div>
                                    <div>{t('So far: :amount', { amount: formatMoney(money.all.expense) })}</div>
                                </>
                            }
                            icon={IconTrendingDown}
                            color="orange"
                            href={entriesOf({ type: 'expense', ...wholeOf(today().slice(0, 7)) })}
                        />
                    </>
                )}
                {fees && (
                    <>
                        <Figure
                            label={t('Fees taken this month')}
                            value={formatMoney(fees.month)}
                            note={before(fees.months.at(-2)?.amount)}
                            icon={IconCash}
                            href={
                                fees.category === null
                                    ? undefined
                                    : entriesOf({ category: fees.category, ...wholeOf(today().slice(0, 7)) })
                            }
                        />
                        <Figure
                            label={t('Unpaid fees')}
                            value={formatMoney(fees.owed)}
                            note={t(':count members', { count: formatNumber(fees.members) })}
                            icon={IconCalendarExclamation}
                            color="orange"
                            href="/fees"
                        />
                    </>
                )}
            </Section>
        )
    );
}

/** Every other figure, chart and list that this person may see. */
function Details({ members, committee, advisors, teams, accounts, money, fees, activities, recent, changes }: Props) {
    return (
        <>
            {money && money.years.length > 0 && <MoneyCharts money={money} />}
            {(members || teams || activities || advisors !== null) && (
                <Section title={activities ? t('People and work') : t('Organization')}>
                    {members && (
                        <Figure
                            label={t('Active members')}
                            value={members.active}
                            note={[
                                t('Total: :count', { count: formatNumber(members.total) }),
                                members.inactive > 0 && `${t('Inactive members')}: ${formatNumber(members.inactive)}`,
                                members.suspended > 0 &&
                                    `${t('Suspended members')}: ${formatNumber(members.suspended)}`,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                            icon={IconUsers}
                            href="/members"
                        />
                    )}
                    {advisors !== null && (
                        <Figure label={t('Advisors')} value={advisors} icon={IconAward} href="/advisors" />
                    )}
                    {teams && (
                        <Figure label={t('Active teams')} value={teams.active} icon={IconUsersGroup} href="/teams" />
                    )}
                    {activities && (
                        <Figure
                            label={t('Ongoing activities')}
                            value={activities.ongoing}
                            note={`${t('Planned activities')}: ${formatNumber(activities.planned)}`}
                            icon={IconHeart}
                            href="/activities"
                        />
                    )}
                </Section>
            )}
            <div className={classes.columns}>
                {fees && fees.months.some(({ amount }) => toPaisa(amount) !== 0) && (
                    <Card title={t('Monthly fees taken')}>
                        <ColumnChart
                            label={t('Monthly fees taken')}
                            first={t('Month')}
                            series={[{ name: t('Monthly fees'), color: IN }]}
                            parts={fees.months.map(({ part, amount }) => ({
                                key: part,
                                title: formatMonth(part),
                                short: formatMonthShort(part),
                                amounts: [amount],
                                href:
                                    fees.category === null
                                        ? undefined
                                        : entriesOf({ category: fees.category, ...wholeOf(part.slice(0, 7)) }),
                            }))}
                        />
                    </Card>
                )}
                {accounts && accounts.list.length > 0 && (
                    <Card title={t('Balance of each account')}>
                        <Lines>
                            {accounts.list.map((account) => (
                                <Group key={account.id} justify="space-between" wrap="nowrap">
                                    <Anchor component={Link} href={`/accounts/${account.id}/statement`}>
                                        {nameOf(account)}
                                    </Anchor>
                                    <Text fw={600}>{formatMoney(account.amount)}</Text>
                                </Group>
                            ))}
                        </Lines>
                    </Card>
                )}
                {members && members.active > 0 && (
                    <Card title={t('Active members by type')}>
                        <BarList
                            color={MAIN}
                            items={members.types.map((type) => ({
                                key: type.id,
                                href: `/members?type=${type.id}&status=active`,
                                name: nameOf(type),
                                value: type.count,
                                text: formatNumber(type.count),
                            }))}
                        />
                    </Card>
                )}
                {committee && (
                    <Card
                        title={nameOf(committee)}
                        action={
                            committee.ends_on && (
                                <Text size="sm" c="dimmed">
                                    {t('Until :date', { date: formatDate(committee.ends_on) })}
                                </Text>
                            )
                        }
                    >
                        <Lines>
                            {committee.people.map(({ id, member, position }) => (
                                <Group key={id} justify="space-between" wrap="nowrap">
                                    <MemberName member={member} />
                                    <Text size="sm" ta="right">
                                        {nameOf(position)}
                                    </Text>
                                </Group>
                            ))}
                        </Lines>
                    </Card>
                )}
                {activities && activities.recent.length > 0 && (
                    <Card title={t('Latest activities')} action={<All href="/activities" />}>
                        <Lines>
                            {activities.recent.map((activity) => (
                                <Group key={activity.id} justify="space-between" wrap="nowrap">
                                    <div>
                                        <Anchor component={Link} href={`/activities/${activity.id}`}>
                                            {activity.name}
                                        </Anchor>
                                        <Text size="sm" c="dimmed">
                                            {formatDate(activity.starts_on)}
                                        </Text>
                                    </div>
                                    <StatusBadge status={activity.status} />
                                </Group>
                            ))}
                        </Lines>
                    </Card>
                )}
                {members && members.recent.length > 0 && (
                    <Card title={t('Newest members')} action={<All href="/members" />}>
                        <Lines>
                            {members.recent.map((member) => (
                                <Group key={member.id} justify="space-between" wrap="nowrap">
                                    <MemberName member={member} />
                                    <Text size="sm" c="dimmed">
                                        {formatDate(member.joined_on)}
                                    </Text>
                                </Group>
                            ))}
                        </Lines>
                    </Card>
                )}
                {changes && changes.length > 0 && (
                    <Card title={t('Latest changes in the organization')}>
                        <Lines>
                            {changes.map((change) => (
                                <div key={change.id}>
                                    <Text size="sm">
                                        <Text span inherit fw={600}>
                                            {change.label && formatDigits(change.label)}
                                        </Text>{' '}
                                        · {labelOf(eventLabels, change.event)}
                                    </Text>
                                    <Text size="sm" c="dimmed">
                                        {labelOf(moduleLabels, change.module)} · {formatDateTime(change.at)}
                                    </Text>
                                </div>
                            ))}
                        </Lines>
                    </Card>
                )}
            </div>
            {recent && recent.length > 0 && (
                <Card title={t('Latest income and expenses')} action={<All href="/transactions" />}>
                    <EntryTable entries={recent} hide={['stage']} />
                </Card>
            )}
        </>
    );
}

/** What this person does here, as large pictures. */
function Daily() {
    const { can } = useAuth();
    const pages = [
        { label: t('Members'), href: '/members', icon: IconUsers, color: 'teal', abilities: ['members.view'] as const },
        {
            label: t('Who owes fees'),
            href: '/fees',
            icon: IconCalendarExclamation,
            color: 'red',
            abilities: ['fees.view'] as const,
        },
    ];
    const mine = [...actions, ...pages].filter(({ abilities }) => abilities.every((ability) => can(ability)));

    return (
        mine.length > 0 && (
            <section aria-label={t('What do you want to do?')}>
                <BigButtons>
                    {mine.map(({ label, href, icon, color }) => (
                        <BigButton key={href} label={label} href={href} icon={icon} color={color} />
                    ))}
                </BigButtons>
            </section>
        )
    );
}

/** The greeting, and the money there is now: beside each other on a computer, and below each other on a phone. */
function Welcome({ total }: { total?: string }) {
    const { user } = useAuth();

    return (
        <Sunrise px={{ base: 'md', sm: 'xl' }} py={{ base: 'md', sm: 'lg' }}>
            <Group justify="space-between" wrap="nowrap" align="flex-start">
                <Text size="sm" opacity={0.85}>
                    {formatDay(today())}
                </Text>
                <HelpButton className="no-print" />
            </Group>
            <div className={classes.welcome}>
                <Title order={1} size="h2" lh={1.4}>
                    {t('Welcome, :name', { name: user?.name ?? '' })}
                </Title>
                {total !== undefined && (
                    <Anchor component={Link} href="/accounts" c="inherit">
                        <Text size="sm" opacity={0.85}>
                            {t('Money in all accounts')}
                        </Text>
                        <Text fz={{ base: 30, sm: 36 }} fw={700} lh={1.35}>
                            <CountUp amount={total} />
                        </Text>
                    </Anchor>
                )}
            </div>
        </Sunrise>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section>
            <Title order={2} size="h4" mb="sm">
                {title}
            </Title>
            <div className={classes.figures}>{children}</div>
        </section>
    );
}

/** For a new foundation: what is left before everything works. */
function Steps({ steps }: { steps: NonNullable<Props['steps']> }) {
    const done = steps.filter((step) => step.is_done).length;

    return (
        <Card
            title={t('First steps')}
            action={
                <Text size="sm" c="dimmed">
                    {t(':done of :all done', { done: formatNumber(done), all: formatNumber(steps.length) })}
                </Text>
            }
        >
            <Progress value={(done / steps.length) * 100} mb="sm" aria-label={t('First steps')} />
            {steps.map((step) => (
                <UnstyledButton
                    key={step.name}
                    component={Link}
                    href={step.href}
                    className={classes.step}
                    data-done={step.is_done || undefined}
                >
                    {step.is_done ? (
                        <IconCircleCheckFilled size={24} aria-hidden />
                    ) : (
                        <IconCircle size={24} aria-hidden />
                    )}
                    <Text>
                        {stepLabels[step.name]}
                        {step.is_done && <VisuallyHidden> ({t('Done')})</VisuallyHidden>}
                    </Text>
                    {!step.is_done && <IconChevronRight size={18} aria-hidden />}
                </UnstyledButton>
            ))}
        </Card>
    );
}

/** What someone has to do now. */
function Waiting({ members, waiting, teams, reminders }: Pick<Props, 'members' | 'waiting' | 'teams' | 'reminders'>) {
    const lines = [
        { count: waiting?.expenses, label: t('Expenses waiting for approval'), href: '/transactions?stage=waiting' },
        {
            count: waiting?.reversals,
            label: t('Reversals waiting for approval'),
            href: '/transactions?stage=reversal_waiting',
        },
        { count: members?.pending, label: t('Members waiting for approval'), href: '/members?status=pending' },
        { count: teams?.without_leader, label: t('Teams without a leader'), href: '/teams' },
        { count: reminders, label: t('Absences without an explanation'), href: '/meetings' },
    ].filter((line) => line.count);

    return (
        lines.length > 0 && (
            <section>
                <Title order={2} size="h4" mb="sm">
                    {t('To do')}
                </Title>
                <SimpleGrid cols={{ base: 1, sm: 2, lg: 3 }} spacing="sm">
                    {lines.map((line) => (
                        <Paper
                            key={line.href}
                            component={Link}
                            href={line.href}
                            className="lift"
                            px="md"
                            py="sm"
                            c="inherit"
                            td="none"
                        >
                            <Group wrap="nowrap" gap="sm">
                                <Badge color="orange" size="xl" circle>
                                    {formatNumber(line.count ?? 0)}
                                </Badge>
                                <Text fw={500}>{line.label}</Text>
                                <IconChevronRight
                                    size={18}
                                    aria-hidden
                                    style={{ marginLeft: 'auto', flex: 'none', opacity: 0.6 }}
                                />
                            </Group>
                        </Paper>
                    ))}
                </SimpleGrid>
            </section>
        )
    );
}

function MoneyCharts({ money }: { money: NonNullable<Props['money']> }) {
    const [by, setBy] = useState<'months' | 'years'>('months');
    const parts =
        by === 'months'
            ? money.months.map(({ part, income, expense }) => ({
                  key: part,
                  title: formatMonth(part),
                  short: formatMonthShort(part),
                  amounts: [income, expense],
                  href: entriesOf(wholeOf(part.slice(0, 7))),
              }))
            : money.years.map(({ part, income, expense }) => ({
                  key: part,
                  title: formatDigits(part),
                  short: formatDigits(part),
                  amounts: [income, expense],
                  href: entriesOf(wholeOf(part)),
              }));

    return (
        <>
            <Card
                title={t('Income and expenses')}
                action={
                    <SegmentedControl
                        size="sm"
                        aria-label={t('Period')}
                        value={by}
                        onChange={(value) => setBy(value as typeof by)}
                        data={[
                            { value: 'months', label: t('Last 12 months') },
                            { value: 'years', label: t('Each year') },
                        ]}
                    />
                }
            >
                {parts.every(({ amounts }) => amounts.every((amount) => toPaisa(amount) === 0)) ? (
                    <Text c="dimmed">{t('Nothing has been posted yet.')}</Text>
                ) : (
                    <ColumnChart
                        label={t('Income and expenses')}
                        first={by === 'months' ? t('Month') : t('Year')}
                        series={[
                            { name: t('Income'), color: IN },
                            { name: t('Money spent'), color: OUT },
                        ]}
                        parts={parts}
                    />
                )}
            </Card>
            {(money.income_by.length > 0 || money.expense_by.length > 0) && (
                <SimpleGrid cols={{ base: 1, lg: 2 }}>
                    <Card title={t('Where income came from this year')}>
                        {money.income_by.length === 0 ? (
                            <Text c="dimmed">{t('Nothing has been posted yet.')}</Text>
                        ) : (
                            <BarList color={IN} items={bars(money.income_by)} />
                        )}
                    </Card>
                    <Card title={t('What was paid for this year')}>
                        {money.expense_by.length === 0 ? (
                            <Text c="dimmed">{t('Nothing has been posted yet.')}</Text>
                        ) : (
                            <BarList color={OUT} items={bars(money.expense_by)} />
                        )}
                    </Card>
                </SimpleGrid>
            )}
        </>
    );
}

const Lines = ({ children }: { children: ReactNode }) => <Stack gap="sm">{children}</Stack>;

const All = ({ href }: { href: string }) => (
    <Anchor component={Link} href={href} size="sm">
        {t('See all')}
    </Anchor>
);

/** For someone whose role has nothing to show here. */
function Links({ items }: { items: (typeof navigation)[number]['items'] }) {
    if (items.length === 0) {
        return <Text c="dimmed">{t('The parts of the system for your role will appear here.')}</Text>;
    }

    return (
        <SimpleGrid cols={{ base: 1, xs: 2, lg: 4 }}>
            {items.map((item) => (
                <Paper key={item.href} component={Link} href={item.href} p="md" c="inherit" td="none" className="lift">
                    <Group wrap="nowrap">
                        <ThemeIcon size={42} variant="light">
                            <item.icon size={22} aria-hidden />
                        </ThemeIcon>
                        <Text fw={600}>{item.label}</Text>
                    </Group>
                </Paper>
            ))}
        </SimpleGrid>
    );
}
