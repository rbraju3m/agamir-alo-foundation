import { Link, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    Group,
    Image,
    Paper,
    SimpleGrid,
    Stack,
    Text,
    TextInput,
    ThemeIcon,
    Title,
    UnstyledButton,
} from '@mantine/core';
import { IconArrowLeft, IconArrowRight, IconBulb, IconExternalLink, IconList, IconSearch } from '@tabler/icons-react';
import { useState } from 'react';

import { EmptyState } from '@/components/EmptyState';
import { PageHeader } from '@/components/PageHeader';
import { formatNumber, locale, t, type Text as TextKey } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { Ability } from '@/types';

import { groups, topics, type Group as GroupName, type Part, type Topic, type Words } from './content';
import classes from './Guide.module.css';
import sizes from './pictures.json';

/** By language and name. The names of the built files change with the pictures, so nobody sees an old one. */
const files = import.meta.glob<string>('./pictures/*/*.webp', { eager: true, query: '?url', import: 'default' });

/** The names of buttons, which are written as {Take fees} in the text. */
const BUTTON = /\{([^}]+)\}/;

const plain = (words: Words) => words[locale].replace(new RegExp(BUTTON, 'g'), (_, key: TextKey) => t(key));

/** A sentence of the guide, with the names of buttons in bold as they stand on the screen. */
const say = (words: Words) =>
    words[locale].split(BUTTON).map((piece, index) =>
        index % 2 === 1 ? (
            <Text key={index} span inherit fw={700} className={classes.button}>
                {t(piece as TextKey)}
            </Text>
        ) : (
            piece
        ),
    );

