# Ask AI

A small program on Cloudflare behind the "Ask AI" button. It answers how something is done in the application, from the
user guide (`resources/js/pages/Guide/content.ts`) and nothing else:

1. `bge-m3` turns the question into numbers (it knows Bangla and English),
2. Vectorize finds the five parts of the guide that are nearest, in the language of the answer,
3. `llama-3.3-70b` writes the answer from those parts.

The application calls it with a secret token; a browser never does. It gets the question, the language and the last four
messages of the same conversation, and no records of members or money. It keeps no questions.

## Setting it up, once

You need a Cloudflare account (the free one is enough) and Node 22 or later on your own computer. The server needs nothing.

```bash
cd workers/ask-ai
npx wrangler@4 login                                                         # opens the browser
npx wrangler@4 vectorize create agamir-guide --dimensions=1024 --metric=cosine
npx wrangler@4 deploy                                                        # shows the address
openssl rand -hex 32                                                         # makes the token
npx wrangler@4 secret put TOKEN                                              # paste the token
```

A new Cloudflare account asks for a `workers.dev` name at the first deploy. Then write in `.env`, on your computer and in
Forge (Environment):

```
ASK_AI_URL=https://agamir-ask-ai.<your name>.workers.dev
ASK_AI_TOKEN=<the same token>
```

and send the guide from your computer:

```bash
npm run ask-ai:guide
```

The button appears for everyone who signs in as soon as both lines are there. If the configuration is cached on the
server, deploy again or run `php artisan config:cache`. To switch it off, empty them.

## Later

- **The guide or the name of a button changed:** `npm run ask-ai:guide`. One Cloudflare program serves the computer and
  the live site, so once is enough.
- **This program changed:** `npm run ask-ai:test`, then `npx wrangler@4 deploy` in this folder.
- **How much is free:** about 65 questions a day for the whole Cloudflare account, so together with any other program
  there that uses AI. The day begins at 6 in the morning in Dhaka. `ASK_AI_DAILY_QUESTIONS` (60) stops before that.
  `@cf/meta/llama-3.1-8b-instruct-fp8-fast` as `ANSWER_MODEL` gives more questions, but weaker Bangla.
- **It does not answer:** `npx wrangler@4 tail` shows what goes wrong. 401 means that the two tokens differ.
