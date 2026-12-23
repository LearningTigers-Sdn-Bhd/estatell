<?php

namespace App\Http\Middleware;

use App\Data\Navigation\NavItemData;
use App\Data\Navigation\StaffNavigationData;
use App\Data\NightAudit\BusinessDateData;
use App\Data\Onboarding\OnboardingProgressData;
use App\Data\Platform\ImpersonationData;
use App\Data\Portal\PortalSwitcherData;
use App\Data\Property\PropertySummaryData;
use App\Data\Property\ThemePackageData;
use App\Enums\PermissionEnum;
use App\Enums\PropertyStatus;
use App\Enums\ThemePackage;
use App\Features\AiAssistant;
use App\Features\ChannelManager;
use App\Features\DynamicRates;
use App\Features\MarketCalendar;
use App\Features\MykadReader;
use App\Models\CompanyUser;
use App\Models\Property;
use App\Models\PropertyGroup;
use App\Navigation\AccountNavigation;
use App\Navigation\AdminNavigation;
use App\Navigation\GroupNavigation;
use App\Navigation\OwnerNavigation;
use App\Navigation\PartnerNavigation;
use App\Navigation\PortalNavigation;
use App\Navigation\PropertySwitcher;
use App\Navigation\StaffNavigation;
use App\Services\Channels\ChannelRemovalProgress;
use App\Services\Landing\ServicePages;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Onboarding\GoLiveRequests;
use App\Services\Onboarding\OnboardingProgress;
use App\Services\Platform\Impersonation;
use App\Services\Platform\MailTeamPauses;
use App\Services\Staff\StaffProperties;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Laravel\Pennant\Feature;

class HandleInertiaRequests extends Middleware
{
    /** The property a staff user works in on pages with none in the URL, found once per request. */
    private ?Property $defaultProperty = null;

    private bool $defaultPropertyResolved = false;

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $shared = [
            ...parent::share($request),
            'name' => config('app.name'),
            'siteUrl' => ServicePages::url(),
            'auth' => [
                'user' => $user?->is_unit_owner
                    ? $user->only(['id', 'name', 'email', 'email_verified_at', 'created_at', 'updated_at', 'is_unit_owner'])
                    : $user,
            ],
            'isDemo' => app()->environment('demo'),
            'csrfToken' => fn () => csrf_token(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'accountNavigation' => fn () => $user !== null && $request->routeIs('account.*') ? app(AccountNavigation::class)->items($request) : null,
        ];

        if ($user?->is_unit_owner) {
            return [
                ...$shared,
                'property' => null,
                'impersonation' => null,
                'supportTwoFactor' => null,
                'mailPauses' => null,
                'ownerNavigation' => fn () => app(OwnerNavigation::class)->items($request),
                'ownerProperty' => fn () => app(OwnerNavigation::class)->property($request),
                'ownerSwitcher' => fn () => app(OwnerNavigation::class)->switcher($request, $user),
            ];
        }

        return [
            ...$shared,
            'impersonation' => fn () => $this->impersonation($request),
            'supportTwoFactor' => RequireSupportTwoFactor::sharedPropFor($request->user()),
            'docsUrl' => $request->user() !== null ? rtrim((string) config('estatell.docs_url'), '/').'/en/docs' : null,
            'property' => fn () => $this->currentProperty($request),
            'themePackage' => fn () => $this->themePackage($request),
            'businessDate' => fn () => $this->businessDate($request),
            'adminNavigation' => fn () => $request->user()?->is_admin ? app(AdminNavigation::class)->groups() : null,
            'mailPauses' => fn () => $request->user()?->is_admin ? app(MailTeamPauses::class)->current() : null,
            'portalNavigation' => fn () => $request->user()?->is_company_user ? app(PortalNavigation::class)->items($request) : null,
            'portalCompany' => fn () => $this->portalCompany($request),
            'portalSwitcher' => fn () => $request->user()?->is_company_user ? app(PortalNavigation::class)->switcher($request, $request->user()) : null,
            'partnerNavigation' => fn () => $request->user()?->partner_id !== null ? app(PartnerNavigation::class)->items() : null,
            'navigation' => fn () => $this->staffNavigation($request),
            'propertySwitcher' => fn () => app(PropertySwitcher::class)->properties($request, $this->resolveProperty($request)),
            'groupSwitcher' => fn () => app(PropertySwitcher::class)->groups($request),
            'propertyGroup' => fn () => $this->currentGroup($request),
            'channelRemovals' => fn () => app(ChannelRemovalProgress::class)->forUser($request->user()),
            'commandShortcuts' => fn () => $this->commandShortcuts($request),
            'showChatHandovers' => fn () => in_array(true, $this->chatInbox($request), true),
            'chatInbox' => fn () => $this->chatInbox($request),
            'mykadReaderOn' => fn () => $this->mykadReaderOn($request),
            'marketCalendarOn' => fn () => $this->marketCalendarOn($request),
            'dynamicRatesOn' => fn () => $this->dynamicRatesOn($request),
            ...($this->isOnboardingPage($request) ? ['onboarding' => fn () => $this->onboardingProgress($request)] : []),
        ];
    }