/** The user guide: all topics that belong to someone's work, or one of them at /guide/take-fee. */
export default function GuideIndex() {
    const { can } = useAuth();
    const id = usePage().url.split(/[?#]/)[0]?.split('/')[2];
    const mayRead = (one: { abilities?: Ability[] }) => !one.abilities || one.abilities.some(can);
    const readable = topics
        .filter(mayRead)
        .map((topic) => ({ ...topic, parts: topic.parts.filter(mayRead) }))
        .filter((topic) => topic.parts.length > 0);
    const at = readable.findIndex((topic) => topic.id === id);
    const topic = readable[at];

    return topic ? (
        <TopicPage topic={topic} previous={readable[at - 1]} next={readable[at + 1]} />
    ) : (
        <Contents topics={readable} />
    );
}

function Contents({ topics }: { topics: Topic[] }) {
    const [search, setSearch] = useState('');
    const words = search.toLocaleLowerCase().split(/\s+/).filter(Boolean);
    const found = topics.filter((topic) => {
        const text = [
            topic.title,
            topic.intro,
            ...topic.parts.flatMap((part) => [part.title, ...part.steps]),
            ...(topic.notes ?? []),
        ]
            .map((one) => (one ? plain(one) : ''))
            .join(' ')
            .toLocaleLowerCase();

        return words.every((word) => text.includes(word));
    });

    return (
        <>
            <PageHeader title={t('User guide')} />
            <Stack gap="xl">
                <TextInput
                    size="lg"
                    maw={520}
                    aria-label={t('Search')}
                    placeholder={t('What do you want to learn?')}
                    leftSection={<IconSearch size={22} aria-hidden />}
                    value={search}
                    onChange={(event) => setSearch(event.currentTarget.value)}
                />
                {found.length === 0 && <EmptyState text={t('Nothing was found.')} />}
                {(Object.keys(groups) as GroupName[]).map((group) => {
                    const inside = found.filter((topic) => topic.group === group);

                    return (
                        inside.length > 0 && (
                            <section key={group}>
                                <Title order={2} size="h3" mb="sm">
                                    {groups[group][locale]}
                                </Title>
                                <SimpleGrid cols={{ base: 1, xs: 2, lg: 3 }} spacing="sm">
                                    {inside.map((topic) => (
                                        <Paper
                                            key={topic.id}
                                            component={Link}
                                            href={`/guide/${topic.id}`}
                                            className="lift"
                                            p="md"
                                            c="inherit"
                                        >
                                            <Group wrap="nowrap">
                                                <ThemeIcon size={52} radius="xl" variant="light">
                                                    <topic.icon size={28} stroke={1.7} aria-hidden />
                                                </ThemeIcon>
                                                <Text fz="lg" fw={600} lh={1.4}>
                                                    {topic.title[locale]}
                                                </Text>
                                            </Group>
                                        </Paper>
                                    ))}
                                </SimpleGrid>
                            </section>
                        )
                    );
                })}
            </Stack>
        </>
    );
}

function TopicPage({ topic, previous, next }: { topic: Topic; previous?: Topic; next?: Topic }) {
    return (
        <>
            <PageHeader title={topic.title[locale]} section={t('User guide')}>
                <Button component={Link} href="/guide" variant="default" leftSection={<IconList size={20} />}>
                    {t('All topics')}
                </Button>
                {topic.href && (
                    <Button component={Link} href={topic.href} rightSection={<IconExternalLink size={20} />}>
                        {t('Open this page')}
                    </Button>
                )}
            </PageHeader>
            <Stack gap="md" component="article" maw={960}>
                <Text fz="lg">{say(topic.intro)}</Text>
                {topic.parts.map((part, index) => (
                    <PartCard key={index} part={part} name={part.title ?? topic.title} />
                ))}
                {topic.notes?.map((note) => (
                    <Alert key={note.en} color="yellow" icon={<IconBulb aria-hidden />}>
                        <Text>{say(note)}</Text>
                    </Alert>
                ))}
                <SimpleGrid cols={{ base: 1, xs: 2 }} className="no-print">
                    {previous ? <Neighbour topic={previous} /> : <span />}
                    {next && <Neighbour topic={next} isNext />}
                </SimpleGrid>
            </Stack>
        </>
    );
}

function PartCard({ part, name }: { part: Part; name: Words }) {
    const [width, height] = part.picture ? (sizes[part.picture][locale] as [number, number]) : [0, 0];
    // A picture of a computer cannot be read on a phone, and there its steps do not help either.
    const isWide = width > 700;

    return (
        <Paper p={{ base: 'md', sm: 'lg' }} component="section" visibleFrom={isWide ? 'sm' : undefined}>
            {part.title && (
                <Title order={2} size="h3" mb="md">
                    {part.title[locale]}
                </Title>
            )}
            <div className={isWide ? undefined : classes.part}>
                {part.picture && (
                    <Image
                        src={files[`./pictures/${locale}/${part.picture}.webp`]}
                        alt={plain(name)}
                        // The size keeps the place free, so that the page does not jump while it loads.
                        width={width}
                        height={height}
                        loading="lazy"
                        radius="md"
                        mb={isWide ? 'lg' : undefined}
                        className={isWide ? classes.wide : classes.picture}
                    />
                )}
                <Stack component="ol" gap="lg" m={0} p={0} className={classes.steps}>
                    {part.steps.map((step, index) => (
                        <Group key={step.en} component="li" wrap="nowrap" align="flex-start">
                            <ThemeIcon size={34} radius="xl" color="orange.9" fz="lg" fw={700}>
                                {formatNumber(index + 1)}
                            </ThemeIcon>
                            <Text fz="lg">{say(step)}</Text>
                        </Group>
                    ))}
                </Stack>
            </div>
        </Paper>
    );
}

function Neighbour({ topic, isNext = false }: { topic: Topic; isNext?: boolean }) {
    return (
        <UnstyledButton component={Link} href={`/guide/${topic.id}`} className={`${classes.neighbour} lift`}>
            <Group wrap="nowrap" justify={isNext ? 'flex-end' : undefined}>
                {!isNext && <IconArrowLeft size={24} aria-hidden />}
                <div>
                    <Text size="sm" c="dimmed" ta={isNext ? 'right' : undefined}>
                        {isNext ? t('Next topic') : t('Topic before')}
                    </Text>
                    <Text fw={600} ta={isNext ? 'right' : undefined}>
                        {topic.title[locale]}
                    </Text>
                </div>
                {isNext && <IconArrowRight size={24} aria-hidden />}
            </Group>
        </UnstyledButton>
    );
}
