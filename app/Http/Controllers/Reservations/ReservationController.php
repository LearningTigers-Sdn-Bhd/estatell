<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\Registration\PrepareRegistrationCard;
use App\Data\CityLedger\ArInvoiceData;
use App\Data\DoorLocks\UnitDoorPinsData;
use App\Data\Folio\RoutingRulesData;
use App\Data\Keyport\UnitKeyCardsData;
use App\Data\Notifications\GuestEmailCopyData;
use App\Data\Packages\AddDayTripOptionsData;
use App\Data\Packages\AddTripStayOptionsData;
use App\Data\Packages\TripMoneyData;
use App\Data\Payments\PaymentProofData;
use App\Data\Property\CurrencyData;
use App\Data\Registration\RegistrationCardSheetData;
use App\Data\Reservations\BookingDetailsOptionsData;
use App\Data\Reservations\ConfirmationLetterSheetData;
use App\Data\Reservations\PaymentScheduleData;
use App\Data\Reservations\ReservationActivityData;
use App\Data\Reservations\ReservationAddOnData;
use App\Data\Reservations\ReservationListItemData;
use App\Data\Reservations\ReservationMoneyData;
use App\Data\Reservations\ReservationStatusCountData;
use App\Data\Reservations\ReservationUnitData;
use App\Data\Reservations\ReservationUnitOptionData;
use App\Data\Reservations\ReservationViewData;
use App\Data\Reservations\UnitTaxWaiverFormData;
use App\Data\Shared\BadgeData;
use App\Enums\ArInvoiceStatus;
use App\Enums\BillingMode;
use App\Enums\CollectedTaxesPayer;
use App\Enums\FolioStatus;
use App\Enums\Gender;
use App\Enums\IdentityDocumentType;
use App\Enums\Locale;
use App\Enums\LockProvider;
use App\Enums\ManualFolioReason;
use App\Enums\PageOrientation;
use App\Enums\PaymentMode;
use App\Enums\PaymentProofStatus;
use App\Enums\PermissionEnum;
use App\Enums\PosQrSessionKind;
use App\Enums\RemarkKind;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationStatus;
use App\Enums\ReservationViewIcon;
use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\TransactionKind;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Enums\UnitAction;
use App\Enums\UnitStatus;
use App\Features\DoorLocks;
use App\Features\Facilities;
use App\Features\Pos;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Models\ArInvoice;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\PaymentProof;
use App\Models\PosQrSession;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\ReservationView;
use App\Models\Tax;
use App\Models\UnitAddOn;
use App\Models\UnitGuest;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Boats\ReservationBoatSummary;
use App\Services\BookingEngine\TestBookings;
use App\Services\Catalogues\TaxWaivers;
use App\Services\CityLedger\ArInvoiceDetail;
use App\Services\CityLedger\CompanyOptions;
use App\Services\DoorLocks\StayLocks;
use App\Services\DoorLocks\UnitDoorPins;
use App\Services\ExtraBeds\ReservationExtraBeds;
use App\Services\Facilities\ReservationFacilityBookings;
use App\Services\Folio\AddOnBilling;
use App\Services\Folio\FolioStatement;
use App\Services\Folio\FolioVoucher;
use App\Services\Folio\ManualFolioPage;
use App\Services\Folio\ManualLineMenu;
use App\Services\Folio\OldFolioPage;
use App\Services\Folio\RoutingRuleList;
use App\Services\Folio\UnitStayAmountsQuote;
use App\Services\FrontDesk\GroupCheckOutPreview;
use App\Services\Guests\CountryOptions;
use App\Services\Keyport\UnitKeyCards;
use App\Services\Notifications\SentGuestEmails;
use App\Services\Packages\AddTripStayOptions;
use App\Services\Packages\DayTripOptions;
use App\Services\Packages\PricePartsUpdatePlan;
use App\Services\Packages\ReservationPackage;
use App\Services\Packages\ReservationPackageTags;
use App\Services\Packages\TripInvoicing;
use App\Services\Packages\TripLodges;
use App\Services\Packages\TripSummary;
use App\Services\Payments\PaymentReceipt;
use App\Services\Payments\ProofPaymentMethods;
use App\Services\Platform\Impersonation;
use App\Services\Pos\PosReceiptClaimQr;
use App\Services\Property\MigrationWindow;
use App\Services\Registration\RegistrationCardGuests;
use App\Services\Registration\RegistrationCardPageBuilder;
use App\Services\Reservations\AgentBill;
use App\Services\Reservations\BookingSourceOptions;
use App\Services\Reservations\BookingSummary;
use App\Services\Reservations\ConfirmationLetterSheet;
use App\Services\Reservations\MarketSegments;
use App\Services\Reservations\ReservationActivityLog;
use App\Services\Reservations\ReservationBoatSetup;
use App\Services\Reservations\ReservationDirectory;
use App\Services\Reservations\ReservationFilterOptions;
use App\Services\Reservations\ReservationFormOptions;
use App\Services\Reservations\ReservationGuestRows;
use App\Services\Reservations\ReservationOverview;
use App\Services\Reservations\ReservationRoomBox;
use App\Services\Reservations\ReservationUnitRows;
use App\Services\Reservations\ReservationViewFields;
use App\Services\Reservations\ReservationViews;
use App\Services\Reservations\SalesPeople;
use App\Services\Reservations\UnitActionMenu;
use App\Services\Transportation\ReservationTransport;
use App\Services\Transportation\TransportLegAccess;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;
use Spatie\LaravelData\PaginatedDataCollection;