    /**
     * Which parts of the Chat handovers inbox the user sees on a property page, with `front-desk.view`: the AI chats
     * when the AI assistant feature is on, and the OTA messages when the Channel Manager is on. The navbar button shows
     * when either is on, the same rule as the nav item. See docs/35-ai-assistant/03-places-and-routes.md#chat-handovers-inbox.
     *
     * @return array{ai: bool, ota: bool}
     */
    private function chatInbox(Request $request): array
    {
        $property = $request->route('property');

        if (! $property instanceof Property || $request->user()?->can(PermissionEnum::FrontDeskView->value) !== true) {
            return ['ai' => false, 'ota' => false];
        }

        return [
            'ai' => Feature::for($property)->active(AiAssistant::class),
            'ota' => Feature::for($property)->active(ChannelManager::class),
        ];
    }

    /**
     * Whether the MyKad Reader chip and guest-row toggles show: on a property page with the MykadReader feature on.
     * See docs/11-guests/05-mykad-reader.md#feature-flag.
     */
    private function mykadReaderOn(Request $request): bool
    {
        $property = $request->route('property');

        return $property instanceof Property && Feature::for($property)->active(MykadReader::class);
    }

    /**
     * Whether the rates pages show the Holidays and events tab: on a property page with the MarketCalendar feature on.
     * See docs/08-rates/05-market-calendar.md#feature-flag.
     */
    private function marketCalendarOn(Request $request): bool
    {
        $property = $request->route('property');

        return $property instanceof Property && Feature::for($property)->active(MarketCalendar::class);
    }

    /**
     * Whether the rates pages show the Dynamic rates tab: on a property page with the DynamicRates feature on.
     * See docs/08-rates/06-dynamic-rates.md#feature-flag.
     */
    private function dynamicRatesOn(Request $request): bool
    {
        $property = $request->route('property');

        return $property instanceof Property && Feature::for($property)->active(DynamicRates::class);
    }

    /**
     * The wizard pages share their progress. The waiting page uses the auth layout and needs none.
     */
    private function isOnboardingPage(Request $request): bool
    {
        return $request->routeIs('onboarding.*') && ! $request->routeIs('onboarding.waiting');
    }

    private function onboardingProgress(Request $request): ?OnboardingProgressData
    {
        $property = $this->resolveProperty($request);

        return $property === null ? null : OnboardingProgressData::forProperty($property, app(OnboardingProgress::class), app(GoLiveRequests::class));
    }

    /**
     * The support banner data while an admin or partner user views a property as its staff, otherwise null.
     */
    private function impersonation(Request $request): ?ImpersonationData
    {
        $impersonation = app(Impersonation::class);
        $supportUser = $impersonation->supportUser();
        $user = $request->user();

        // In group mode the page has no property: the banner names the session's.
        $property = $this->resolveProperty($request) ?? $impersonation->property();

        if ($supportUser === null || $user === null || $property === null) {
            return null;
        }

        if (getPermissionsTeamId() === null) {
            setPermissionsTeamId($property->id);
        }

        return new ImpersonationData(
            supportUserName: $supportUser->name,
            partnerName: $supportUser->partner?->name,
            userName: $user->name,
            userRole: $user->getRoleNames()->first(),
            propertyName: $property->name,
            propertyCode: $property->code,
            minutes: $impersonation->elapsedMinutes(),
            stopUrl: route('impersonation.stop', absolute: false),
            canCorrectMoney: $impersonation->canCorrectMoney(),
            canAddStaff: $impersonation->canAddStaff(),
        );
    }

