const WIDTH = 1080;
const EDGE = 80;
const INK = '#222';

type Style = {
    size: number;
    weight?: 400 | 700;
    colour?: string;
    /** Where the words begin, or end when they stand on the right. */
    x?: number;
    align?: 'left' | 'center' | 'right';
};

/** What a picture is drawn with. Everything stands below something else, so each part gives the place below itself. */
export type Pen = {
    /** The main colour that the person has chosen for the application. */
    colour: string;
    left: number;
    right: number;
    /** Writes in as many lines as it takes. */
    write: (text: string, y: number, style: Style) => number;
    box: (x: number, y: number, width: number, height: number, colour: string) => void;
    line: (y: number) => void;
};

type Picture = {
    /** The name of the foundation, which stands under its logo. */
    from: string;
    logo: string;
    fileName: string;
    /** Draws from this place down, and gives the place where it ends. */
    draw: (pen: Pen, y: number) => number;
};

/**
 * A picture to pass on, with the logo and name of the foundation above. It is made in the browser, so that it is sent
 * nowhere before someone chooses to. Always like paper, also for someone who works with a dark screen.
 */
export async function drawPicture({ from, logo, fileName, draw }: Picture): Promise<File> {
    const body = getComputedStyle(document.body);
    const colour = body.getPropertyValue('--mantine-primary-color-filled').trim();
    const image = new Image();
    image.src = logo;
    // A canvas does not wait for a font by itself. One letter of each language is enough to ask for its file.
    await Promise.all([
        image.decode(),
        ...[400, 700].map((weight) => document.fonts.load(`${weight} 40px ${body.fontFamily}`, 'অA৳')),
    ]);

    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d');

    if (!context) {
        throw new Error('This browser cannot draw a picture.');
    }

    const pen: Pen = {
        colour,
        left: EDGE,
        right: WIDTH - EDGE,
        write: (text, y, { size, weight = 400, colour: ink = INK, align = 'left', x }) => {
            const at = x ?? { left: EDGE, center: WIDTH / 2, right: WIDTH - EDGE }[align];
            const room = { left: WIDTH - EDGE - at, center: WIDTH - 2 * EDGE, right: at - EDGE }[align];
            context.font = `${weight} ${size}px ${body.fontFamily}`;
            context.textAlign = align;
            context.fillStyle = ink;
            const lines: string[] = [];

            for (const word of text.split(/\s+/)) {
                const longer = [lines.at(-1), word].filter(Boolean).join(' ');

                if (lines.length > 0 && context.measureText(longer).width <= room) {
                    lines[lines.length - 1] = longer;
                } else {
                    lines.push(word);
                }
            }
            lines.forEach((line, index) => context.fillText(line, at, y + index * size * 1.5));

            return y + lines.length * size * 1.5;
        },
        box: (x, y, width, height, fill) => {
            context.fillStyle = fill;
            context.fillRect(x, y, width, height);
        },
        line: (y) => pen.box(EDGE, y, WIDTH - 2 * EDGE, 2, '#ddd'),
    };
    const all = () => {
        pen.box(0, 0, WIDTH, canvas.height, '#fff');
        pen.box(0, 0, WIDTH, 24, colour);
        context.textBaseline = 'top';
        const scale = 200 / Math.max(image.naturalWidth, image.naturalHeight);
        const [width, height] = [image.naturalWidth * scale, image.naturalHeight * scale];
        context.drawImage(image, (WIDTH - width) / 2, 70 + (200 - height) / 2, width, height);

        return draw(pen, pen.write(from, 300, { size: 50, weight: 700, align: 'center' }));
    };
    // The first time only to learn how high it is.
    canvas.width = WIDTH;
    canvas.height = Math.ceil(all());
    all();
    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/png'));

    if (!blob) {
        throw new Error('This browser cannot save a picture.');
    }

    return new File([blob], fileName, { type: 'image/png' });
}

/** Whether this browser can hand a file to another app, as phones can. */
export const canSend = (file: File) =>
    typeof navigator.canShare === 'function' && navigator.canShare({ files: [file] });

/** Opens the list of apps of the phone. Refused when the person changes their mind, which needs no message. */
export const send = (file: File, text: string) => {
    navigator.share({ files: [file], text }).catch(() => undefined);
};
