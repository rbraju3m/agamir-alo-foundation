import { Link } from '@inertiajs/react';
import { Anchor, Group, Stack, Text } from '@mantine/core';

import { formatDigits } from '@/lib/i18n';
import { navigation } from '@/lib/nav';
import { useAuth } from '@/lib/useAuth';

/** Bold words, and addresses such as /members. */
const PIECE = /(\*\*[^*]+\*\*|\/[a-z][a-z/-]*)/;
/** A numbered step or a point. The number may be in Bangla. */
const STEP = /^\s*(?:([0-9০-৯]+)[.)।]|[-*•])\s+(.*)$/;

/**
 * An answer of the AI. It is drawn as text, never as HTML, and only the address of a page that this person may open
 * becomes a link.
 */
export function AnswerText({ text, onLeave }: { text: string; onLeave: () => void }) {
    const { can } = useAuth();
    const pages = new Set([
        '/account',
        '/guide',
        ...navigation
            .flatMap((group) => group.items)
            .filter((item) => !item.ability || can(item.ability))
            .map((item) => item.href),
    ]);
    const say = (line: string) =>
        line.split(PIECE).map((piece, index) => {
            if (piece.startsWith('**') && piece.length > 4) {
                return <strong key={index}>{piece.slice(2, -2)}</strong>;
            }

            return pages.has(piece) ? (
                <Anchor key={index} component={Link} href={piece} inherit onClick={onLeave}>
                    {piece}
                </Anchor>
            ) : (
                piece
            );
        });

    return (
        <Stack gap="xs">
            {text
                .split('\n')
                .filter((line) => line.trim() !== '')
                .map((line, index) => {
                    const step = STEP.exec(line);

                    return step ? (
                        <Group key={index} wrap="nowrap" align="flex-start" gap="xs">
                            <Text fw={700} miw="1.6em">
                                {step[1] ? `${formatDigits(step[1])}.` : '•'}
                            </Text>
                            <Text>{say(step[2] ?? '')}</Text>
                        </Group>
                    ) : (
                        <Text key={index}>{say(line.replace(/^#+\s*/, ''))}</Text>
                    );
                })}
        </Stack>
    );
}