class ReservationController extends Controller
{
    /**
     * List the property's reservations: the saved views as tabs, then search, filters and sorting in the URL.
     */
    public function index(Request $request, Property $property, ReservationDirectory $directory, ReservationViews $viewList, ReservationRoomBox $roomBox, ReservationBoatSummary $boatSummary, BookingSourceOptions $sourceOptions, ReservationFilterOptions $filterOptions, ReservationPackageTags $packageTags, ReservationViewFields $viewFields): Response
    {
        $views = $viewList->all($property);
        $open = $viewList->open($views, $request);
        $businessDate = $directory->defaultStayFrom($property);
        $filters = $directory->filters($property, $request, $open, businessDate: $businessDate);
        $reservations = $directory->paginate($property, $request, $filters);
        $page = $reservations->getCollection();
        $groups = $directory->groupHeadings($property, $filters, $reservations);
        $settings = $property->settings;
        $autoAssign = (bool) $settings?->auto_assign_rooms;
        $listsRooms = $filters->groupBy->listsRooms();
        $openCount = $listsRooms ? $directory->count($property, $filters) : $reservations->total();
        $listed = $page->unique();
        $boxes = $listsRooms ? [] : $roomBox->forReservations($page, $autoAssign);
        $repeats = array_flip($directory->repeatReservationIds($property, $listed));
        $canViewGuest = $request->user()->can(PermissionEnum::GuestsView->value);
        $boats = Transportation::allows($property, TransportMode::Boat) ? $boatSummary->forReservations($listed) : [];
        $packages = $packageTags->forReservations($listed);
        $count = fn (ReservationView $view): int => $view === $open
            ? $openCount
            : $directory->count($property, $directory->filters($property, $request, $view, withStatuses: false, businessDate: $businessDate));
        $viewData = fn (ReservationView $view, ?int $count): ReservationViewData => ReservationViewData::fromModel($view, $viewList->key($view), $count, $viewList->isChanged($view));

        $reservations->setCollection($page->map(function (Reservation $reservation) use ($listsRooms, $roomBox, $autoAssign, $boxes, $repeats, $canViewGuest, $boats, $packages): ReservationListItemData {
            $unit = $listsRooms ? $reservation->units->firstOrFail('id', $reservation->getAttribute('row_unit_id')) : null;

            return ReservationListItemData::fromModel(
                $reservation,
                $unit === null ? $boxes[$reservation->id] : $roomBox->forUnit($unit, $reservation->getAttribute('row_assigned'), $autoAssign),
                isset($repeats[$reservation->id]),
                $canViewGuest,
                $boats[$reservation->id] ?? null,
                $packages[$reservation->id] ?? null,
                $unit,
            );
        }));

        return Inertia::render('reservations/index', [
            'reservations' => ReservationListItemData::collect($reservations, PaginatedDataCollection::class),
            'views' => array_map(fn (ReservationView $view): ReservationViewData => $viewData($view, $count($view)), $viewList->visible($views)),
            'openView' => $viewData($open, $openCount),
            'hiddenViews' => array_values(array_map(
                fn (ReservationView $view): ReservationViewData => $viewData($view, null),
                array_filter($views, fn (ReservationView $view): bool => $view->is_hidden),
            )),
            'canManageViews' => $request->user()->can(PermissionEnum::SettingsManage->value),
            'viewIcons' => ReservationViewIcon::options(),
            'statusOptions' => ReservationStatusCountData::options($directory->statusCounts($property, $filters)),
            'quickDatesFrom' => $businessDate->toDateString(),
            'movementDate' => $open->rule->movement() === null ? null : $filters->stayFrom,
            'filters' => [
                'search' => $filters->search ?? '',
                'tab' => $viewList->key($open),
                'statuses' => array_map(fn (ReservationStatus $status): string => $status->value, $filters->statuses),
                'sources' => array_map(strval(...), $filters->sources),
                'companies' => array_map(strval(...), $filters->companies),
                'salesPeople' => array_map(strval(...), $filters->salesPeople),
                'marketSegments' => array_map(strval(...), $filters->marketSegments),
                'remarks' => array_column($filters->remarks, 'value'),
                'movement' => $filters->everyone ? ReservationDirectory::MOVEMENT_EVERYONE : '',
                'day' => $directory->day($request) ?? '',
                'stay' => $directory->stay($property, $request, $open, $businessDate),
            ],
            'remarkKinds' => array_map(fn (RemarkKind $kind): array => ['value' => $kind->value, 'label' => $kind->shortLabel()], RemarkKind::cases()),
            'sort' => $filters->sort,
            'sorts' => $directory->sortOptions(),
            'groupBy' => $filters->groupBy,
            'groupings' => ReservationGrouping::options(),
            'groups' => $groups,
            'sources' => $sourceOptions->forFilter($property, $filters->sources),
            'filterOptions' => $filterOptions->all($property),
            'currency' => $settings === null ? null : CurrencyData::fromCurrency($settings->currency),
            'hasReservations' => $property->reservations()->exists(),
            'canManage' => $request->user()->can(PermissionEnum::ReservationsManage->value),
            'canImport' => $request->user()->can(PermissionEnum::ReservationsManage->value) && $request->user()->can(PermissionEnum::FolioManual->value),
            'offersTrips' => app(TripLodges::class)->offersTrips($property),
            'layout' => $viewFields->layout($property, $open),
            'canEditLayout' => $request->user()->can(PermissionEnum::SettingsManage->value),
            'canViewReports' => $request->user()->can(PermissionEnum::ReportsView->value),
            'orientationOptions' => PageOrientation::options(),
        ]);
    }

