import { Link, router, usePage } from '@inertiajs/react';
import {
    ActionIcon,
    AppShell,
    Avatar,
    Box,
    Burger,
    Group,
    Menu,
    Modal,
    NavLink,
    ScrollArea,
    Text,
    Tooltip,
    UnstyledButton,
} from '@mantine/core';
import { useDisclosure, useLocalStorage } from '@mantine/hooks';
import {
    IconChevronDown,
    IconDeviceMobile,
    IconLanguage,
    IconLayoutSidebarLeftCollapse,
    IconLayoutSidebarLeftExpand,
    IconLogout,
    IconPalette,
    IconTool,
    IconUserCircle,
} from '@tabler/icons-react';
import { useEffect, useState, type ReactNode } from 'react';

import { AppearanceButton, AppearanceChoices } from '@/components/AppearancePicker';
import { AskAi } from '@/components/AskAi';
import { Brand } from '@/components/Brand';
import { PageShapes, useLoading } from '@/components/PageLoading';
import { FlashMessages } from '@/components/FlashMessages';
import { FullScreenButton } from '@/components/FullScreenButton';
import { InstallBanner, InstallItem, PhoneWindow } from '@/components/InstallApp';
import { LanguageButton } from '@/components/LanguageButton';
import { Logo } from '@/components/Logo';
import { MaintenanceBanner, MaintenanceForm } from '@/components/Maintenance';
import { NoticeBell } from '@/components/NoticeBell';
import { OfflineBanner } from '@/components/OfflineBanner';
import { QuickSearch } from '@/components/QuickSearch';
import { locale, t } from '@/lib/i18n';
import { navigation, placeOf } from '@/lib/nav';
import { forgetRecent } from '@/lib/recent';
import { useAuth } from '@/lib/useAuth';

import { BottomBar } from './BottomBar';
import classes from './AppLayout.module.css';

const otherLocale = locale === 'bn' ? 'en' : 'bn';

