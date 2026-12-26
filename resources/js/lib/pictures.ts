import {
    IconAmbulance,
    IconBuildingBank,
    IconBus,
    IconCalendarHeart,
    IconCash,
    IconCoinTaka,
    IconDeviceMobile,
    IconGift,
    IconHeartHandshake,
    IconMoonStars,
    IconPrinter,
    IconSchool,
    IconStethoscope,
    IconToolsKitchen2,
    IconUserHeart,
    type Icon,
} from '@tabler/icons-react';

/** The lists belong to the foundation, so a picture is found by a word in the name. The first that fits is used. */
const pictures: [words: RegExp, icon: Icon][] = [
    [/মোবাইল|বিকাশ|রকেট|mobile|bkash|nagad|rocket/i, IconDeviceMobile],
    [/ব্যাংক|bank/i, IconBuildingBank],
    [/নগদ|cash|হাতে/i, IconCash],
    [/চিকিৎসা|ওষুধ|medic/i, IconStethoscope],
    [/শিক্ষা|বই|educat|school/i, IconSchool],
    [/খাদ্য|খাবার|food/i, IconToolsKitchen2],
    [/ঈদ|রমজান|যাকাত|eid|ramadan|zakat/i, IconMoonStars],
    [/ত্রাণ|জরুরি|relief|emergency/i, IconAmbulance],
    [/যাতায়াত|গাড়ি|transport/i, IconBus],
    [/অফিস|office/i, IconPrinter],
    [/অনুষ্ঠান|event/i, IconCalendarHeart],
    [/সদস্য|member/i, IconUserHeart],
    [/গরিব|সহায়তা|assist|help/i, IconHeartHandshake],
    [/অনুদান|দান|donation/i, IconGift],
];

export const pictureOf = (item: { name: string; name_bn: string | null }): Icon => {
    // Keyboards write letters such as য় in two ways that look the same.
    const names = `${item.name} ${item.name_bn ?? ''}`.normalize('NFC');

    return pictures.find(([words]) => new RegExp(words.source.normalize('NFC'), 'i').test(names))?.[1] ?? IconCoinTaka;
};
