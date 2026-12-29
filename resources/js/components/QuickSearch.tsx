import { router } from '@inertiajs/react';
import { ActionIcon, Avatar, Kbd, Modal, ScrollArea, Text, TextInput, ThemeIcon, UnstyledButton } from '@mantine/core';
import { useDebouncedCallback, useHotkeys, useMediaQuery } from '@mantine/hooks';
import {
    IconBuildingBank,
    IconCalendarEvent,
    IconFlag,
    IconMessages,
    IconReceipt,
    IconSearch,
    IconUser,
    IconUsersGroup,
    type Icon,
} from '@tabler/icons-react';
import { useEffect, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';

import { formatDate, formatDigits, formatMoney, nameOf, t } from '@/lib/i18n';
import { actions, navigation } from '@/lib/nav';
import { recentOf, remember } from '@/lib/recent';
import { useAuth } from '@/lib/useAuth';
import type { Entry, MemberSummary, Named } from '@/types';

import { partyText } from './PartyName';
import classes from './QuickSearch.module.css';

type Found = {
    key: string;
    /** Of a record that was found. It is remembered when it is opened. */
    kind?: string;
    group: string;
    label: string;
    hint?: string;
    href: string;
    picture: ReactNode;
};

/** Keyboards write letters such as য় in two ways that look the same. */
const plain = (text: string) => text.normalize('NFC').toLocaleLowerCase();

/** Finds a member, a receipt, any other record, a page or something to do, from anywhere: with the button or with Ctrl + K. */
export function QuickSearch() {
    const [opened, setOpened] = useState(false);
    useHotkeys([['mod+K', () => setOpened(true)]], []);

    return (
        <>
            <UnstyledButton visibleFrom="sm" className={classes.box} onClick={() => setOpened(true)}>
                <IconSearch size={18} aria-hidden />
                {t('Search for a name, number or page')}
                <Kbd visibleFrom="lg" size="xs" className={classes.key}>
                    Ctrl K
                </Kbd>
            </UnstyledButton>
            <ActionIcon
                hiddenFrom="sm"
                variant="subtle"
                size="lg"
                aria-label={t('Search')}
                onClick={() => setOpened(true)}
            >
                <IconSearch size={20} />
            </ActionIcon>
            {opened && <SearchWindow onClose={() => setOpened(false)} />}
        </>
    );
}

/** What /search answers. A kind that this person may not see is missing. */
type Answer = {
    members?: MemberSummary[];
    entries?: Entry[];
} & Partial<Record<keyof typeof places, ({ id: number } & Named)[]>>;

/** Records that are known by their name, with their page and picture. */
const places = {
    committees: { title: t('Committees'), href: (id: number) => `/committees/${id}`, icon: IconUsersGroup },
    teams: { title: t('Teams'), href: (id: number) => `/teams/${id}`, icon: IconFlag },
    accounts: { title: t('Accounts'), href: (id: number) => `/accounts/${id}/statement`, icon: IconBuildingBank },
    activities: { title: t('Activities'), href: (id: number) => `/activities/${id}`, icon: IconCalendarEvent },
    meetings: { title: t('Meetings'), href: (id: number) => `/meetings/${id}`, icon: IconMessages },
};
const pictures: Record<string, Icon> = {
    members: IconUser,
    entries: IconReceipt,
    ...Object.fromEntries(Object.entries(places).map(([kind, { icon }]) => [kind, icon])),
};

function SearchWindow({ onClose }: { onClose: () => void }) {
    const { can, user } = useAuth();
    const isPhone = useMediaQuery('(max-width: 36em)');
    const [typed, setTyped] = useState('');
    const [answer, setAnswer] = useState<Answer>({});
    const [isBusy, setBusy] = useState(false);
    const [index, setIndex] = useState(0);
    const latest = useRef(0);
    const list = useRef<HTMLDivElement>(null);
    const words = plain(typed.trim());
    const fits = (label: string) => plain(label).includes(words);

    const find = useDebouncedCallback(async (search: string) => {
        const turn = ++latest.current;
        const response = await fetch(`/search?${new URLSearchParams({ search })}`, {
            headers: { Accept: 'application/json' },
        }).catch(() => null);
        const found = response?.ok ? ((await response.json()) as Answer) : {};

        // An answer that comes late must not replace a newer one.
        if (turn === latest.current) {
            setAnswer(found);
            setBusy(false);
            setIndex(0);
        }
    }, 200);

    const icon = (Picture: Icon, strong = false) => (
        <ThemeIcon size={36} radius="xl" variant={strong ? 'filled' : 'light'}>
            <Picture size={19} aria-hidden />
        </ThemeIcon>
    );
    const { members = [], entries = [] } = answer;
    const found: Found[] = [
        ...(words === '' && user ? recentOf(user.id) : []).map((item) => ({
            ...item,
            key: `recent-${item.href}`,
            group: t('Opened last'),
            picture: icon(pictures[item.kind] ?? IconSearch),
        })),
        ...members.map((member) => ({
            key: `member-${member.id}`,
            kind: 'members',
            group: t('Members'),
            label: nameOf(member),
            hint: t('No. :number', { number: formatDigits(String(member.member_no)) }),
            href: `/members/${member.id}`,
            picture: <Avatar size={36} radius="xl" src={member.photo} name={nameOf(member)} color="initials" alt="" />,
        })),
        ...actions
            .filter((action) => action.abilities.every((ability) => can(ability)) && fits(action.label))
            .map((action) => ({
                key: `do-${action.href}`,
                group: t('Do something'),
                label: action.label,
                href: action.href,
                picture: icon(action.icon, true),
            })),
        ...navigation
            .flatMap((group) => group.items)
            .filter((item) => (!item.ability || can(item.ability)) && fits(item.label))
            .map((item) => ({
                key: item.href,
                group: t('Pages'),
                label: item.label,
                href: item.href,
                picture: icon(item.icon),
            })),
        ...entries.map((entry) => ({
            key: `entry-${entry.id}`,
            kind: 'entries',
            group: t('Income and expenses'),
            label: [entry.category ? nameOf(entry.category) : t('Transfer'), partyText(entry.party)]
                .filter(Boolean)
                .join(' · '),
            hint: `${formatMoney(entry.amount)} · ${formatDate(entry.date)}`,
            href: `/transactions/${entry.id}`,
            picture: icon(IconReceipt),
        })),
        ...(Object.keys(places) as (keyof typeof places)[]).flatMap((kind) =>
            (answer[kind] ?? []).map((place) => ({
                key: `${kind}-${place.id}`,
                kind,
                group: places[kind].title,
                label: nameOf(place),
                href: places[kind].href(place.id),
                picture: icon(places[kind].icon),
            })),
        ),
    ];

    useEffect(() => {
        list.current?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
    }, [index]);

    const open = (item: Found | undefined) => {
        if (item) {
            if (item.kind && user) {
                remember(user.id, { ...item, kind: item.kind });
            }

            onClose();
            router.visit(item.href);
        }
    };
    const press = (event: KeyboardEvent) => {
        const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];

        if (step && found.length > 0) {
            event.preventDefault();
            setIndex((index + step + found.length) % found.length);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            open(found[index]);
        }
    };

    return (
        <Modal
            opened
            onClose={onClose}
            withCloseButton={isPhone}
            title={isPhone ? t('Search') : undefined}
            closeOnClickOutside
            centered={false}
            fullScreen={isPhone}
            size={560}
            aria-label={t('Search')}
        >
            <TextInput
                data-autofocus
                size="md"
                role="combobox"
                aria-expanded
                aria-controls="found"
                aria-activedescendant={found[index] && `found-${index}`}
                aria-label={t('Search')}
                placeholder={t('Name, number, mobile or page')}
                leftSection={<IconSearch size={20} aria-hidden />}
                value={typed}
                onKeyDown={press}
                onChange={(event) => {
                    const { value } = event.currentTarget;
                    setTyped(value);
                    setIndex(0);

                    if (value.trim() === '') {
                        find.cancel();
                        latest.current++;
                        setAnswer({});
                        setBusy(false);
                    } else {
                        setBusy(true);
                        find(value.trim());
                    }
                }}
            />
            <ScrollArea.Autosize mah={isPhone ? undefined : 420} mt="sm" ref={list}>
                <div id="found" role="listbox" aria-label={t('Search')}>
                    {found.map((item, at) => (
                        <div key={item.key} role="presentation">
                            {item.group !== found[at - 1]?.group && (
                                <Text size="xs" fw={600} c="dimmed" px="sm" pt="sm" pb={4}>
                                    {item.group}
                                </Text>
                            )}
                            <UnstyledButton
                                id={`found-${at}`}
                                role="option"
                                tabIndex={-1}
                                aria-selected={at === index}
                                className={classes.item}
                                onMouseMove={() => at !== index && setIndex(at)}
                                onClick={() => open(item)}
                            >
                                {item.picture}
                                <Text fw={500} lineClamp={2}>
                                    {item.label}
                                </Text>
                                {item.hint && (
                                    <Text size="sm" c="dimmed" ml="auto" ta="right" className={classes.hint}>
                                        {item.hint}
                                    </Text>
                                )}
                            </UnstyledButton>
                        </div>
                    ))}
                    {found.length === 0 && (
                        <Text c="dimmed" ta="center" py="xl">
                            {isBusy ? t('Searching…') : t('Nothing was found.')}
                        </Text>
                    )}
                </div>
            </ScrollArea.Autosize>
        </Modal>
    );
}
