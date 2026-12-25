import { Select } from '@mantine/core';
import { useDebouncedCallback } from '@mantine/hooks';
import { useRef, useState } from 'react';

import { t } from '@/lib/i18n';

type Props<Found> = {
    label: string;
    description?: string;
    value: number | null;
    onChange: (id: number | null) => void;
    /** The whole record, for a form that fills in more from it. */
    onFound?: (found: Found) => void;
    error?: string;
    required?: boolean;
    initial?: Found | null;
    /** An address that answers with JSON, and what to send besides the text. */
    url: string;
    params?: Record<string, string>;
    placeholder: string;
    labelFor: (found: Found) => string;
};

/** Finds a record on the server while someone types. */
export function SearchSelect<Found extends { id: number }>({
    value,
    onChange,
    onFound,
    initial,
    url,
    params = {},
    labelFor,
    ...rest
}: Props<Found>) {
    const [found, setFound] = useState<Found[]>(initial ? [initial] : []);
    const [failed, setFailed] = useState(false);
    const latest = useRef(0);
    const chosen = found.find((item) => item.id === value);

    const load = async (search: string) => {
        const turn = ++latest.current;

        try {
            const query = new URLSearchParams({ search, ...params });
            const response = await fetch(`${url}?${query}`, { headers: { Accept: 'application/json' } });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const items = (await response.json()) as Found[];

            // An answer that comes late must not replace a newer one.
            if (turn === latest.current) {
                setFailed(false);
                setFound((before) => {
                    const keep = before.filter((item) => item.id === value && !items.some(({ id }) => id === item.id));

                    return [...keep, ...items];
                });
            }
        } catch {
            if (turn === latest.current) {
                setFailed(true);
            }
        }
    };
    const loadSoon = useDebouncedCallback((search: string) => void load(search), 250);

    return (
        <Select
            {...rest}
            searchable
            clearable
            nothingFoundMessage={failed ? t('The list could not be loaded. Try again.') : t('Nobody was found.')}
            // The server has already chosen what fits.
            filter={({ options }) => options}
            data={found.map((item) => ({ value: String(item.id), label: labelFor(item) }))}
            value={value === null ? null : String(value)}
            onChange={(id) => {
                const item = found.find((one) => String(one.id) === id);
                onChange(item?.id ?? null);

                if (item) {
                    onFound?.(item);
                }
            }}
            onDropdownOpen={() => void load('')}
            onSearchChange={(search) => {
                if (!chosen || search !== labelFor(chosen)) {
                    loadSoon(search);
                }
            }}
        />
    );
}
