import type { Choice, Named } from '@/types';

export type ActivityStatus = 'planned' | 'ongoing' | 'completed' | 'cancelled';

/** What ActivityController::details() sends. */
export type Activity = {
    id: number;
    code: string;
    name: string;
    activity_type_id: number;
    type: Named;
    starts_on: string;
    ends_on: string | null;
    location: string | null;
    estimated_budget: string | null;
    spent: string;
    over_budget: boolean;
    status: ActivityStatus;
    description: string | null;
    notes: string | null;
    teams: (Choice & { is_responsible: boolean })[];
};

export type ActivityChoices = {
    types: (Choice & { is_active: boolean })[];
    teams: (Choice & { is_active: boolean })[];
};
