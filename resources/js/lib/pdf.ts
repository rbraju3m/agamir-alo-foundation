import type { PDFDocumentProxy } from 'pdfjs-dist';

export type OpenPdf = { document: PDFDocumentProxy; file: Blob; ratio: number; close: () => void };

/**
 * Gets a PDF of the application and opens it. The reader is large, so it is loaded only now. The browser's own reader
 * is not used, because phones cannot show a PDF inside a page.
 */
export async function openPdf(url: string, signal: AbortSignal): Promise<OpenPdf> {
    const [{ getDocument, PDFWorker }, { default: Work }, answer] = await Promise.all([
        // The "legacy" build also works in browsers of a few years ago.
        import('pdfjs-dist/legacy/build/pdf.mjs'),
        import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?worker'),
        fetch(url, { signal, headers: { Accept: 'application/pdf' } }),
    ]);

    // Someone who was signed out in the meantime gets the sign-in page.
    if (!answer.ok || !answer.headers.get('Content-Type')?.startsWith('application/pdf')) {
        throw new Error(`No PDF: ${answer.status}`);
    }

    const file = await answer.blob();
    const data = await file.arrayBuffer();
    signal.throwIfAborted();
    const port = new Work();
    const task = getDocument({ data, worker: PDFWorker.fromPort({ port }) as InstanceType<typeof PDFWorker> });
    const close = () => void task.destroy().finally(() => port.terminate());

    try {
        const document = await task.promise;
        const { width, height } = (await document.getPage(1)).getViewport({ scale: 1 });
        signal.throwIfAborted();

        return { document, file, ratio: height / width, close };
    } catch (problem) {
        close();
        throw problem;
    }
}
