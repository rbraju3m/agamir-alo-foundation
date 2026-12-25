import { router } from '@inertiajs/react';
import { ActionIcon, Avatar, Kbd, Modal, ScrollArea, Text, TextInput, ThemeIcon, UnstyledButton } from '@mantine/core';
import { useDebouncedCallback, useHotkeys, useMediaQuery } from '@mantine/hooks';
import { IconSearch } from '@tabler/icons-react';
import { useEffect, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';

import { formatDigits, nameOf, t } from '@/lib/i18n';
import { actions, navigation } from '@/lib/nav';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary } from '@/types';

import classes from './QuickSearch.module.css';

type Found = { key: string; group: string; label: string; hint?: string; href: string; picture: ReactNode };

/** Keyboards write letters such as য় in two ways that look the same. */
const plain = (text: string) => text.normalize('NFC').toLocaleLowerCase();

/** Finds a member, a page or something to do, from anywhere: with the button or with Ctrl + K. */
export function QuickSearch() {
    const [opened, setOpened] = useState(false);
    useHotkeys([['mod+K', () => setOpened(true)]], []);

    return (
        <>
            <UnstyledButton visibleFrom="sm" className={classes.box} onClick={() => setOpened(true)}>
                <IconSearch size={18} aria-hidden />
                {t('Search for a member or a page')}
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

function SearchWindow({ onClose }: { onClose: () => void }) {
    const { can } = useAuth();
    const isPhone = useMediaQuery('(max-width: 36em)');
    const [typed, setTyped] = useState('');
    const [members, setMembers] = useState<MemberSummary[]>([]);
    const [index, setIndex] = useState(0);
    const latest = useRef(0);
    const list = useRef<HTMLDivElement>(null);
    const words = plain(typed.trim());
    const fits = (label: string) => plain(label).includes(words);

    const find = useDebouncedCallback(async (search: string) => {
        const turn = ++latest.current;
        const response = await fetch(`/members/choices?${new URLSearchParams({ search, all: '1' })}`, {
            headers: { Accept: 'application/json' },
        }).catch(() => null);
        const items = response?.ok ? ((await response.json()) as MemberSummary[]) : [];

        // An answer that comes late must not replace a newer one.
        if (turn === latest.current) {
            setMembers(items.slice(0, 7));
            setIndex(0);
        }
    }, 200);

    const icon = (Icon: (typeof actions)[number]['icon'], strong = false) => (
        <ThemeIcon size={36} radius="xl" variant={strong ? 'filled' : 'light'}>
            <Icon size={19} aria-hidden />
        </ThemeIcon>
    );
    const found: Found[] = [
        ...(words === '' ? [] : members).map((member) => ({
            key: `member-${member.id}`,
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
    ];

    useEffect(() => {
        list.current?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
    }, [index]);

    const open = (item: Found | undefined) => {
        if (item) {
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
                placeholder={t('Type a name, number, mobile or page')}
                leftSection={<IconSearch size={20} aria-hidden />}
                value={typed}
                onKeyDown={press}
                onChange={(event) => {
                    const { value } = event.currentTarget;
                    setTyped(value);
                    setIndex(0);

                    if (can('members.view') && value.trim() !== '') {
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
                                <Text fw={500}>{item.label}</Text>
                                {item.hint && (
                                    <Text size="sm" c="dimmed" ml="auto">
                                        {item.hint}
                                    </Text>
                                )}
                            </UnstyledButton>
                        </div>
                    ))}
                    {found.length === 0 && (
                        <Text c="dimmed" ta="center" py="xl">
                            {t('Nothing was found.')}
                        </Text>
                    )}
                </div>
            </ScrollArea.Autosize>
        </Modal>
    );
}
