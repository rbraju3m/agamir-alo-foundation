import { Button, Group, Modal, Stack, Text, type ModalProps } from '@mantine/core';
import { useMediaQuery } from '@mantine/hooks';
import { useRef, useState, type ReactNode, type SyntheticEvent } from 'react';

import { t } from '@/lib/i18n';

import classes from './FormModal.module.css';

type Props = {
    title: string;
    onClose: () => void;
    onSubmit: () => void;
    busy: boolean;
    button?: string;
    size?: ModalProps['size'];
    /** Another way to save, shown beside the main button. */
    extra?: ReactNode;
    /** Keeps the button from being pressed, such as before a file is chosen. */
    disabled?: boolean;
    children: ReactNode;
};

/** What changes a value without typing: an item of a list, a day or a month. */
const PICKED = '[role="option"], [class*="-day"], [class*="ListControl"], input[type="checkbox"], input[type="radio"]';

/**
 * Every form of the application opens in this window. Show it only while it is needed, so it starts empty each time.
 * It asks before closing once something was changed.
 */
export function FormModal(props: Props) {
    const { title, onClose, onSubmit, busy, button = t('Save'), size = 'lg', extra, disabled, children } = props;
    const isPhone = useMediaQuery('(max-width: 36em)');
    const changed = useRef(false);
    const [leaving, setLeaving] = useState(false);
    const note = () => {
        changed.current = true;
    };
    const close = () => (changed.current ? setLeaving(true) : onClose());

    return (
        <Modal opened onClose={close} title={title} size={size} fullScreen={isPhone}>
            <form
                onInput={note}
                onClick={(event: SyntheticEvent) => {
                    if (event.target instanceof Element && event.target.closest(PICKED)) {
                        note();
                    }
                }}
                onSubmit={(event) => {
                    event.preventDefault();
                    // A form in a window above this one is not this form.
                    event.stopPropagation();
                    onSubmit();
                }}
            >
                <Stack>
                    {children}
                    <Group justify="flex-end" className={classes.buttons}>
                        <Button variant="default" onClick={close}>
                            {t('Cancel')}
                        </Button>
                        {extra}
                        <Button type="submit" loading={busy} disabled={disabled}>
                            {button}
                        </Button>
                    </Group>
                </Stack>
            </form>
            <Modal
                opened={leaving}
                onClose={() => setLeaving(false)}
                title={t('Leave without saving?')}
                size="sm"
                // The key that asked the question would close it again.
                closeOnEscape={false}
            >
                <Text>{t('What you wrote here will be lost.')}</Text>
                <Group justify="flex-end" mt="md">
                    <Button variant="default" onClick={() => setLeaving(false)}>
                        {t('Keep writing')}
                    </Button>
                    <Button color="red" onClick={onClose}>
                        {t('Leave')}
                    </Button>
                </Group>
            </Modal>
        </Modal>
    );
}
