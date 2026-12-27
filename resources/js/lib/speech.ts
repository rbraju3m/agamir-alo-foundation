import { useEffect, useState } from 'react';

import { locale } from './i18n';

const speech = 'speechSynthesis' in window ? window.speechSynthesis : null;

/** A voice of the phone or computer in the language of the screen. Android writes bn_BD. */
const findVoice = () => {
    const voices = speech?.getVoices().filter(({ lang }) => new RegExp(`^${locale}([-_]|$)`, 'i').test(lang)) ?? [];

    return voices.find((voice) => voice.localService) ?? voices[0] ?? null;
};

/**
 * Reads sentences aloud, one after the other. Only for fixed texts, never for names or amounts: some browsers send the
 * words to their maker. `may` is false where there is no voice for the language.
 */
export function useSpeech(sentences: string[]) {
    const [voice, setVoice] = useState(findVoice);
    /** The sentence that is being read. */
    const [at, setAt] = useState<number | null>(null);

    useEffect(() => {
        const look = () => setVoice(findVoice());
        // Browsers find their voices some time after the page.
        speech?.addEventListener('voiceschanged', look);

        return () => {
            speech?.removeEventListener('voiceschanged', look);
            speech?.cancel();
        };
    }, []);

    const stop = () => {
        speech?.cancel();
        setAt(null);
    };
    const read = () => {
        stop();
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

    return { may: voice !== null, at, read, stop };
}
