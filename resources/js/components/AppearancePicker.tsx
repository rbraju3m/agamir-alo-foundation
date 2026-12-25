import { ActionIcon, ColorSwatch, Popover, SimpleGrid, Text, Tooltip, UnstyledButton } from '@mantine/core';
import { IconPalette } from '@tabler/icons-react';

import { COLORS, MODES, type Appearance } from '@/lib/appearance';
import { t, type Text as Label } from '@/lib/i18n';

import classes from './AppearancePicker.module.css';
import { useAppearance } from './AppearanceProvider';

const colorLabels: Record<Appearance['color'], Label> = {
    green: 'Green',
    teal: 'Teal',
    blue: 'Blue',
    violet: 'Violet',
    orange: 'Orange',
    pink: 'Pink',
};
const modeLabels: Record<Appearance['mode'], Label> = {
    light: 'Light',
    warm: 'Warm paper',
    dark: 'Dark',
    dim: 'Dim',
    auto: 'Like the computer',
};
/** The page and a card on it, for the small pictures. */
const looks: Record<Appearance['mode'], [page: string, card: string]> = {
    light: ['#f6f8f5', '#ffffff'],
    warm: ['#f3ebdb', '#fdf9f0'],
    dark: ['#1b1b1b', '#2e2e2e'],
    dim: ['#232a38', '#384254'],
    auto: ['linear-gradient(90deg, #f6f8f5 50%, #1b1b1b 50%)', 'linear-gradient(90deg, #ffffff 50%, #2e2e2e 50%)'],
};

export function AppearanceChoices() {
    const { appearance, change } = useAppearance();

    return (
        <>
            <Text size="sm" fw={600} mb={4}>
                {t('Main colour')}
            </Text>
            <SimpleGrid cols={3} spacing={4} verticalSpacing={4} mb="sm">
                {COLORS.map((color) => (
                    <UnstyledButton
                        key={color}
                        className={classes.choice}
                        aria-pressed={appearance.color === color}
                        onClick={() => change({ color })}
                    >
                        <ColorSwatch component="span" size={24} color={`var(--mantine-color-${color}-filled)`} />
                        <Text size="xs">{t(colorLabels[color])}</Text>
                    </UnstyledButton>
                ))}
            </SimpleGrid>
            <Text size="sm" fw={600} mb={4}>
                {t('Background')}
            </Text>
            <SimpleGrid cols={3} spacing={4} verticalSpacing={4}>
                {MODES.map((mode) => (
                    <UnstyledButton
                        key={mode}
                        className={classes.choice}
                        aria-pressed={appearance.mode === mode}
                        onClick={() => change({ mode })}
                    >
                        <span className={classes.page} style={{ background: looks[mode][0] }}>
                            <span className={classes.card} style={{ background: looks[mode][1] }} />
                        </span>
                        <Text size="xs" ta="center">
                            {t(modeLabels[mode])}
                        </Text>
                    </UnstyledButton>
                ))}
            </SimpleGrid>
        </>
    );
}

export function AppearanceButton() {
    return (
        <Popover position="bottom-end" width={290} shadow="md" trapFocus>
            <Popover.Target>
                <Tooltip label={t('Colours')}>
                    <ActionIcon variant="subtle" size="lg" aria-label={t('Colours')}>
                        <IconPalette size={20} />
                    </ActionIcon>
                </Tooltip>
            </Popover.Target>
            <Popover.Dropdown>
                <AppearanceChoices />
            </Popover.Dropdown>
        </Popover>
    );
}
