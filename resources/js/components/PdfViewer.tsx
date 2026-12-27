import { ActionIcon, Button, Loader, Modal, Text, Tooltip } from '@mantine/core';
import { useElementSize, useMediaQuery } from '@mantine/hooks';
import { IconArrowsMaximize, IconDownload, IconX, IconZoomIn, IconZoomOut } from '@tabler/icons-react';
import type { PDFDocumentProxy } from 'pdfjs-dist';
import { useEffect, useRef, useState } from 'react';

import { formatNumber, t } from '@/lib/i18n';
import { openPdf, type OpenPdf } from '@/lib/pdf';

import classes from './PdfViewer.module.css';

/** Wider than this, a page at its usual size is harder to read, not easier. */
const WIDEST = 980;
const GAP = 16;
const SIZES = [0.5, 0.75, 1, 1.25, 1.5, 2, 3];
/** Phones refuse to draw more points than this at once. */
const MOST_POINTS = 12_000_000;

type Props = { url: string; title: string; fileName: string; onClose: () => void };

/** Shows a PDF over the whole screen, to read, enlarge and download. Show it only while it is needed. */
export function PdfViewer({ url, title, fileName, onClose }: Props) {
    const [pdf, setPdf] = useState<OpenPdf | null>(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);
    const [size, setSize] = useState(1);
    const [page, setPage] = useState(1);
    const { ref, width: room } = useElementSize();
    const isPhone = useMediaQuery('(max-width: 48em)');
    const width = Math.floor(Math.min(room, WIDEST) * size);
    const count = pdf?.document.numPages ?? 0;

    useEffect(() => {
        const stop = new AbortController();
        let opened: OpenPdf | null = null;
        openPdf(url, stop.signal).then(
            (result) => {
                if (stop.signal.aborted) {
                    result.close();
                } else {
                    opened = result;
                    setPdf(result);
                }
            },
            () => !stop.signal.aborted && setFailed(true),
        );

        return () => {
            stop.abort();
            opened?.close();
        };
    }, [url, attempt]);

    const save = () => {
        if (!pdf) {
            return;
        }

        const address = URL.createObjectURL(pdf.file);
        const link = document.createElement('a');
        link.href = address;
        link.download = fileName;
        document.body.append(link);
        link.click();
        link.remove();
        // Some phones start reading the file only after a moment.
        window.setTimeout(() => URL.revokeObjectURL(address), 60_000);
    };
    const resize = (step: number) => setSize(SIZES[SIZES.indexOf(size) + step] ?? size);
    const tools = (
        <div className={classes.tools}>
            <Tool label={t('Make smaller')} disabled={!pdf || size === SIZES[0]} onClick={() => resize(-1)}>
                <IconZoomOut size={22} />
            </Tool>
            <Text size="sm" w={48} ta="center" aria-live="polite" visibleFrom="xs">
                {formatNumber(size * 100)}%
            </Text>
            <Tool label={t('Make larger')} disabled={!pdf || size === SIZES.at(-1)} onClick={() => resize(1)}>
                <IconZoomIn size={22} />
            </Tool>
            <Tool label={t('Fit to the screen')} disabled={!pdf || size === 1} onClick={() => setSize(1)}>
                <IconArrowsMaximize size={20} />
            </Tool>
            <Button
                className={classes.save}
                leftSection={<IconDownload size={20} aria-hidden />}
                disabled={!pdf}
                onClick={save}
            >
                {t('Download')}
            </Button>
        </div>
    );

    return (
        <Modal
            opened
            onClose={onClose}
            fullScreen
            withCloseButton={false}
            padding={0}
            aria-label={title}
            classNames={{ body: classes.window }}
        >
            <div className={classes.bar}>
                <div className={classes.title}>
                    <Text fw={700} truncate>
                        {title}
                    </Text>
                    {count > 0 && (
                        <Text size="sm" c="dimmed">
                            {t('Page :page of :count', { page: formatNumber(page), count: formatNumber(count) })}
                        </Text>
                    )}
                </div>
                {!isPhone && tools}
                <Tool label={t('Close')} onClick={onClose}>
                    <IconX size={22} />
                </Tool>
            </div>
            {pdf ? (
                <div
                    className={classes.pages}
                    // A page that is scrolled to with the keyboard as well.
                    tabIndex={0}
                    role="region"
                    aria-label={title}
                    onScroll={({ currentTarget: at }) =>
                        setPage(
                            Math.min(
                                count,
                                1 + Math.floor((at.scrollTop + at.clientHeight / 3) / (width * pdf.ratio + GAP)),
                            ),
                        )
                    }
                >
                    <div ref={ref}>
                        {width > 0 &&
                            Array.from({ length: count }, (_, index) => (
                                <Page
                                    key={index}
                                    document={pdf.document}
                                    number={index + 1}
                                    width={width}
                                    height={Math.round(width * pdf.ratio)}
                                />
                            ))}
                    </div>
                </div>
            ) : (
                <div className={classes.middle} role="status">
                    {failed ? (
                        <>
                            <Text>{t('The PDF could not be made. Try again.')}</Text>
                            <Button
                                onClick={() => {
                                    setFailed(false);
                                    setAttempt(attempt + 1);
                                }}
                            >
                                {t('Try again')}
                            </Button>
                        </>
                    ) : (
                        <>
                            <Loader size="lg" />
                            <Text>{t('Making the PDF')}</Text>
                        </>
                    )}
                </div>
            )}
            {isPhone && tools}
        </Modal>
    );
}

