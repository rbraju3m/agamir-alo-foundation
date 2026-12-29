import { useEffect, useRef, useState } from 'react';

import { locale } from './i18n';
import recordings from './voice/recordings.json';

const speech = 'speechSynthesis' in window ? window.speechSynthesis : null;
const files = import.meta.glob<string>('./voice/*.mp3', { eager: true, query: '?url', import: 'default' });

/** The recording of a sentence. A sentence that was changed has none, so nobody hears words that are not on the screen. */
const recordingOf = (sentence: string) => {
    const name = (recordings as Record<string, string>)[sentence];

    return name ? files[`./voice/${name}.mp3`] : undefined;
};

/** A voice of the phone or computer in the language of the screen. Android writes bn_BD. */
const findVoice = () => {
    const voices = speech?.getVoices().filter(({ lang }) => new RegExp(`^${locale}([-_]|$)`, 'i').test(lang)) ?? [];

    return voices.find((voice) => voice.localService) ?? voices[0] ?? null;
};

/**
 * Reads sentences aloud, one after the other: from recordings when all of them have one (the Bangla help, because few
 * devices have a Bangla voice), or else with a voice of the device. Only for fixed texts, never for names or amounts:
 * some browsers send the words to their maker. `may` is false where there is neither.
 */
export function useSpeech(sentences: string[]) {
    const [voice, setVoice] = useState(findVoice);
    /** The sentence that is being read. */
    const [at, setAt] = useState<number | null>(null);
    const player = useRef<HTMLAudioElement | null>(null);
    const recorded = sentences.map(recordingOf).filter((file) => file !== undefined);
    const isRecorded = recorded.length > 0 && recorded.length === sentences.length;

    useEffect(() => {
        const look = () => setVoice(findVoice());
        // Browsers find their voices some time after the page.
        speech?.addEventListener('voiceschanged', look);

        return () => {
            speech?.removeEventListener('voiceschanged', look);
            speech?.cancel();
            player.current?.pause();
        };
    }, []);

    const stop = () => {
        speech?.cancel();
        player.current?.pause();
        setAt(null);
    };
    const play = (index: number) => {
        const file = recorded[index];

        if (!file) {
            setAt(null);
            return;
        }

        // One player for all sentences, because an iPhone lets only the one that was tapped go on by itself.
        const audio = (player.current ??= new Audio());
        audio.onended = () => play(index + 1);
        audio.onerror = () => setAt(null);
        audio.src = file;
        setAt(index);
        audio.play().catch((error: unknown) => {
            // It is also refused when someone stops it before it began.
            if (!(error instanceof DOMException && error.name === 'AbortError')) {
                setAt(null);
            }
        });
    };
    const read = () => {
        stop();

        if (isRecorded) {
            play(0);
            return;
        }

        sentences.forEach((sentence, index) => {
            const words = new SpeechSynthesisUtterance(sentence);
            words.voice = voice;
            words.lang = voice?.lang.replace('_', '-') ?? locale;
            words.rate = 0.9;
            words.onstart = () => setAt(index);
            words.onend = () => index === sentences.length - 1 && setAt(null);
            words.onerror = () => setAt(null);
            speech?.speak(words);
        });
    };

    return { may: isRecorded || voice !== null, at, read, stop };
}