    /**
     * Reservation page, Units tab. `?unit=` picks the unit panel, and an unknown unit falls back to the first.
     * `unitRows` feeds the All view, and `canChangePrice` its Change price button.
     */
    public function show(Request $request, Property $property, Reservation $reservation, ReservationActivityLog $activityLog, UnitActionMenu $actionMenu, ReservationUnitRows $unitRows): Response
    {
        return $this->renderTab($request->user(), $property, $reservation, 'units', function (array $units, Collection $unitModels) use ($request, $property, $reservation, $activityLog, $actionMenu, $unitRows): array {
            $unitId = $request->integer('unit');
            $selected = $unitModels->firstWhere('id', $unitId) ?? $unitModels->first();

            if ($selected === null) {
                return ['unit' => null];
            }

            $data = $this->unitData($request->user(), $property, $reservation, $selected, $activityLog, $actionMenu, withTaxAmounts: true);
            $live = $unitModels->filter(fn (ReservationUnit $unit): bool => $unit->status->holdsInventory());
            $single = $live->count() === 1 ? $live->first() : null;

            return [
                'unit' => $data,
                'unitRows' => $unitRows->rows($unitModels, $units, Transportation::allows($property, TransportMode::Boat)),
                'canChangePrice' => $request->user()->can(PermissionEnum::ReservationsChangePrice->value),
                'doorPins' => $this->doorPins($request->user(), $property, $selected),
                'keyCards' => $this->keyCards($request->user(), $property, $selected),
                'roomQr' => $this->roomQr($request->user(), $property, $selected, $data),
                'lockProviders' => $this->lockProviders($request->user(), $property, $selected),
                'singleUnit' => $single === null ? null : ($single->id === $selected->id ? $data : $this->unitData($request->user(), $property, $reservation, $single, $activityLog, $actionMenu)),
            ];
        });
    }

    /**
     * Which lock systems open the room the unit sleeps in now, for a badge on the stay. Same staff and features as the PINs and cards.
     *
     * @return list<string>
     */
    private function lockProviders(User $user, Property $property, ReservationUnit $unit): array
    {
        if (! ($user->can(PermissionEnum::FrontDeskCheckIn->value) || $user->can(PermissionEnum::SettingsManage->value))) {
            return [];
        }

        $stayLocks = app(StayLocks::class);

        return array_values(array_filter([
            DoorLocks::allows($property, LockProvider::TTLock) && $stayLocks->current($unit)->isNotEmpty() ? LockProvider::TTLock->label() : null,
            DoorLocks::allows($property, LockProvider::ELock) && $stayLocks->currentElock($unit)->isNotEmpty() ? LockProvider::ELock->label() : null,
        ]));
    }

    /**
     * The eLock key cards of the unit, for the same staff and feature as the PINs. Null when the unit has no eLock lock and no card job.
     */
    private function keyCards(User $user, Property $property, ReservationUnit $unit): ?UnitKeyCardsData
    {
        if (! DoorLocks::allows($property, LockProvider::ELock)
            || ! ($user->can(PermissionEnum::FrontDeskCheckIn->value) || $user->can(PermissionEnum::SettingsManage->value))) {
            return null;
        }

        return app(UnitKeyCards::class)->forUnit($unit);
    }

    /**
     * The door PINs of the unit, for staff who check guests in or manage settings. Null when the Door locks feature is off.
     */
    private function doorPins(User $user, Property $property, ReservationUnit $unit): ?UnitDoorPinsData
    {
        if (! DoorLocks::allows($property, LockProvider::TTLock)
            || ! ($user->can(PermissionEnum::FrontDeskCheckIn->value) || $user->can(PermissionEnum::SettingsManage->value))) {
            return null;
        }

        return app(UnitDoorPins::class)->forUnit($unit);
    }

    /**
     * In-room dining QR status and printable welcome QR for a checked-in unit when POS is active.
     *
     * @return array{unitId: int, roomLabel: string, primaryGuest: ?string, hasActiveSession: bool, roomUrl: ?string, qrSvg: ?string}|null
     */
    private function roomQr(User $user, Property $property, ReservationUnit $unit, ReservationUnitData $data): ?array
    {
        if (! Feature::for($property)->active(Pos::class)
            || $unit->status !== UnitStatus::CheckedIn
            || $unit->no_post
            || ! ($user->can(PermissionEnum::FrontDeskCheckIn->value) || $user->can(PermissionEnum::SettingsManage->value))) {
            return null;
        }

        $session = PosQrSession::query()
            ->where('property_id', $property->id)
            ->where('kind', PosQrSessionKind::Room->value)
            ->where('reservation_unit_id', $unit->id)
            ->whereNull('revoked_at')
            ->latest('id')
            ->first();

        $url = $session !== null ? route('qr.room.show', ['token' => $session->token]) : null;

        return [
            'unitId' => $unit->id,
            'roomLabel' => $data->assigned !== [] ? implode(', ', $data->assigned) : $data->roomType,
            'primaryGuest' => $data->primaryGuest,
            'hasActiveSession' => $session !== null,
            'roomUrl' => $url,
            'qrSvg' => $url !== null ? app(PosReceiptClaimQr::class)->svg($url) : null,
        ];
    }

