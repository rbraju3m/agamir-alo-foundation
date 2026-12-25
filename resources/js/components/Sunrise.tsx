import { Box, type BoxProps } from '@mantine/core';
import type { ReactNode } from 'react';

import classes from './Sunrise.module.css';

/** A band in the main colour with the rising sun of the foundation. Its text is white. */
export function Sunrise({ children, ...rest }: BoxProps & { children?: ReactNode }) {
    return (
        <Box className={classes.sky} {...rest}>
            {children}
        </Box>
    );
}
