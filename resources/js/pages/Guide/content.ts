import {
    IconAdjustments,
    IconAward,
    IconBell,
    IconBuildingBank,
    IconBuildingCommunity,
    IconCalendarEvent,
    IconCalendarExclamation,
    IconCash,
    IconChecklist,
    IconDeviceMobile,
    IconEraser,
    IconFileImport,
    IconHeart,
    IconHeartHandshake,
    IconHistory,
    IconHome,
    IconLogin2,
    IconQuestionMark,
    IconReceipt,
    IconReportAnalytics,
    IconShieldLock,
    IconSitemap,
    IconTrendingDown,
    IconTrendingUp,
    IconUserCircle,
    IconUserCog,
    IconUsers,
    IconUsersGroup,
    type Icon,
} from '@tabler/icons-react';

import type { Ability } from '@/types';

import type pictures from './pictures.json';

/**
 * The text of the user guide. It stands here in both languages and not in lang/bn.json, because every page loads that
 * file and only this page needs these words. The name of a button is written as {Take fees}, its key in lang/bn.json,
 * so it always reads as the button does.
 */
export type Words = { en: string; bn: string };

export type Part = {
    title?: Words;
    /** Whoever has one of these abilities sees this part. Without any, everyone who sees the topic. */
    abilities?: Ability[];
    /** Made by scripts/guide-pictures.mjs. The number 1 in the picture belongs to the first step, and so on. */
    picture?: keyof typeof pictures;
    steps: Words[];
};

export type Topic = {
    id: string;
    group: Group;
    icon: Icon;
    title: Words;
    intro: Words;
    abilities?: Ability[];
    /** The page where the work is done. */
    href?: string;
    parts: Part[];
    notes?: Words[];
};

export type Group = 'start' | 'daily' | 'money' | 'organization' | 'admin' | 'help';

const w = (en: string, bn: string): Words => ({ en, bn });

export const groups: Record<Group, Words> = {
    start: w('Getting started', 'শুরু করা'),
    daily: w('Daily work', 'রোজকার কাজ'),
    money: w('Checking the money', 'টাকার হিসাব দেখা'),
    organization: w('Organization', 'সংগঠন'),
    admin: w('Administration and settings', 'প্রশাসন ও সেটিংস'),
    help: w('When something goes wrong', 'সমস্যা হলে'),
};

