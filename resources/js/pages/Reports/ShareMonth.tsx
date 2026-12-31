import { router } from '@inertiajs/react';
import { Button, Center, Loader, Modal, Select, Stack, Switch, Text } from '@mantine/core';
import { IconDownload, IconShare } from '@tabler/icons-react';
import { useEffect, useState } from 'react';

import { formatMonth, t, today } from '@/lib/i18n';
import { monthPicture, monthText, type MonthInShort } from '@/lib/monthPicture';
import { canSend, send } from '@/lib/picture';
import { useFoundation } from '@/lib/useFoundation';

type Props = {
    /** Those in the report, the oldest first. */
    months: string[];
    /** Null until it has been asked for. */
    found: MonthInShort | null;
    onClose: () => void;
};

/** Makes a picture of one month for a group of members. The person sees it before it goes anywhere. */
export function ShareMonth({ months, found, onClose }: Props) {
    const { name, logo } = useFoundation();
    // A month that is over says more than one that has just begun.
    const [month, setMonth] = useState(
        months.findLast((one) => one.slice(0, 7) < today().slice(0, 7)) ?? months.at(-1) ?? null,
    );
    const [cash, setCash] = useState(true);
    const [fees, setFees] = useState(true);
    const [picture, setPicture] = useState<{ file: File; url: string } | null>(null);
    const [failed, setFailed] = useState(false);
    // While another month is on its way, the one before must not be sent by mistake.
    const data = found?.month === month ? found : null;

    useEffect(() => {
        if (month) {
            router.reload({ only: ['shared_month'], data: { share: month }, preserveUrl: true });
        }
    }, [month]);

    useEffect(() => {
        if (!data) {
            return;
        }

        let url: string | null = null;
        let isHere = true;
        monthPicture(data, { cash, fees }, name, logo)
            .then((file) => {
                if (isHere) {
                    url = URL.createObjectURL(file);
                    setPicture({ file, url });
                }
            })
            .catch((error: unknown) => {
                console.error(error);

                if (isHere) {
                    setFailed(true);
                }
            });

        return () => {
            isHere = false;
            setPicture(null);
            setFailed(false);
            if (url) {
                URL.revokeObjectURL(url);
            }
        };
    }, [data, cash, fees, name, logo]);

    const text = data ? monthText(data, { cash, fees }, name) : '';
    const sends = picture !== null && canSend(picture.file);

    return (
        <Modal opened onClose={onClose} title={t('Share a month')} size="md">
            <Stack>
                <Select
                    label={t('Month')}
                    allowDeselect={false}
                    data={months.toReversed().map((one) => ({ value: one, label: formatMonth(one) }))}
                    value={month}
                    onChange={setMonth}
                />
                <Switch
                    label={t('Show the cash at month end')}
                    checked={cash}
                    onChange={(event) => setCash(event.currentTarget.checked)}
                />
                {data?.fees !== null && (
                    <Switch
                        label={t('Show how many have paid the fee')}
                        checked={fees}
                        onChange={(event) => setFees(event.currentTarget.checked)}
                    />
                )}
                {failed ? (
                    <Text c="red">{t('The picture could not be made. Try another browser.')}</Text>
                ) : picture ? (
                    <img
                        src={picture.url}
                        alt={text}
                        style={{
                            width: '100%',
                            border: '1px solid var(--mantine-color-default-border)',
                            borderRadius: 'var(--mantine-radius-md)',
                        }}
                    />
                ) : (
                    <Center h={320}>
                        <Loader />
                    </Center>
                )}
                <Text size="sm" c="dimmed">
                    {t('Nobody is named in it. Look at it before you send it.')}
                </Text>
                {sends && (
                    <Button
                        size="lg"
                        leftSection={<IconShare size={22} aria-hidden />}
                        onClick={() => send(picture.file, text)}
                    >
                        {t('Send the picture')}
                    </Button>
                )}
                {picture && (
                    <Button
                        component="a"
                        href={picture.url}
                        download={picture.file.name}
                        size="lg"
                        variant={sends ? 'default' : 'filled'}
                        leftSection={<IconDownload size={22} aria-hidden />}
                    >
                        {t('Save the picture')}
                    </Button>
                )}
            </Stack>
        </Modal>
    );
}
