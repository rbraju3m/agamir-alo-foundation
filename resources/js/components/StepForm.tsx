import { Alert, Button, Group, Progress, Stack, Text, Title } from '@mantine/core';
import { useEffect, useRef, useState, type ReactNode } from 'react';

import { formatNumber, t } from '@/lib/i18n';

import { FormModal } from './FormModal';
import classes from './StepForm.module.css';

export type Step = {
    /** Asked in a few words above the fields. */
    question: string;
    /** The names the server uses for what is asked here, or how they begin. An error opens this step. */
    fields: string[];
    /** Why this step is not finished, in words for the person who fills it in. */
    problem?: string | false;
    content: ReactNode;
};
type Props = {
    title: string;
    /** The last one repeats everything before it is saved. */
    steps: Step[];
    errors: Partial<Record<string, string>>;
    busy: boolean;
    /** What the last button says. */
    button: string;
    /** Another way to save, on the last step. */
    extra?: { label: string; onClick: () => void };
    /** To check something that was written before. */
    startAtEnd?: boolean;
    onClose: () => void;
    onSave: () => void;
};

/** A second tap on "Next" must not save what nobody has read yet. */
const TOO_SOON = 600;

/** A form that asks one small thing at a time, for people who read little. */
export function StepForm(props: Props) {
    const { title, steps, errors, busy, button, extra, startAtEnd = false, onClose, onSave } = props;
    const last = steps.length - 1;
    const [at, setAt] = useState(startAtEnd ? last : 0);
    const [asked, setAsked] = useState(false);
    const [seen, setSeen] = useState(errors);
    /** What the server refused on this step. The field says it too, but may be out of sight. */
    const [refused, setRefused] = useState<string>();
    const [moved, setMoved] = useState(false);
    const since = useRef(0);
    const heading = useRef<HTMLHeadingElement>(null);
    const step = steps[at];
    const belongs = (name: string, one: Step) => one.fields.some((field) => name.startsWith(field));
    const elsewhere = Object.entries(errors)
        .filter(([name]) => !steps.some((one) => belongs(name, one)))
        .map(([, message]) => message);

    if (errors !== seen) {
        setSeen(errors);
        const wrong = steps.findIndex((one) => Object.keys(errors).some((name) => belongs(name, one)));
        setRefused(
            Object.entries(errors).find(([name]) => wrong >= 0 && steps[wrong] && belongs(name, steps[wrong]))?.[1],
        );

        if (wrong >= 0) {
            setAt(wrong);
        }
    }

    // Also moves the window back to its top, and a screen reader to the new question.
    useEffect(() => {
        if (since.current > 0) {
            heading.current?.focus();
            heading.current?.scrollIntoView({ block: 'nearest' });
        }
    }, [at]);

    const go = (to: number) => {
        since.current = Date.now();
        setMoved(true);
        setAsked(false);
        setRefused(undefined);
        setAt(to);
    };
    const save = (how: () => void) => {
        const open = steps.findIndex((one) => one.problem);

        if (open >= 0) {
            go(open);
            setAsked(true);
        } else {
            how();
        }
    };
    const notice = (asked && step?.problem) || refused;
    const next = () => {
        if (Date.now() - since.current < TOO_SOON) {
            return;
        }

        if (step?.problem) {
            setAsked(true);
        } else if (at < last) {
            go(at + 1);
        } else {
            save(onSave);
        }
    };

    return (
        <FormModal
            title={title}
            busy={busy}
            button={at < last ? t('Next step') : button}
            onBack={at > 0 ? () => go(at - 1) : undefined}
            onClose={onClose}
            onSubmit={next}
            large
            notice={
                notice && (
                    <Alert color="red" role="alert" mb="xs" p="sm">
                        <Text fw={600}>{notice}</Text>
                    </Alert>
                )
            }
        >
            <div>
                <Group gap="sm" wrap="nowrap">
                    <Progress value={((at + 1) / steps.length) * 100} size="lg" flex={1} aria-hidden />
                    <Text size="sm" c="dimmed">
                        {t('Step :at of :all', { at: formatNumber(at + 1), all: formatNumber(steps.length) })}
                    </Text>
                </Group>
                <Title order={3} size="h3" mt="md" ref={heading} tabIndex={-1} style={{ outline: 'none' }}>
                    {step?.question}
                </Title>
            </div>
            {elsewhere.map((message) => (
                <Alert key={message} color="red">
                    {message}
                </Alert>
            ))}
            <Stack key={at} className={moved ? classes.step : undefined}>
                {step?.content}
            </Stack>
            {extra && at === last && (
                <Button variant="subtle" onClick={() => save(extra.onClick)} disabled={busy}>
                    {extra.label}
                </Button>
            )}
        </FormModal>
    );
}