type ToolProps = { label: string; disabled?: boolean; onClick: () => void; children: React.ReactNode };

function Tool({ label, disabled, onClick, children }: ToolProps) {
    return (
        <Tooltip label={label}>
            <ActionIcon
                variant="default"
                size={48}
                radius="md"
                aria-label={label}
                disabled={disabled}
                onClick={onClick}
            >
                {children}
            </ActionIcon>
        </Tooltip>
    );
}

type PageProps = { document: PDFDocumentProxy; number: number; width: number; height: number };

/** One sheet. It is drawn only when it comes near the screen, so a long report opens as fast as a short one. */
function Page({ document, number, width, height }: PageProps) {
    const sheet = useRef<HTMLDivElement>(null);
    const [isNear, setNear] = useState(false);

    useEffect(() => {
        const watcher = new IntersectionObserver(([entry]) => setNear(entry?.isIntersecting ?? false), {
            rootMargin: '800px 0px',
        });

        if (sheet.current) {
            watcher.observe(sheet.current);
        }

        return () => watcher.disconnect();
    }, []);

    useEffect(() => {
        const place = sheet.current;

        if (!isNear || !place) {
            return;
        }

        let drawing: { cancel: () => void } | null = null;
        let isOver = false;
        void document.getPage(number).then((page) => {
            if (isOver) {
                return;
            }

            const sharp = Math.min(window.devicePixelRatio || 1, Math.sqrt(MOST_POINTS / (width * height)));
            const viewport = page.getViewport({ scale: (width * sharp) / page.getViewport({ scale: 1 }).width });
            // A new sheet takes the place of the old one when it is ready, so nothing flickers.
            const canvas = window.document.createElement('canvas');
            canvas.width = Math.floor(viewport.width);
            canvas.height = Math.floor(viewport.height);
            const context = canvas.getContext('2d');

            if (!context) {
                return;
            }

            const task = page.render({ canvasContext: context, viewport });
            drawing = task;
            task.promise.then(
                () => !isOver && place.replaceChildren(canvas),
                // It was stopped, because the size changed or the page went away.
                () => undefined,
            );
        });

        return () => {
            isOver = true;
            drawing?.cancel();
        };
    }, [document, number, width, height, isNear]);

    return (
        <div
            ref={sheet}
            className={classes.page}
            style={{ width, height }}
            role="img"
            aria-label={t('Page :page', { page: formatNumber(number) })}
        />
    );
}