export function AppLayout({ children }: { children: ReactNode }) {
    const [opened, { toggle, close }] = useDisclosure();
    const [phoning, setPhoning] = useState(false);
    const [maintaining, setMaintaining] = useState(false);
    const [colouring, setColouring] = useState(false);
    const [narrow, setNarrow] = useLocalStorage({
        key: 'narrow-menu',
        defaultValue: false,
        getInitialValueInEffect: false,
    });
    const { user, can } = useAuth();
    const { url, props } = usePage();
    const { maintenance } = props;
    const path = url.split('?')[0] ?? '';
    // Until a temporary password is changed, no other page opens.
    const groups = user?.must_change_password
        ? []
        : navigation
              .map((group) => ({ ...group, items: group.items.filter((item) => !item.ability || can(item.ability)) }))
              .filter((group) => group.items.length > 0);

    const loading = useLoading();
    const current = placeOf(path)?.href;
    const [folded, setFolded] = useLocalStorage<Record<string, boolean>>({
        key: 'folded-menus',
        defaultValue: {},
        getInitialValueInEffect: false,
    });

    useEffect(() => router.on('navigate', close), [close]);

    return (
        <AppShell
            header={{ height: 64 }}
            navbar={{ width: narrow ? 76 : 272, breakpoint: 'md', collapsed: { mobile: !opened } }}
            footer={{ height: { base: 'calc(4.5rem + env(safe-area-inset-bottom))', md: 0 } }}
            padding={{ base: 'md', md: 'xl' }}
            layout="alt"
        >
            <a href="#content" className={classes.skip}>
                {t('Skip to content')}
            </a>
            <FlashMessages />
            <AppShell.Header px="md">
                <Group h="100%" justify="space-between" wrap="nowrap">
                    {/* With one button more, a phone has room for two or three letters of the name. The logo says it better. */}
                    {props.ask_ai && (
                        <Box hiddenFrom="xs">
                            <Logo size={34} />
                        </Box>
                    )}
                    <Box hiddenFrom="md" visibleFrom={props.ask_ai ? 'xs' : undefined} miw={0}>
                        <Brand size={34} short />
                    </Box>
                    <Group gap="xs" wrap="nowrap" visibleFrom="md">
                        <Tooltip label={narrow ? t('Wide menu') : t('Narrow menu')}>
                            <ActionIcon
                                variant="subtle"
                                size="lg"
                                aria-label={narrow ? t('Wide menu') : t('Narrow menu')}
                                onClick={() => setNarrow(!narrow)}
                            >
                                {narrow ? (
                                    <IconLayoutSidebarLeftExpand size={20} />
                                ) : (
                                    <IconLayoutSidebarLeftCollapse size={20} />
                                )}
                            </ActionIcon>
                        </Tooltip>
                    </Group>
                    {!user?.must_change_password && (
                        <Group ml={{ base: 'auto', md: 0 }} gap="xs" wrap="nowrap">
                            <QuickSearch />
                            <AskAi />
                        </Group>
                    )}
                    <Group ml={{ base: 0, sm: 'auto' }} gap="sm" wrap="nowrap">
                        <Box visibleFrom="sm">
                            <LanguageButton />
                        </Box>
                        <Group gap={4} wrap="nowrap">
                            {!user?.must_change_password && <NoticeBell />}
                            <Group gap={4} wrap="nowrap" visibleFrom="sm">
                                <AppearanceButton />
                                <FullScreenButton />
                            </Group>
                        </Group>
                        <Menu position="bottom-end" width={220}>
                            <Menu.Target>
                                <UnstyledButton aria-label={t('My account')}>
                                    <Group gap="xs" wrap="nowrap">
                                        <Avatar src={user?.photo} name={user?.name} radius="xl" alt="" />
                                        <Text visibleFrom="sm" fw={600} size="sm">
                                            {user?.name}
                                        </Text>
                                        <IconChevronDown size={16} aria-hidden />
                                    </Group>
                                </UnstyledButton>
                            </Menu.Target>
                            <Menu.Dropdown>
                                <Menu.Item component={Link} href="/account" leftSection={<IconUserCircle size={18} />}>
                                    {t('My account')}
                                </Menu.Item>
                                <Menu.Item
                                    hiddenFrom="sm"
                                    leftSection={<IconLanguage size={18} />}
                                    onClick={() => router.put('/locale', { locale: otherLocale })}
                                >
                                    {otherLocale === 'bn' ? 'বাংলা' : 'English'}
                                </Menu.Item>
                                <Menu.Item
                                    hiddenFrom="sm"
                                    leftSection={<IconPalette size={18} />}
                                    onClick={() => setColouring(true)}
                                >
                                    {t('Colours')}
                                </Menu.Item>
                                <Menu.Item
                                    visibleFrom="md"
                                    leftSection={<IconDeviceMobile size={18} />}
                                    onClick={() => setPhoning(true)}
                                >
                                    {t('Use on your phone')}
                                </Menu.Item>
                                <InstallItem />
                                {user?.is_super_admin && !maintenance && (
                                    <Menu.Item
                                        leftSection={<IconTool size={18} />}
                                        onClick={() => setMaintaining(true)}
                                    >
                                        {t('Maintenance mode')}
                                    </Menu.Item>
                                )}
                                <Menu.Item
                                    leftSection={<IconLogout size={18} />}
                                    onClick={() => {
                                        forgetRecent();
                                        router.post('/logout');
                                    }}
                                >
                                    {t('Sign out')}
                                </Menu.Item>
                            </Menu.Dropdown>
                        </Menu>
                    </Group>
                </Group>
            </AppShell.Header>
            <AppShell.Navbar className={classes.navbar} data-narrow={narrow || undefined}>
                <AppShell.Section p="md">
                    <Group justify="space-between" wrap="nowrap">
                        <Brand color="white" />
                        <Burger
                            color="white"
                            opened
                            onClick={close}
                            hiddenFrom="md"
                            size="sm"
                            aria-label={t('Close menu')}
                        />
                    </Group>
                </AppShell.Section>
                <AppShell.Section grow component={ScrollArea} px="sm" pb="md">
                    <nav aria-label={t('Menu')}>
                        {groups.map((group) => {
                            // By its first address, as the title depends on the language.
                            const id = group.items[0]?.href ?? '';
                            const holds = group.items.some((item) => item.href === current);
                            const isOpen = !group.folds || narrow || holds || folded[id] === false;

                            return (
                                <div key={group.title ?? 'main'}>
                                    {group.title && (!group.folds || narrow) && (
                                        <Text size="xs" fw={600} px="sm" pt="md" pb={6} className={classes.title}>
                                            {group.title}
                                        </Text>
                                    )}
                                    {group.title && group.folds && !narrow && (
                                        <UnstyledButton
                                            className={classes.fold}
                                            aria-expanded={isOpen}
                                            disabled={holds}
                                            onClick={(event) => {
                                                const group = event.currentTarget.parentElement;
                                                setFolded({ ...folded, [id]: isOpen });
                                                // What opens at the bottom of the menu would stay out of sight.
                                                requestAnimationFrame(() =>
                                                    group?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }),
                                                );
                                            }}
                                        >
                                            {group.title}
                                            <IconChevronDown size={16} aria-hidden />
                                        </UnstyledButton>
                                    )}
                                    {isOpen &&
                                        group.items.map((item) => {
                                            const active = item.href === current;

                                            return (
                                                <Tooltip
                                                    key={item.href}
                                                    label={item.label}
                                                    position="right"
                                                    disabled={!narrow}
                                                >
                                                    <NavLink
                                                        component={Link}
                                                        href={item.href}
                                                        label={item.label}
                                                        active={active}
                                                        aria-current={active ? 'page' : undefined}
                                                        leftSection={<item.icon size={24} stroke={1.7} aria-hidden />}
                                                        aria-label={item.label}
                                                        classNames={{
                                                            root: classes.link,
                                                            body: classes.label,
                                                            section: classes.icon,
                                                        }}
                                                    />
                                                </Tooltip>
                                            );
                                        })}
                                </div>
                            );
                        })}
                    </nav>
                </AppShell.Section>
            </AppShell.Navbar>
            <AppShell.Main id="content">
                <OfflineBanner />
                <MaintenanceBanner />
                <InstallBanner />
                {loading === 'page' && <PageShapes />}
                {/* Only out of sight, because the page stays when the other one does not come. */}
                <div
                    key={path}
                    className={classes.page}
                    hidden={loading === 'page'}
                    data-loading={loading === 'list' || undefined}
                >
                    {children}
                </div>
            </AppShell.Main>
            <BottomBar
                items={groups.flatMap((group) => group.items)}
                current={current}
                onMore={toggle}
                isOpen={opened}
            />
            {phoning && <PhoneWindow onClose={() => setPhoning(false)} />}
            <Modal opened={colouring} onClose={() => setColouring(false)} title={t('Colours')}>
                <AppearanceChoices />
            </Modal>
            {maintaining && <MaintenanceForm onClose={() => setMaintaining(false)} />}
        </AppShell>
    );
}