    /**
     * The staff sidebar for the property in the URL, or for the property the staff user works in on pages without one.
     * Null for admins and for suspended properties.
     */
    private function staffNavigation(Request $request): ?StaffNavigationData
    {
        $user = $request->user();

        if ($user === null || $user->is_admin || $user->partner_id !== null || $user->is_company_user) {
            return null;
        }

        $group = $this->resolveGroup($request);

        if ($group !== null) {
            return app(GroupNavigation::class)->build($group);
        }

        $property = $this->resolveProperty($request);

        if ($property === null || $property->status === PropertyStatus::Suspended) {
            return null;
        }

        // Pages outside /p (account pages) have no permission team yet: use the property the user works in.
        if (getPermissionsTeamId() === null) {
            setPermissionsTeamId($property->id);
        }

        return app(StaffNavigation::class)->build($property, $user, $request->route()?->getName());
    }

    /**
     * The group of the page in group mode, for the navbar identity.
     *
     * @return array{id: int, name: string}|null
     */
    private function currentGroup(Request $request): ?array
    {
        $group = $this->resolveGroup($request);

        return $group === null ? null : ['id' => $group->id, 'name' => $group->name];
    }

    private function resolveGroup(Request $request): ?PropertyGroup
    {
        return app(PropertySwitcher::class)->groupOf($request);
    }

    /**
     * The property in the URL, or the property the signed-in staff user works in on pages without one.
     */
    private function currentProperty(Request $request): ?PropertySummaryData
    {
        $property = $this->resolveProperty($request);

        if ($property === null) {
            return null;
        }

        $forGuest = $request->routeIs('concierge.*');

        // Staff pages colour the property's initials square with its theme package; guests never see it.
        if (! $forGuest) {
            $property->loadMissing('appearanceSetting');
        }

        return PropertySummaryData::fromModel($property, forGuest: $forGuest);
    }

    /**
     * The theme package of a staff page under `/p/{code}`, or null for the default colours. Other pages (portal,
     * sign-in, Concierge, admin, account) always keep the defaults. See docs/02-property/06-appearance.md.
     */
    private function themePackage(Request $request): ?ThemePackageData
    {
        $property = $request->route('property');

        if (! $property instanceof Property || ! in_array(EnsurePropertyAccess::class, $request->route()?->gatherMiddleware() ?? [], true)) {
            return null;
        }

        $package = $property->appearanceSetting?->theme_package;

        return $package === null || $package === ThemePackage::Estatell ? null : ThemePackageData::fromEnum($package);
    }

    /**
     * The current business date of that property. Null until the property goes live, and for admins.
     */
    private function businessDate(Request $request): ?BusinessDateData
    {
        $property = $this->resolveProperty($request);

        if ($property === null || $request->user()?->is_admin || $property->status === PropertyStatus::Suspended) {
            return null;
        }

        $businessDate = app(CurrentBusinessDate::class)->get($property);

        return $businessDate === null ? null : BusinessDateData::fromBusinessDate($businessDate, $property);
    }

    private function resolveProperty(Request $request): ?Property
    {
        if ($request->user()?->is_company_user || $this->resolveGroup($request) !== null) {
            return null;
        }

        $property = $request->route('property');

        if ($property instanceof Property) {
            return $property;
        }

        $user = $request->user();

        if ($user === null || $user->property_id === null) {
            return null;
        }

        if (! $this->defaultPropertyResolved) {
            $this->defaultProperty = app(StaffProperties::class)->defaultFor($user);
            $this->defaultPropertyResolved = true;
        }

        return $this->defaultProperty;
    }

    /**
     * The company and property of the open `/portal/{code}` page, from the link `EnsurePortalAccess` found.
     *
     * @return array{companyName: string, propertyName: string, propertyCode: string, logoUrl: string|null}|null
     */
    private function portalCompany(Request $request): ?array
    {
        $link = $request->attributes->get('portalLink');

        return $link instanceof CompanyUser
            ? ['companyName' => $link->company->name, 'propertyName' => $link->property->name, 'propertyCode' => $link->property->code, 'logoUrl' => PortalSwitcherData::logoUrl($link->property)]
            : null;
    }

    /** @return list<NavItemData> */
    private function commandShortcuts(Request $request): array
    {
        $user = $request->user();
        $property = $user?->is_company_user ? null : $this->resolveProperty($request);

        if ($user === null || $property === null || $property->status !== PropertyStatus::Live) {
            return [];
        }

        setPermissionsTeamId($property->id);

        return $user->can(PermissionEnum::ReservationsManage->value) ? [
            new NavItemData(__('New booking'), route('reservations.new', ['property' => $property->code], absolute: false), 'calendar-check'),
        ] : [];
    }
}
