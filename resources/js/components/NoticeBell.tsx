import { Link, router, useHttp, usePage } from '@inertiajs/react';
import { ActionIcon, Button, Center, Group, Indicator, Loader, Modal, Popover, ScrollArea, Text } from '@mantine/core';
import { useMediaQuery } from '@mantine/hooks';
import { IconBell, IconChecks } from '@tabler/icons-react';
import { useCallback, useEffect, useRef, useState } from 'react';

import { formatNumber, t } from '@/lib/i18n';
import type { News, Notice } from '@/types';

import { EmptyState } from './EmptyState';
import classes from './NoticeBell.module.css';
import { NoticeItem } from './NoticeItem';

type Answer = { news: News; unread: number; notices: Notice[] };

/** How often the bell asks for news. */
const EVERY = 60_000;
/** After this long without a touch nobody is there, and asking on would keep them signed in for ever (rule N7). */
const IDLE = 10 * 60_000;

/** The newest that was shown here. A page from before, reached with Back, must not make it new again. */
let shownUpTo = 0;
const countOf = ({ count, last }: News) => (last > shownUpTo ? count : 0);

async function ask(): Promise<Answer | null> {
    const response = await fetch('/notifications/recent', { headers: { Accept: 'application/json' } }).catch(
        () => null,
    );

    // Someone who was signed out meanwhile gets the sign-in page here.
    return response?.ok && response.headers.get('Content-Type')?.includes('json')
        ? ((await response.json()) as Answer)
        : null;
}

/** Work that waits, what became of one's own work, and the reminders of the day. */
export function NoticeBell() {
    const { news } = usePage().props;
    const isPhone = useMediaQuery('(max-width: 36em)', false, { getInitialValueInEffect: false });
    const [opened, setOpened] = useState(false);
    const [count, setCount] = useState(() => countOf(news));
    const [answer, setAnswer] = useState<Answer | null>(null);
    const [failed, setFailed] = useState(false);
    const seen = useHttp<{ last: number }, { news: News }>({ last: 0 });
    const used = useRef(0);

    // Every page brings the number too.
    const [fromPage, setFromPage] = useState(news);
    if (fromPage.count !== news.count || fromPage.last !== news.last) {
        setFromPage(news);
        setCount(countOf(news));
    }

    const refresh = useCallback(async () => {
        const fresh = await ask();
        setFailed(fresh === null);

        if (fresh) {
            setAnswer(fresh);
            setCount(countOf(fresh.news));
        }

        return fresh;
    }, []);

    useEffect(() => {
        const touched = () => {
            used.current = Date.now();
        };
        const look = () => {
            if (document.visibilityState === 'visible' && Date.now() - used.current < IDLE) {
                void refresh();
            }
        };
        touched();
        const events = ['pointerdown', 'keydown', 'wheel', 'touchmove'];
        events.forEach((event) => window.addEventListener(event, touched, { passive: true }));
        const timer = setInterval(look, EVERY);

        return () => {
            events.forEach((event) => window.removeEventListener(event, touched));
            clearInterval(timer);
        };
    }, [refresh]);

    const open = async () => {
        setOpened(true);
        const last = (await refresh())?.notices[0]?.id ?? 0;

        if (last > shownUpTo) {
            shownUpTo = last;
            seen.transform(() => ({ last }));
            seen.post('/notifications/seen').catch(() => undefined); // It is only new once more.
        }
    };
    // The number stays while the list is open, so that it is clear what was new.
    const close = () => {
        setOpened(false);
        setCount(0);
    };
    const readAll = () =>
        router.post(
            '/notifications/read',
            {},
            { preserveScroll: true, preserveState: true, onSuccess: () => void refresh() },
        );

    const label = count > 0 ? t('Notifications, :count new', { count: formatNumber(count) }) : t('Notifications');
    const bell = (
        <Indicator
            label={count > 99 ? `${formatNumber(99)}+` : formatNumber(count)}
            disabled={count === 0}
            size={20}
            offset={5}
            color="red.8"
            classNames={{ indicator: classes.number }}
        >
            <ActionIcon
                variant="subtle"
                size="lg"
                aria-label={label}
                aria-expanded={opened}
                aria-haspopup="dialog"
                onClick={() => (opened ? close() : void open())}
            >
                <IconBell size={21} />
            </ActionIcon>
        </Indicator>
    );
    const readButton = (answer?.unread ?? 0) > 0 && (
        <Button variant="subtle" size="compact-md" leftSection={<IconChecks size={18} />} onClick={readAll}>
            {t('Mark all as read')}
        </Button>
    );
    const list =
        answer === null ? (
            failed ? (
                <EmptyState
                    text={t('The notifications could not be loaded. Check the internet and try again.')}
                    action={<Button onClick={() => void open()}>{t('Try again')}</Button>}
                />
            ) : (
                <Center py="xl">
                    <Loader />
                </Center>
            )
        ) : answer.notices.length === 0 ? (
            <EmptyState text={t('Nothing yet. What waits for you, and news about your own work, will appear here.')} />
        ) : (
            answer.notices.map((notice) => <NoticeItem key={notice.id} notice={notice} onOpen={close} />)
        );
    const all = (
        <Button component={Link} href="/notifications" variant="light" fullWidth onClick={close}>
            {t('See all notifications')}
        </Button>
    );

    if (isPhone) {
        return (
            <>
                {bell}
                <Modal
                    opened={opened}
                    onClose={close}
                    fullScreen
                    title={t('Notifications')}
                    closeButtonProps={{ 'aria-label': t('Close') }}
                    classNames={{ body: classes.body }}
                >
                    {readButton && <Group className={classes.read}>{readButton}</Group>}
                    {list}
                    <div className={classes.all}>{all}</div>
                </Modal>
            </>
        );
    }

    return (
        <Popover
            opened={opened}
            onChange={(next) => !next && close()}
            position="bottom-end"
            width={440}
            shadow="lg"
            radius="lg"
            trapFocus
            returnFocus
        >
            <Popover.Target>{bell}</Popover.Target>
            <Popover.Dropdown p={0} className={classes.window} aria-label={t('Notifications')}>
                <Group justify="space-between" className={classes.head}>
                    <Text fw={650}>{t('Notifications')}</Text>
                    {readButton}
                </Group>
                <ScrollArea.Autosize mah="min(60vh, 32rem)" type="auto">
                    {list}
                </ScrollArea.Autosize>
                <div className={classes.all}>{all}</div>
            </Popover.Dropdown>
        </Popover>
    );
}
