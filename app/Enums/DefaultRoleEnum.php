<?php

namespace App\Enums;

/**
 * Roles seeded for every property, with their default permissions. The Owner role always holds every permission.
 */
enum DefaultRoleEnum: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case FrontDesk = 'front_desk';
    case Housekeeping = 'housekeeping';
    case Finance = 'finance';

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('Owner'),
            self::Manager => __('Manager'),
            self::FrontDesk => __('Front desk'),
            self::Housekeeping => __('Housekeeping'),
            self::Finance => __('Finance'),
        };
    }

    /**
     * What the role mostly does, in a line the owner can read when choosing a role.
     */
    public function description(): string
    {
        return match ($this) {
            self::Owner => __('Full access to everything.'),
            self::Manager => __('Runs the property: bookings, rates, rooms, staff, refunds and reports.'),
            self::FrontDesk => __('Handles guests: bookings, check-in and out, payments and room status.'),
            self::Housekeeping => __('Keeps rooms ready: sees and updates room status.'),
            self::Finance => __('Handles money: payments, refunds, city ledger and reports.'),
        };
    }

    /**
     * @return list<PermissionEnum>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => PermissionEnum::cases(),
            self::Manager => [PermissionEnum::GuestRequestsView, PermissionEnum::GuestRequestsManage, PermissionEnum::GuestRequestsResolve, PermissionEnum::AiChatsClose, PermissionEnum::SettingsManage, PermissionEnum::StaffView, PermissionEnum::StaffManage, PermissionEnum::RoomsView, PermissionEnum::RoomsManage, PermissionEnum::RoomsBlock, PermissionEnum::RatesView, PermissionEnum::RatesManage, PermissionEnum::RatesOverrideRestrictions, PermissionEnum::ChannelView, PermissionEnum::ChannelReply, PermissionEnum::GuestsView, PermissionEnum::GuestsManage, PermissionEnum::GuestsBlacklist, PermissionEnum::GuestsViewDocuments, PermissionEnum::GuestsMerge, PermissionEnum::ReservationsView, PermissionEnum::ReservationsManage, PermissionEnum::ReservationsChangePrice, PermissionEnum::FolioPostCharge, PermissionEnum::FolioReverse, PermissionEnum::FolioTransfer, PermissionEnum::FolioDiscount, PermissionEnum::FolioDiscountOpen, PermissionEnum::FolioClose, PermissionEnum::FolioReopen, PermissionEnum::FolioPrintVoucher, PermissionEnum::FolioWaiveTax, PermissionEnum::FolioManual, PermissionEnum::FolioViewManualEntries, PermissionEnum::PaymentRecord, PermissionEnum::PaymentRefund, PermissionEnum::PaymentRefundOtherMethod, PermissionEnum::CompanyView, PermissionEnum::CompanyManage, PermissionEnum::CompanyCreditOverride, PermissionEnum::CityLedgerInvoice, PermissionEnum::CityLedgerCreditNote, PermissionEnum::CityLedgerPayment, PermissionEnum::CityLedgerAllocate, PermissionEnum::OwnerStatementsView, PermissionEnum::OwnerStatementsManage, PermissionEnum::RegistrationCardManageTerms, PermissionEnum::RegistrationCardSign, PermissionEnum::RegistrationCardSendLink, PermissionEnum::RegistrationCardVoid, PermissionEnum::FrontDeskView, PermissionEnum::FrontDeskCheckIn, PermissionEnum::FrontDeskCheckOut, PermissionEnum::FrontDeskCheckInWithoutCard, PermissionEnum::FrontDeskWaiveFees, PermissionEnum::FrontDeskUndoCheckIn, PermissionEnum::FrontDeskUndoCheckOut, PermissionEnum::NightAuditRun, PermissionEnum::NightAuditForce, PermissionEnum::NightAuditReceiveReport, PermissionEnum::ReportsView, PermissionEnum::HousekeepingView, PermissionEnum::HousekeepingUpdate, PermissionEnum::HousekeepingInspect, PermissionEnum::HousekeepingEditTimes, PermissionEnum::EInvoiceView, PermissionEnum::EInvoiceManage, PermissionEnum::PosView, PermissionEnum::PosManage, PermissionEnum::PosResolve, PermissionEnum::MealsRedeem, PermissionEnum::EventsView, PermissionEnum::EventsManage, PermissionEnum::FacilitiesBook, PermissionEnum::PosSell, PermissionEnum::PosShift, PermissionEnum::PosVoid, PermissionEnum::PosDiscount, PermissionEnum::PosRefund, PermissionEnum::PosKds, PermissionEnum::PosMenu, PermissionEnum::PosInventory, PermissionEnum::PosHardware, PermissionEnum::PosReports],
            self::FrontDesk => [PermissionEnum::ChannelReply, PermissionEnum::GuestRequestsView, PermissionEnum::GuestRequestsManage, PermissionEnum::GuestRequestsResolve, PermissionEnum::RoomsBlock, PermissionEnum::RatesView, PermissionEnum::GuestsView, PermissionEnum::GuestsManage, PermissionEnum::GuestsViewDocuments, PermissionEnum::ReservationsView, PermissionEnum::ReservationsManage, PermissionEnum::FolioPostCharge, PermissionEnum::FolioDiscount, PermissionEnum::FolioClose, PermissionEnum::FolioPrintVoucher, PermissionEnum::FolioWaiveTax, PermissionEnum::PaymentRecord, PermissionEnum::PaymentRefund, PermissionEnum::CompanyView, PermissionEnum::RegistrationCardSign, PermissionEnum::RegistrationCardSendLink, PermissionEnum::FrontDeskView, PermissionEnum::FrontDeskCheckIn, PermissionEnum::FrontDeskCheckOut, PermissionEnum::HousekeepingView, PermissionEnum::HousekeepingUpdate, PermissionEnum::HousekeepingInspect, PermissionEnum::HousekeepingEditTimes, PermissionEnum::PosView, PermissionEnum::PosResolve, PermissionEnum::MealsRedeem, PermissionEnum::EventsView, PermissionEnum::EventsManage, PermissionEnum::FacilitiesBook, PermissionEnum::PosSell, PermissionEnum::PosShift, PermissionEnum::PosKds],
            self::Finance => [PermissionEnum::RatesView, PermissionEnum::GuestsView, PermissionEnum::ReservationsView, PermissionEnum::ReservationsChangePrice, PermissionEnum::FolioPostCharge, PermissionEnum::FolioReverse, PermissionEnum::FolioTransfer, PermissionEnum::FolioDiscount, PermissionEnum::FolioDiscountOpen, PermissionEnum::FolioClose, PermissionEnum::FolioReopen, PermissionEnum::FolioPrintVoucher, PermissionEnum::FolioWaiveTax, PermissionEnum::FolioViewManualEntries, PermissionEnum::PaymentRecord, PermissionEnum::PaymentRefund, PermissionEnum::PaymentRefundOtherMethod, PermissionEnum::CompanyView, PermissionEnum::CompanyManage, PermissionEnum::CityLedgerInvoice, PermissionEnum::CityLedgerCreditNote, PermissionEnum::CityLedgerPayment, PermissionEnum::CityLedgerAllocate, PermissionEnum::OwnerStatementsView, PermissionEnum::OwnerStatementsManage, PermissionEnum::ReportsView, PermissionEnum::EInvoiceView, PermissionEnum::EInvoiceManage, PermissionEnum::EventsView, PermissionEnum::PosReports],
            self::Housekeeping => [PermissionEnum::RatesView, PermissionEnum::HousekeepingView, PermissionEnum::HousekeepingUpdate, PermissionEnum::GuestRequestsView, PermissionEnum::GuestRequestsResolve],
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $role): array => ['value' => $role->value, 'label' => $role->label()],
            self::cases(),
        );
    }
}
