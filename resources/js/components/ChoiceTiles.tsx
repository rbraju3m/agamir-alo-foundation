import { Input, Select, SimpleGrid, Text } from '@mantine/core';
import { IconCircleCheckFilled, type Icon } from '@tabler/icons-react';
import { useId } from 'react';

import classes from './ChoiceTiles.module.css';

export type Tile = { value: string; label: string; note?: string; icon?: Icon };
type Props = {
    label: string;
    items: Tile[];
    value: string | null;
    onChange: (value: string) => void;
    error?: string;
};

/** More than this is quicker to search than to look through. */
const MOST = 12;

/** Something to choose by tapping a picture. A long list becomes an ordinary one with a search. */
export function ChoiceTiles({ label, items, value, onChange, error }: Props) {
    const name = useId();

    if (items.length > MOST) {
        return (
            <Select
                label={label}
                size="lg"
                searchable
                allowDeselect={false}
                data={items.map((item) => ({ value: item.value, label: item.label }))}
                value={value}
                onChange={(chosen) => chosen !== null && onChange(chosen)}
                error={error}
            />
        );
    }

    return (
        <Input.Wrapper size="md" label={label} labelElement="div" error={error} role="radiogroup" aria-label={label}>
            <SimpleGrid cols={{ base: 2, sm: 3 }} spacing="xs" mt={6}>
                {items.map(({ value: own, label: text, note, icon: Picture }) => (
                    <label key={own} className={classes.tile}>
                        <input
                            type="radio"
                            name={name}
                            value={own}
                            checked={own === value}
                            onChange={() => onChange(own)}
                        />
                        {Picture && <Picture size={30} stroke={1.7} aria-hidden />}
                        <Text span fw={600} lh={1.35}>
                            {text}
                        </Text>
                        {note && (
                            <Text span size="sm" lh={1.35}>
                                {note}
                            </Text>
                        )}
                        <IconCircleCheckFilled size={24} className={classes.tick} aria-hidden />
                    </label>
                ))}
            </SimpleGrid>
        </Input.Wrapper>
    );
}