    /**
     * Reservation page, Guests tab.
     */
    public function guests(Request $request, Property $property, Reservation $reservation, ReservationGuestRows $guestRows): Response
    {
        $canManageGuests = $request->user()->can(PermissionEnum::GuestsManage->value);

        return $this->renderTab($request->user(), $property, $reservation, 'guests', fn (array $units): array => [
            'guests' => $guestRows->rows($reservation, $units, $request->user()->can(PermissionEnum::GuestsView->value), $request->user()->can(PermissionEnum::RegistrationCardSign->value), $request->user()->can(PermissionEnum::FolioTransfer->value), $request->user()->can(PermissionEnum::GuestsViewDocuments->value)),
            'canManageGuests' => $canManageGuests,
            'canViewDocuments' => $request->user()->can(PermissionEnum::GuestsViewDocuments->value),
            'identityDocumentTypes' => IdentityDocumentType::options(),
            'countries' => $canManageGuests ? app(CountryOptions::class)->options() : [],
            'genders' => Gender::options(),
            'locales' => Locale::options(),
        ]);
    }

    /**
     * Reservation page, Add-ons tab. Rows are ordered by unit, then service date.
     */
    public function addOns(Request $request, Property $property, Reservation $reservation, AddOnBilling $billing, ReservationExtraBeds $extraBeds): Response
    {
        return $this->renderTab($request->user(), $property, $reservation, 'add-ons', function (array $units, EloquentCollection $models) use ($request, $property, $reservation, $billing, $extraBeds): array {
            $labels = collect($units)->mapWithKeys(fn (ReservationUnitOptionData $unit): array => [$unit->id => $unit->label]);
            $addOns = UnitAddOn::query()
                ->whereIn('reservation_unit_id', $labels->keys()->all())
                ->with(['chargeItem.transactionCode', 'ageGroup', 'folioLine', 'legLinks.unitTransportLeg'])
                ->orderBy('reservation_unit_id')
                ->orderBy('service_date')
                ->orderBy('id')
                ->get();
            $where = $billing->for($reservation, $addOns, $models, $labels->all());

            return [
                'extraBeds' => $extraBeds->for($property, $models, $labels->all(), $request->user()->can(PermissionEnum::GuestsView->value)),
                'addOns' => $addOns
                    ->map(fn (UnitAddOn $addOn): ReservationAddOnData => ReservationAddOnData::fromModel($addOn, $labels[$addOn->reservation_unit_id], $where[$addOn->id]['folio'], $where[$addOn->id]['routedTo']))
                    ->all(),
            ];
        });
    }

    /**
     * Reservation page, Facilities tab: the facility bookings, and what the Book facility Sheet needs.
     * See docs/33-facilities/04-facility-bookings.md#reservation-activities--facilities-tab.
     */
    public function facilities(Request $request, Property $property, Reservation $reservation, ReservationFacilityBookings $facilityBookings): Response
    {
        return $this->renderTab($request->user(), $property, $reservation, 'facilities', function (array $units) use ($request, $property, $reservation, $facilityBookings): array {
            $labels = collect($units)->mapWithKeys(fn (ReservationUnitOptionData $unit): array => [$unit->id => $unit->label])->all();

            return $facilityBookings->tabProps($request->user(), $property, $reservation, $labels);
        });
    }

    /**
     * Reservation page, Transport tab: a row per unit, mode and direction in travel order (a row per part of a transfer
     * in parts), and the routes for the leg Dialog. On a partner lodge's stay of a package, a new transfer starts as In
     * package (`newTransferChargeType`). See docs/24-transportation/06-legs.md#transport-tab.
     */
    public function transport(Request $request, Property $property, Reservation $reservation, ReservationTransport $reservationTransport, ReservationPackage $reservationPackage): Response
    {
        return $this->renderTab($request->user(), $property, $reservation, 'transport', function (array $units, EloquentCollection $models) use ($request, $property, $reservation, $reservationTransport, $reservationPackage): array {
            $labels = collect($units)->mapWithKeys(fn (ReservationUnitOptionData $unit): array => [$unit->id => $unit->label])->all();

            return [
                ...$reservationTransport->tabProps($request->user(), $property, $models, $labels),
                'newTransferChargeType' => $reservationPackage->isPartnerStay($reservation) ? TransportChargeType::Included : null,
                'boatSetup' => Transportation::allows($property, TransportMode::Boat)
                    ? app(ReservationBoatSetup::class)->forUnits($models, $request->user()->can(PermissionEnum::ReservationsManage->value))
                    : [],
            ];
        });
    }

    /** The Transfers tab became the Transport tab in step 11; old links land there. */
    public function redirectToTransport(Property $property, Reservation $reservation): RedirectResponse
    {
        return to_route('reservations.transport', [$property, $reservation]);
    }

