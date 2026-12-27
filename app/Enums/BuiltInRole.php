<?php

namespace App\Enums;

/** The roles every installation starts with. */
enum BuiltInRole: string
{
    case SuperAdmin = 'Super Admin';
    case Admin = 'Admin';
    case Accountant = 'Accountant';
    case Approver = 'Approver';

    public function banglaName(): string
    {
        return match ($this) {
            self::SuperAdmin => 'সুপার অ্যাডমিন',
            self::Admin => 'অ্যাডমিন',
            self::Accountant => 'হিসাবরক্ষক',
            self::Approver => 'অনুমোদনকারী',
        };
    }

    /**
     * What the role may do by default, given once when a permission is new. A Super Admin passes every check without a list.
     * Downloads (members.export, transactions.export) are off for every role. A Super Admin switches them on for a role.
     *
     * @return list<Ability>
     */
    public function abilities(): array
    {
        $see = [Ability::MembersView, Ability::AdvisorsView, Ability::CommitteesView, Ability::TeamsView, Ability::ActivitiesView];

        return match ($this) {
            self::SuperAdmin => [],
            self::Admin => [
                ...$see, Ability::MembersCreate, Ability::MembersUpdate, Ability::MembersChangeStatus,
                Ability::MembersSensitive, Ability::AdvisorsManage, Ability::CommitteesManage,
                Ability::TeamsManage, Ability::MeetingsView, Ability::MeetingsManage, Ability::ActivitiesManage,
                Ability::ReportsMembers, Ability::ReportsActivities, Ability::SetupOrganization,
            ],
            self::Accountant => [
                ...$see, Ability::TransactionsView, Ability::IncomeCreate, Ability::IncomePost,
                Ability::ExpensesCreate, Ability::ExpensesPost, Ability::TransfersCreate, Ability::ReversalsRequest,
                Ability::BeneficiariesView, Ability::BeneficiariesManage, Ability::AccountsView, Ability::AccountsManage,
                Ability::AccountsIdentifiers, Ability::AccountsReconcile, Ability::FeesView, Ability::FeesCollect,
                Ability::ReportsFees, Ability::ReportsFinance,
            ],
            self::Approver => [
                ...$see, Ability::MembersApprove, Ability::TransactionsView, Ability::ExpensesApprove, Ability::ReversalsApprove,
                Ability::BeneficiariesView, Ability::AccountsView, Ability::FeesView, Ability::FeesExempt, Ability::MeetingsView,
                Ability::ReportsMembers, Ability::ReportsActivities, Ability::ReportsFees, Ability::ReportsFinance,
            ],
        };
    }
}
