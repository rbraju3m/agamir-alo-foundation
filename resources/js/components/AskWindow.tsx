import { Link, useHttp } from '@inertiajs/react';
import { Alert, Button, Drawer, Group, Loader, Paper, Stack, Text, Textarea, ThemeIcon } from '@mantine/core';
import { useMediaQuery } from '@mantine/hooks';
import { IconAlertTriangle, IconBook2, IconSend, IconSparkles } from '@tabler/icons-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

import { t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { Ability } from '@/types';

import { AnswerText } from './AnswerText';
import classes from './AskWindow.module.css';

type Turn = { role: 'user' | 'assistant'; content: string; topic?: string | null };
type Answer = { answer: string; topic: string | null };

/** As AskAiController allows. */
const LONGEST = 500;
const REMEMBERED = 4;

const examples: { text: string; ability?: Ability }[] = [
    { text: t('How do I take a fee?'), ability: 'fees.collect' },
    { text: t('How do I print a receipt?'), ability: 'transactions.view' },
    { text: t('How do I add a member?'), ability: 'members.create' },
    { text: t('How do I see who owes fees?'), ability: 'fees.view' },
    { text: t('How do I change my password?') },
];

/** A conversation about how things are done. It is kept only here, until the page is loaded again or someone signs out. */
export default function AskWindow({ opened, onClose }: { opened: boolean; onClose: () => void }) {
    const { can } = useAuth();
    const isPhone = useMediaQuery('(max-width: 48em)', false, { getInitialValueInEffect: false });
    const [turns, setTurns] = useState<Turn[]>([]);
    const [typed, setTyped] = useState('');
    const [error, setError] = useState<string | null>(null);
    const http = useHttp<{ question: string; history: Turn[] }, Answer>({ question: '', history: [] });
    const end = useRef<HTMLDivElement>(null);

    useEffect(() => {
        end.current?.scrollIntoView({ block: 'end' });
    }, [turns, http.processing, error]);

    const ask = (text: string) => {
        const question = text.trim();

        if (question === '' || http.processing) {
            return;
        }

        setError(null);
        setTyped('');
        setTurns([...turns, { role: 'user', content: question }]);
        http.transform(() => ({
            question,
            history: turns.slice(-REMEMBERED).map(({ role, content }) => ({ role, content })),
        }));

        // The question goes back into its field, so that nobody has to write it again.
        const failed = (message: string) => {
            setError(message);
            setTurns(turns);
            setTyped(question);
        };
        http.post('/ask', {
            onSuccess: ({ answer, topic }) =>
                setTurns([
                    ...turns,
                    { role: 'user', content: question },
                    { role: 'assistant', content: answer, topic },
                ]),
            onError: (errors) => failed(errors.question ?? t('No answer came. Wait a little and try again.')),
            onHttpException: () => failed(t('No answer came. Wait a little and try again.')),
            onNetworkError: () => failed(t('No answer came. Wait a little and try again.')),
        }).catch(() => undefined); // Said above.
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        ask(typed);
    };
    const startAgain = () => {
        setTurns([]);
        setError(null);
    };

    return (
        <Drawer
            opened={opened}
            onClose={onClose}
            position="right"
            size={isPhone ? '100%' : 520}
            title={t('Ask AI')}
            styles={{ title: { fontWeight: 650, fontSize: '1.15rem' } }}
            classNames={{ content: classes.content, body: classes.body }}
        >
            <Stack className={classes.talk} gap="md">
                {turns.length === 0 && (
                    <>
                        <Group wrap="nowrap" align="flex-start">
                            <ThemeIcon size={52} radius="xl" variant="light" aria-hidden>
                                <IconSparkles size={28} />
                            </ThemeIcon>
                            <div>
                                <Text fz="lg" fw={650}>
                                    {t('Ask how something is done')}
                                </Text>
                                <Text>{t('It knows the user guide. It cannot see your members or accounts.')}</Text>
                            </div>
                        </Group>
                        <Alert color="yellow" icon={<IconAlertTriangle aria-hidden />}>
                            {t(
                                'Do not write a name, phone number or amount. Your question goes to an AI outside this system.',
                            )}
                        </Alert>
                        <Stack gap="xs">
                            {examples
                                .filter(({ ability }) => !ability || can(ability))
                                .slice(0, 4)
                                .map(({ text }) => (
                                    <Button
                                        key={text}
                                        variant="default"
                                        size="md"
                                        justify="flex-start"
                                        disabled={http.processing}
                                        onClick={() => ask(text)}
                                    >
                                        {text}
                                    </Button>
                                ))}
                        </Stack>
                    </>
                )}
                <Stack gap="md" role="log" aria-live="polite">
                    {turns.map((turn, index) =>
                        turn.role === 'user' ? (
                            <Paper key={index} className={classes.question} px="md" py="xs">
                                {turn.content}
                            </Paper>
                        ) : (
                            <div key={index}>
                                <AnswerText text={turn.content} onLeave={onClose} />
                                {turn.topic && (
                                    <Button
                                        component={Link}
                                        href={`/guide/${turn.topic}`}
                                        variant="light"
                                        mt="sm"
                                        leftSection={<IconBook2 size={20} aria-hidden />}
                                        onClick={onClose}
                                    >
                                        {t('See it with pictures')}
                                    </Button>
                                )}
                            </div>
                        ),
                    )}
                    {http.processing && (
                        <Group gap="sm">
                            <Loader size="sm" aria-hidden />
                            <Text>{t('The answer is on its way…')}</Text>
                        </Group>
                    )}
                </Stack>
                {error && (
                    <Alert color="red" icon={<IconAlertTriangle aria-hidden />} role="alert">
                        {error}
                    </Alert>
                )}
                <div ref={end} />
            </Stack>
            <form onSubmit={submit} className={classes.form}>
                <Textarea
                    aria-label={t('Your question')}
                    placeholder={t('Write your question')}
                    size="md"
                    autosize
                    minRows={2}
                    maxRows={5}
                    maxLength={LONGEST}
                    data-autofocus={!isPhone || undefined}
                    value={typed}
                    onChange={(event) => setTyped(event.currentTarget.value)}
                    onKeyDown={(event) => {
                        // Not while a Bangla keyboard is still putting a word together.
                        if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
                            submit(event);
                        }
                    }}
                />
                <Group mt="sm" gap="sm" grow>
                    {turns.length > 0 && (
                        <Button size="md" variant="default" px="xs" disabled={http.processing} onClick={startAgain}>
                            {t('Start again')}
                        </Button>
                    )}
                    <Button
                        type="submit"
                        size="md"
                        px="xs"
                        leftSection={<IconSend size={20} aria-hidden />}
                        disabled={typed.trim() === '' || http.processing}
                    >
                        {t('Ask')}
                    </Button>
                </Group>
                <Text size="xs" c="dimmed" ta="center" mt="xs">
                    {t('AI can be wrong. When in doubt, look in the user guide.')}
                </Text>
            </form>
        </Drawer>
    );
}
