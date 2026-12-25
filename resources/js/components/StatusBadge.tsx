import { Badge } from '@mantine/core';

import type { Text } from '@/lib/i18n';
import { labelOf, statusLabels } from '@/lib/labels';

const colors: Record<string, string> = {
    active: 'green',
    valid: 'green',
    accepted: 'green',
    imported: 'green',
    posted: 'green',
    paid: 'green',
    present: 'green',
    held: 'green',
    completed: 'green',
    ongoing: 'blue',
    approved: 'blue',
    waiting: 'orange',
    pending: 'yellow',
    forming: 'yellow',
    draft: 'yellow',
    checked: 'yellow',
    uploaded: 'yellow',
    duplicate: 'orange',
    planned: 'yellow',
    excused: 'orange',
    suspended: 'orange',
    partial: 'orange',
    unpaid: 'red',
    absent: 'red',
    rejected: 'red',
    error: 'red',
};

/** `labels` is for a list of statuses with its own words. */
export function StatusBadge({ status, labels = statusLabels }: { status: string; labels?: Record<string, Text> }) {
    return (
        <Badge color={colors[status] ?? 'gray.5'} variant="dot">
            {labelOf(labels, status)}
        </Badge>
    );
}
