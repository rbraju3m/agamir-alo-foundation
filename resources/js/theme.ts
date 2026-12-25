import {
    Avatar,
    Badge,
    Button,
    createTheme,
    InputWrapper,
    mergeThemeOverrides,
    Modal,
    Paper,
    Table,
    type MantineColorsTuple,
} from '@mantine/core';

import { DIM, type Appearance } from './lib/appearance';

/** Deep green with the gold of first light, after the foundation's name. */
const base = createTheme({
    colors: {
        green: [
            '#eef7f1',
            '#dcece2',
            '#b5d9c2',
            '#8bc5a0',
            '#67b483',
            '#4fa971',
            '#2f8a53',
            '#1f7444',
            '#17603a',
            '#0d472a',
        ],
        gold: [
            '#fff9e6',
            '#fef0c7',
            '#fde08d',
            '#fbcf52',
            '#fbbf24',
            '#f0ae0c',
            '#cf9000',
            '#a77200',
            '#805700',
            '#5a3d00',
        ],
    },
    defaultRadius: 'md',
    fontFamily: "Bangla, 'Noto Sans Bengali Variable', 'Noto Sans', system-ui, sans-serif",
    headings: { fontWeight: '650' },
    components: {
        // The hint comes below the box, so boxes beside each other stay level.
        InputWrapper: InputWrapper.extend({
            defaultProps: { inputWrapperOrder: ['label', 'input', 'description', 'error'] },
        }),
        Paper: Paper.extend({ defaultProps: { withBorder: true, radius: 'lg', shadow: 'xs' } }),
        Modal: Modal.extend({
            // A click beside the window must not throw away what someone wrote.
            defaultProps: {
                centered: true,
                radius: 'lg',
                closeOnClickOutside: false,
                overlayProps: { backgroundOpacity: 0.45, blur: 6 },
                transitionProps: { transition: 'pop' },
            },
            styles: { title: { fontWeight: 650, fontSize: '1.15rem' } },
        }),
        Badge: Badge.extend({ defaultProps: { variant: 'light', tt: 'none', fw: 600, miw: 'max-content' } }),
        Button: Button.extend({ defaultProps: { fw: 600 } }),
        Table: Table.extend({ defaultProps: { verticalSpacing: 'sm', horizontalSpacing: 'md' } }),
    },
});

/** White text must stay readable on every main colour. */
const orange: MantineColorsTuple = [
    '#fff4e6',
    '#ffe8cc',
    '#ffd8a8',
    '#ffc078',
    '#ffa94d',
    '#fd7e14',
    '#f76707',
    '#d9480f',
    '#bf400d',
    '#9a3412',
];

/** The theme with the colour and the background that someone chose. */
export const themeFor = (color: Appearance['color'], dim: boolean) =>
    mergeThemeOverrides(base, {
        primaryColor: color,
        primaryShade: { light: color === 'teal' ? 9 : 8, dark: color === 'teal' ? 9 : 7 },
        colors: { orange, ...(dim && { dark: DIM }) },
        components: { Avatar: Avatar.extend({ defaultProps: { color } }) },
    });
