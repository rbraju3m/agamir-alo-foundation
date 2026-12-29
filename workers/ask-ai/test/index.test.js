// Run with "npm run ask-ai:test". Cloudflare is played by the objects below, so nothing leaves the computer.
import assert from 'node:assert/strict';
import { test } from 'node:test';

import worker, { orders } from '../src/index.js';

const block = { topic: 'take-fee', title: 'Taking fees', text: 'Subject: Taking fees\n1. Tap "Take fees".' };

function cloudflare(response = '1. Tap **Take fees**.') {
    const seen = { models: [], queries: [], kept: [], removed: [] };

    return {
        seen,
        env: {
            TOKEN: 'secret',
            SEARCH_MODEL: 'search',
            ANSWER_MODEL: 'answer',
            AI: {
                run: async (model, input) => {
                    seen.models.push({ model, input });

                    return model === 'search' ? { data: input.text.map(() => [1, 2]) } : { response };
                },
            },
            GUIDE: {
                query: async (vector, options) => {
                    seen.queries.push(options);

                    return { matches: [{ metadata: block }] };
                },
                upsert: async (vectors) => seen.kept.push(...vectors),
                deleteByIds: async (ids) => {
                    assert.ok(ids.length <= 100, 'Cloudflare takes at most 100 at once.');
                    seen.removed.push(...ids);
                },
            },
        },
    };
}

const post = (path, body, token = 'secret') =>
    new Request(`https://ask.test${path}`, {
        method: 'POST',
        headers: { Authorization: `Bearer ${token}` },
        body: typeof body === 'string' ? body : JSON.stringify(body),
    });

test('only whoever has the token may ask or change the guide', async () => {
    const { env, seen } = cloudflare();

    for (const path of ['/ask', '/guide']) {
        assert.equal((await worker.fetch(post(path, { question: 'x' }, 'wrong'), env)).status, 401);
        assert.equal((await worker.fetch(post(path, { question: 'x' }, ''), env)).status, 401);
        assert.equal((await worker.fetch(post(path, { question: 'x' }, ''), { ...env, TOKEN: '' })).status, 401);
    }

    assert.equal(seen.models.length, 0);
    assert.equal((await worker.fetch(new Request('https://ask.test/health'), env)).status, 200);
    assert.equal((await worker.fetch(new Request('https://ask.test/ask'), env)).status, 404);
});

test('a question is answered from the guide in its language', async () => {
    const { env, seen } = cloudflare();
    const history = Array.from({ length: 9 }, (_, index) => ({ role: index % 2 ? 'assistant' : 'user', content: `turn ${index}` }));
    const response = await worker.fetch(post('/ask', { question: 'চাঁদা কীভাবে নেব?', language: 'bn', history }), env);

    assert.deepEqual(await response.json(), { answer: '1. Tap **Take fees**.', topic: 'take-fee' });
    assert.equal(seen.queries[0].namespace, 'bn');
    assert.deepEqual(seen.models[0].input.text, ['turn 8\nচাঁদা কীভাবে নেব?']);

    const { messages } = seen.models[1].input;
    assert.equal(messages.length, 6);
    assert.match(messages[0].content, /Answer in Bangla[\s\S]*Tap "Take fees"/);
    assert.deepEqual(messages.at(-1), { role: 'user', content: 'চাঁদা কীভাবে নেব?' });
});

test('what cannot be answered is said with a status', async () => {
    assert.equal((await worker.fetch(post('/ask', { question: ' ' }), cloudflare().env)).status, 400);
    assert.equal((await worker.fetch(post('/ask', 'no json'), cloudflare().env)).status, 400);
    assert.equal((await worker.fetch(post('/ask', { question: 'x' }), cloudflare('').env)).status, 502);

    const { env } = cloudflare();
    env.AI.run = async () => {
        throw new Error('no neurons left');
    };
    assert.equal((await worker.fetch(post('/ask', { question: 'x' }), env)).status, 502);
});

test('the guide replaces the one before, and old blocks go', async () => {
    const { env, seen } = cloudflare();
    await worker.fetch(post('/guide', { language: 'en', from: 10, blocks: [block, block] }), env);
    assert.deepEqual(
        seen.kept.map(({ id, namespace, metadata }) => [id, namespace, metadata.topic]),
        [
            ['en-10', 'en', 'take-fee'],
            ['en-11', 'en', 'take-fee'],
        ],
    );
    assert.equal(seen.removed.length, 0);

    await worker.fetch(post('/guide', { language: 'en', from: 12, last: true, blocks: [block] }), env);
    assert.equal(seen.removed[0], 'en-13');
});

test('without a match it is told so, and not left to guess', () => {
    assert.match(orders('en', []), /Answer in English[\s\S]*\(nothing was found\)/);
});