    /**
     * Reservation page, Folio tab. `?folio=` picks the folio (an id, or `u{unit id}` for a unit with no folio yet).
     * `routingRules` is an optional prop for the Routing rules Sheet, sent only to a user with `folio.transfer`. `creditInvoice` is an optional prop with the AR invoice page data of a settled folio, read when its credit note Dialog or void Dialog opens and null without the credit note permission or the void and reopen permissions.
     */
    public function folio(Request $request, Property $property, Reservation $reservation, FolioStatement $statement, RoutingRuleList $routingRuleList, ArInvoiceDetail $invoiceDetail, ManualLineMenu $lineMenu, ManualFolioPage $manualPage, OldFolioPage $oldFolioPage): Response
    {
        $canManageRouting = $request->user()->can(PermissionEnum::FolioTransfer->value);

        return $this->renderTab($request->user(), $property, $reservation, 'folio', function (array $units) use ($request, $property, $reservation, $statement, $routingRuleList, $canManageRouting, $invoiceDetail, $lineMenu, $manualPage, $oldFolioPage): array {
            $folioProps = $statement->build($property, $reservation, $units, $request->string('folio')->toString(), [
                'postCharge' => $request->user()->can(PermissionEnum::FolioPostCharge->value),
                'reverse' => $request->user()->can(PermissionEnum::FolioReverse->value),
                'transfer' => $canManageRouting,
                'discount' => $request->user()->can(PermissionEnum::FolioDiscount->value),
                'close' => $request->user()->can(PermissionEnum::FolioClose->value),
                'recordPayment' => $request->user()->can(PermissionEnum::PaymentRecord->value),
                'refund' => app(Impersonation::class)->mayRefund($request->user()),
                'printVoucher' => $request->user()->can(PermissionEnum::FolioPrintVoucher->value),
                'settleCityLedger' => $request->user()->can(PermissionEnum::CityLedgerInvoice->value),
                'changePrice' => $request->user()->can(PermissionEnum::ReservationsChangePrice->value),
                'manual' => $request->user()->can(PermissionEnum::FolioManual->value),
                'viewManual' => $request->user()->can(PermissionEnum::FolioViewManualEntries->value),
            ], $request->user());

            $folio = $folioProps['folio'] ?? null;
            $manual = $folio?->canManageManually === true;

            $settleFolioId = $request->user()->can(PermissionEnum::FolioManual->value) ? $request->session()->get(ReservationFolioManualController::SETTLE_PROMPT_KEY) : null;

            if ($settleFolioId !== null) {
                $request->session()->keep([ReservationFolioManualController::REASON_KEY]);
            }

            return [
                ...$folioProps,
                'settlePastStayUrl' => $settleFolioId === null ? null : route('reservations.folios.manual', ['property' => $property, 'reservation' => $reservation, 'folio' => $settleFolioId]),
                'manualLines' => $manual ? $lineMenu->apply($request->user(), $folio, $property->id, true, fn (): bool => app(MigrationWindow::class)->isOpen($property)) : [],
                'oldFolioUrl' => $oldFolioPage->isAvailable($request->user(), $property, $reservation) ? route('reservations.old-folio', ['property' => $property, 'reservation' => $reservation]) : null,
                'manualFolios' => Inertia::optional(fn (): array => $manual ? $manualPage->folioOptions($reservation) : []),
                'manualTaxes' => Inertia::optional(fn (): array => $manual ? $manualPage->taxOptions($property) : []),
                'voucher' => [
                    'kinds' => array_values(array_filter(TransactionKind::options(), fn (array $kind): bool => $kind['value'] !== TransactionKind::Payment->value)),
                    'maxLines' => FolioVoucher::MAX_LINES,
                ],
                'canManageRouting' => $canManageRouting,
                'eInvoiceCountries' => $folio?->canSubmitEInvoice ? app(CountryOptions::class)->optionsWithMalaysiaFirst() : [],
                'routingRules' => Inertia::optional(fn (): ?RoutingRulesData => $canManageRouting ? $routingRuleList->build($reservation, $units) : null),
                'creditInvoice' => Inertia::optional(function () use ($request, $property, $folioProps, $invoiceDetail): ?ArInvoiceData {
                    $folio = $folioProps['folio'] ?? null;
                    $invoice = $folio?->canCreditArInvoice || $folio?->canVoidAndReopen ? ArInvoice::query()->where('property_id', $property->id)->find($folio->arInvoiceId) : null;

                    return $invoice === null ? null : $invoiceDetail->build($invoice, $request->user());
                }),
            ];
        });
    }

    /**
     * Reservation page, Activity tab: the log, newest first, 25 to a page.
     */
    public function activity(Request $request, Property $property, Reservation $reservation, ReservationActivityLog $activityLog): Response
    {
        return $this->renderTab($request->user(), $property, $reservation, 'activity', fn (): array => [
            'activity' => ReservationActivityData::collect($activityLog->paginate($reservation), PaginatedDataCollection::class),
        ]);
    }

    /**
     * Reservation page, Emails tab: the guest emails sent about this booking, newest first. `guestEmailCopy` is an
     * optional prop with one email as the guest got it (`?copy=` its id), read when its Sheet opens.
     * See docs/38-guest-emails/04-sent-emails.md#emails-tab.
     */
    public function emails(Request $request, Property $property, Reservation $reservation, SentGuestEmails $sentEmails): Response
    {
        return $this->renderTab($request->user(), $property, $reservation, 'emails', fn (): array => [
            'guestEmails' => $sentEmails->forReservation($reservation),
            'guestEmailCopy' => Inertia::optional(fn (): ?GuestEmailCopyData => $sentEmails->copy($property, $request->integer('copy'), $reservation)),
        ]);
    }