export const topics: Topic[] = [
    {
        id: 'sign-in',
        group: 'start',
        icon: IconLogin2,
        title: w('Signing in', 'প্রবেশ করা'),
        intro: w(
            'You need a mobile number or email, and a password. An administrator gives them to you.',
            'মোবাইল নম্বর বা ইমেইল আর একটি পাসওয়ার্ড লাগবে। অ্যাডমিন আপনাকে এগুলো দেবেন।',
        ),
        parts: [
            {
                picture: 'sign-in',
                steps: [
                    w('Write your mobile number or email.', 'আপনার মোবাইল নম্বর বা ইমেইল লিখুন।'),
                    w('Write your password.', 'পাসওয়ার্ড লিখুন।'),
                    w('Tap here to see what you wrote.', 'কী লিখেছেন দেখতে চাইলে এখানে চাপুন।'),
                    w(
                        'On your own phone, tick this. Then you need not write the password every time.',
                        'নিজের ফোন হলে এখানে টিক দিন। তাহলে বারবার পাসওয়ার্ড লিখতে হবে না।',
                    ),
                    w('Tap {Sign in}.', '{Sign in} চাপুন।'),
                    w('If you cannot get in, call this number.', 'ঢুকতে না পারলে এই নম্বরে ফোন করুন।'),
                ],
            },
            {
                title: w('The first time', 'প্রথমবার ঢুকলে'),
                steps: [
                    w(
                        'The password you were given works only once. The system asks for a new one.',
                        'যে পাসওয়ার্ড পেয়েছেন সেটি শুধু একবারের জন্য। সিস্টেম নতুন পাসওয়ার্ড চাইবে।',
                    ),
                    w(
                        'Choose a password that only you know, and write it twice.',
                        'এমন পাসওয়ার্ড দিন যা শুধু আপনি জানেন। একই পাসওয়ার্ড দুইবার লিখুন।',
                    ),
                    w('Never tell your password to anyone.', 'পাসওয়ার্ড কাউকে বলবেন না।'),
                ],
            },
        ],
        notes: [
            w(
                'After five wrong tries, wait one minute and try again.',
                'পাঁচবার ভুল হলে এক মিনিট অপেক্ষা করে আবার চেষ্টা করুন।',
            ),
        ],
    },
    {
        id: 'home',
        group: 'start',
        icon: IconHome,
        title: w('Home and the menu', 'হোম ও মেনু'),
        intro: w(
            'All work starts here. Tap the picture of what you want to do.',
            'সব কাজ এখান থেকে শুরু। যা করতে চান তার ছবিতে চাপুন।',
        ),
        href: '/dashboard',
        parts: [
            {
                picture: 'home',
                steps: [
                    w('Large buttons for the work of every day.', 'রোজকার কাজের বড় বোতাম।'),
                    w('Here you find a member, a receipt or a page.', 'সদস্য, রসিদ বা পাতা খুঁজতে এখানে চাপুন।'),
                    w(
                        'The bell tells you what waits for you. The red number says how many are new.',
                        'আপনার জন্য কোনো কাজ থাকলে ঘণ্টায় জানা যায়। লাল সংখ্যাটি বলে নতুন কয়টি।',
                    ),
                    w(
                        'Your own account, the language, {Colours} and {Sign out} are here.',
                        'আপনার অ্যাকাউন্ট, ভাষা, {Colours} ও {Sign out} এখানে আছে।',
                    ),
                    w('A short explanation of the page you are on.', 'যে পাতায় আছেন তার ছোট নিয়ম এখানে পাবেন।'),
                    w('Tap here to come back home.', 'হোমে ফিরতে এখানে চাপুন।'),
                    w('Every other page is here.', 'বাকি সব পাতা এখানে আছে।'),
                ],
            },
            {
                title: w('On a computer', 'কম্পিউটারে'),
                picture: 'home-computer',
                steps: [
                    w(
                        'The menu is on the left. Tap a heading to open it.',
                        'মেনু বাঁ পাশে থাকে। কোনো শিরোনামে চাপলে সেটি খোলে।',
                    ),
                    w('Look for a member, a receipt number or a page here.', 'সদস্য, রসিদ নম্বর বা পাতা এখানে খুঁজুন।'),
                    w('Change between Bangla and English.', 'বাংলা ও ইংরেজির মধ্যে বদলান।'),
                    w('Your own account and {Sign out}.', 'আপনার অ্যাকাউন্ট ও {Sign out}।'),
                ],
            },
            {
                title: w('Figures and charts', 'হিসাবের ছবি'),
                abilities: ['transactions.view'],
                steps: [
                    w(
                        'On a computer they are below the buttons. On a phone, tap {See more}.',
                        'কম্পিউটারে বোতামগুলোর নিচেই আছে। ফোনে {See more} চাপুন।',
                    ),
                    w(
                        'On a computer, click a month to see its entries.',
                        'কম্পিউটারে কোনো মাসে ক্লিক করলে সেই মাসের সব হিসাব খোলে।',
                    ),
                    w(
                        'On a phone, tap a month to see its amounts, and then {See these entries}.',
                        'ফোনে কোনো মাসে চাপলে তার টাকার পরিমাণ দেখা যায়। তারপর {See these entries} চাপুন।',
                    ),
                ],
            },
        ],
        notes: [
            w(
                'You see only the buttons and pages that belong to your work. Others may see more or fewer.',
                'আপনার কাজের বোতাম ও পাতাগুলোই শুধু দেখবেন। অন্যরা কম বা বেশি দেখতে পারেন।',
            ),
        ],
    },
    {
        id: 'notices',
        group: 'start',
        icon: IconBell,
        title: w('Notifications under the bell', 'ঘণ্টার নোটিফিকেশন'),
        intro: w(
            'The bell tells you when work waits for you, and what became of your own work.',
            'আপনার জন্য কোনো কাজ থাকলে, বা আপনার কাজের কোনো খবর হলে ঘণ্টায় জানা যায়।',
        ),
        href: '/notifications',
        parts: [
            {
                picture: 'notices',
                steps: [
                    w(
                        'Tap the bell at the top of any page. The red number says how many are new.',
                        'যেকোনো পাতার উপরে ঘণ্টার ছবিতে চাপুন। লাল সংখ্যাটি বলে নতুন কয়টি।',
                    ),
                    w('Tap a line to open what it is about.', 'কোনো লেখায় চাপলে সেই হিসাব বা সদস্যের পাতা খুলবে।'),
                    w('A dot means that you have not read it yet.', 'গোল চিহ্ন থাকলে সেটি এখনো পড়া হয়নি।'),
                    w('Tap here when you have read them all.', 'সব দেখা হয়ে গেলে এখানে চাপুন।'),
                    w('The older ones are here too.', 'আগের গুলোও এখানে পাবেন।'),
                ],
            },
            {
                title: w('What you hear about', 'কী কী জানা যায়'),
                steps: [
                    w(
                        'Something waits for you: an expense, a new member or a wrong entry to be reversed.',
                        'কোনো কাজ আপনার অপেক্ষায় আছে। যেমন খরচ, নতুন সদস্য বা ভুল হিসাব বাতিল।',
                    ),
                    w(
                        'Someone approved, returned or refused what you wrote. The reason stands there too.',
                        'আপনার লেখা কেউ অনুমোদন করেছেন, ফেরত দিয়েছেন বা নাকচ করেছেন। কারণও লেখা থাকে।',
                    ),
                    w(
                        'Each day, what is still waiting, and who owes fees.',
                        'প্রতিদিন একবার, যা এখনো বাকি আছে এবং কার চাঁদা বাকি।',
                    ),
                ],
            },
        ],
        notes: [
            w(
                'You hear only about what belongs to your work. When somebody else has done it, it is no longer new to you.',
                'আপনার কাজের খবরই শুধু পাবেন। অন্য কেউ কাজটি করে ফেললে সেটি আর নতুন দেখাবে না।',
            ),
            w(
                'It works while the application is open. No SMS is sent.',
                'অ্যাপ খোলা থাকলে তবেই জানা যায়। কোনো এসএমএস যায় না।',
            ),
        ],
    },
    {
        id: 'phone',
        group: 'start',
        icon: IconDeviceMobile,
        title: w('Putting it on your phone', 'ফোনে অ্যাপের মতো রাখা'),
        intro: w(
            'Then you open it with one tap, like any other app. Do this once.',
            'তাহলে অন্য অ্যাপের মতো এক চাপেই খুলবে। কাজটি একবারই করতে হয়।',
        ),
        parts: [
            {
                title: w('Android phone', 'অ্যান্ড্রয়েড ফোন'),
                steps: [
                    w('Open the site in Chrome and sign in.', 'ক্রোমে সাইটটি খুলে প্রবেশ করুন।'),
                    w(
                        'If {Install the app} is shown, tap {Install}. That is all.',
                        '{Install the app} লেখা দেখালে {Install} চাপুন। এতেই হয়ে যাবে।',
                    ),
                    w(
                        'Otherwise tap the three dots at the top right of Chrome.',
                        'না দেখালে ক্রোমের উপরে ডান পাশের তিনটি বিন্দুতে চাপুন।',
                    ),
                    w('Tap “Install app” or “Add to Home screen”.', '“Install app” বা “Add to Home screen” চাপুন।'),
                ],
            },
            {
                title: w('iPhone', 'আইফোন'),
                steps: [
                    w('Open the site in Safari.', 'Safari-তে সাইটটি খুলুন।'),
                    w(
                        'Tap the share button, a square with an arrow up.',
                        'শেয়ার বোতাম চাপুন। এটি উপরমুখী তীরসহ একটি চারকোনা ঘর।',
                    ),
                    w('Tap “Add to Home Screen”, then “Add”.', '“Add to Home Screen” চাপুন, তারপর “Add” চাপুন।'),
                ],
            },
        ],
        notes: [w('It works only with internet.', 'ইন্টারনেট না থাকলে এটি চলবে না।')],
    },
    {
        id: 'account',
        group: 'start',
        icon: IconUserCircle,
        title: w('Your password, photo and colours', 'নিজের পাসওয়ার্ড, ছবি ও রং'),
        intro: w('Tap your name at the top, then {My account}.', 'উপরে আপনার নামে চাপুন, তারপর {My account} চাপুন।'),
        href: '/account',
        parts: [
            {
                picture: 'account',
                steps: [
                    w(
                        'Tap here for a new password. Write the present one, then the new one twice, and save.',
                        'পাসওয়ার্ড বদলাতে এখানে চাপুন। এখনকার পাসওয়ার্ড লিখুন, তারপর নতুনটি দুইবার লিখে সেভ করুন।',
                    ),
                    w(
                        'Your name, mobile and email. Ask an administrator to change them.',
                        'আপনার নাম, মোবাইল ও ইমেইল। এগুলো বদলাতে অ্যাডমিনকে বলুন।',
                    ),
                    w(
                        'Tap here for your photo. Take one, or choose one from the phone.',
                        'নিজের ছবি দিতে এখানে চাপুন। ছবি তুলুন বা ফোন থেকে বেছে নিন।',
                    ),
                    w('Tap the colour you like.', 'যে রং ভালো লাগে তাতে চাপুন।'),
                ],
            },
        ],
    },
    {
        id: 'take-fee',
        group: 'daily',
        icon: IconCash,
        title: w('Taking a monthly fee', 'মাসিক চাঁদা নেওয়া'),
        intro: w(
            'When a member gives you the monthly fee, write it down like this.',
            'কোনো সদস্য মাসিক চাঁদা দিলে এভাবে লিখুন।',
        ),
        abilities: ['fees.collect'],
        href: '/fees/collection',
        parts: [
            {
                title: w('Find the member', 'সদস্যকে খুঁজুন'),
                picture: 'fee-find',
                steps: [
                    w('Write the name or number.', 'নাম বা নম্বর লিখুন।'),
                    w('Tap {Take fee} beside the name.', 'নামের পাশে {Take fee} চাপুন।'),
                ],
            },
            {
                title: w('How much did they give?', 'কত টাকা দিয়েছেন?'),
                picture: 'fee-amount',
                steps: [
                    w('One month only.', 'শুধু এক মাসের চাঁদা দিলে এখানে চাপুন।'),
                    w('Everything that is unpaid.', 'সব বাকি একসঙ্গে দিলে এখানে চাপুন।'),
                    w(
                        'More or less than that: tap here and write the amount.',
                        'এর কম বা বেশি দিলে এখানে চেপে টাকার পরিমাণ লিখুন।',
                    ),
                    w('Then tap {Next step}.', 'তারপর {Next step} চাপুন।'),
                ],
            },
            {
                title: w('When they give more than the fee', 'চাঁদার চেয়ে বেশি দিলে'),
                abilities: ['income.post'],
                steps: [
                    w(
                        'Tap {Another amount} and write all the money, such as 1000.',
                        '{Another amount} চেপে পুরো টাকাটাই লিখুন, যেমন ১০০০।',
                    ),
                    w(
                        'Then choose what the extra money is for: a donation, or the fees of coming months.',
                        'তারপর বেশি টাকাটা কীসের জন্য তা বেছে নিন: অনুদান, নাকি আগামী মাসের চাঁদা।',
                    ),
                    w('The fee and the donation each get their own receipt.', 'চাঁদা ও অনুদানের আলাদা দুটি রসিদ হবে।'),
                ],
            },
            {
                title: w('How did the money come?', 'টাকা কীভাবে এলো?'),
                picture: 'fee-place',
                steps: [
                    w('Tap how it was paid, such as cash or bKash.', 'কীভাবে দিয়েছেন তাতে চাপুন, যেমন নগদ বা বিকাশ।'),
                    w('Tap where the money is kept now.', 'টাকা এখন কোথায় রাখা হলো তাতে চাপুন।'),
                    w('Then tap {Next step}.', 'তারপর {Next step} চাপুন।'),
                ],
            },
            {
                title: w('Check and save', 'মিলিয়ে দেখে সেভ করুন'),
                picture: 'fee-check',
                steps: [
                    w(
                        'Read everything once more: the name, the amount, the months.',
                        'নাম, টাকা ও মাস আরেকবার মিলিয়ে দেখুন।',
                    ),
                    w('If the money came on another day, tap that day.', 'টাকা অন্য দিনে পেয়ে থাকলে সেই দিনটি চাপুন।'),
                    w('If something is wrong, go back and correct it.', 'কিছু ভুল থাকলে আগের ধাপে গিয়ে ঠিক করুন।'),
                    w('If all is right, tap this. Now it is saved.', 'সব ঠিক থাকলে এখানে চাপুন। এবার সেভ হলো।'),
                ],
            },
            {
                title: w('Give the receipt', 'রসিদ দিন'),
                picture: 'fee-done',
                steps: [
                    w(
                        'Send the receipt on WhatsApp. The words are ready; choose the person and send.',
                        'হোয়াটসঅ্যাপে রসিদ পাঠাতে এখানে চাপুন। লেখা তৈরি থাকে, শুধু মানুষটিকে বেছে পাঠিয়ে দিন।',
                    ),
                    w('Open the receipt to show or print it.', 'রসিদ দেখাতে বা প্রিন্ট করতে এখানে চাপুন।'),
                    w('Take the fee of the next person.', 'পরের জনের চাঁদা নিতে এখানে চাপুন।'),
                ],
            },
            {
                title: w('Several people at once', 'একসঙ্গে কয়েকজনের চাঁদা'),
                picture: 'fee-several',
                steps: [
                    w(
                        'Tap {Take from several members}, then choose the day.',
                        '{Take from several members} চাপুন, তারপর দিন ঠিক করুন।',
                    ),
                    w('Choose where the money is kept.', 'টাকা কোন হিসাবে জমা হবে তা বেছে নিন।'),
                    w('Choose how it was paid.', 'টাকা কীভাবে দেওয়া হলো তা বেছে নিন।'),
                    w(
                        'Write the amount only beside those who paid. Each gets their own receipt.',
                        'যাঁরা দিয়েছেন শুধু তাঁদের ঘরে টাকা লিখুন। প্রত্যেকের আলাদা রসিদ হবে।',
                    ),
                ],
            },
        ],
        notes: [
            w('The money pays the oldest unpaid month first.', 'টাকা দিয়ে আগে সবচেয়ে পুরোনো বাকি মাসের চাঁদা শোধ হয়।'),
            w(
                'If someone also gives a donation, write that separately with {Add income}.',
                'কেউ সঙ্গে দানও দিলে সেটি {Add income} দিয়ে আলাদা লিখুন।',
            ),
        ],
    },
    {
        id: 'income',
        group: 'daily',
        icon: IconTrendingUp,
        title: w('Writing a donation or other income', 'দান বা অন্য আয় লেখা'),
        intro: w(
            'For all money that comes in, except monthly fees.',
            'মাসিক চাঁদা ছাড়া অন্য যেকোনো টাকা এলে এভাবে লিখুন।',
        ),
        abilities: ['income.create'],
        href: '/transactions?add=income',
        parts: [
            {
                title: w('How much, and what for', 'কত টাকা, কী বাবদ'),
                picture: 'income-amount',
                steps: [
                    w('Write the amount.', 'টাকার পরিমাণ লিখুন।'),
                    w('Tap what the money is for.', 'কী বাবদ টাকা তাতে চাপুন।'),
                    w('Then tap {Next step}.', 'তারপর {Next step} চাপুন।'),
                ],
            },
            {
                title: w('Who gave it, and when', 'কে দিয়েছেন, কবে'),
                picture: 'income-who',
                steps: [
                    w('Tap whether a member gave it or someone else.', 'সদস্য দিয়েছেন, না অন্য কেউ, তাতে চাপুন।'),
                    w('Write the name. It is printed on the receipt.', 'নাম লিখুন। এই নাম রসিদে থাকবে।'),
                    w('Tap the day.', 'কোন দিন দিয়েছেন তাতে চাপুন।'),
                ],
            },
            {
                title: w('Check and save', 'মিলিয়ে দেখে সেভ করুন'),
                picture: 'income-check',
                steps: [
                    w('Read everything once more.', 'সবকিছু আরেকবার মিলিয়ে দেখুন।'),
                    w(
                        'Money for Zakat belongs to the Zakat fund. Tap the right fund.',
                        'যাকাতের টাকা হলে যাকাত তহবিল চাপুন। না হলে সাধারণ তহবিলই থাকবে।',
                    ),
                    w(
                        'A number, picture or note can be added here.',
                        'বিকাশ নম্বর, ছবি বা মন্তব্য দিতে চাইলে এখানে চাপুন।',
                    ),
                    w('If all is right, tap this.', 'সব ঠিক থাকলে এখানে চাপুন।'),
                ],
            },
        ],
        notes: [
            w(
                'Not ready yet? Tap {Save draft}. You find it in the list and can finish it later. Until then it does not count.',
                'এখন শেষ করতে না পারলে {Save draft} চাপুন। পরে তালিকা থেকে খুলে শেষ করবেন। তার আগে এটি হিসাবে ধরা হবে না।',
            ),
        ],
    },
    {
        id: 'expense',
        group: 'daily',
        icon: IconTrendingDown,
        title: w('Writing an expense', 'খরচ লেখা'),
        intro: w(
            'Three things must happen: one person writes it, another approves it, and then it is posted.',
            'খরচে তিনটি কাজ আছে। একজন লেখেন, আরেকজন অনুমোদন করেন, তারপর হিসাবে তোলা হয়।',
        ),
        abilities: ['expenses.create'],
        href: '/transactions?add=expense',
        parts: [
            {
                title: w('How much, and what for', 'কত টাকা, কী বাবদ'),
                picture: 'expense-amount',
                steps: [
                    w('Write the amount.', 'টাকার পরিমাণ লিখুন।'),
                    w('Tap what the money was spent on.', 'কী কাজে খরচ হয়েছে তাতে চাপুন।'),
                    w(
                        'Tap {Next step}. Then say who got the money, when, and from where it was taken.',
                        '{Next step} চাপুন। এরপর কাকে, কবে আর কোথা থেকে টাকা দিলেন তা জানান।',
                    ),
                ],
            },
            {
                title: w('Check and send', 'মিলিয়ে দেখে পাঠান'),
                picture: 'expense-check',
                steps: [
                    w('Read everything once more.', 'সবকিছু আরেকবার মিলিয়ে দেখুন।'),
                    w('Tap here to add a picture of the bill.', 'বিলের ছবি দিতে এখানে চাপুন।'),
                    w('Send it. Someone else will check it.', 'এখানে চেপে পাঠান। অন্য একজন যাচাই করবেন।'),
                ],
            },
            {
                title: w('After it was approved', 'অনুমোদন হওয়ার পর'),
                abilities: ['expenses.post'],
                steps: [
                    w(
                        'Open the expense from the list of {Income and expenses}.',
                        '{Income and expenses} তালিকা থেকে খরচটি খুলুন।',
                    ),
                    w(
                        'Tap {Post}. Only now does it count, and the voucher gets its number.',
                        '{Post} চাপুন। এবার খরচটি হিসাবে ধরা হলো এবং ভাউচার নম্বর পেল।',
                    ),
                ],
            },
        ],
        notes: [
            w(
                'If it comes back to you, open it and read why. Correct it and send it again.',
                'খরচ ফেরত এলে সেটি খুলে কারণ পড়ুন। ঠিক করে আবার পাঠান।',
            ),
            w('You cannot spend more than the account holds.', 'হিসাবে যত টাকা আছে তার বেশি খরচ লেখা যায় না।'),
        ],
    },
    {
        id: 'entries',
        group: 'daily',
        icon: IconReceipt,
        title: w('Finding an entry and its receipt', 'পুরোনো হিসাব ও রসিদ খোঁজা'),
        intro: w(
            'Every income and expense is in this list, the newest first.',
            'সব আয় ও খরচ এই তালিকায় আছে। নতুনগুলো উপরে থাকে।',
        ),
        abilities: ['transactions.view'],
        href: '/transactions',
        parts: [
            {
                picture: 'entries',
                steps: [
                    w('Tap to see only income or only what was spent.', 'শুধু আয় বা শুধু খরচ দেখতে এখানে চাপুন।'),
                    w('Write a name, a receipt number or a word.', 'নাম, রসিদ নম্বর বা কোনো শব্দ লিখুন।'),
                    w('Choose the month or the year.', 'কোন মাস বা বছরের হিসাব দেখবেন তা বেছে নিন।'),
                    w('Search by account, category and more.', 'হিসাব, খাত বা অন্য কিছু দিয়ে খুঁজতে এখানে চাপুন।'),
                    w('Tap a line to see all of it.', 'কোনো লেখায় চাপলে তার সব তথ্য দেখা যায়।'),
                ],
            },
            {
                title: w('The receipt', 'রসিদ'),
                picture: 'receipt',
                steps: [
                    w(
                        'Send it on WhatsApp. On a phone, {Send as a picture} sends the receipt as a picture.',
                        'হোয়াটসঅ্যাপে পাঠাতে এখানে চাপুন। ফোনে {Send as a picture} চাপলে রসিদটি ছবি হয়ে যায়।',
                    ),
                    w('Print it, or save it as a PDF.', 'প্রিন্ট করুন, অথবা PDF করে রাখুন।'),
                    w('Go back to the entry.', 'আগের পাতায় ফিরতে এখানে চাপুন।'),
                ],
            },
        ],
    },
    {
        id: 'who-owes',
        group: 'daily',
        icon: IconCalendarExclamation,
        title: w('Seeing who owes fees', 'কার চাঁদা বাকি তা দেখা'),
        intro: w('The system adds the fee of each month by itself.', 'প্রতি মাসের চাঁদা সিস্টেম নিজে থেকেই যোগ করে।'),
        abilities: ['fees.view'],
        href: '/fees',
        parts: [
            {
                picture: 'fees',
                steps: [
                    w('All unpaid fees together.', 'সবার মোট বাকি চাঁদা।'),
                    w('Look for one person here.', 'একজনকে খুঁজতে এখানে নাম লিখুন।'),
                    w('Choose who comes first in the list.', 'তালিকায় কে আগে থাকবেন তা বেছে নিন।'),
                    w('Tap a name to see every month of that person.', 'নামে চাপলে তাঁর প্রতি মাসের হিসাব দেখা যায়।'),
                    w('Take the fee from this person.', 'এই সদস্যের চাঁদা নিতে এখানে চাপুন।'),
                    w('Call this person.', 'তাঁকে ফোন করতে এখানে চাপুন।'),
                ],
            },
            {
                title: w('One member', 'একজন সদস্যের চাঁদা'),
                picture: 'fee-member',
                steps: [
                    w('What this member owes now.', 'এখন তাঁর কত টাকা বাকি।'),
                    w(
                        'Green months are paid and red ones are not. Tap a month to see more.',
                        'সবুজ মাসের চাঁদা দেওয়া হয়েছে, লাল মাসের বাকি। মাসে চাপলে বিস্তারিত দেখা যায়।',
                    ),
                ],
            },
            {
                title: w('From which month someone pays', 'কার চাঁদা কোন মাস থেকে শুরু'),
                abilities: ['fees.exempt'],
                steps: [
                    w(
                        'Tap {First month of fees} above the list. For one member it is under {More} on their page.',
                        'তালিকার ওপরে {First month of fees} চাপুন। একজনের জন্য তাঁর পাতায় {More} বোতামের ভেতরে পাবেন।',
                    ),
                    w(
                        'Choose the first month that is not paid yet, for one person or for many.',
                        'যে মাস থেকে চাঁদা বাকি সেই মাস বেছে নিন, একজনের বা একসঙ্গে অনেকের।',
                    ),
                    w(
                        'Save. The unpaid fees are calculated by themselves.',
                        'সেভ করুন। কত বাকি তা নিজে থেকেই হিসাব হবে।',
                    ),
                ],
            },
            {
                title: w('When someone need not pay', 'কারও চাঁদা মাফ করতে'),
                abilities: ['fees.exempt'],
                steps: [
                    w(
                        'For one month, tap that month, then {Waive}, and write why.',
                        'এক মাসের জন্য সেই মাসে চাপুন, তারপর {Waive} চেপে কারণ লিখুন।',
                    ),
                    w(
                        'For a longer time, tap {More}, then {Exempt from fees}, and choose the months.',
                        'অনেক দিনের জন্য {More}, তারপর {Exempt from fees} চেপে মাস বেছে নিন।',
                    ),
                ],
            },
        ],
    },
    {
        id: 'members',
        group: 'daily',
        icon: IconUsers,
        title: w('Members', 'সদস্য'),
        intro: w('Everyone in the foundation is in this list.', 'ফাউন্ডেশনের সব সদস্য এই তালিকায় আছেন।'),
        abilities: ['members.view'],
        href: '/members',
        parts: [
            {
                title: w('Finding someone', 'কাউকে খোঁজা'),
                picture: 'members',
                steps: [
                    w('Tap to see only active or only waiting members.', 'শুধু সক্রিয় বা অপেক্ষমাণ সদস্য দেখতে এখানে চাপুন।'),
                    w('Write a name, number or mobile.', 'নাম, নম্বর বা মোবাইল লিখুন।'),
                    w('Choose who comes first in the list.', 'তালিকায় কে আগে থাকবেন তা বেছে নিন।'),
                    w('Tap the name to see everything about them.', 'নামে চাপলে তাঁর সব তথ্য দেখা যায়।'),
                    w(
                        'Tap the three dots to call them or see their fees.',
                        'ফোন করতে বা চাঁদা দেখতে তিনটি বিন্দুতে চাপুন।',
                    ),
                ],
            },
            {
                title: w('Adding a new member', 'নতুন সদস্য যোগ করা'),
                abilities: ['members.create'],
                picture: 'member-form',
                steps: [
                    w('Write the name. Only this is required.', 'নাম লিখুন। শুধু এটিই লাগবেই।'),
                    w('Write the mobile number, all 11 digits.', '১১ সংখ্যার মোবাইল নম্বর লিখুন।'),
                    w('Tap the type of member.', 'কোন ধরনের সদস্য তাতে চাপুন।'),
                    w('Take a photo, or choose one.', 'ছবি তুলুন বা ফোন থেকে বেছে নিন।'),
                    w('The address and the rest go here, now or later.', 'ঠিকানা ও বাকি তথ্য এখানে। এখন না দিলেও চলবে।'),
                    w(
                        'Tap {Save}. Someone still has to approve the new member.',
                        '{Save} চাপুন। এরপর নতুন সদস্যকে একজন অনুমোদন করবেন।',
                    ),
                ],
            },
            {
                title: w('One member', 'একজন সদস্যের পাতা'),
                picture: 'member',
                steps: [
                    w('Take a fee from this member.', 'এই সদস্যের চাঁদা নিতে এখানে চাপুন।'),
                    w('Tap here to call.', 'ফোন করতে এখানে চাপুন।'),
                    w('See which months are paid.', 'কোন কোন মাসের চাঁদা দেওয়া হয়েছে তা দেখুন।'),
                    w('Print the details here, or change the status.', 'তথ্য প্রিন্ট করতে বা অবস্থা বদলাতে এখানে চাপুন।'),
                    w(
                        'The rest is in these parts. Tap one, and push the row aside to see all of them.',
                        'বাকি সব তথ্য এই ভাগগুলোতে আছে। একটিতে চাপুন। সব ভাগ দেখতে সারিটি পাশে সরান।',
                    ),
                ],
            },
            {
                title: w('When someone leaves or stops', 'কেউ চলে গেলে বা বন্ধ থাকলে'),
                abilities: ['members.change_status'],
                steps: [
                    w(
                        'Open the member, tap {More} and then {Change status}.',
                        'সদস্যের পাতা খুলে {More} চাপুন, তারপর {Change status} চাপুন।',
                    ),
                    w('Choose the new status and the day, and write why.', 'নতুন অবস্থা ও তারিখ বেছে নিন এবং কারণ লিখুন।'),
                    w('Members are never deleted. The history stays.', 'সদস্য কখনো মোছা হয় না। আগের সব তথ্য থেকে যায়।'),
                ],
            },
        ],
    },
    {
        id: 'approvals',
        group: 'money',
        icon: IconChecklist,
        title: w('Approving what others wrote', 'অন্যের লেখা অনুমোদন করা'),
        intro: w(
            'What waits for you is on the home page under {To do}.',
            'যা আপনার অপেক্ষায় আছে তা হোম পাতায় {To do} অংশে দেখা যায়।',
        ),
        abilities: ['expenses.approve', 'members.approve', 'reversals.approve'],
        href: '/dashboard',
        parts: [
            {
                title: w('An expense', 'খরচ'),
                abilities: ['expenses.approve'],
                picture: 'approve-expense',
                steps: [
                    w('Tap the line under {To do}, and then {Check}.', '{To do} অংশের লেখায় চাপুন, তারপর {Check} চাপুন।'),
                    w(
                        'Look at the amount first, and at the bill further down.',
                        'আগে টাকার পরিমাণ দেখুন। নিচে বিলের ছবি থাকলে তা-ও দেখুন।',
                    ),
                    w('If all is right, approve it.', 'সব ঠিক থাকলে অনুমোদন করুন।'),
                    w(
                        'If something is wrong, send it back and write what to correct.',
                        'কিছু ভুল থাকলে ফেরত দিন এবং কী ঠিক করতে হবে লিখুন।',
                    ),
                ],
            },
            {
                title: w('A new member', 'নতুন সদস্য'),
                abilities: ['members.approve'],
                picture: 'approve-member',
                steps: [
                    w('Tap the line under {To do}, and then {Check}.', '{To do} অংশের লেখায় চাপুন, তারপর {Check} চাপুন।'),
                    w('Accept the member.', 'সদস্য হিসেবে নিতে এখানে চাপুন।'),
                    w('Refuse the application, and write why.', 'আবেদন না নিলে এখানে চেপে কারণ লিখুন।'),
                ],
            },
        ],
        notes: [
            w(
                'After you decide, the next one opens by itself, until nothing is waiting.',
                'একটির সিদ্ধান্ত দিলে পরেরটি নিজে থেকেই খোলে। এভাবে সব শেষ হওয়া পর্যন্ত চলবে।',
            ),
            w(
                'Nobody can approve an expense they wrote themselves. This protects the money and you.',
                'নিজের লেখা খরচ নিজে অনুমোদন করা যায় না। এতে টাকা নিরাপদ থাকে, আপনিও নিরাপদ থাকেন।',
            ),
        ],
    },
    {
        id: 'corrections',
        group: 'money',
        icon: IconEraser,
        title: w('Correcting a wrong entry', 'ভুল হিসাব ঠিক করা'),
        intro: w(
            'What was posted is never changed or deleted. The wrong one is cancelled, and you write the right one again.',
            'হিসাবে তোলা লেখা আর বদলানো বা মোছা যায় না। ভুলটি বাতিল করে সঠিকটি আবার লিখতে হয়।',
        ),
        abilities: ['reversals.request', 'reversals.approve'],
        href: '/transactions',
        parts: [
            {
                title: w('Asking for it', 'বাতিল চাওয়া'),
                abilities: ['reversals.request'],
                picture: 'reversal',
                steps: [
                    w('Open the wrong entry and tap this.', 'ভুল হিসাবটি খুলে এখানে চাপুন।'),
                    w('Then write what is wrong, and send it.', 'এরপর কী ভুল হয়েছে তা লিখে পাঠান।'),
                    w(
                        'Someone else approves it. Then write the right one as a new entry.',
                        'অন্য একজন অনুমোদন করবেন। তারপর সঠিক হিসাবটি নতুন করে লিখুন।',
                    ),
                ],
            },
            {
                title: w('Approving it', 'বাতিল অনুমোদন করা'),
                abilities: ['reversals.approve'],
                steps: [
                    w('Open the entry from {To do} on the home page.', 'হোম পাতার {To do} থেকে হিসাবটি খুলুন।'),
                    w(
                        'Read why. Then tap {Approve reversal} or {Refuse}.',
                        'কারণ পড়ুন। তারপর {Approve reversal} বা {Refuse} চাপুন।',
                    ),
                ],
            },
        ],
        notes: [
            w(
                'An entry that was not posted yet can simply be changed with {Edit}. It may be under {More}.',
                'হিসাবে এখনো তোলা হয়নি এমন লেখা {Edit} চেপেই ঠিক করা যায়। এটি {More} বোতামের ভেতরেও থাকতে পারে।',
            ),
        ],
    },
    {
        id: 'accounts',
        group: 'money',
        icon: IconBuildingBank,
        title: w('Where the money is', 'টাকা কোথায় আছে'),
        intro: w(
            'An account is a place where money is kept: the cash box, a bank or a bKash number.',
            'যেখানে টাকা থাকে সেটিই একটি হিসাব। যেমন হাতের নগদ, ব্যাংক বা বিকাশ নম্বর।',
        ),
        abilities: ['accounts.view'],
        href: '/accounts',
        parts: [
            {
                picture: 'accounts',
                steps: [
                    w('All money together.', 'সব জায়গা মিলিয়ে মোট টাকা।'),
                    w('How much is in each place.', 'কোথায় কত টাকা আছে।'),
                    w('Tap to see all that came and went.', 'কবে কত টাকা এসেছে ও গেছে দেখতে এখানে চাপুন।'),
                ],
            },
            {
                title: w('Counting the money', 'টাকা গুনে মেলানো'),
                abilities: ['accounts.reconcile'],
                picture: 'compare',
                steps: [
                    w('Open {Statement} and tap {Compare balance}.', '{Statement} খুলে {Compare balance} চাপুন।'),
                    w(
                        'Count the money, or look at the bank statement, and write what you found.',
                        'টাকা গুনুন, অথবা ব্যাংকের কাগজ দেখুন। যা পেলেন তা লিখুন।',
                    ),
                    w(
                        'If it is not the same, write why. No money changes by this.',
                        'না মিললে কারণ লিখুন। এতে টাকার হিসাব বদলায় না।',
                    ),
                ],
            },
            {
                title: w('Moving money', 'এক জায়গা থেকে অন্য জায়গায় টাকা সরানো'),
                abilities: ['transfers.create'],
                picture: 'transfer',
                steps: [
                    w(
                        'Tap {Move money} in {Income and expenses}. Choose where the money was.',
                        '{Income and expenses} পাতায় {Move money} চাপুন। টাকা কোথায় ছিল তা বেছে নিন।',
                    ),
                    w('Choose where it is now, such as the bank.', 'এখন কোথায় রাখা হলো তা বেছে নিন, যেমন ব্যাংক।'),
                    w('Write the amount and save.', 'টাকার পরিমাণ লিখে সেভ করুন।'),
                ],
            },
            {
                title: w('Closing finished months', 'শেষ হওয়া মাস বন্ধ করা'),
                abilities: ['books.lock'],
                steps: [
                    w(
                        'When a month was checked, tap {Change} under {Finished months}.',
                        'কোনো মাসের হিসাব মেলানো হলে {Finished months} অংশে {Change} চাপুন।',
                    ),
                    w(
                        'Choose the last day. Up to that day nothing can be added or changed.',
                        'শেষ দিনটি বেছে নিন। ওই দিন পর্যন্ত আর কিছু যোগ বা বদল করা যাবে না।',
                    ),
                ],
            },
        ],
        notes: [w('Moving money is neither income nor expense.', 'টাকা সরানো আয়ও নয়, খরচও নয়।')],
    },
    {
        id: 'people-we-help',
        group: 'money',
        icon: IconHeartHandshake,
        title: w('People we help', 'যাঁদের সাহায্য করি'),
        intro: w(
            'Write down whom the foundation helped, and see what each person received.',
            'কাকে সাহায্য করা হয়েছে তা লিখে রাখুন। কে কত পেয়েছেন তা-ও এখানে দেখা যায়।',
        ),
        abilities: ['beneficiaries.view'],
        href: '/beneficiaries',
        parts: [
            {
                picture: 'people',
                steps: [
                    w('Add a new person here.', 'নতুন কারও নাম লিখতে এখানে চাপুন।'),
                    w(
                        'Look here first, so that nobody is written twice.',
                        'আগে এখানে খুঁজে দেখুন, যাতে একজন দুইবার লেখা না হয়।',
                    ),
                    w('Tap a name to see the help received.', 'নামে চাপলে তিনি কী সাহায্য পেয়েছেন দেখা যায়।'),
                ],
            },
        ],
        notes: [
            w(
                'When you write an expense, tap {Someone we help} and choose the person.',
                'খরচ লেখার সময় {Someone we help} চেপে ব্যক্তিকে বেছে নিন।',
            ),
            w('These names are private. Do not share them.', 'এঁদের নাম গোপন রাখুন। কাউকে বলবেন না।'),
        ],
    },
    {
        id: 'reports',
        group: 'money',
        icon: IconReportAnalytics,
        title: w('Reports', 'রিপোর্ট'),
        intro: w('Lists and totals to look at, print or send.', 'দেখা, প্রিন্ট করা বা পাঠানোর জন্য তালিকা ও মোট হিসাব।'),
        abilities: ['reports.finance', 'reports.fees', 'reports.members', 'reports.activities'],
        parts: [
            {
                picture: 'report',
                steps: [
                    w('Tap the time you want to see.', 'কোন সময়ের রিপোর্ট চান তাতে চাপুন।'),
                    w('Tap here to choose another report.', 'অন্য রিপোর্ট দেখতে এখানে চাপুন।'),
                    w('Read it as a PDF, enlarge it and download it.', 'PDF হিসেবে দেখুন, বড় করে পড়ুন ও ডাউনলোড করুন।'),
                    w('Get it as an Excel file, or as a PDF straight away.', 'এক্সেল ফাইল নামান, বা সরাসরি PDF নামান।'),
                ],
            },
            {
                title: w('A picture of the month for everyone', 'সবার জন্য মাসের হিসাবের ছবি'),
                abilities: ['reports.finance'],
                picture: 'share-month',
                steps: [
                    w(
                        'Open {Monthly cash report}, tap {Share a month} and choose the month.',
                        '{Monthly cash report} খুলে {Share a month} চাপুন, তারপর মাস বেছে নিন।',
                    ),
                    w('Switch off what the picture should not show.', 'ছবিতে যা দেখাতে চান না তা বন্ধ করুন।'),
                    w('Look at the picture. It has no names.', 'ছবিটি দেখে নিন। এতে কারও নাম থাকে না।'),
                    w(
                        'Save it and send it to your group. On a phone you can also send it from here.',
                        'সেভ করে আপনাদের গ্রুপে দিন। ফোনে এখান থেকেই পাঠানো যায়।',
                    ),
                ],
            },
        ],
        notes: [
            w(
                'Open {Reports} in the menu, tap the kind, then tap the report you want.',
                'মেনুতে {Reports} খুলে কোন ধরনের রিপোর্ট চান তাতে চাপুন, তারপর যে রিপোর্ট দরকার সেটিতে চাপুন।',
            ),
            w(
                'Who owes what is under {Fee reports}: by member, by month, or the whole year in one table.',
                'কার কত চাঁদা বাকি তা {Fee reports} এ আছে: সদস্য অনুযায়ী, মাস অনুযায়ী, বা পুরো বছর এক তালিকায়।',
            ),
            w(
                'In {Monthly cash report}, hold the mouse over an amount to see what it is made of. On a phone, tap the month. Under {Download} you can choose the table only, or with these details.',
                '{Monthly cash report} এ কোনো টাকার ওপর মাউস রাখলে তার বিস্তারিত দেখা যায়। ফোনে মাসটিতে চাপুন। {Download} চেপে শুধু তালিকা বা বিস্তারিতসহ ফাইল নেওয়া যায়।',
            ),
        ],
    },
    {
        id: 'committees',
        group: 'organization',
        icon: IconSitemap,
        title: w('Committees', 'কমিটি'),
        intro: w(
            'Who holds which position, now and in earlier years.',
            'এখন ও আগের বছরগুলোতে কে কোন পদে আছেন বা ছিলেন।',
        ),
        abilities: ['committees.view'],
        href: '/committees',
        parts: [
            {
                title: w('A new committee', 'নতুন কমিটি'),
                abilities: ['committees.manage'],
                picture: 'committee',
                steps: [
                    w(
                        'Tap {Add committee} and write its name and dates. Then add people here.',
                        '{Add committee} চেপে নাম ও তারিখ লিখুন। তারপর এখান থেকে সদস্য যোগ করুন।',
                    ),
                    w('Choose the position of each person here.', 'প্রত্যেকের পদ এখান থেকে বেছে নিন।'),
                    w('When everyone has a position, start the committee.', 'সবার পদ ঠিক হলে কমিটি চালু করুন।'),
                ],
            },
            {
                title: w('Reading the list', 'তালিকা দেখা'),
                steps: [
                    w('Tap a committee to see its people.', 'কোনো কমিটিতে চাপলে তার সদস্যদের দেখা যায়।'),
                    w('Earlier people stay in the list with their dates.', 'আগের সদস্যরাও তারিখসহ তালিকায় থাকেন।'),
                ],
            },
        ],
        notes: [
            w(
                'A new executive committee ends the old one on the day it starts.',
                'নতুন কার্যনির্বাহী পরিষদ চালু হলে সেই দিনই আগেরটির মেয়াদ শেষ হয়।',
            ),
        ],
    },
    {
        id: 'advisors',
        group: 'organization',
        icon: IconAward,
        title: w('Advisory council', 'উপদেষ্টা মণ্ডলী'),
        intro: w('The advisors of now and earlier.', 'এখনকার ও আগের উপদেষ্টাদের তালিকা।'),
        abilities: ['advisors.view'],
        href: '/advisors',
        parts: [
            {
                picture: 'advisors',
                steps: [
                    w('Tap here for the present or the former advisors.', 'বর্তমান বা সাবেক উপদেষ্টা দেখতে এখানে চাপুন।'),
                    w('The name, and since when.', 'উপদেষ্টার নাম এবং কবে থেকে আছেন।'),
                ],
            },
            {
                title: w('Changing the list', 'তালিকা বদলানো'),
                abilities: ['advisors.manage'],
                steps: [
                    w('Tap {Add advisor} and choose a member.', '{Add advisor} চেপে একজন সদস্য বেছে নিন।'),
                    w(
                        'When someone stops, tap {End}. The name stays in the history.',
                        'কেউ দায়িত্ব ছাড়লে {End} চাপুন। নামটি ইতিহাসে থাকবে।',
                    ),
                ],
            },
        ],
    },
    {
        id: 'teams',
        group: 'organization',
        icon: IconUsersGroup,
        title: w('Teams', 'দল'),
        intro: w(
            'Small groups that do the work, each with a leader.',
            'ছোট ছোট দল কাজ করে। প্রতিটি দলে একজন দলনেতা থাকেন।',
        ),
        abilities: ['teams.view'],
        href: '/teams',
        parts: [
            {
                title: w('A new team', 'নতুন দল'),
                abilities: ['teams.manage'],
                picture: 'team',
                steps: [
                    w(
                        'Tap {Add team} and give it a name. Then add people here.',
                        '{Add team} চেপে নাম দিন। তারপর এখান থেকে সদস্য যোগ করুন।',
                    ),
                    w('When the team has a leader, make it active.', 'দলনেতা ঠিক হলে দলটি সক্রিয় করুন।'),
                    w('The people of the team.', 'দলে যাঁরা আছেন।'),
                ],
            },
            {
                title: w('Reading the list', 'তালিকা দেখা'),
                steps: [w('Tap a team to see its leader and people.', 'কোনো দলে চাপলে দলনেতা ও সদস্যদের দেখা যায়।')],
            },
        ],
    },
    {
        id: 'meetings',
        group: 'organization',
        icon: IconCalendarEvent,
        title: w('Meetings', 'সভা'),
        intro: w(
            'When the committee met, who came and what was decided.',
            'কমিটির সভা কবে হলো, কে এলেন আর কী সিদ্ধান্ত হলো।',
        ),
        abilities: ['meetings.view'],
        href: '/meetings',
        parts: [
            {
                abilities: ['meetings.manage'],
                steps: [
                    w('Tap {Add meeting} and write the subject and the day.', '{Add meeting} চেপে বিষয় ও তারিখ লিখুন।'),
                    w('Open the meeting and tap {Record attendance}.', 'সভাটি খুলে {Record attendance} চাপুন।'),
                    w('Tap for each person whether they came.', 'কে এসেছেন আর কে আসেননি তাতে চাপুন।'),
                ],
            },
            {
                title: w('Reading a meeting', 'সভার তথ্য দেখা'),
                steps: [
                    w(
                        'Tap a meeting to see who came and what was decided.',
                        'কোনো সভায় চাপলে উপস্থিতি ও সিদ্ধান্ত দেখা যায়।',
                    ),
                ],
            },
        ],
        notes: [
            w(
                'Whoever misses two meetings in a row without a reason is shown at the top of the page.',
                'কারণ না জানিয়ে পরপর দুই সভায় না এলে তাঁর নাম পাতার উপরে দেখা যায়।',
            ),
        ],
    },
    {
        id: 'activities',
        group: 'organization',
        icon: IconHeart,
        title: w('Activities', 'কার্যক্রম'),
        intro: w(
            'The work of the foundation, such as giving out winter clothes.',
            'ফাউন্ডেশনের কাজ, যেমন শীতবস্ত্র বিতরণ।',
        ),
        abilities: ['activities.view'],
        href: '/activities',
        parts: [
            {
                abilities: ['activities.manage'],
                steps: [
                    w(
                        'Tap {Add activity} and write the name, day and budget.',
                        '{Add activity} চেপে নাম, তারিখ ও বাজেট লিখুন।',
                    ),
                    w('Open it and add the people who help.', 'কার্যক্রমটি খুলে যাঁরা কাজ করবেন তাঁদের যোগ করুন।'),
                    w(
                        'When you write an expense for it, choose this activity under {More details (not required)}.',
                        'এর জন্য খরচ লেখার সময় {More details (not required)} অংশে এই কার্যক্রম বেছে নিন।',
                    ),
                ],
            },
            {
                title: w('Reading an activity', 'কার্যক্রমের তথ্য দেখা'),
                steps: [
                    w(
                        'Tap an activity to see its people, cost and pictures.',
                        'কোনো কার্যক্রমে চাপলে তার মানুষ, খরচ ও ছবি দেখা যায়।',
                    ),
                ],
            },
        ],
    },
    {
        id: 'users',
        group: 'admin',
        icon: IconUserCog,
        title: w('Giving someone a login', 'কাউকে লগইন দেওয়া'),
        intro: w('Give a login only to people who will work here.', 'যাঁরা এখানে কাজ করবেন শুধু তাঁদেরই লগইন দিন।'),
        abilities: ['users.view'],
        href: '/users',
        parts: [
            {
                picture: 'users',
                abilities: ['users.manage'],
                steps: [
                    w('Tap here for a new login.', 'নতুন লগইন দিতে এখানে চাপুন।'),
                    w('Everyone who can sign in, and what they may do.', 'কারা প্রবেশ করতে পারেন এবং তাঁদের কাজ কী।'),
                ],
            },
            {
                title: w('Filling in the form', 'ফরম পূরণ'),
                abilities: ['users.manage'],
                picture: 'user-form',
                steps: [
                    w('If this person is a member, choose the member.', 'তিনি সদস্য হলে এখান থেকে বেছে নিন।'),
                    w(
                        'Write the mobile number. They sign in with it.',
                        'মোবাইল নম্বর লিখুন। এটি দিয়েই তিনি প্রবেশ করবেন।',
                    ),
                    w(
                        'Give a password for the first time, and tell it only to them.',
                        'প্রথমবারের জন্য একটি পাসওয়ার্ড দিন। শুধু তাঁকেই জানান।',
                    ),
                    w('Choose what they may do.', 'তিনি কী কাজ করবেন তা বেছে নিন।'),
                ],
            },
        ],
        notes: [
            w(
                'When someone stops working here, tap {Deactivate}. They cannot get in any more, and their work stays.',
                'কেউ কাজ ছেড়ে দিলে {Deactivate} চাপুন। তিনি আর ঢুকতে পারবেন না, কিন্তু তাঁর করা কাজ থেকে যাবে।',
            ),
            w(
                'You can also add a photo in the form. If you leave it out, the photo of the member is shown.',
                'ফরমে ছবিও দিতে পারেন। না দিলে সদস্যের ছবিটি দেখা যাবে।',
            ),
            w(
                'If someone forgot the password, open {Edit} and give a new one.',
                'কেউ পাসওয়ার্ড ভুলে গেলে {Edit} খুলে নতুন পাসওয়ার্ড দিন।',
            ),
        ],
    },
    {
        id: 'roles',
        group: 'admin',
        icon: IconShieldLock,
        title: w('Who may do what', 'কে কী করতে পারবেন'),
        intro: w(
            'A role is a set of permissions, such as Accountant. You give people a role, not single permissions.',
            'রোল হলো কয়েকটি অনুমতির সেট, যেমন হিসাবরক্ষক। মানুষকে আলাদা অনুমতি না দিয়ে একটি রোল দেওয়া হয়।',
        ),
        abilities: ['roles.manage'],
        href: '/roles',
        parts: [
            {
                picture: 'roles',
                steps: [
                    w('Make a new role here.', 'নতুন রোল বানাতে এখানে চাপুন।'),
                    w('What a role may do, and how many people have it.', 'রোলটি দিয়ে কী করা যায় এবং কতজনের এটি আছে।'),
                    w(
                        'Change what this role may do. Tick what is allowed.',
                        'এই রোলের অনুমতি বদলাতে এখানে চাপুন। যা করতে পারবেন তাতে টিক দিন।',
                    ),
                ],
            },
        ],
        notes: [
            w(
                'You can give only permissions that you have yourself.',
                'আপনার নিজের যে অনুমতি আছে শুধু সেটিই অন্যকে দিতে পারবেন।',
            ),
        ],
    },
    {
        id: 'import',
        group: 'admin',
        icon: IconFileImport,
        title: w('Bringing members from a file', 'ফাইল থেকে সদস্য আনা'),
        intro: w(
            'If the members are already in an Excel file, you need not write them one by one.',
            'সদস্যদের তালিকা এক্সেলে থাকলে একজন একজন করে লিখতে হবে না।',
        ),
        abilities: ['imports.members'],
        href: '/imports/members',
        parts: [
            {
                picture: 'import',
                steps: [
                    w(
                        'Get the empty file and fill in one member on each line.',
                        'খালি ফাইলটি নামান। প্রতি সারিতে একজন সদস্যের তথ্য লিখুন।',
                    ),
                    w('Tap here and choose the filled file.', 'এখানে চেপে পূরণ করা ফাইলটি বেছে নিন।'),
                    w('Say which column is which.', 'কোন কলামে কী আছে জানান।'),
                    w('Correct or skip the lines that have a problem.', 'যে সারিতে সমস্যা আছে তা ঠিক করুন বা বাদ দিন।'),
                    w(
                        'Accept it at the end. Before that, nothing is added.',
                        'সবশেষে তালিকায় আনুন। তার আগে কিছুই যোগ হয় না।',
                    ),
                ],
            },
        ],
    },
    {
        id: 'setup',
        group: 'admin',
        icon: IconAdjustments,
        title: w('Fees, categories and types', 'চাঁদার হার, খাত ও ধরন'),
        intro: w(
            'These lists are what people choose from in the forms. They seldom change.',
            'ফরমে যা যা বেছে নেওয়া যায় তা এখানে ঠিক করা হয়। এগুলো কমই বদলায়।',
        ),
        abilities: ['setup.finance', 'setup.organization'],
        parts: [
            {
                title: w('The monthly fee', 'মাসিক চাঁদা'),
                abilities: ['setup.finance'],
                picture: 'fee-rates',
                steps: [
                    w(
                        'From which month everyone pays. One member can have another month, on the page {Who owes fees}.',
                        'কোন মাস থেকে সবার চাঁদা ধরা হবে। একজনের আলাদা মাস দেওয়া যায় {Who owes fees} পাতায়।',
                    ),
                    w(
                        'When the fee changes, add a new rate with its first month.',
                        'চাঁদার পরিমাণ বদলালে শুরুর মাসসহ নতুন হার যোগ করুন।',
                    ),
                    w('How much each type of member pays.', 'কোন ধরনের সদস্য কত টাকা দেন।'),
                ],
            },
            {
                title: w('What money is for', 'টাকার খাত'),
                abilities: ['setup.finance'],
                steps: [
                    w(
                        'Open {Categories and funds} in the menu under {Settings}.',
                        'মেনুর {Settings} থেকে {Categories and funds} খুলুন।',
                    ),
                    w('Tap {Add} to add a new one to a list.', 'তালিকায় নতুন কিছু যোগ করতে {Add} চাপুন।'),
                ],
            },
            {
                title: w('Types and positions', 'সদস্যের ধরন ও পদ'),
                abilities: ['setup.organization'],
                steps: [
                    w(
                        'Open {Types, positions and teams} in the menu under {Settings}.',
                        'মেনুর {Settings} থেকে {Types, positions and teams} খুলুন।',
                    ),
                    w('Tap {Add} to add one, or {Edit} to change it.', 'নতুন যোগ করতে {Add}, বদলাতে {Edit} চাপুন।'),
                    w(
                        'Under {Duty}, write what the holder of a position does. The committee page shows it.',
                        '{Duty} ঘরে লিখুন এই পদে থাকলে কী কাজ করতে হয়। কমিটির পাতায় তা দেখা যাবে।',
                    ),
                ],
            },
        ],
        notes: [
            w(
                'What is not needed any more can be made inactive. Old records keep it.',
                'কোনোটি আর না লাগলে নিষ্ক্রিয় করে দিন। পুরোনো হিসাবে সেটি থেকে যাবে।',
            ),
        ],
    },
    {
        id: 'foundation',
        group: 'admin',
        icon: IconBuildingCommunity,
        title: w('Details of the foundation', 'ফাউন্ডেশনের তথ্য'),
        intro: w(
            'The name, address and logo here are printed on every receipt.',
            'এখানকার নাম, ঠিকানা ও লোগো সব রসিদে ছাপা হয়।',
        ),
        abilities: ['settings.manage'],
        href: '/settings',
        parts: [
            {
                picture: 'foundation',
                steps: [
                    w('Change the details here.', 'তথ্য বদলাতে এখানে চাপুন।'),
                    w(
                        'The phone number is also shown on the sign-in page, to call for help.',
                        'এই ফোন নম্বর প্রবেশের পাতায়ও দেখা যায়, যাতে সবাই সাহায্যের জন্য ফোন করতে পারেন।',
                    ),
                    w('Switch off the parts you do not use.', 'যে অংশ লাগে না তা এখান থেকে বন্ধ রাখুন।'),
                ],
            },
        ],
    },
    {
        id: 'log',
        group: 'admin',
        icon: IconHistory,
        title: w('Seeing who did what', 'কে কী করেছেন তা দেখা'),
        intro: w(
            'Every change is kept here. Nobody can delete it.',
            'প্রতিটি পরিবর্তন এখানে লেখা থাকে। কেউ এটি মুছতে পারেন না।',
        ),
        abilities: ['audit.view'],
        href: '/audit-log',
        parts: [
            {
                picture: 'log',
                steps: [
                    w('Choose the days.', 'কোন দিনের কাজ দেখতে চান তা বেছে নিন।'),
                    w('Choose a part of the system or a person.', 'কোন অংশ বা কোন মানুষের কাজ দেখতে চান তা বেছে নিন।'),
                    w('Each line says who did what, and when.', 'প্রতিটি লেখায় থাকে কে, কখন, কী করেছেন।'),
                ],
            },
            {
                title: w('Who signed in, and on which device', 'কে কোন ডিভাইস থেকে ঢুকেছেন'),
                picture: 'sign-ins',
                steps: [
                    w(
                        'Open {Sign-ins and activity} in the menu. Choose a person.',
                        'মেনুতে {Sign-ins and activity} খুলুন। একজন মানুষ বেছে নিন।',
                    ),
                    w(
                        'See the phone or computer, its address on the internet, and the time.',
                        'কোন ফোন বা কম্পিউটার, তার আইপি ঠিকানা আর সময় দেখুন।',
                    ),
                    w(
                        'Tap a name to see every page they opened and everything they changed.',
                        'নামে চাপুন। কোন কোন পাতা খুলেছেন আর কী কী বদলেছেন, সব দেখতে পাবেন।',
                    ),
                ],
            },
        ],
    },
    {
        id: 'questions',
        group: 'help',
        icon: IconQuestionMark,
        title: w('Common questions', 'সাধারণ প্রশ্ন'),
        intro: w(
            'Do not be afraid to try. The system asks before it saves something important.',
            'ভয় পাবেন না। জরুরি কিছু সেভ করার আগে সিস্টেম আপনাকে জিজ্ঞেস করবে।',
        ),
        parts: [
            {
                title: w('I forgot my password', 'পাসওয়ার্ড ভুলে গেছি'),
                steps: [
                    w('Call an administrator. They give you a new one.', 'অ্যাডমিনকে ফোন করুন। তিনি নতুন পাসওয়ার্ড দেবেন।'),
                ],
            },
            {
                title: w('A red message appears', 'লাল লেখা দেখাচ্ছে'),
                steps: [
                    w('Nothing was saved yet. Read the message.', 'এখনো কিছু সেভ হয়নি। লেখাটি পড়ুন।'),
                    w('Correct what it says and tap the button again.', 'যা বলা আছে তা ঠিক করে আবার বোতাম চাপুন।'),
                ],
            },
            {
                title: w('I do not know whether it was saved', 'সেভ হয়েছে কি না বুঝতে পারছি না'),
                steps: [
                    w('A saved payment shows a large tick.', 'টাকা সেভ হলে বড় একটি টিক চিহ্ন দেখায়।'),
                    w(
                        'If you did not see it, look in the list first. Do not write it again at once.',
                        'টিক না দেখলে আগে তালিকায় খুঁজে দেখুন। সঙ্গে সঙ্গে আবার লিখবেন না।',
                    ),
                ],
            },
            {
                title: w('I cannot find a page or button', 'কোনো পাতা বা বোতাম পাচ্ছি না'),
                steps: [
                    w(
                        'It may not belong to your work. Ask an administrator.',
                        'হয়তো সেটির অনুমতি আপনার নেই। অ্যাডমিনকে বলুন।',
                    ),
                ],
            },
            {
                title: w('The internet is gone', 'ইন্টারনেট নেই'),
                steps: [
                    w('Write it on paper for now.', 'আপাতত কাগজে লিখে রাখুন।'),
                    w(
                        'Enter it when the internet is back, with the right day.',
                        'ইন্টারনেট এলে সঠিক তারিখ দিয়ে এখানে লিখুন।',
                    ),
                ],
            },
            {
                title: w('I lost my phone', 'ফোন হারিয়ে গেছে'),
                steps: [
                    w(
                        'Tell an administrator at once, so that they can close your login.',
                        'সঙ্গে সঙ্গে অ্যাডমিনকে জানান, যাতে তিনি আপনার লগইন বন্ধ করতে পারেন।',
                    ),
                ],
            },
        ],
    },
];
