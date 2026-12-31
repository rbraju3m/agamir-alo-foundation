import { Button, type ButtonProps } from '@mantine/core';
import { IconBrandWhatsapp, IconPhoto } from '@tabler/icons-react';
import { useEffect, useState } from 'react';

import { t } from '@/lib/i18n';
import { canSend, send } from '@/lib/picture';
import { receiptPicture, receiptText, whatsappLink, type Received } from '@/lib/receipt';
import { useFoundation } from '@/lib/useFoundation';

/** Opens WhatsApp with a thank-you and the receipt in words. Nothing is sent before the person sends it there. */
export function WhatsAppButton({ entries, ...button }: { entries: Received[] } & ButtonProps) {
    const { name } = useFoundation();

    return (
        <Button
            component="a"
            href={whatsappLink(receiptText(entries, name), entries[0]?.mobile ?? null)}
            target="_blank"
            rel="noreferrer"
            leftSection={<IconBrandWhatsapp size={22} aria-hidden />}
            {...button}
        >
            {t('Send on WhatsApp')}
        </Button>
    );
}

/** Hands the receipt as a picture to an app of the phone. Not shown where the browser cannot do that. */
export function SendPictureButton({ entry, inWords }: { entry: Received; inWords: string }) {
    const { name, logo } = useFoundation();
    const [picture, setPicture] = useState<File | null>(null);

    // Made beforehand, because a browser lets a page share only at the moment of the tap.
    useEffect(() => {
        let isHere = true;

        if (typeof navigator.canShare === 'function') {
            receiptPicture(entry, inWords, name, logo)
                .then((file) => isHere && canSend(file) && setPicture(file))
                .catch(console.error);
        }

        return () => {
            isHere = false;
        };
    }, [entry, inWords, name, logo]);

    return (
        picture && (
            <Button
                variant="default"
                leftSection={<IconPhoto size={20} aria-hidden />}
                onClick={() => send(picture, receiptText([entry], name))}
            >
                {t('Send as a picture')}
            </Button>
        )
    );
}
