<?php

namespace App\Services;

use App\Support\Refuse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Asks the help program on Cloudflare (workers/ask-ai) how something is done, which answers from the user guide alone
 * (rules Q1 to Q5). It is sent what was typed and nothing from the database. Nothing is kept here either.
 */
class AskAi
{
    public static function isOn(): bool
    {
        return config('ask-ai.url') !== '' && config('ask-ai.token') !== '';
    }

    /**
     * @param  list<array{role: string, content: string}>  $before  What was said before in this conversation.
     * @return array{answer: string, topic: string|null}
     */
    public function ask(string $question, array $before = []): array
    {
        $this->count();

        try {
            $answer = Http::withToken(config()->string('ask-ai.token'))->acceptJson()
                ->connectTimeout(5)->timeout(config()->integer('ask-ai.timeout'))
                ->post(config()->string('ask-ai.url').'/ask', [
                    'question' => self::clean($question),
                    // Whoever writes Bangla is answered in Bangla, also on an English screen.
                    'language' => app()->getLocale() === 'bn' || preg_match('/\p{Bengali}/u', $question) === 1 ? 'bn' : 'en',
                    'history' => array_map(fn (array $turn): array => ['role' => $turn['role'], 'content' => Str::limit(self::clean($turn['content']), 1200, '')], $before),
                ])->throw()->json();
        } catch (ConnectionException|RequestException $exception) {
            report($exception);
            $answer = null;
        }

        $text = is_array($answer) && is_string($answer['answer'] ?? null) ? trim($answer['answer']) : '';
        $topic = is_array($answer) ? ($answer['topic'] ?? null) : null;
        Refuse::when($text === '', 'question', __('The AI cannot answer now. Try again in a little while, or see the user guide.'));

        return ['answer' => $text, 'topic' => is_string($topic) && preg_match('/^[a-z-]+$/', $topic) === 1 ? $topic : null];
    }

    /** Takes out what looks like a mobile, NID or account number, or an email address. */
    public static function clean(string $text): string
    {
        return (string) preg_replace(['/[^\s@]+@[^\s@]+\.[^\s@]+/u', '/\+?[0-9০-৯](?:[\s-]?[0-9০-৯]){5,}/u'], '…', $text);
    }

    /** Stops a little before the free questions of the day are used up, so that people read why. */
    private function count(): void
    {
        $day = 'ask-ai:'.now('UTC')->toDateString();
        Cache::add($day, 0, now()->addDays(2));
        Refuse::when(Cache::increment($day) > config()->integer('ask-ai.daily_questions'), 'question', __('The questions of today are used up. You can ask again after 6 in the morning. Until then, see the user guide.'));
    }
}