    /**
     * The unit as the Units tab shows it, with the actions its status and the user's permissions allow. Only the open
     * unit panel shows the amounts with tax, so the other callers skip that work.
     */
    private function unitData(User $user, Property $property, Reservation $reservation, ReservationUnit $unit, ReservationActivityLog $activityLog, UnitActionMenu $actionMenu, bool $withTaxAmounts = false): ReservationUnitData
    {
        $unit->load(['ratePlan', 'childAges', 'guests.guest', 'nights' => fn ($nights) => $nights->orderBy('date'), 'nights.room', 'nights.bed', 'nights.ratePlan']);
        $unit->setRelation('reservation', $reservation);
        $boatsOn = Transportation::allows($property, TransportMode::Boat);

        if ($boatsOn) {
            $unit->loadMissing('boatTrips.boatDeparture');
        }

        if (Transportation::allows($property, TransportMode::Road)) {
            $unit->loadMissing('transfers');
        }

        $override = $activityLog->priceOverride($reservation, $unit->id, skipBookingPrice: app(ReservationPackage::class)->pricedAtBooking($reservation));

        $canChangePrice = $user->can(PermissionEnum::ReservationsChangePrice->value)
            && in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn, UnitStatus::CheckedOut], true);
        $charged = array_values(FolioLine::query()
            ->whereIn('idempotency_key', $unit->nights->map(fn (UnitNight $night): string => 'night:'.$night->id)->all())
            ->pluck('source_id')
            ->map(intval(...))
            ->all());

        $legAccess = app(TransportLegAccess::class);
        $canManageBoats = $boatsOn && $user->can(PermissionEnum::ReservationsManage->value);

        return ReservationUnitData::fromModel(
            $unit,
            $user->can(PermissionEnum::GuestsView->value),
            $override['reason'] ?? null,
            $override['by'] ?? null,
            $actionMenu->for($user, $unit),
            $canChangePrice,
            $charged,
            canSetBoatIn: $canManageBoats && $legAccess->refusalFor($unit, TransportMode::Boat, TransportDirection::In) === null,
            canSetBoatOut: $canManageBoats && $legAccess->refusalFor($unit, TransportMode::Boat, TransportDirection::Out) === null,
            hasPriceOverride: $override !== null,
            canChangeGuests: $user->can(PermissionEnum::ReservationsManage->value)
                && in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)
                && $unit->stay_type === StayType::Overnight
                && $unit->roomType->sell_unit === SellUnit::Room,
            taxWaiverForm: $this->taxWaiverForm($user, $reservation, $unit),
            canEditRemarks: $user->can(PermissionEnum::ReservationsManage->value),
            stayAmounts: $withTaxAmounts ? app(UnitStayAmountsQuote::class)->for($property, $unit) : null,
        );
    }

    /**
     * The Taxes paid elsewhere Dialog of the unit, for a user who may waive taxes on a unit that can take a waiver.
     */
    private function taxWaiverForm(User $user, Reservation $reservation, ReservationUnit $unit): ?UnitTaxWaiverFormData
    {
        if (! $user->can(PermissionEnum::FolioWaiveTax->value) || ! UnitAction::WaiveTax->isOpenFor($unit->status)) {
            return null;
        }

        $waived = $unit->loadMissing('taxWaivers')->taxWaivers->pluck('tax_id')->all();
        $taxWaivers = app(TaxWaivers::class);
        $taxes = Tax::query()->where('property_id', $unit->property_id)->waivable()->whereNotIn('id', $waived)->orderBy('id')->get()
            ->filter(fn (Tax $tax): bool => $taxWaivers->appliesTo($tax, $unit))
            ->values();

        return UnitTaxWaiverFormData::forReservation($reservation->loadMissing('bookingSource', 'company'), $taxes);
    }

    /**
     * The agent's payment proofs of the reservation. Every tab gets `proofsWaiting`, the count of proofs not checked yet,
     * for the summary card. Only the Folio tab gets the proofs, newest first, and the methods to record one with.
     *
     * @return array{proofsWaiting: int, paymentProofs: list<PaymentProofData>, proofPaymentMethods: list<array{value: string, label: string}>}
     */
    private function paymentProofProps(User $user, Property $property, Reservation $reservation, string $tab): array
    {
        // Only an agent sends proofs, from the portal, so a reservation with no company reads nothing.
        if ($reservation->company_id === null) {
            return ['proofsWaiting' => 0, 'paymentProofs' => [], 'proofPaymentMethods' => []];
        }

        if ($tab !== 'folio') {
            return [
                'proofsWaiting' => PaymentProof::query()->where('reservation_id', $reservation->id)->where('status', PaymentProofStatus::Submitted)->count(),
                'paymentProofs' => [],
                'proofPaymentMethods' => [],
            ];
        }

        $proofs = PaymentProof::query()->where('reservation_id', $reservation->id)->with(['uploader', 'bankAccount'])->latest('id')->get();

        return [
            'proofsWaiting' => $proofs->where('status', PaymentProofStatus::Submitted)->count(),
            'paymentProofs' => array_values($proofs->map(fn (PaymentProof $proof): PaymentProofData => PaymentProofData::fromModel(
                $proof,
                route('reservations.payment-proofs.file', ['property' => $property->code, 'reservation' => $reservation->id, 'paymentProof' => $proof->id], absolute: false),
            ))->all()),
            'proofPaymentMethods' => $proofs->isEmpty() || ! $user->can(PermissionEnum::PaymentRecord->value) ? [] : app(ProofPaymentMethods::class)->options($property),
        ];
    }

    /**
     * The one live unit of a single-unit reservation, so More can offer its Check in and Check out on every tab. Null
     * for a group. The Units tab sets it from the unit it already built.
     *
     * @param  EloquentCollection<int, ReservationUnit>  $units
     */
    private function singleUnitData(User $user, Property $property, Reservation $reservation, Collection $units): ?ReservationUnitData
    {
        $live = $units->filter(fn (ReservationUnit $unit): bool => $unit->status->holdsInventory());

        if ($live->count() !== 1) {
            return null;
        }

        return $this->unitData($user, $property, $reservation, $live->first(), app(ReservationActivityLog::class), app(UnitActionMenu::class));
    }

    /**
     * The card sheet of the guest in `?card=`. Opening it starts a draft when there is none. Null without
     * `registration-card.sign` or for a guest of another reservation.
     */
    private function registrationCard(User $user, Property $property, Reservation $reservation): ?RegistrationCardSheetData
    {
        $unitGuest = UnitGuest::query()
            ->whereRelation('reservationUnit', 'reservation_id', $reservation->id)
            ->find(request()->integer('card'));

        if ($unitGuest === null || ! $user->can(PermissionEnum::RegistrationCardSign->value)) {
            return null;
        }

        $card = app(PrepareRegistrationCard::class)($unitGuest);

        if ($card === null) {
            return RegistrationCardSheetData::withProblem($property, __('This guest cannot have a registration card now.'));
        }

        $builder = app(RegistrationCardPageBuilder::class);
        $page = $builder->build($property, $card, null, $user->can(PermissionEnum::RegistrationCardVoid->value));

        return $page === null
            ? RegistrationCardSheetData::withProblem($property, __('Publish the registration terms first, in Settings.'))
            : RegistrationCardSheetData::forCard($property, $page, $builder->prices($property, $card), app(CountryOptions::class), app(RegistrationCardGuests::class)->for($reservation));
    }

    /**
     * Each tab has its own URL, so the open tab survives a refresh. Every tab gets the header, the summary and the unit
     * list. Only the open tab's own data is read and sent. The form option lists are optional props, read when an
     * overlay opens.
     *
     * @param  'units'|'guests'|'add-ons'|'facilities'|'transport'|'folio'|'emails'|'activity'  $tab
     * @param  callable(list<ReservationUnitOptionData>, EloquentCollection<int, ReservationUnit>): array<string, mixed>  $tabProps
     */
    private function renderTab(User $user, Property $property, Reservation $reservation, string $tab, callable $tabProps): Response
    {
        $canViewGuest = $user->can(PermissionEnum::GuestsView->value);
        $reservation->load(['booker', 'creator', 'salesPerson', 'marketSegment', 'remarks', 'company', 'bookingSource.media', 'bookingSource.otaChannel.media']);
        $reservation->setRelation('property', $property);
        $overview = app(ReservationOverview::class)->build($reservation, $canViewGuest);
        $options = app(ReservationFormOptions::class);
        $hasBoats = Transportation::allows($property, TransportMode::Boat);
        $canManage = $user->can(PermissionEnum::ReservationsManage->value);

        $money = ReservationMoneyData::fromSummary(app(BookingSummary::class)->for($property, $reservation));

        $tripSummary = app(TripSummary::class);
        $tripMoney = $tripSummary->hasOtherStays($reservation) || $tripSummary->hasMoneyElsewhere($reservation) ? $tripSummary->for($property, $reservation) : null;
        $tripInvoicing = app(TripInvoicing::class);
        $invoicedTrip = $tripMoney === null ? null : $tripInvoicing->tripOf($reservation);
        $tripFolios = $invoicedTrip === null ? new EloquentCollection : $tripInvoicing->folios($invoicedTrip);

        return Inertia::render('reservations/show', [
            'reservation' => $overview['reservation'],
            'money' => $money,
            'bookingSummaryTitle' => $property->bookingSummarySetting->title->label(),
            'canPrintConfirmationLetter' => $overview['models']->contains(fn (ReservationUnit $unit): bool => $unit->status->holdsInventory()),
            'confirmationLetter' => Inertia::optional(fn (): ?ConfirmationLetterSheetData => app(ConfirmationLetterSheet::class)->for(
                $property,
                $reservation,
                Locale::tryFrom((string) request()->query('letter_locale')),
                $canManage,
                $user->can(PermissionEnum::SettingsManage->value),
            )),
            'registrationCard' => Inertia::optional(fn (): ?RegistrationCardSheetData => $this->registrationCard($user, $property, $reservation)),
            'testBooking' => app(TestBookings::class)->isTest($reservation) ? BadgeData::fromPaymentMode(PaymentMode::Test) : null,
            'paymentSchedule' => PaymentScheduleData::forReservation($reservation),
            'agentBill' => $reservation->deposit_due_at === null ? null : app(AgentBill::class)->for($reservation),
            'package' => app(ReservationPackage::class)->for($user, $reservation),
            'tripMoney' => $tripMoney === null ? null : TripMoneyData::fromSummary(
                $tripMoney,
                $invoicedTrip,
                $tripFolios->where('status', FolioStatus::Open)->count(),
                $tripFolios->contains(fn (Folio $folio): bool => $folio->reservation_id === $invoicedTrip?->lead_reservation_id && $folio->status === FolioStatus::Open && $folio->payer_company_id !== null),
                $invoicedTrip?->ar_invoice_id === null ? null : ArInvoice::query()->whereKey($invoicedTrip->ar_invoice_id)->where('status', '<>', ArInvoiceStatus::Void)->first(),
            ),
            'canSettleTrip' => $invoicedTrip !== null && $user->can(PermissionEnum::CityLedgerInvoice->value),
            'canInvoiceTrip' => $invoicedTrip !== null && $user->can(PermissionEnum::FolioClose->value),
            'canReopenTripInvoice' => $invoicedTrip !== null && $user->can(PermissionEnum::FolioReopen->value),
            'canPayTrip' => $tripMoney !== null && $user->can(PermissionEnum::PaymentRecord->value),
            'canAddTripStay' => $canManage && app(AddTripStayOptions::class)->isOffered($property, $reservation),
            'addTripStayOptions' => Inertia::optional(fn (): ?AddTripStayOptionsData => $canManage && app(AddTripStayOptions::class)->isOffered($property, $reservation)
                ? app(AddTripStayOptions::class)->for($user, $property, $reservation)
                : null),
            'canAddDayTrip' => $canManage && app(DayTripOptions::class)->isOffered($property, $reservation),
            'addDayTripOptions' => Inertia::optional(fn (): ?AddDayTripOptionsData => $canManage && app(DayTripOptions::class)->isOffered($property, $reservation)
                ? app(DayTripOptions::class)->for($user, $property, $reservation)
                : null),
            ...$this->paymentProofProps($user, $property, $reservation, $tab),
            'units' => $overview['units'],
            'tab' => $tab,
            'autoAssignRooms' => (bool) $property->settings?->auto_assign_rooms,
            'currency' => CurrencyData::forProperty($property),
            'canViewGuest' => $canViewGuest,
            'canManage' => $user->can(PermissionEnum::ReservationsManage->value),
            'canCheckIn' => $user->can(PermissionEnum::FrontDeskCheckIn->value),
            'canCheckOutAll' => $user->can(PermissionEnum::FrontDeskCheckOut->value) && app(GroupCheckOutPreview::class)->isOffered($overview['models']),
            'receiptPaymentIds' => $user->can(PermissionEnum::PaymentRecord->value) ? app(PaymentReceipt::class)->paymentIdsFor($reservation) : [],
            'singleUnit' => $tab === 'units' ? null : $this->singleUnitData($user, $property, $reservation, $overview['models']),
            'hasBoats' => $hasBoats,
            'hasFacilities' => Feature::for($property)->active(Facilities::class),
            'hasTransfers' => Transportation::allows($property, TransportMode::Road),
            'hasTransport' => Transportation::modes($property) !== [],
            'hasGuestEmails' => $tab === 'emails' || app(SentGuestEmails::class)->reservationHasAny($reservation),
            'hasUnitToCheckIn' => $overview['models']->contains(fn ($unit): bool => $unit->status === UnitStatus::Confirmed),
            'canCancelReservation' => $user->can(PermissionEnum::ReservationsManage->value) && $overview['models']->contains(fn ($unit): bool => $unit->status === UnitStatus::Confirmed),
            'canWaiveFees' => $user->can(PermissionEnum::FrontDeskWaiveFees->value),
            'canWaiveTax' => $user->can(PermissionEnum::FolioWaiveTax->value) && Tax::query()->where('property_id', $property->id)->waivable()->exists(),
            'taxWaiverOptions' => Inertia::optional(fn (): ?UnitTaxWaiverFormData => $user->can(PermissionEnum::FolioWaiveTax->value)
                ? UnitTaxWaiverFormData::forReservation($reservation, Tax::query()->where('property_id', $property->id)->waivable()->orderBy('id')->get())
                : null),
            'canUpdatePriceParts' => $user->can(PermissionEnum::ReservationsChangePrice->value)
                && ($overview['models']->loadMissing('ratePlan')->contains(fn (ReservationUnit $unit): bool => $unit->ratePlan?->fixed_nights !== null) || Feature::for($property)->active(Facilities::class))
                && app(PricePartsUpdatePlan::class)->isOffered($reservation),
            'canOverrideRestrictions' => $user->can(PermissionEnum::RatesOverrideRestrictions->value),
            'billingModes' => BillingMode::options(),
            'collectedTaxesPayers' => CollectedTaxesPayer::options(),
            'manualReasons' => ManualFolioReason::options(),
            'canViewCompany' => $user->can(PermissionEnum::CompanyView->value),
            'canOverrideCredit' => $user->can(PermissionEnum::CompanyCreditOverride->value),
            'companies' => Inertia::optional(fn () => $user->can(PermissionEnum::CompanyView->value) ? app(CompanyOptions::class)->active($property) : []),
            'bookingDetailsOptions' => Inertia::optional(fn (): ?BookingDetailsOptionsData => $canManage
                ? BookingDetailsOptionsData::forReservation($reservation, $user->can(PermissionEnum::CompanyView->value))
                : null),
            'salesPeople' => Inertia::optional(fn () => $canManage ? app(SalesPeople::class)->options($property) : []),
            'marketSegments' => Inertia::optional(fn () => $canManage ? app(MarketSegments::class)->options($property) : []),
            'hasMarketSegments' => $property->marketSegments()->exists(),
            'remarkKinds' => RemarkKind::options(),
            'addUnitOptions' => Inertia::optional(fn () => $options->addUnit($property)),
            'chargeItems' => Inertia::optional(fn () => $options->chargeItems($property)),
            'chargeCodes' => Inertia::optional(fn () => $options->chargeCodes($property)),
            'folioDiscounts' => Inertia::optional(fn () => $options->folioDiscounts($property, $user->can(PermissionEnum::FolioDiscountOpen->value))),
            'paymentOptions' => Inertia::optional(fn () => $options->payments($property, $user)),
            'boatDepartures' => Inertia::optional(fn () => $hasBoats ? $options->boatDepartures($property) : []),
            'boatSetup' => Inertia::optional(fn () => $hasBoats ? app(ReservationBoatSetup::class)->forUnits($overview['models'], $canManage) : []),
            ...$tabProps($overview['units'], $overview['models']),
        ]);
    }
}
