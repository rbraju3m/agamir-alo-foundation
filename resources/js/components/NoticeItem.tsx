import { router } from '@inertiajs/react';
import { ThemeIcon, UnstyledButton } from '@mantine/core';

import { formatAgo, t } from '@/lib/i18n';
import { tell } from '@/lib/notices';
import type { Notice } from '@/types';

import classes from './NoticeItem.module.css';

/** What happened, to which record and when. The whole line opens the record. */
export function NoticeItem({ notice, onOpen }: { notice: Notice; onOpen?: () => void }) {
    const { icon: Picture, color, text, lines, people } = tell(notice);

    return (
        <UnstyledButton
            className={classes.item}
            data-unread={!notice.is_read || undefined}
            onClick={() => {
                onOpen?.();
                router.post(`/notifications/${notice.id}/open`);
            }}
        >
            <ThemeIcon component="span" variant="light" color={color} radius="xl" size={40}>
                <Picture size={21} aria-hidden />
            </ThemeIcon>
            <span className={classes.words}>
                <span className={classes.text}>{text}</span>
                {lines.map((line) => (
                    <span key={line} className={classes.line}>
                        {line}
                    </span>
                ))}
                {people.length > 0 && (
                    <span className={classes.people}>
                        {people.map((person, index) => (
                            <span key={index}>{person}</span>
                        ))}
                    </span>
                )}
                <span className={classes.when}>{formatAgo(notice.at)}</span>
            </span>
            {!notice.is_read && <span className={classes.dot} role="img" aria-label={t('Not read yet')} />}
        </UnstyledButton>
    );
}
