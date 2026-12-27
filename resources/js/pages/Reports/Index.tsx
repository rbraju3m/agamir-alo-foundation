import { Link } from '@inertiajs/react';
import { Paper, SimpleGrid, Text, ThemeIcon } from '@mantine/core';
import { IconChevronRight } from '@tabler/icons-react';

import { PageHeader } from '@/components/PageHeader';
import { t } from '@/lib/i18n';
import { groupTitles } from '@/lib/labels';
import { lookOf } from '@/lib/reports';

import classes from './Index.module.css';

type Props = { group: keyof typeof groupTitles; reports: { name: string; title: string }[] };

/** The reports of one group, each with a picture and what it answers. */
export default function Reports({ group, reports }: Props) {
    return (
        <>
            <PageHeader title={t(groupTitles[group])} section={t('Reports')} />
            <Text fz="lg" mb="md">
                {t('What do you want to know?')}
            </Text>
            <SimpleGrid cols={{ base: 1, sm: 2, xl: 3 }} spacing="sm">
                {reports.map(({ name, title }) => {
                    const { icon: Picture, color, text } = lookOf(group, name);

                    return (
                        <Paper
                            key={name}
                            component={Link}
                            href={`/reports/${group}/${name}`}
                            className={`lift ${classes.report}`}
                        >
                            <ThemeIcon size={52} radius="xl" color={color} aria-hidden>
                                <Picture size={28} stroke={1.8} />
                            </ThemeIcon>
                            <div className={classes.words}>
                                <Text fw={650} lh={1.4}>
                                    {title}
                                </Text>
                                {text && (
                                    <Text size="sm" c="dimmed" lh={1.45}>
                                        {t(text)}
                                    </Text>
                                )}
                            </div>
                            <IconChevronRight size={20} aria-hidden />
                        </Paper>
                    );
                })}
            </SimpleGrid>
        </>
    );
}
