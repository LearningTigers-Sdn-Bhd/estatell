declare namespace App {
namespace Data {
namespace Accounting {
export type AccountingConnectionData = {
provider: string,
providerLabel: string,
hasApiKey: boolean,
companySubdomain: string | null,
sandbox: boolean,
guestLedgerAccountCode: string | null,
enabled: boolean,
pushCompanyBilling: boolean,
companyBillingSince: string | null,
lastTestedAt: string | null,
lastError: string | null,
};
export type AccountingDocumentData = {
id: number,
kindLabel: string,
number: string,
companyName: string,
amount: string,
date: string,
status: App.Data.Shared.BadgeData,
externalId: string | null,
error: string | null,
};
export type AccountingMappingData = {
id: number,
code: string,
name: string,
kindLabel: string,
accountCode: string | null,
hint: string | null,
};
export type AccountingProviderData = {
value: string,
label: string,
description: string,
keyLabel: string,
keyHelp: string,
needsCompanySubdomain: boolean,
supportsSandbox: boolean,
};
export type AccountingSetupData = {
status: App.Data.Shared.BadgeData,
providerLabel: string | null,
connectionComplete: boolean,
enabled: boolean,
accountsMapped: number,
accountsTotal: number,
lastTestedAt: string | null,
lastError: string | null,
lastSync: App.Data.Accounting.AccountingSyncData | null,
};
export type AccountingSyncData = {
id: number,
date: string,
status: App.Data.Shared.BadgeData,
externalId: string | null,
error: string | null,
attempts: number,
pushedAt: string | null,
canRetry: boolean,
};
}
namespace AiAssistant {
export type AiAssistantAdminData = {
keyStatus: App.Data.Shared.BadgeData,
scopes: App.Data.AiAssistant.AiScopeData[],
chatApiConnections: number | null,
};
export type AiAssistantSettingsData = {
scopes: App.Data.AiAssistant.AiScopeData[],
hasKey: boolean,
};
export type AiAssistantStatusData = {
maskedKey: string | null,
keyStatus: App.Data.Shared.BadgeData,
checkedAt: string | null,
placesOn: number,
placesTotal: number,
spentUsd: string,
capUsd: string | null,
capPercent: number | null,
chatApiConnections: number | null,
};
export type AiConnectionRowData = {
id: number,
name: string,
lastUsedAt: string | null,
revokedAt: string | null,
canRevoke: boolean,
};
export type AiContactData = {
id: number,
name: string | null,
chatName: string | null,
guestId: number | null,
guestName: string | null,
isGuestArchived: boolean,
phone: string | null,
channelLabel: string,
threads: number,
handovers: number,
firstSeenAt: string,
lastSeenAt: string,
};
export type AiContactMatchData = {
guest: App.Data.Guests.GuestOptionData,
stays: number,
};
export type AiContactRowData = {
id: number,
name: string | null,
isLinked: boolean,
phone: string | null,
channelLabel: string,
threads: number,
handovers: number,
lastSeenAt: string,
};
export type AiGeneralSettingsData = {
hasKey: boolean,
capUsd: string | null,
handoverMessage: string | null,
defaultHandoverMessage: string,
maxQuoteRooms: number,
};
export type AiPromptPartData = {
title: string,
source: string | null,
text: string,
};
export type AiPromptPlaceData = {
value: string,
label: string,
parts: App.Data.AiAssistant.AiPromptPartData[],
rules: App.Data.AiAssistant.AiPromptRuleData[],
};
export type AiPromptRuleData = {
trigger: string,
name: string,
isLocked: boolean,
text: string,
tools: App.Data.AiAssistant.AiPromptToolData[],
leftOut: string | null,
};
export type AiPromptToolData = {
value: string,
label: string,
};
export type AiRuleArrowData = {
id: number,
fromBlockId: number | null,
exit: string,
toBlockId: number,
};
export type AiRuleBlockCanvasData = {
id: number,
kind: string,
kindLabel: string,
name: string,
wording: string | null,
tool: string | null,
exits: string[],
needs: string[],
x: number,
y: number,
};
export type AiRuleCanvasData = {
id: number,
key: string,
trigger: string,
question: string | null,
position: number,
isLocked: boolean,
line: string | null,
blocks: App.Data.AiAssistant.AiRuleBlockCanvasData[],
arrows: App.Data.AiAssistant.AiRuleArrowData[],
source: App.Data.Shared.BadgeData | null,
sourceDescription: string | null,
};
export type AiScopeData = {
scope: App.Enums.AiScope,
kind: App.Enums.AiScopeKind,
label: string,
description: string,
allowed: boolean,
enabled: boolean,
available: boolean,
note: string | null,
};
export type AiTemplateCanvasData = {
id: number,
key: string,
name: string,
liveNumber: number | null,
showsDraft: boolean,
draftUpdatedAt: string | null,
rules: App.Data.AiAssistant.AiRuleCanvasData[],
propertyCount: number,
lockedChanges: number,
testWarnings: string[],
tools: App.Data.AiAssistant.AiToolOptionData[],
};
export type AiTemplateData = {
id: number,
key: string,
name: string,
isDefault: boolean,
status: App.Data.Shared.BadgeData,
liveNumber: number | null,
lastPublishedOn: string | null,
propertiesCount: number,
transitions: {
value: string,
label: string,
}[],
deleteBlockedReason: string | null,
};
export type AiTemplatePreviewData = {
id: number,
name: string,
liveNumber: number | null,
showsDraft: boolean,
ruleCount: number,
leftOutRules: string[],
places: App.Data.AiAssistant.AiPromptPlaceData[],
};
export type AiTemplateTestsData = {
id: number,
name: string,
liveNumber: number | null,
testsDraft: boolean,
leftOutRules: string[],
places: {
value: string,
label: string,
}[],
hasKey: boolean,
example: string,
cases: App.Data.AiAssistant.AiTestCaseRowData[],
run: App.Data.AiAssistant.AiTestRunData | null,
};
export type AiTemplateUpdateData = {
templateName: string,
fromNumber: number,
toNumber: number,
rows: App.Data.AiAssistant.AiTemplateUpdateRowData[],
};
export type AiTemplateUpdateRowData = {
key: string,
kind: App.Data.Shared.BadgeData,
description: string,
label: string,
templateLine: string | null,
propertyLine: string | null,
isChoice: boolean,
ticked: boolean,
};
export type AiTemplateVersionRowData = {
id: number,
number: number,
publishedBy: string | null,
publishedAt: string | null,
isLive: boolean,
};
export type AiTemplateVersionsData = {
id: number,
name: string,
liveNumber: number | null,
hasDraft: boolean,
versions: App.Data.AiAssistant.AiTemplateVersionRowData[],
};
export type AiTestCaseData = {
id: number | null,
name: string,
group: string,
place: string,
teenAgeGroup: boolean,
maxQuoteRooms: number | null,
updatedAt: string | null,
turns: App.Data.AiAssistant.AiTestCaseTurnData[],
};
export type AiTestCasePageData = {
templateId: number,
templateName: string,
case: App.Data.AiAssistant.AiTestCaseData,
fromChat: boolean,
groups: string[],
places: App.Data.AiAssistant.AiTestPlaceData[],
hasKey: boolean,
isRunning: boolean,
result: App.Data.AiAssistant.AiTestResultData | null,
};
export type AiTestCaseRowData = {
id: number,
name: string,
group: string,
place: string,
result: App.Data.AiAssistant.AiTestResultData | null,
};
export type AiTestCaseTurnData = {
message: string,
judgeRule: string | null,
mustUse: string[],
mustNotUse: string[],
saysOneOf: string[][],
neverSays: string[],
};
export type AiTestChatData = {
name: string,
place: string,
isPlainText: boolean,
ranAt: string,
result: App.Data.AiAssistant.AiTestResultData,
runs: App.Data.AiAssistant.AiTestChatRunData[],
};
export type AiTestChatLineData = {
kind: App.Enums.AiTestLineKind,
text: string,
passed: boolean | null,
};
export type AiTestChatRunData = {
number: number,
passed: boolean | null,
lines: App.Data.AiAssistant.AiTestChatLineData[],
};
export type AiTestPlaceData = {
value: string,
label: string,
tools: {
value: string,
label: string,
}[],
};
export type AiTestResultData = {
badge: App.Data.Shared.BadgeData,
isOpen: boolean,
needsAttention: boolean,
isOutdated: boolean,
reason: string | null,
};
export type AiTestRunData = {
isRunning: boolean,
done: number,
total: number,
finishedAt: string | null,
cost: string,
};
export type AiThreadData = {
row: App.Data.AiAssistant.AiThreadRowData,
resolvedAt: string | null,
resolvedByName: string | null,
canResolve: boolean,
canClose: boolean,
messages: Record<string, any>[],
};
export type AiThreadRowData = {
id: string,
place: string,
placeLabel: string,
status: App.Data.Shared.BadgeData,
guestName: string | null,
guestPhone: string | null,
roomNumber: string | null,
reservationId: number | null,
preview: string | null,
hasSummary: boolean,
turns: number,
startedAt: string,
lastMessageAt: string,
escalatedAt: string | null,
};
export type AiToolOptionData = {
value: string,
label: string,
summary: string,
places: string[],
exits: string[],
guestNeeds: string[],
};
export type AiUsageBookingData = {
id: number,
reference: string,
status: App.Data.Shared.BadgeData,
bookedAt: string,
roomTotal: string,
};
export type AiUsageData = {
month: string,
thisMonth: string,
spentUsd: string,
capUsd: string | null,
capPercent: number | null,
turns: number,
threads: number,
places: App.Data.AiAssistant.AiUsagePlaceData[],
languages: App.Data.AiAssistant.AiUsageLanguageData[],
outcomes: App.Data.AiAssistant.AiUsageOutcomeData[],
tools: App.Data.AiAssistant.AiUsageToolData[],
bookings: App.Data.AiAssistant.AiUsageBookingData[],
bookedRoomTotal: string,
currency: App.Data.Property.CurrencyData | null,
};
export type AiUsageLanguageData = {
language: string | null,
threads: number,
};
export type AiUsageOutcomeData = {
outcome: App.Data.Shared.BadgeData,
turns: number,
};
export type AiUsagePlaceData = {
label: string,
turns: number,
spentUsd: string,
};
export type AiUsageToolData = {
label: string,
runs: number,
failures: number,
};
export type ChatApiTabData = {
connections: App.Data.AiAssistant.AiConnectionRowData[],
endpoint: string,
keyStatus: App.Data.Shared.BadgeData,
keyBlocksReplies: boolean,
};
export type PropertyAiRulesData = {
liveNumber: number | null,
showsDraft: boolean,
draftUpdatedAt: string | null,
templateId: number | null,
templateName: string | null,
templateNumber: number | null,
rules: App.Data.AiAssistant.AiRuleCanvasData[],
tools: App.Data.AiAssistant.AiToolOptionData[],
templateOptions: {
value: string,
label: string,
}[],
buildFailed: boolean,
versions: App.Data.AiAssistant.AiTemplateVersionRowData[],
update: App.Data.AiAssistant.AiTemplateUpdateData | null,
};
}
namespace ApiAccess {
export type KioskData = {
id: number,
name: string,
deviceName: string | null,
status: App.Data.Shared.BadgeData,
pairedAt: string | null,
lastUsedAt: string | null,
canRevoke: boolean,
};
export type KioskSettingsData = {
keyMode: string,
walkInEnabled: boolean,
idleTimeoutSeconds: number,
};
}
namespace Boats {
export type BoatBoardGroupData = {
key: string,
kind: string,
direction: string | null,
directionLabel: string | null,
time: string | null,
title: string | null,
times: string | null,
boat: string | null,
inCharge: string | null,
assistants: string[],
taken: number,
seats: number | null,
departureId: number | null,
sailingId: number | null,
hasStored: boolean,
canRemove: boolean,
cancelled: boolean,
isExtra: boolean,
departureGuests: number,
isMain: boolean,
departureBoats: number,
leavesAt: string | null,
arrivesAt: string | null,
pickupPoint: string | null,
timeChanged: boolean,
boatId: number | null,
inChargeId: number | null,
assistantIds: number[],
rows: App.Data.Reports.BoatManifestRow[],
jobs: App.Data.Boats.BoatJobData[],
};
export type BoatCrewMemberData = {
id: number,
name: string,
phone: string | null,
active: boolean,
};
export type BoatData = {
id: number,
name: string,
registration: string | null,
seats: number | null,
active: boolean,
};
export type BoatDepartureData = {
id: number,
routeId: number,
direction: App.Enums.TransportDirection,
leavesAt: string,
arrivesAt: string,
pickupPoint: string | null,
seats: number | null,
chargeItemId: number | null,
fare: App.Data.Boats.BoatFareData | null,
defaultBoatId: number | null,
defaultBoatName: string | null,
inChargeId: number | null,
assistantIds: number[],
crewNames: string[],
active: boolean,
upcomingBookings: number,
meals: string[],
routeName: string | null,
};
export type BoatDepartureOptionData = {
id: number,
direction: string,
leavesAt: string,
propertyTime: string,
pickupPoint: string | null,
seats: number | null,
};
export type BoatFareData = {
id: number,
name: string,
amount: string | null,
active: boolean,
isFare: boolean,
};
export type BoatJobData = {
id: number,
leavesAt: string,
jobType: string,
jobLabel: string,
boatId: number | null,
boat: string | null,
inChargeId: number | null,
inCharge: string | null,
assistantIds: number[],
assistants: string[],
note: string | null,
done: boolean,
};
export type BoatPickData = {
key: string,
direction: string,
departureId: number,
sailingId: number | null,
time: string,
boat: string | null,
taken: number,
seats: number | null,
};
export type BoatSailingCrewData = {
key: string,
time: string,
boatId: number | null,
crewIds: number[],
};
export type BoatSetupUnitData = {
id: number,
label: string,
status: App.Data.Shared.BadgeData,
arrival: string,
departure: string,
arrivalTime: string,
departureTime: string,
canSetBoatIn: boolean,
canSetBoatOut: boolean,
boatIn: App.Data.Boats.UnitBoatTripData | null,
boatOut: App.Data.Boats.UnitBoatTripData | null,
};
export type SailingData = {
boatId: number | null,
inChargeId: number | null,
assistantIds: number[],
setsTimes: boolean,
leavesAt: string | null,
arrivesAt: string | null,
direction: App.Enums.TransportDirection | null,
pickupPoint: string | null,
boatName: string | null,
inChargeName: string | null,
assistantNames: string[],
inChargePhone: string | null,
boatRegistration: string | null,
boatSeats: number | null,
};
export type UnitBoatTripData = {
direction: App.Enums.TransportDirection,
mode: App.Enums.TransportChargeType,
modeLabel: string,
boatDepartureId: number | null,
routeId: number | null,
departureAvailable: boolean,
time: string | null,
note: string | null,
summary: string,
short: string,
};
}
namespace BookingEngine {
export type AdminNearbyPlaceData = {
id: number,
name: string,
googleMapsUrl: string,
status: App.Data.Shared.BadgeData,
statusValue: App.Enums.NearbyPlaceStatus,
propertiesCount: number,
addedBy: string,
createdAt: string,
canApprove: boolean,
canReject: boolean,
};
export type AmenityCategoryData = {
id: number,
name: string,
type: App.Enums.AmenityType,
amenitiesCount: number,
};
export type AmenityData = {
id: number,
name: string,
type: App.Enums.AmenityType,
typeLabel: string,
categoryId: number,
category: string,
active: boolean,
};
export type AmenityPickerData = {
amenities: App.Data.BookingEngine.AmenityData[],
selectedIds: number[],
};
export type BookingReturnAddressData = {
id: number,
url: string,
};
export type BookingSiteChecklistItemData = {
key: string,
label: string,
done: boolean,
detail: string | null,
};
export type BookingWebsiteApiData = {
apiAddress: string,
hasToken: boolean,
tokenCreatedAt: string | null,
tokenLastUsedAt: string | null,
returnAddresses: App.Data.BookingEngine.BookingReturnAddressData[],
returnAddressLimit: number,
docsUrl: string,
};
export type BookingWebsiteDesignData = {
siteTemplateId: number | null,
allowsMainColor: boolean,
mainColor: string | null,
templates: {
value: string,
label: string,
}[],
slots: App.Data.BookingEngine.SiteImageSlotData[],
imageMaxKb: number,
albumPhotos: App.Data.Property.PropertyPhotoData[],
};
export type BookingWebsiteGeneralData = {
mode: string,
published: boolean,
publishedAt: string | null,
slug: string,
slugLocked: boolean,
baseUrl: string,
webAddress: string,
googleMapsUrl: string | null,
checklist: App.Data.BookingEngine.BookingSiteChecklistItemData[],
canPublish: boolean,
paymentMode: string,
};
export type BookingWebsiteHeaderData = {
status: App.Data.Shared.BadgeData,
mode: App.Data.Shared.BadgeData,
testPayments: App.Data.Shared.BadgeData | null,
};
export type BookingWebsiteRatePlanData = {
id: number,
name: string,
bookableOnline: boolean,
roomTypeNames: string[],
};
export type BookingWebsiteSeoData = {
seoTitle: string | null,
seoDescription: string | null,
propertyName: string,
webAddress: string,
};
export type ChosenRoomData = {
roomTypeId: number,
ratePlanId: number,
quantity: number,
};
export type NearbyPlaceSuggestionData = {
id: number,
name: string,
googleMapsUrl: string,
distance: string,
distanceNotes: App.Data.BookingEngine.PlaceDistanceNoteData[],
distanceKm: number,
};
export type NewBookingHoldData = {
arrival: string,
departure: string,
total: string,
guestName: string,
guestEmail: string,
guestPhone: string,
guestNationality: string,
specialRequests: string | null,
lines: App.Data.BookingEngine.NewBookingHoldLineData[],
guestIp: string | null,
};
export type NewBookingHoldLineData = {
roomTypeId: number,
ratePlanId: number,
adults: number,
childAges: number[],
};
export type PlaceDistanceNoteData = {
kind: App.Enums.PlaceDistanceKind,
label: string,
};
export type PropertyNearbyPlaceData = {
id: number,
name: string,
sharedName: string,
displayName: string | null,
description: string | null,
googleMapsUrl: string,
active: boolean,
distance: string | null,
distanceNotes: App.Data.BookingEngine.PlaceDistanceNoteData[],
distanceKm: number | null,
distanceKind: App.Enums.PlaceDistanceKind | null,
};
export type SiteImageSlotData = {
key: string,
label: string,
required: boolean,
fileName: string | null,
url: string | null,
thumbUrl: string | null,
};
export type SiteTemplateData = {
id: number,
key: string,
name: string,
type: App.Enums.SiteTemplateType,
typeLabel: string,
propertyId: number | null,
propertyLabel: string | null,
status: App.Data.Shared.BadgeData,
allowsMainColor: boolean,
previewUrl: string | null,
slots: App.Data.BookingEngine.SiteTemplateSlotData[],
sitesCount: number,
transitions: {
value: string,
label: string,
}[],
};
export type SiteTemplateSlotData = {
key: string,
label: string,
required: boolean,
};
}
namespace Catalogues {
export type BankAccountData = {
id: number,
bankName: string,
accountName: string,
accountNumber: string,
swiftCode: string | null,
active: boolean,
openProofs: number,
};
export type ChargeItemChildPriceData = {
ageGroupId: number,
label: string,
minAge: number,
maxAge: number,
pricing: App.Enums.AgeBandPricing,
value: string | null,
};
export type ChargeItemData = {
id: number,
name: string,
code: string,
category: App.Enums.TransactionCategory,
isStarter: boolean,
description: string | null,
defaultAmount: string | null,
chargingUnit: App.Enums.ChargingUnit,
allowOverride: boolean,
autoAdd: boolean,
autoAddChannels: boolean,
housekeepingItem: boolean,
needsChildPriceReview: boolean,
active: boolean,
taxIds: number[],
codeHistory: App.Data.Catalogues.TransactionCodeVersionData[],
};
export type ChargeItemTaxData = {
id: number,
name: string,
rateType: App.Enums.TaxRateType,
rate: string,
isInclusive: boolean,
foreignGuestsOnly: boolean,
enabled: boolean,
};
export type DiscountChargeData = {
id: number,
code: string,
name: string,
active: boolean,
};
export type DiscountData = {
id: number,
name: string,
code: string,
isStarter: boolean,
type: App.Enums.DiscountType,
value: string | null,
allowOverride: boolean,
scope: App.Enums.DiscountScope,
active: boolean,
transactionCodeIds: number[],
codeHistory: App.Data.Catalogues.TransactionCodeVersionData[],
};
export type PaymentMethodData = {
id: number,
name: string,
type: App.Enums.PaymentMethodType,
typeLabel: string,
transactionCode: string,
code: string,
isSystem: boolean,
surchargeType: App.Enums.SurchargeType,
surchargeValue: string | null,
surchargeChargeItemId: number | null,
surchargeChargeItem: string | null,
requiresReference: boolean,
active: boolean,
codeHistory: App.Data.Catalogues.TransactionCodeVersionData[],
};
export type RoomRevenuePolicyData = {
chargeMode: App.Enums.PolicyChargeMode,
amount: string | null,
percent: string | null,
percentBasis: App.Enums.PolicyRateBasis | null,
appliesTo: App.Enums.PolicyScope,
steps: App.Data.Catalogues.RoomRevenuePolicyStepData[],
ownTaxes: boolean,
taxIds: number[],
textEn: string,
textMs: string,
};
export type RoomRevenuePolicyPreviewData = {
sampleNight: string,
sampleNights: number,
lines: App.Data.Catalogues.RoomRevenuePolicyPreviewLineData[],
};
export type RoomRevenuePolicyPreviewLineData = {
label: string,
free: boolean,
net: string | null,
localTotal: string | null,
foreignTotal: string | null,
steps: string[],
taxBreakdown: App.Data.Catalogues.RoomRevenuePreviewData | null,
};
export type RoomRevenuePolicyStepData = {
daysBefore: number,
amount: string | null,
percent: string | null,
};
export type RoomRevenuePreviewData = {
sampleAmount: string,
refusal: string | null,
localNet: string | null,
foreignNet: string | null,
lines: App.Data.Catalogues.RoomRevenuePreviewLineData[],
localTotal: string | null,
foreignTotal: string | null,
};
export type RoomRevenuePreviewLineData = {
taxId: number,
name: string,
inclusive: boolean,
localAmount: string | null,
foreignAmount: string | null,
};
export type SurchargeChargeItemData = {
id: number,
label: string,
active: boolean,
};
export type TaxData = {
id: number,
name: string,
code: string,
rateType: App.Enums.TaxRateType,
rate: string,
bedRate: string | null,
isInclusive: boolean,
foreignGuestsOnly: boolean,
collectAtCheckIn: boolean,
canBeWaived: boolean,
registrationNumber: string | null,
enabled: boolean,
lhdnTaxType: string | null,
appliesTo: string[],
postingTransactionCode: string,
};
export type TaxInputData = {
name: string,
code: string,
rateType: App.Enums.TaxRateType,
rate: string,
isInclusive: boolean,
foreignGuestsOnly: boolean,
collectAtCheckIn: boolean,
canBeWaived: boolean,
registrationNumber: string | null,
enabled: boolean,
lhdnTaxType: string | null,
bedRate: string | null,
};
export type TransactionCodeVersionData = {
effectiveFrom: string,
code: string,
name: string,
changedBy: string | null,
};
}
namespace Channels {
export type ChannelAlertData = {
id: number,
event: App.Data.Shared.BadgeData,
bookingId: string | null,
detail: string | null,
createdAt: string,
};
export type ChannelConnectFieldData = {
name: string,
type: unknown,
label: string,
hint: string | null,
placeholder: string | null,
options: string[],
default: string | number | boolean | null,
required: boolean,
hiddenWhenField: string | null,
hiddenWhenValue: string | boolean | null,
};
export type ChannelConnectPageData = {
otaChannelId: number,
otaName: string,
fields: App.Data.Channels.ChannelConnectFieldData[],
values: Record<string, string | boolean | number | null>,
usesContract: boolean,
otaList: App.Data.Platform.AdminOtaListRowData | null,
ownerName: string | null,
ownerEmail: string | null,
ownerPhone: string | null,
};
export type ChannelContractData = {
hotelName: string,
contractName: string,
hotelCode: string,
contractSequence: string | number,
incomingOfficeCode: string | number,
};
export type ChannelEstatellOptionData = {
value: string,
roomTypeId: number,
roomType: string,
ratePlan: string,
perRoom: boolean,
occupancies: number[],
};
export type ChannelMapPageData = {
connectionId: number,
otaName: string,
hotelId: string | null,
usesRates: boolean,
usesPrimary: boolean,
usesType: boolean,
pricingType: string,
rows: App.Data.Channels.ChannelMapRowData[],
options: App.Data.Channels.ChannelEstatellOptionData[],
notOnChannels: number,
unmappedRatePlanId: number | null,
ratePlans: App.Data.Channels.ChannelRatePlanChoiceData[],
};
export type ChannelMapRowData = {
key: string,
roomCode: string,
roomTitle: string,
rateCode: string,
rateTitle: string,
occupancy: number | null,
estatell: string | null,
isPrimary: boolean,
rateType: string | null,
};
export type ChannelOtaRowData = {
otaChannelId: number,
name: string,
hotelId: string | null,
status: App.Data.Shared.BadgeData | null,
connectionId: number | null,
canConnect: boolean,
note: string | null,
lastError: string | null,
canActivate: boolean,
canPause: boolean,
canResume: boolean,
canImport: boolean,
};
export type ChannelRatePlanChoiceData = {
id: number,
name: string,
};
export type ChannelRemovalData = {
key: string,
kind: App.Enums.ChannelRemovalKind,
name: string,
state: App.Enums.ChannelRemovalState,
message: string | null,
updatedAt: string,
};
export type ChannelRevisionData = {
id: number,
bookingCode: string,
channel: string,
kind: App.Data.Shared.BadgeData,
guest: string | null,
arrival: string | null,
departure: string | null,
rooms: number,
reservationReference: string | null,
error: string | null,
saved: boolean,
receivedAt: string,
};
export type ChannelStructurePreviewData = {
rows: App.Data.Channels.ChannelStructureRowData[],
roomTypes: number,
ratePlans: number,
skipped: number,
blockedReason: string | null,
};
export type ChannelStructureRowData = {
roomType: string,
ratePlan: string,
sellMode: string,
support: App.Data.Shared.BadgeData,
detail: string | null,
};
export type ChannelSyncProgressData = {
state: App.Enums.ChannelSyncState,
done: number,
total: number,
message: string | null,
updatedAt: string | null,
waiting: boolean,
};
export type ChannelSyncedRoomTypeData = {
mappingId: number,
name: string,
ratePlans: {
id: number,
name: string,
}[],
};
export type ChannelTabData = {
status: App.Data.Shared.BadgeData,
structureSyncedAt: string | null,
changesSentAt: string | null,
fullSyncedAt: string | null,
pausedUntil: string | null,
waitingChanges: number,
canFullRefresh: boolean,
lastError: string | null,
preview: App.Data.Channels.ChannelStructurePreviewData,
sync: App.Data.Channels.ChannelSyncProgressData,
synced: App.Data.Channels.ChannelSyncedRoomTypeData[],
failedBookings: App.Data.Channels.ChannelRevisionData[],
alerts: App.Data.Channels.ChannelAlertData[],
recentBookings: App.Data.Channels.ChannelRevisionData[],
otas: App.Data.Channels.ChannelOtaRowData[],
};
export type OtaChannelData = {
id: number,
code: string,
name: string,
sortOrder: number,
isActive: boolean,
isOther: boolean,
defaultColor: App.Enums.SwatchColor,
logoUrl: string | null,
logoOriginalUrl: string | null,
adapterCode: string | null,
};
namespace Dashboard {
export type AdminAlertData = {
id: number,
propertyCode: string,
propertyName: string,
event: App.Data.Shared.BadgeData,
detail: string | null,
createdAt: string,
resolvedAt: string | null,
};
export type AdminChannelData = {
id: number,
propertyCode: string,
propertyName: string,
since: string | null,
mappedRates: number,
bookings: number,
removalDate: string | null,
ota: App.Data.Channels.ChannelOtaRowData,
mappings: App.Data.Channels.Dashboard.AdminMappingData[],
};
export type AdminEventData = {
at: string,
ota: string | null,
propertyCode: string,
propertyName: string,
badge: App.Data.Shared.BadgeData,
text: string,
};
export type AdminMappingData = {
roomType: string,
ratePlan: string,
occupancy: number,
otaRoomCode: string,
otaRateCode: string,
};
export type AdminOverviewData = {
properties: number,
live: number,
needAction: number,
bookingsToday: number,
rows: App.Data.Channels.Dashboard.AdminPropertyRowData[],
latest: App.Data.Channels.Dashboard.AdminEventData[],
sources: App.Data.Channels.Dashboard.AdminSourceData[],
period: App.Enums.ChannelDashboardPeriod,
sourcesFrom: string,
sourcesTo: string,
compare: boolean,
};
export type AdminPropertyRowData = {
code: string,
name: string,
live: string[],
notFinished: number,
lastSentAt: string | null,
status: App.Data.Shared.BadgeData,
};
export type AdminSourceData = {
name: string,
bookings: number,
amount: string,
currency: string | null,
share: number,
lastYearBookings: number | null,
lastYearAmount: string | null,
};
export type BookingRevisionData = {
id: number,
kind: App.Data.Shared.BadgeData,
receivedAt: string,
saved: boolean,
};
export type BookingRoomData = {
name: string | null,
ratePlan: string | null,
arrival: string | null,
departure: string | null,
adults: number,
children: number,
amount: string | null,
nights: Record<string, string>,
};
export type BookingRowData = {
id: number,
propertyCode: string,
propertyName: string,
status: App.Data.Shared.BadgeData,
channel: string,
bookingCode: string,
guest: string | null,
arrival: string | null,
departure: string | null,
amount: string | null,
currency: string | null,
collectedBy: string | null,
otaCommission: string | null,
arrivalTime: string | null,
reservationReference: string | null,
reservationUrl: string | null,
receivedAt: string,
bookedAt: string,
error: string | null,
retry: boolean,
rooms: App.Data.Channels.Dashboard.BookingRoomData[],
revisions: App.Data.Channels.Dashboard.BookingRevisionData[],
services: App.Data.Channels.Dashboard.BookingServiceData[],
taxes: App.Data.Channels.Dashboard.BookingTaxData[],
promotions: string[],
};
export type BookingServiceData = {
name: string,
persons: number | null,
nights: number | null,
total: string | null,
};
export type BookingTaxData = {
name: string,
total: string | null,
included: boolean,
collectedByOta: boolean,
};
export type HotelOtaData = {
name: string,
hotelId: string | null,
connection: App.Data.Shared.BadgeData,
mapping: App.Data.Shared.BadgeData,
};
export type InventoryChannelData = {
connectionId: number,
name: string,
occupancy: number,
isLive: boolean,
};
export type InventoryCheckData = {
ok: boolean,
checkedAt: string,
differences: App.Data.Channels.Dashboard.InventoryDifferenceData[],
};
export type InventoryDayData = {
rate: string | null,
stopSell: boolean,
closedToArrival: boolean,
closedToDeparture: boolean,
minStay: number,
maxStay: number,
rates: string[] | null,
};
export type InventoryDifferenceData = {
key: string,
theirs: string | null,
};
export type InventoryGridData = {
from: string,
dates: string[],
rooms: App.Data.Channels.Dashboard.InventoryRoomData[],
};
export type InventoryPlanData = {
id: number,
name: string,
adults: number,
days: App.Data.Channels.Dashboard.InventoryDayData[],
channels: App.Data.Channels.Dashboard.InventoryChannelData[],
};
export type InventoryRoomData = {
id: number,
name: string,
available: (number| null)[],
plans: App.Data.Channels.Dashboard.InventoryPlanData[],
};
export type SentUpdateData = {
id: number,
propertyCode: string,
propertyName: string,
what: string,
roomType: string,
ratePlan: string | null,
dateFrom: string,
dateTo: string,
status: App.Data.Shared.BadgeData,
at: string,
error: string | null,
taskId: string | null,
attempts: number | null,
};
}
namespace Messages {
export type ChannelMessageData = {
id: number,
sender: string,
senderLabel: string,
body: string | null,
attachmentCount: number,
sentBy: string | null,
sentAt: string,
};
export type ChannelThreadData = {
row: App.Data.Channels.Messages.ChannelThreadRowData,
messages: App.Data.Channels.Messages.ChannelMessageData[],
purged: boolean,
canReply: boolean,
};
export type ChannelThreadRowData = {
id: number,
channel: string,
guestName: string | null,
lastMessage: string | null,
lastMessageAt: string | null,
waiting: boolean,
isClosed: boolean,
messageCount: number,
reservationReference: string | null,
reservationUrl: string | null,
};
}
namespace Reviews {
export type ChannelReviewData = {
id: number,
channel: string,
guestName: string | null,
overallScore: string | null,
content: string | null,
scores: App.Data.Channels.Reviews.ChannelReviewScoreData[],
reply: string | null,
repliedAt: string | null,
repliedBy: string | null,
replyError: string | null,
receivedAt: string,
expiresAt: string | null,
canReply: boolean,
reservationReference: string | null,
reservationUrl: string | null,
};
export type ChannelReviewScoreData = {
category: string,
label: string,
score: string,
};
export type ChannelReviewSummaryData = {
count: number,
average: string | null,
unanswered: number,
categories: App.Data.Channels.Reviews.ChannelReviewScoreData[],
};
}
}
namespace CityLedger {
export type AgentPaymentTermsData = {
depositPercent: number,
depositHours: number,
fullPaymentDays: number,
};
export type AgingReportData = {
asAt: string,
rows: App.Data.CityLedger.AgingRowData[],
totals: App.Data.CityLedger.AgingRowData,
};
export type AgingRowData = {
companyId: number | null,
companyName: string,
current: string,
days1to30: string,
days31to60: string,
days61to90: string,
over90: string,
credit: string,
total: string,
};
export type ArAllocationRowData = {
id: number,
paymentId: number,
companyId: number,
receiptNumber: string,
receivedOn: string,
amount: string,
isReversed: boolean,
reversalReason: string | null,
canReverse: boolean,
shares: App.Data.CityLedger.ArAllocationShareData[],
};
export type ArAllocationShareData = {
propertyId: number,
propertyName: string,
amount: string,
};
export type ArInvoiceData = {
row: App.Data.CityLedger.ArInvoiceRowData,
reason: string | null,
creditForNumber: string | null,
creditForId: number | null,
folioNumber: string | null,
reservationId: number | null,
reservationReference: string | null,
credited: string,
creditNotes: App.Data.CityLedger.ArInvoiceRowData[],
lines: App.Data.CityLedger.ArInvoiceLineData[],
allocations: App.Data.CityLedger.ArAllocationRowData[],
creditBlockedBy: App.Data.CityLedger.ArAllocationRowData[],
canVoid: boolean,
canCreditNote: boolean,
canVoidCreditNotes: boolean,
};
export type ArInvoiceLineData = {
postingDate: string,
description: string,
amount: string,
};
export type ArInvoiceRowData = {
id: number,
number: string,
companyId: number,
companyName: string,
type: App.Enums.ArInvoiceType,
typeLabel: string,
issuedOn: string,
dueOn: string | null,
amount: string,
balance: string | null,
status: App.Data.Shared.BadgeData,
overdue: boolean,
migrated: boolean,
};
export type ArPaymentMethodOptionData = {
id: number,
name: string,
requiresReference: boolean,
};
export type ArPaymentReferenceCheckData = {
warning: string | null,
};
export type ArPaymentRowData = {
id: number,
receiptNumber: string,
hasReceipt: boolean,
receivedOn: string,
methodName: string,
reference: string | null,
notes: string | null,
amount: string,
unallocated: string,
isVoided: boolean,
canAllocate: boolean,
canVoid: boolean,
slipUrl: string | null,
};
export type CompanyData = {
id: number,
name: string,
type: App.Enums.CompanyType,
typeLabel: string,
market: App.Enums.CompanyMarket | null,
marketLabel: string | null,
brn: string | null,
tin: string | null,
sstRegistrationNumber: string | null,
billingAddressLine1: string | null,
billingAddressLine2: string | null,
billingCity: string | null,
billingStateCode: string | null,
billingPostalCode: string | null,
billingCountryCode: string | null,
billingAddress: string | null,
profileManagedByCompany: boolean,
contactEmail: string | null,
contactPhone: string | null,
creditLimit: string | null,
paymentTermsDays: number | null,
directBillEnabled: boolean,
paysCollectedTaxes: boolean,
paymentScheduleEnabled: boolean,
agentDepositPercent: number | null,
agentDepositHours: number | null,
agentFullPaymentDays: number | null,
status: App.Data.Shared.BadgeData,
createdAt: string,
portal: App.Data.CityLedger.CompanyPortalData | null,
credit: App.Data.CityLedger.CreditExposureData | null,
};
export type CompanyOptionData = {
id: number,
name: string,
marketLabel: string | null,
paysCollectedTaxes: boolean,
};
export type CompanyPortalData = {
email: string | null,
cancelDays: number | null,
status: App.Data.Shared.BadgeData | null,
hasTempPassword: boolean,
tempPasswordExpired: boolean,
tempPasswordDaysLeft: number | null,
canResend: boolean,
canReset: boolean,
isDisabled: boolean,
};
export type CompanyRateData = {
ratePlanId: number,
name: string,
pricingLabel: string,
atDesk: boolean,
inPortal: boolean,
};
export type CompanyRowData = {
id: number,
name: string,
type: App.Enums.CompanyType,
typeLabel: string,
contactEmail: string | null,
creditLimit: string | null,
paymentTermsDays: number | null,
status: App.Data.Shared.BadgeData,
overLimit: boolean,
};
export type CreditExposureData = {
openAr: string,
inHouse: string,
exposure: string,
limit: string | null,
headroom: string | null,
overLimit: boolean,
};
export type NewArPaymentData = {
paymentMethodId: number,
amount: string,
idempotencyKey: string,
receivedOn: string | null,
reference: string | null,
notes: string | null,
};
export type OpenArInvoiceData = {
id: number,
number: string,
dueOn: string | null,
balance: string,
};
export type StatementBookingPaymentData = {
date: string,
booking: string,
method: string,
reference: string | null,
receipt: string | null,
amount: string,
};
export type StatementData = {
from: string,
to: string,
openingBalance: string,
lines: App.Data.CityLedger.StatementLineData[],
closingBalance: string,
aging: App.Data.CityLedger.AgingRowData,
bookingPayments: App.Data.CityLedger.StatementBookingPaymentData[],
};
export type StatementLineData = {
date: string,
kind: string,
kindLabel: string,
number: string,
description: string | null,
amount: string,
balance: string,
};
}
namespace Commissions {
export type ChannelManagerOnlySummaryData = {
product: App.Enums.PropertyProduct,
current: App.Data.Commissions.ChannelManagerPriceData | null,
isOwn: boolean,
rooms: number,
extraRooms: number,
monthlyFee: string | null,
currency: string,
ownPrices: App.Data.Commissions.ChannelManagerPriceData[],
};
export type ChannelManagerPriceData = {
id: number,
effectiveFrom: string,
monthlyFee: string,
includedRooms: number | null,
extraRoomFee: string,
bookingPercent: string,
status: App.Data.Shared.BadgeData,
};
export type CommissionBookingFilters = {
period: App.Enums.CommissionPeriod,
date: string,
from: string,
to: string,
propertyId: number | null,
service: App.Enums.CommissionService | null,
search: string | null,
};
export type CommissionBookingRowData = {
reservationId: number,
propertyName: string,
bookingReference: string,
sourceName: string,
bookedAt: string,
checkIn: string | null,
checkOut: string | null,
guestName: string,
value: string,
commissions: Record<string, string>,
outstanding: string,
currency: App.Data.Property.CurrencyData | null,
};
export type CommissionEntryInputData = {
type: App.Enums.CommissionEntryType,
amount: string,
dueDate: string | null,
reservationId: number | null,
service: App.Enums.CommissionService | null,
baseAmount: string | null,
rate: string | null,
gatewayPaymentId: number | null,
gatewayRefundId: number | null,
reversesEntryId: number | null,
idempotencyKey: string | null,
reason: string | null,
};
export type CommissionRateData = {
id: number,
service: App.Enums.CommissionService,
serviceLabel: string,
rate: string,
effectiveFrom: string,
status: App.Data.Shared.BadgeData,
};
export type CommissionTotalsData = {
cashLiability: string,
immediatePayable: string,
payableOn: string,
owedToEstatell: string,
propertiesOwing: number,
currency: App.Data.Property.CurrencyData,
};
export type PayoutVoucherData = {
voucher: App.Data.Commissions.PayoutVoucherRowData,
lines: App.Data.Commissions.PayoutVoucherLineData[],
totals: {
label: string,
amount: string,
}[],
bankAccount: {
bankName: string,
accountName: string,
accountNumber: string,
swiftCode: string | null,
} | null,
approvedBy: string | null,
approvedAt: string | null,
paidOn: string | null,
paidReference: string | null,
canApprove: boolean,
canMarkPaid: boolean,
canAdjust: boolean,
};
export type PayoutVoucherLineData = {
id: number,
dueDate: string | null,
reservationId: number | null,
bookingReference: string | null,
label: string,
reason: string | null,
amount: string,
};
export type PayoutVoucherRowData = {
id: number,
number: string,
propertyId: number,
propertyName: string,
periodStart: string,
periodEnd: string,
dueOn: string,
paidOn: string | null,
amount: string,
owedToEstatell: boolean,
currency: App.Data.Property.CurrencyData | null,
status: App.Data.Shared.BadgeData,
};
export type PropertyCommissionPeriodData = {
id: number,
service: App.Enums.CommissionService,
serviceLabel: string,
startsOn: string,
endsOn: string | null,
hasStarted: boolean,
createdBy: string | null,
};
export type PropertyCommissionServiceData = {
service: App.Enums.CommissionService,
label: string,
rate: string | null,
period: App.Data.Commissions.PropertyCommissionPeriodData | null,
};
export type PropertyPayoutSummaryData = {
nextAmount: string,
nextDueOn: string,
lastAmount: string | null,
lastPaidOn: string | null,
lastReference: string | null,
currency: App.Data.Property.CurrencyData,
};
}
namespace Concierge {
export type ConciergeAmenityData = {
name: string,
category: string,
location: string | null,
openingHours: string | null,
feeInformation: string | null,
reservationRequired: boolean,
reservationInstructions: string | null,
guestNotes: string | null,
};
export type ConciergeAmenitySettingsData = {
id: number,
name: string,
category: string,
location: string | null,
openingHours: string | null,
feeInformation: string | null,
reservationRequired: boolean,
reservationInstructions: string | null,
guestNotes: string | null,
};
export type ConciergeBillData = {
lines: App.Data.Concierge.ConciergeBillLineData[],
balance: string,
due: string,
credit: string,
currency: string,
canPay: boolean,
canCheckOut: boolean,
checkOutOpensOn: string | null,
checkOutAsked: boolean,
};
export type ConciergeBillLineData = {
description: string,
amount: string,
kind: string,
date: string,
};
export type ConciergeContactData = {
deskOpen: boolean | null,
deskHours: string | null,
whatsappUrl: string | null,
whatsappNumber: string | null,
afterHoursMessage: string | null,
dutyManagerPhone: string | null,
emergencyPhone: string | null,
emergencyServicesNumber: string | null,
emergencyInstructions: string | null,
deskPhone: string | null,
deskEmail: string | null,
deskExtension: string | null,
};
export type ConciergeContactSettingsData = {
frontDeskOpen24h: boolean,
frontDeskOpensAt: string | null,
frontDeskClosesAt: string | null,
frontDeskWhatsapp: string | null,
afterHoursMessage: string | null,
dutyManagerPhone: string | null,
emergencyPhone: string | null,
emergencyServicesNumber: string | null,
emergencyInstructions: string | null,
frontDeskPhone: string | null,
frontDeskEmail: string | null,
frontDeskExtension: string | null,
};
export type ConciergeDocumentData = {
label: string,
url: string,
};
export type ConciergeEInvoiceBuyerData = {
name: string,
idType: string,
idValue: string,
tin: string,
email: string,
phone: string,
addressLine1: string,
addressLine2: string,
city: string,
postalCode: string,
stateCode: string,
countryCode: string,
};
export type ConciergeEInvoiceData = {
state: App.Enums.ConciergeEInvoiceState,
title: string,
message: string,
invoiceNumber: string | null,
viewUrl: string | null,
buyer: App.Data.Concierge.ConciergeEInvoiceBuyerData | null,
rejection: string | null,
};
export type ConciergeFaqData = {
id: number,
question: string,
answer: string,
topic: string | null,
active: boolean,
};
export type ConciergeGettingHereData = {
directions: string | null,
airportDistanceKm: number | null,
airportTravelMinutes: number | null,
stationDistanceKm: number | null,
stationTravelMinutes: number | null,
cityCentreDistanceKm: number | null,
cityCentreTravelMinutes: number | null,
nearestTransitStop: string | null,
airportTransferOffered: boolean,
airportTransferPrice: string | null,
airportTransferLeadHours: number | null,
pickupPoint: string | null,
shuttleSchedule: string | null,
parkingNotes: string | null,
parkingAvailability: string | null,
parkingType: string | null,
parkingPrice: string | null,
parkingPriceUnit: string | null,
parkingSpaces: number | null,
parkingHeightLimitM: string | null,
parkingEvCharging: boolean,
parkingBookingRequired: boolean,
transportNotes: string | null,
};
export type ConciergeGuestGuidelinesData = {
arrivalInstructions: string | null,
departureInstructions: string | null,
};
export type ConciergeIdentityPrefillData = {
fullName: string | null,
nationalityCode: string | null,
hasDateOfBirth: boolean,
gender: string | null,
documentKind: string | null,
documentNumberHint: string | null,
hideKnown: boolean,
hasName: boolean,
hasPhone: boolean,
hasEmail: boolean,
hasDocumentPhoto: boolean,
};
export type ConciergeOfferData = {
roomTypeId: number,
name: string,
total: string,
currency: string,
};
export type ConciergePinData = {
status: string,
code: string | null,
validFrom: string | null,
validUntil: string | null,
canRetry: boolean,
};
export type ConciergePlaceData = {
name: string,
description: string | null,
mapsUrl: string,
distance: string | null,
distanceKind: App.Enums.PlaceDistanceKind | null,
};
export type ConciergePlanData = {
kind: string,
date: string,
time: string,
title: string,
detail: string | null,
};
export type ConciergePoliciesData = {
checkInTime: string,
checkOutTime: string,
houseRules: string | null,
roomPolicy: string | null,
paymentPolicy: string | null,
otherPolicies: string | null,
smoking: string | null,
pets: string | null,
terms: App.Data.Concierge.ConciergePolicyTermData[],
};
export type ConciergePolicyTermData = {
tab: App.Enums.PolicyTab,
label: string,
text: string,
};
export type ConciergeProfileData = {
addressLine1: string | null,
addressLine2: string | null,
postalCode: string | null,
city: string | null,
googleMapsUrl: string | null,
phone: string | null,
email: string | null,
};
export type ConciergePropertyData = {
name: string,
addressLines: string[],
phone: string | null,
email: string | null,
mapsUrl: string | null,
checkInTime: string,
checkOutTime: string,
about: string | null,
arrivalInstructions: string | null,
departureInstructions: string | null,
transport: App.Data.Concierge.ConciergeTransportData | null,
topics: App.Data.Concierge.ConciergeTopicData[],
};
export type ConciergeQuoteData = {
token: string,
roomTypeName: string,
ratePlanName: string,
arrivalDate: string,
departureDate: string,
nights: number,
adults: number,
childAges: number[],
rooms: App.Data.Concierge.ConciergeQuoteRoomData[],
quotedTotal: string,
total: string | null,
currency: string,
expired: boolean,
};
export type ConciergeQuoteRoomData = {
roomTypeName: string,
adults: number,
childAges: number[],
};
export type ConciergeRequestData = {
id: number,
type: string,
details: string,
status: App.Data.Shared.BadgeData,
openedAt: string,
note: string | null,
};
export type ConciergeStayData = {
token: string,
step: App.Enums.ConciergeStep,
property: App.Data.Property.PropertySummaryData,
guestFirstName: string,
arrivalDate: string,
departureDate: string,
reference: string,
nights: number,
nationalityRequired: boolean,
roomNumber: string | null,
shortfall: string | null,
terms: App.Data.Concierge.ConciergeTermsData | null,
pin: App.Data.Concierge.ConciergePinData | null,
documents: App.Data.Concierge.ConciergeDocumentData[],
canRequestRefund: boolean,
checkOutAsked: boolean,
refundRequest: App.Data.Concierge.ConciergeRequestData | null,
locationRequired: boolean,
identity: App.Data.Concierge.ConciergeIdentityPrefillData | null,
idPhotoRequired: boolean,
eInvoiceUrl: string | null,
checkInTime: string | null,
checkInOpensLater: boolean,
fromQuote: boolean,
plans: App.Data.Concierge.ConciergePlanData[],
};
export type ConciergeTermsData = {
version: number,
text: string,
locale: string,
};
export type ConciergeTopicData = {
id: number,
title: string,
body: string,
active: boolean,
};
export type ConciergeTransportData = {
directions: string | null,
airport: string | null,
station: string | null,
cityCentre: string | null,
nearestTransitStop: string | null,
airportTransferOffered: boolean,
airportTransferPrice: string | null,
airportTransferLead: string | null,
pickupPoint: string | null,
shuttleSchedule: string | null,
parkingNotes: string | null,
parkingAvailability: string | null,
parkingType: string | null,
parkingPrice: string | null,
parkingSpaces: number | null,
parkingHeightLimit: string | null,
parkingEvCharging: boolean,
parkingBookingRequired: boolean,
notes: string | null,
};
export type ConciergeWifiData = {
id: number,
name: string,
password: string | null,
note: string | null,
active: boolean,
primary: boolean,
};
}
namespace Dashboard {
export type ChannelMixCompanyData = {
name: string,
nights: number,
};
export type ChannelMixRowData = {
key: string,
name: string,
type: App.Enums.BookingSourceType,
badge: App.Data.Reservations.BookingSourceBadgeData | null,
nights: number,
share: number,
amount: string,
companies: App.Data.Dashboard.ChannelMixCompanyData[],
};
export type DashboardAccessData = {
canManageReservations: boolean,
canViewReservations: boolean,
canRunNightAudit: boolean,
canViewReports: boolean,
canManageSettings: boolean,
canViewHousekeeping: boolean,
};
export type DashboardAlertData = {
message: string,
};
export type DashboardTilesData = {
date: string,
arrivals: App.Data.Dashboard.UnitCountTileData | null,
departures: App.Data.Dashboard.UnitCountTileData | null,
tonight: App.Data.Dashboard.TonightTileData | null,
month: App.Data.Dashboard.MonthTileData | null,
newBookings: App.Data.Dashboard.NewBookingsTileData | null,
};
export type DashboardTodoData = {
rows: App.Data.Dashboard.DashboardTodoRowData[],
total: number,
date: string,
};
export type DashboardTodoRowData = {
key: string,
kind: string,
label: string,
guest: string,
reference: string,
detail: string,
time: string | null,
action: App.Data.NightAudit.ReadinessActionData,
when: string | null,
};
export type HousekeepingTileData = {
dirty: number,
toInspect: number,
blocked: number,
};
export type LeadTimeBucketData = {
key: string,
units: number,
share: number,
};
export type LeadTimeData = {
average: App.Data.Dashboard.PerformanceKpiData,
units: number,
buckets: App.Data.Dashboard.LeadTimeBucketData[],
};
export type MonthTileData = {
month: string,
from: string,
to: string,
currency: App.Data.Property.CurrencyData | null,
posted: string,
bookedNights: number,
bookedAmount: string,
};
export type NewBookingsTileData = {
bookings: number,
rooms: number,
};
export type PerformanceChannelMixData = {
nights: number,
amount: string,
bySource: App.Data.Dashboard.ChannelMixRowData[],
byType: App.Data.Dashboard.ChannelMixRowData[],
};
export type PerformanceKpiData = {
value: string | null,
previous: string | null,
change: string | null,
};
export type PerformancePeriodData = {
preset: string | null,
month: string | null,
from: string,
to: string,
previousFrom: string,
previousTo: string,
groupBy: string,
presets: {
value: string,
label: string,
}[],
months: string[],
};
export type PerformanceSummaryData = {
currency: App.Data.Property.CurrencyData | null,
hasStays: boolean,
hasAuditFigures: boolean,
occupancy: App.Data.Dashboard.PerformanceKpiData,
adr: App.Data.Dashboard.PerformanceKpiData,
revpar: App.Data.Dashboard.PerformanceKpiData,
leadTime: App.Data.Dashboard.LeadTimeData,
channelMix: App.Data.Dashboard.PerformanceChannelMixData,
trend: App.Data.Dashboard.PerformanceTrendPointData[],
};
export type PerformanceTrendPointData = {
date: string,
occupancy: number | null,
adr: number | null,
revpar: number | null,
previousDate: string | null,
previousOccupancy: number | null,
previousAdr: number | null,
previousRevpar: number | null,
};
export type TodayBookingRowData = {
id: number,
guest: string,
reference: string,
created: string,
rooms: number,
arrival: string | null,
departure: string | null,
url: string,
};
export type TodayBookingsData = {
rows: App.Data.Dashboard.TodayBookingRowData[],
total: number,
date: string,
};
export type TonightNightData = {
date: string,
occupancy: number,
sold: number,
total: number,
};
export type TonightRoomTypeData = {
name: string,
sellUnit: App.Enums.SellUnit,
sold: number,
total: number,
left: number,
};
export type TonightTileData = {
occupancy: number,
roomsFree: number,
bedsFree: number | null,
nights: App.Data.Dashboard.TonightNightData[],
roomTypes: App.Data.Dashboard.TonightRoomTypeData[],
};
export type UnitCountTileData = {
remaining: number,
total: number,
};
}
namespace DoorLocks {
export type DoorCardData = {
id: number,
lockName: string,
cardNumber: string,
status: App.Data.Shared.BadgeData,
endsAt: string,
error: string | null,
canRemove: boolean,
};
export type DoorCardRowData = {
id: number,
label: string,
lockName: string,
cardNumber: string,
status: App.Data.Shared.BadgeData,
startsAt: string,
endsAt: string,
error: string | null,
canRemove: boolean,
guestName: string | null,
reference: string | null,
room: string | null,
};
export type DoorLockConnectionData = {
ttlockUsername: string,
signedIn: boolean,
enabled: boolean,
passcodeMode: string,
passcodeLength: number,
lastTestedAt: string | null,
lastError: string | null,
};
export type DoorLockData = {
id: number,
name: string,
provider: string,
lockNo: string | null,
batteryPercent: number | null,
hasGateway: boolean,
roomId: number | null,
roomNumber: string | null,
syncedAt: string | null,
gatewayName: string | null,
gatewayOnline: boolean | null,
clockDriftSeconds: number | null,
healthCheckedAt: string | null,
};
export type DoorPasscodeData = {
id: number,
lockName: string,
label: string,
kindLabel: string,
status: App.Data.Shared.BadgeData,
code: string | null,
startsAt: string,
endsAt: string,
error: string | null,
revokeNote: string | null,
canRevoke: boolean,
canRetry: boolean,
canReplace: boolean,
guestName: string | null,
reference: string | null,
room: string | null,
};
export type KeyportJobData = {
id: string,
type: string,
created_at: string,
expires_at: string,
payload: Record<string, any>,
};
export type KeyportPairingData = {
device_id: string,
device_token: string,
property_code: string,
property_name: string,
poll_seconds: number,
};
export type LockWithoutPinData = {
name: string,
reason: string | null,
};
export type UnitDoorPinsData = {
passcodes: App.Data.DoorLocks.DoorPasscodeData[],
cards: App.Data.DoorLocks.DoorCardData[],
locksWithoutPin: App.Data.DoorLocks.LockWithoutPinData[],
sendNewPin: boolean,
updating: boolean,
making: boolean,
leavingIds: number[],
syncing: boolean,
canAddCard: boolean,
};
}
namespace Events {
export type EventData = {
id: number,
number: string,
name: string,
payerName: string,
payerPhone: string | null,
payerGuest: App.Data.Guests.GuestOptionData | null,
payerCompanyId: number | null,
startsOn: string,
endsOn: string,
notes: string | null,
status: App.Data.Shared.BadgeData,
canEdit: boolean,
canConfirm: boolean,
canCancel: boolean,
tripReference: string | null,
tripHref: string | null,
};
export type EventRowData = {
id: number,
number: string,
name: string,
payerName: string,
startsOn: string,
endsOn: string,
status: App.Data.Shared.BadgeData,
balance: string,
};
}
namespace ExtraBeds {
export type ExtraBedAssignmentData = {
id: number,
name: string,
room: string,
guest: string | null,
reservationId: number,
reference: string,
startsOn: string,
endsOn: string,
status: App.Data.Shared.BadgeData,
};
export type ExtraBedData = {
id: number,
name: string,
quantity: number,
amount: string | null,
taxIds: number[],
taxNames: string[],
active: boolean,
assignedTonight: number,
};
export type ExtraBedGuestData = {
id: number,
name: string,
};
export type ExtraBedOptionData = {
id: number,
name: string,
amount: string | null,
free: Record<string, number>,
};
export type ExtraBedStockRowData = {
id: number,
name: string,
quantity: number,
active: boolean,
free: number[],
};
export type ExtraBedUnitData = {
id: number,
label: string,
arrival: string,
departure: string,
takesAdult: boolean,
takesChild: boolean,
guests: App.Data.ExtraBeds.ExtraBedGuestData[],
};
export type ReservationExtraBedsData = {
beds: App.Data.ExtraBeds.UnitExtraBedData[],
options: App.Data.ExtraBeds.ExtraBedOptionData[],
units: App.Data.ExtraBeds.ExtraBedUnitData[],
today: string,
};
export type UnitExtraBedData = {
id: number,
unitId: number,
unitLabel: string,
extraBedId: number,
name: string,
startsOn: string,
endsOn: string,
nights: number,
unitAmount: string,
unitGuestId: number | null,
guest: string | null,
started: boolean,
canChange: boolean,
};
}
namespace Facilities {
export type ActivitySessionData = {
slot: App.Data.Facilities.ActivitySlotData,
fromRooms: number,
nonRoom: number,
rows: App.Data.Facilities.ActivitySessionRowData[],
needsVan: boolean,
van: string | null,
};
export type ActivitySessionRowData = {
id: number,
owner: string,
bookingNumber: string,
rooms: string | null,
adults: number,
children: number,
status: App.Data.Shared.BadgeData,
phone: string | null,
stayFrom: string | null,
stayTo: string | null,
inHouse: boolean,
private: boolean,
notes: string | null,
eventNotes: string | null,
dietary: string | null,
package: string | null,
reservationId: number | null,
eventId: number | null,
};
export type ActivitySlotData = {
facilityId: number,
facility: string,
date: string,
startsAt: string,
endsAt: string,
booked: number,
bookings: number,
capacity: number,
unit: string,
bookedBy: App.Enums.FacilityBookedBy,
isSession: boolean,
needsGuide: boolean,
needsBoat: boolean,
guideId: number | null,
boatmanId: number | null,
boatId: number | null,
boatSeats: number | null,
};
export type ActivityVanBookingData = {
id: number,
owner: string | null,
phone: string | null,
reference: string,
rooms: string | null,
adults: number,
children: number,
pax: number,
notes: string | null,
reservationId: number | null,
eventId: number | null,
};
export type ActivityVanSessionData = {
key: string,
facilityId: number,
activity: string,
date: string,
startsAt: string,
endsAt: string,
activityGuide: string | null,
bookings: App.Data.Facilities.ActivityVanBookingData[],
};
export type ChargeToOptionData = {
value: string,
label: string,
};
export type EventLinesQuoteData = {
lines: App.Data.Facilities.FacilityBookingQuoteData[],
amount: string,
tax: string,
total: string,
};
export type FacilityBoatData = {
id: number,
name: string,
seats: number | null,
active: boolean,
upcomingSessions: number,
};
export type FacilityBookingInputData = {
facilityId: number,
bookingDate: string,
startsAt: string,
endsAt: string,
quantity: number,
unitAmount: string | null,
notes: string | null,
chargeTo: string | null,
private: boolean,
children: number,
includedInPackage: boolean,
tourRatePlanId: number | null,
tourAdults: number | null,
tourChildAges: number[],
};
export type FacilityBookingQuoteData = {
amount: string | null,
taxes: App.Data.Facilities.FacilityQuoteTaxData[],
total: string | null,
refusal: string | null,
warning: string | null,
sessions: App.Data.Facilities.FacilitySessionPlacesData[],
breakdown: string | null,
};
export type FacilityBookingRowData = {
id: number,
facilityId: number,
facilityName: string,
bookingDate: string,
startsAt: string,
endsAt: string,
quantity: number,
capacityUnitLabel: string,
unitAmount: string | null,
amount: string | null,
rateBasisLabel: string,
notes: string | null,
status: App.Data.Shared.BadgeData,
canEdit: boolean,
canCancel: boolean,
posted: boolean,
canPostNow: boolean,
chargeTo: string | null,
chargeToLabel: string | null,
private: boolean,
children: number,
includedInPackage: boolean,
tourName: string | null,
};
export type FacilityData = {
id: number,
name: string,
bookedBy: App.Enums.FacilityBookedBy,
kind: App.Enums.FacilityKind,
needsGuide: boolean,
needsBoat: boolean,
needsVan: boolean,
capacity: number,
chargeItemId: number,
amount: string | null,
rateBasis: App.Enums.FacilityRateBasis,
active: boolean,
sessionCount: number,
code: string,
taxIds: number[],
taxNames: string[],
bookedByLabel: string,
unitLabel: string,
rateBasisLabel: string,
privateAmount: string | null,
sessionTimes: string[],
codeHistory: App.Data.Catalogues.TransactionCodeVersionData[],
};
export type FacilityDayCellData = {
facilityId: number,
date: string,
booked: number,
full: boolean,
bookings: number,
tentative: number,
};
export type FacilityDaySessionData = {
startsAt: string | null,
endsAt: string | null,
booked: number | null,
capacity: number,
unit: string,
fromRooms: number,
nonRoom: number,
rows: App.Data.Facilities.ActivitySessionRowData[],
};
export type FacilityFilterOptionData = {
id: number,
name: string,
kind: App.Enums.FacilityKind,
available: boolean,
sessions: App.Data.Facilities.FacilitySessionData[],
};
export type FacilityGuideData = {
id: number,
name: string,
phone: string | null,
active: boolean,
upcomingSessions: number,
};
export type FacilityOptionData = {
id: number,
name: string,
kind: App.Enums.FacilityKind,
bookedBy: App.Enums.FacilityBookedBy,
capacity: number,
capacityUnitLabel: string,
capacityLabel: string,
rateBasisLabel: string,
listPrice: string | null,
sessions: App.Data.Facilities.FacilitySessionData[],
privatePrice: string | null,
};
export type FacilityOwnerEventData = {
id: number,
name: string,
number: string,
startsOn: string,
endsOn: string,
payerName: string,
};
export type FacilityOwnerReservationData = {
id: number,
label: string,
detail: string,
};
export type FacilityQuoteTaxData = {
name: string,
amount: string,
inclusive: boolean,
};
export type FacilitySessionData = {
id: number,
startsAt: string,
endsAt: string,
};
export type FacilitySessionPlacesData = {
startsAt: string,
endsAt: string,
left: number,
};
export type FacilityTimelineRowData = {
id: number,
name: string,
kind: App.Enums.FacilityKind,
capacity: number,
single: boolean,
unit: string,
bookedBy: App.Enums.FacilityBookedBy,
};
export type TourInputData = {
ratePlanId: number,
tourDate: string,
startsAt: string,
endsAt: string,
adults: number,
childAges: number[],
chargeTo: string | null,
overrideTotal: string | null,
overrideReason: string | null,
notes: string | null,
};
export type TourOptionData = {
id: number,
name: string,
facilityId: number,
facilityName: string,
capacity: number,
sessions: App.Data.Facilities.FacilitySessionData[],
stays: string[],
companyIds: number[] | null,
};
}
namespace Folio {
export type CollectedTaxNoteData = {
payer: string,
taxes: string[],
companyId: number | null,
moveLineIds: number[],
moveToFolioId: number | null,
moveTo: string | null,
};
export type CreditMoveData = {
credit: string,
targets: App.Data.Folio.CreditMoveTargetData[],
};
export type CreditMoveTargetData = {
folioId: number,
label: string,
owes: string,
};
export type DiscountQuoteData = {
lines: App.Data.Folio.DiscountQuoteLineData[],
subtotal: string,
amount: string | null,
amountRefusal: string | null,
fingerprint: string,
};
export type DiscountQuoteLineData = {
folioLineId: number,
description: string,
netAmount: string,
share: string | null,
};
export type EditLineData = {
description: string,
amount: string,
quantity: number,
taxIds: number[],
};
export type EditLinePreviewData = {
beforeNet: string,
beforeTax: string,
beforeTotal: string,
afterNet: string | null,
afterTax: string | null,
afterTotal: string | null,
difference: string | null,
taxes: App.Data.Folio.ManualTaxData[],
refusal: string | null,
field: string | null,
};
export type FolioData = {
key: string,
kind: string,
name: string,
status: App.Data.Shared.BadgeData | null,
number: string | null,
invoiceNumber: string | null,
balance: string | null,
projectedTotal: string,
lineCount: number,
rows: App.Data.Folio.FolioRowData[],
canClose: boolean,
canReopen: boolean,
canApplyDiscount: boolean,
canPostCharge: boolean,
postUnits: App.Data.Folio.FolioOptionData[],
postFolios: App.Data.Folio.PostFolioOptionData[],
postRooms: App.Data.Folio.FolioOptionData[],
canMoveCharges: boolean,
canRecordPayment: boolean,
paymentUnitId: number | null,
canPrintVoucher: boolean,
canSettleToCityLedger: boolean,
payerCompanyName: string | null,
paymentPurposes: {
value: string,
label: string,
}[],
defaultPaymentPurpose: string | null,
closedNotice: string | null,
canManageManually: boolean,
settleCreditWarning: string | null,
canPrintInvoice: boolean,
arInvoiceId: number | null,
canOpenArInvoice: boolean,
canCreditArInvoice: boolean,
arInvoiceNumber: string | null,
canVoidAndReopen: boolean,
invoiceVoided: boolean,
voidInvoiceBlockedBy: string | null,
oldSystemTitle: string | null,
oldSystemTotal: string | null,
refundCredit: string | null,
canRefundOtherMethod: boolean,
onlineRefunds: App.Data.Folio.OnlineRefundData[],
eInvoiceSubmissionId: number | null,
eInvoiceStatus: string | null,
eInvoiceStatusLabel: string | null,
eInvoiceStatusTone: string | null,
eInvoiceUuid: string | null,
canSubmitEInvoice: boolean,
payerGuestTin: string | null,
payerGuestIdType: string | null,
payerGuestIdValue: string | null,
payerGuestCity: string | null,
eInvoiceBuyer: Record<string, any> | null,
eInvoiceRejection: {
message: string,
fix: string,
}[],
eInvoiceRequired: boolean,
collectedTaxNote: App.Data.Folio.CollectedTaxNoteData | null,
creditMove: App.Data.Folio.CreditMoveData | null,
paymentCreditWarning: App.Data.Folio.PaymentCreditWarningData | null,
canPostRounding: boolean,
suggestedRounding: string | null,
tripPaymentStart: App.Enums.TripPaymentScope | null,
};
export type FolioDiscountOptionData = {
id: number,
name: string,
type: string,
typeLabel: string,
value: string | null,
scopeLabel: string,
canEnterAmount: boolean,
};
export type FolioDiscountQuoteResponseData = {
quote: App.Data.Folio.DiscountQuoteData,
error: string | null,
};
export type FolioOptionData = {
id: number,
label: string,
};
export type FolioRailItemData = {
key: string,
kind: string,
name: string,
subtitle: string | null,
status: App.Data.Shared.BadgeData | null,
balance: string | null,
};
export type FolioRowData = {
key: string,
state: string,
date: string,
description: string,
level: number,
unit: string | null,
amount: string,
tags: App.Data.Shared.BadgeData[],
lineId: number | null,
actions: string[],
note: string | null,
paymentId: number | null,
refundable: string | null,
hasReceipt: boolean,
kind: App.Enums.TransactionKind | null,
printable: boolean,
unitId: number | null,
unitNightId: number | null,
postedDate: string | null,
methodType: string | null,
receivedOn: string | null,
notes: string | null,
onFolio: App.Data.Folio.FolioOptionData | null,
taxMoveGroup: string | null,
pairFolio: App.Data.Folio.FolioOptionData | null,
posOrderId: number | null,
tripPayment: App.Data.Packages.TripRefundData | null,
};
export type ManualFolioOptionData = {
id: number,
label: string,
unitId: number | null,
purposes: {
value: string,
label: string,
}[],
};
export type ManualFolioPageData = {
reservationId: number,
reference: string,
title: string,
folioId: number,
folioLabel: string,
reason: string | null,
reasonOptions: {
value: string,
label: string,
}[],
currency: App.Data.Property.CurrencyData | null,
businessDate: string,
earliestDate: string,
chargeItems: App.Data.Reservations.ChargeItemOptionData[],
itemTaxIds: number[][],
taxes: App.Data.Catalogues.ChargeItemTaxData[],
paymentMethods: App.Data.Payments.PaymentMethodOptionData[],
payments: App.Data.Folio.ManualPaymentOptionData[],
folios: App.Data.Folio.ManualFolioOptionData[],
units: App.Data.Folio.FolioOptionData[],
rail: App.Data.Folio.FolioRailItemData[],
preview: App.Data.Folio.ManualPreviewData,
posted: App.Data.Folio.FolioData | null,
lines: App.Data.Folio.ManualLineData[],
canViewCompany: boolean,
batchKey: string,
maxRows: number,
cancelUrl: string,
};
export type ManualLineData = {
lineId: number,
total: string,
taxes: App.Data.Folio.ManualLineTaxData[],
description: string,
unitAmount: string,
quantity: number,
taxIds: number[],
night: App.Data.Folio.ManualLineNightData | null,
};
export type ManualLineNightData = {
unitId: number,
nightId: number,
price: string,
canChangePrice: boolean,
hasDiscount: boolean,
};
export type ManualLineTaxData = {
lineId: number,
taxId: number | null,
name: string,
amount: string,
};
export type ManualPaymentOptionData = {
id: number,
folioId: number,
label: string,
left: string,
};
export type ManualPreviewData = {
rows: App.Data.Folio.ManualRowPreviewData[],
chargesNow: string,
chargesAfter: string,
paymentsNow: string,
paymentsAfter: string,
balanceNow: string,
balanceAfter: string,
folios: App.Data.Folio.ManualRailFolioData[],
closeBlocked: string | null,
};
export type ManualRailFolioData = {
folioId: number,
label: string,
now: string,
after: string,
};
export type ManualRowData = {
key: string,
type: App.Enums.ManualRowType,
serviceDate: string,
folioId: number,
unitId: number | null,
chargeItemId: number | null,
description: string | null,
quantity: number,
amount: string,
taxIds: number[] | null,
paymentMethodId: number | null,
paymentId: number | null,
reference: string | null,
purpose: App.Enums.PaymentPurpose | null,
};
export type ManualRowPreviewData = {
key: string,
total: string | null,
taxes: App.Data.Folio.ManualTaxData[],
field: string | null,
refusal: string | null,
};
export type ManualTaxData = {
name: string,
amount: string,
exempt: boolean,
};
export type MoveBalanceData = {
folioId: number,
before: string,
after: string,
};
export type MoveChargeData = {
lineId: number,
date: string,
description: string,
unit: string | null,
amount: string,
total: string,
isRoom: boolean,
children: App.Data.Folio.MoveChildData[],
onlyToFolioId: number | null,
onlyToLabel: string | null,
};
export type MoveChargesPageData = {
reservationId: number,
reference: string,
title: string,
currency: App.Data.Property.CurrencyData | null,
folios: App.Data.Folio.MoveFolioData[],
targetId: number,
lineIds: number[],
maxCharges: number,
preview: App.Data.Folio.MovePreviewData,
cancelUrl: string,
};
export type MoveChildData = {
description: string,
amount: string,
};
export type MoveChoiceData = {
scope: string,
title: string,
detail: string,
amount: string,
};
export type MoveFolioData = {
id: number,
label: string,
kind: string,
balance: string,
charges: App.Data.Folio.MoveChargeData[],
};
export type MoveIncomingScheduleData = {
unitId: number,
label: string,
text: string,
amount: string,
};
export type MovePreviewData = {
targetId: number,
balances: App.Data.Folio.MoveBalanceData[],
projectedBefore: string,
projectedAfter: string,
schedules: App.Data.Folio.MoveScheduleData[],
incoming: App.Data.Folio.MoveIncomingScheduleData[],
notes: string[],
chargeCount: number,
amount: string,
scheduleCount: number,
refusal: string | null,
};
export type MoveScheduleData = {
unitId: number,
label: string,
fromFolioId: number | null,
choices: App.Data.Folio.MoveChoiceData[],
};
export type NewChargeData = {
chargeItemId: number | null,
transactionCodeId: number | null,
description: string | null,
quantity: number,
unitAmount: string,
idempotencyKey: string | null,
unitAddOnId: number | null,
folioId: number | null,
ownFolio: boolean,
serviceDate: string | null,
taxIds: number[] | null,
manualBatchId: number | null,
};
export type OldFolioOptionData = {
kind: string,
id: number,
label: string,
};
export type OldFolioPageData = {
reservationId: number,
reference: string,
guest: string,
title: string,
goLiveDate: string,
businessDate: string,
currency: App.Data.Property.CurrencyData | null,
canAddMaster: boolean,
canViewCompany: boolean,
tabs: App.Data.Folio.OldFolioTabData[],
items: App.Data.Folio.OldFolioOptionData[],
maxRows: number,
cancelUrl: string,
};
export type OldFolioRowData = {
key: string,
kind: App.Enums.OldFolioRowKind,
serviceDate: string,
folioId: number,
unitId: number | null,
chargeItemId: number | null,
taxId: number | null,
paymentMethodId: number | null,
description: string | null,
quantity: number,
amount: string,
lineId: number | null,
};
export type OldFolioTabData = {
folioId: number,
label: string,
legacyNumber: string | null,
rows: App.Data.Folio.OldFolioRowData[],
openingBalance: string | null,
};
export type OnlineRefundData = {
id: number,
amount: string,
status: App.Data.Shared.BadgeData,
failureReason: string | null,
canRetry: boolean,
};
export type PaymentCreditWarningData = {
owes: string,
othersCount: number,
othersTotal: string,
othersLabel: string | null,
};
export type PostFolioOptionData = {
id: number | null,
label: string,
unitId: number | null,
defaultUnitId: number | null,
};
export type RoutingRuleRowData = {
id: number,
unit: string,
charges: string,
target: string,
sourceLabel: string,
canRemove: boolean,
};
export type RoutingRulesData = {
rules: App.Data.Folio.RoutingRuleRowData[],
categories: {
value: string,
label: string,
}[],
targets: App.Data.Folio.FolioOptionData[],
};
export type SplitPartData = {
folioId: number,
amount: string,
};
}
namespace Group {
export type GroupBookingChangeRowData = {
propertyCode: string,
propertyName: string,
change: App.Data.Reports.BookingChangeRow,
canOpen: boolean,
};
export type GroupDashboardData = {
totals: App.Data.Group.GroupTotalsData,
properties: App.Data.Group.GroupPropertyTilesData[],
};
export type GroupFiguresRowData = {
label: string,
code: string | null,
available: number,
sold: number,
complimentary: number,
occupancy: string,
adr: string | null,
revpar: string | null,
pax: number,
roomCharges: string | null,
extraCharges: string | null,
tax: string | null,
receipts: string | null,
};
export type GroupForecastData = {
months: string[],
properties: App.Data.Property.PropertySummaryData[],
rows: App.Data.Group.GroupForecastRowData[],
currency: App.Data.Property.CurrencyData | null,
leftOut: string[],
};
export type GroupForecastRowData = {
month: string,
code: string | null,
basis: string,
available: number,
sold: number,
occupancy: string,
adr: string | null,
revpar: string | null,
pax: number,
roomRevenue: string | null,
extraRevenue: string | null,
totalRevenue: string | null,
lastYearAvailable: number | null,
lastYearSold: number | null,
lastYearOccupancy: string | null,
lastYearRoomRevenue: string | null,
};
export type GroupPeekData = {
id: number,
reference: string,
propertyCode: string,
propertyName: string,
status: App.Data.Shared.BadgeData,
bookedOn: string,
booker: string | null,
phone: string | null,
email: string | null,
nationality: string | null,
company: string | null,
source: string | null,
groupName: string | null,
arrival: string,
departure: string,
nights: number,
units: App.Data.Group.GroupPeekUnitData[],
remarks: Record<string, string>,
total: string,
paid: string,
billed: string,
balance: string,
currency: App.Data.Property.CurrencyData | null,
reservationUrl: string,
guestUrl: string | null,
};
export type GroupPeekUnitData = {
id: number,
label: string,
status: App.Data.Shared.BadgeData,
arrival: string,
departure: string,
adults: number,
children: number,
party: string | null,
transferIn: string | null,
transferOut: string | null,
};
export type GroupPropertyReportData = {
report: string,
label: string,
columns: App.Data.Reports.ReportLayoutColumnData[],
rows: App.Data.Group.GroupReportRowData[],
rowCount: number,
totals: App.Data.Group.GroupReportRowData[],
currency: App.Data.Property.CurrencyData | null,
leftOut: string[],
notOffered: string[],
page: number,
pages: number,
perPage: number,
roomStatsChart: App.Data.Reports.RoomStatsChartData | null,
revenueChart: App.Data.Reports.RevenueChartData | null,
};
export type GroupPropertyTilesData = {
property: App.Data.Property.PropertySummaryData,
businessDate: string | null,
tiles: App.Data.Dashboard.DashboardTilesData | null,
alert: string | null,
};
export type GroupReportRowData = {
code: string | null,
property: string,
cells: Record<string, string>,
total: boolean,
reservationId: number | null,
};
export type GroupReportsData = {
properties: App.Data.Property.PropertySummaryData[],
currency: App.Data.Property.CurrencyData | null,
figures: App.Data.Group.GroupFiguresRowData[],
total: App.Data.Group.GroupFiguresRowData | null,
bookings: App.Data.Group.GroupBookingChangeRowData[],
leftOut: string[],
chart: App.Data.Reports.RoomStatsChartData | null,
};
export type GroupTimelinePropertyData = {
property: App.Data.Property.PropertySummaryData,
window: App.Data.StayView.StayViewWindowData,
rooms: App.Data.StayView.RoomRowData[],
stays: App.Data.StayView.StayData[],
dayUses: App.Data.StayView.DayUseData[],
blocks: App.Data.StayView.BlockData[],
weekendDays: number[],
canViewReservations: boolean,
};
export type GroupTotalsData = {
arrivalsRemaining: number | null,
arrivalsTotal: number | null,
departuresRemaining: number | null,
departuresTotal: number | null,
occupancy: number | null,
unitsSold: number | null,
unitsOnSale: number | null,
newBookings: number | null,
newRooms: number | null,
monthPosted: string | null,
monthBookedAmount: string | null,
currency: App.Data.Property.CurrencyData | null,
revenueProperties: number,
properties: number,
};
}
namespace GuestRequests {
export type GuestRequestRowData = {
id: number,
type: App.Data.Shared.BadgeData,
source: string,
status: App.Data.Shared.BadgeData,
details: string,
roomNumber: string | null,
guestName: string | null,
assignedTo: number | null,
assigneeName: string | null,
openedAt: string,
resolvedAt: string | null,
resolutionNote: string | null,
moves: string[],
};
}
namespace Guests {
export type GuestBlacklistData = {
propertyName: string,
reason: string | null,
};
export type GuestBulkResultData = {
changedIds: number[],
unchangedIds: number[],
skippedIds: number[],
};
export type GuestData = {
id: number,
fullName: string,
email: string | null,
phone: string | null,
nationalityCode: string | null,
nationalityName: string | null,
dateOfBirth: string | null,
gender: string | null,
genderLabel: string | null,
preferredLocale: string | null,
preferredLocaleLabel: string | null,
addressLine1: string | null,
addressLine2: string | null,
city: string | null,
state: string | null,
postalCode: string | null,
countryCode: string | null,
countryName: string | null,
tin: string | null,
isVip: boolean,
blacklistedAt: string | null,
blacklistReason: string | null,
anonymizedAt: string | null,
tags: App.Data.Guests.TagData[],
createdAt: string,
photoUrl: string | null,
};
export type GuestDifferenceData = {
detail: string,
label: string,
here: string,
there: string,
};
export type GuestIdentityDocumentData = {
id: number,
type: string,
typeLabel: string,
maskedNumber: string,
number: string | null,
issuingCountryCode: string | null,
issuingCountryName: string | null,
expiresOn: string | null,
isExpired: boolean,
hasFrontScan: boolean,
hasBackScan: boolean,
};
export type GuestLinkSuggestionData = {
id: number,
fullName: string,
propertyName: string,
isVip: boolean,
linkedProperties: string[],
reasons: string[],
differences: App.Data.Guests.GuestDifferenceData[],
};
export type GuestLinkedStayData = {
unitId: number,
propertyName: string,
arrival: string,
departure: string,
isDayUse: boolean,
roomType: string,
status: App.Data.Shared.BadgeData,
nights: number,
};
export type GuestMatchData = {
id: number,
fullName: string,
email: string | null,
phone: string | null,
isVip: boolean,
isBlacklisted: boolean,
reasons: string[],
isStrong: boolean,
profile: App.Data.Guests.GuestProfileData,
alsoUpdates: string[],
blacklistedAt: App.Data.Guests.GuestBlacklistData[],
};
export type GuestNoteData = {
id: number,
body: string,
authorName: string | null,
createdAt: string,
isShared: boolean,
propertyName: string | null,
};
export type GuestOptionData = {
phoneLabel: string | null,
id: number,
fullName: string,
phone: string | null,
email: string | null,
isVip: boolean,
isBlacklisted: boolean,
profile: App.Data.Guests.GuestProfileData,
alsoUpdates: string[],
propertyName: string | null,
blacklistedAt: App.Data.Guests.GuestBlacklistData[],
};
export type GuestProfileData = {
nationalityCode: string | null,
dateOfBirth: string | null,
gender: string | null,
preferredLocale: string | null,
addressLine1: string | null,
addressLine2: string | null,
city: string | null,
state: string | null,
postalCode: string | null,
countryCode: string | null,
blacklistReason: string | null,
};
export type GuestRowData = {
id: number,
fullName: string,
email: string | null,
phone: string | null,
nationalityName: string | null,
isVip: boolean,
isBlacklisted: boolean,
isAnonymized: boolean,
tags: string[],
createdAt: string,
stays: number,
spend: string | null,
lastVisit: string | null,
inHouse: boolean,
source: string | null,
linkedProperties: string[],
};
export type GuestStayData = {
unitId: number,
reservationId: number,
shortCode: string,
arrival: string,
departure: string,
isDayUse: boolean,
status: App.Data.Shared.BadgeData,
room: string,
source: string | null,
nights: number,
isPrimary: boolean,
spend: string | null,
};
export type GuestStaySummaryData = {
stays: number,
staysLastYear: number,
nights: number,
dayUses: number,
spend: string,
lastVisit: string | null,
inHouse: boolean,
source: string | null,
sourceKind: string | null,
};
export type IdentityDocumentInputData = {
type: App.Enums.IdentityDocumentType,
number: string,
issuingCountryCode: string | null,
expiresOn: string | null,
};
export type TagData = {
id: number,
name: string,
};
}
namespace Housekeeping {
export type HousekeepingBedBlockData = {
bedLabel: string,
reasonLabel: string,
endsOn: string,
};
export type HousekeepingBedData = {
id: number,
label: string,
status: App.Data.Shared.BadgeData,
moves: App.Data.Shared.BadgeData[],
blocked: boolean,
stay: App.Data.Shared.BadgeData | null,
guest: string | null,
guestRemark: string | null,
};
export type HousekeepingBulkResultData = {
done: number,
skipped: {
number: string,
refusal: App.Enums.HousekeepingRefusal,
}[],
};
export type HousekeepingDormData = {
bedsTonight: number,
beds: number,
occupancy: string,
movements: App.Data.Shared.BadgeData[],
arrivals: string | null,
departures: string | null,
};
export type HousekeepingOutOfServiceData = {
reasonLabel: string,
endsOn: string,
notes: string | null,
};
export type HousekeepingRoomData = {
id: number,
number: string,
roomGroupId: number | null,
roomGroupName: string | null,
roomTypeId: number,
roomTypeName: string,
status: App.Data.Shared.BadgeData,
outOfService: App.Data.Housekeeping.HousekeepingOutOfServiceData | null,
bedBlocks: App.Data.Housekeeping.HousekeepingBedBlockData[],
beds: App.Data.Housekeeping.HousekeepingBedData[],
moves: App.Data.Shared.BadgeData[],
assignedTo: number | null,
assignedName: string | null,
guest: string | null,
adults: number | null,
children: number | null,
arrivalDate: string | null,
arrivalTime: string | null,
departureDate: string | null,
departureTime: string | null,
isStayOver: boolean,
stay: App.Data.Shared.BadgeData | null,
isPriority: boolean,
priorityNote: string | null,
remark: string | null,
guestRemark: string | null,
dorm: App.Data.Housekeeping.HousekeepingDormData | null,
needsMaintenance: boolean,
canDismissMaintenance: boolean,
doNotDisturb: boolean,
reason: string | null,
cleaning: App.Data.Housekeeping.RoomCleaningStateData,
};
export type HousekeepingStaffData = {
id: number,
name: string,
};
export type RoomCleaningData = {
id: number,
housekeeperId: number,
housekeeperName: string,
date: string,
inTime: string,
outTime: string | null,
minutes: number | null,
};
export type RoomCleaningStateData = {
roomId: number,
roomNumber: string,
cleaning: App.Data.Housekeeping.RoomCleaningData | null,
canStart: boolean,
canFinish: boolean,
canEdit: boolean,
askHousekeeper: boolean,
};
}
namespace Keyport {
export type KeyportDeviceData = {
id: number,
name: string,
platform: string | null,
status: App.Data.Shared.BadgeData,
lastSeenAt: string | null,
readerNote: string | null,
canRevoke: boolean,
};
export type KeyportJobRowData = {
id: number,
typeLabel: string,
status: App.Data.Shared.BadgeData,
lockName: string | null,
guest: string | null,
message: string | null,
createdAt: string,
canCancel: boolean,
open: boolean,
};
export type UnitKeyCardsData = {
locks: {
id: number,
name: string,
hasCard: boolean,
stale: boolean,
previous: boolean,
}[],
deskOnline: boolean,
hasDesk: boolean,
canMake: boolean,
jobs: App.Data.Keyport.KeyportJobRowData[],
syncing: boolean,
};
}
namespace Kiosk {
export type KioskIdentityData = {
document: App.Data.Guests.IdentityDocumentInputData,
fullName: string,
nationalityCode: string | null,
dateOfBirth: string | null,
gender: App.Enums.Gender | null,
email: string | null,
phone: string | null,
};
export type KioskWalkInData = {
arrival: string,
nights: number,
adults: number,
childAges: number[],
startTime: string | null,
hours: number | null,
};
export type KioskWalkInRoomData = {
roomTypeId: number,
adults: number,
childAges: number[],
};
}
namespace Meals {
export type MealEntitlementData = {
date: string,
mealPeriodId: number,
guests: number,
};
export type MealInclusionData = {
mealPeriodId: number,
mealPeriodStartsAt: string,
mealPeriodEndsAt: string,
startsOn: App.Enums.InclusionStart,
endsOn: App.Enums.InclusionEnd,
};
export type MealPeriodData = {
id: number,
name: string,
mealType: App.Enums.MealType,
startsAt: string,
endsAt: string,
active: boolean,
};
}
namespace Navigation {
export type CommandResultData = {
id: string,
group: string,
label: string,
description: string,
href: string,
icon: string,
status: App.Data.Shared.BadgeData | null,
actions: App.Data.Navigation.NavItemData[],
};
export type NavContextData = {
key: App.Enums.NavigationContext,
label: string,
icon: string,
href: string,
groups: App.Data.Navigation.NavGroupData[],
};
export type NavGroupData = {
label: string,
items: App.Data.Navigation.NavItemData[],
};
export type NavItemData = {
title: string,
href: string,
icon: string,
external: boolean,
active: boolean,
action: string | null,
badge: number | null,
};
export type StaffNavigationData = {
active: App.Enums.NavigationContext | null,
contexts: App.Data.Navigation.NavContextData[],
};
}
namespace NightAudit {
export type AuditStepData = {
step: App.Enums.AuditStep,
label: string,
status: App.Enums.AuditStepStatus | null,
processed: number,
failed: number,
error: string | null,
};
export type BusinessDateData = {
date: string,
status: App.Enums.BusinessDateStatus,
timeZone: string,
auditTime: string,
serverNow: string,
};
export type LastAuditData = {
date: string,
trigger: App.Enums.AuditTrigger,
runBy: string | null,
forced: boolean,
completedDay: string,
completedTime: string,
};
export type NextAutoAuditData = {
day: string,
time: string,
};
export type NightAuditProgressData = {
date: string,
status: App.Enums.AuditStatus,
updatedAt: string,
steps: App.Data.NightAudit.AuditStepData[],
openExceptions: number,
};
export type NightAuditReservationData = {
reservation: App.Data.Reservations.ReservationData,
units: App.Data.Reservations.ReservationUnitData[],
paymentOptions: App.Data.Payments.PaymentFormOptionsData | null,
canWaiveFees: boolean,
canAssignRoom: boolean,
currency: App.Data.Property.CurrencyData | null,
};
export type NightAuditSheetData = {
date: string | null,
nextDate: string | null,
status: App.Enums.BusinessDateStatus | null,
blockers: App.Data.NightAudit.ReadinessGroupData[],
warnings: App.Data.NightAudit.ReadinessGroupData[],
audit: App.Data.NightAudit.NightAuditProgressData | null,
dateEnded: boolean,
summary: string,
canForce: boolean,
canViewPacket: boolean,
lastAudit: App.Data.NightAudit.LastAuditData | null,
nextAutoAudit: App.Data.NightAudit.NextAutoAuditData | null,
posReview: App.Data.NightAudit.PosReviewData | null,
posShiftReview: App.Data.NightAudit.PosShiftReviewData | null,
};
export type PackageNightAmountData = {
id: number,
date: string,
oldAmount: string,
newAmount: string | null,
charged: boolean,
};
export type PackageNightRespreadData = {
title: string,
currency: App.Data.Property.CurrencyData,
total: string,
retryNight: string,
nights: App.Data.NightAudit.PackageNightAmountData[],
chargedNights: App.Data.NightAudit.PackageNightAmountData[],
wholeStay: boolean,
blockedReason: string | null,
};
export type PosReviewData = {
message: string,
url: string | null,
};
export type PosShiftReviewData = {
message: string,
url: string | null,
};
export type ReadinessActionData = {
kind: string,
label: string,
url: string,
unitId: number | null,
confirm: string | null,
dialog: string | null,
icon: string,
exceptionId: number | null,
};
export type ReadinessGroupData = {
key: string,
check: App.Enums.AuditCheck,
blocker: boolean,
reservationId: number | null,
reference: string,
guest: string,
headline: string,
dates: string,
consequence: string | null,
reasons: string[],
actions: App.Data.NightAudit.ReadinessActionData[],
units: App.Data.NightAudit.ReadinessUnitData[],
openUnits: boolean,
flatUnits: boolean,
eventId: number | null,
};
export type ReadinessUnitData = {
unitId: number,
guest: string,
detail: string,
reason: string | null,
actions: App.Data.NightAudit.ReadinessActionData[],
exceptionId: number | null,
date: string | null,
};
}
namespace Notifications {
export type GuestEmailCopyData = {
id: number,
email: string,
subject: string,
from: string,
to: string[],
cc: string[],
bcc: string[],
status: App.Data.Shared.BadgeData,
reason: string | null,
sentAt: string,
html: string,
reservationId: number | null,
reservationReference: string | null,
};
export type GuestEmailSendRowData = {
id: number,
sentAt: string,
email: string,
recipient: string,
moreRecipients: number,
status: App.Data.Shared.BadgeData,
reason: string | null,
reservationId: number | null,
reservationReference: string | null,
};
export type GuestEmailSenderData = {
name: string,
address: string,
replyTo: string | null,
};
export type GuestEmailSenderSettingsData = {
senderName: string | null,
replyTo: string | null,
defaultSenderName: string,
defaultReplyTo: string | null,
sendsFrom: string,
};
export type NotificationChannelPreferenceData = {
channel: App.Enums.NotificationChannel,
label: string,
supported: boolean,
enabled: boolean,
editable: boolean,
disabledReason: string | null,
};
export type NotificationFeatureOptionData = {
value: App.Enums.NotificationFeature,
label: string,
icon: string,
hidden: boolean,
};
export type NotificationFilterData = {
features: App.Data.Notifications.NotificationFeatureOptionData[],
hiddenUnreadCount: number,
};
export type NotificationItemData = {
id: string,
type: string,
feature: App.Enums.NotificationFeature | null,
featureLabel: string | null,
featureIcon: string | null,
icon: string,
tone: string,
title: string,
body: string | null,
propertyCode: string,
propertyName: string,
url: string | null,
read: boolean,
archived: boolean,
createdAt: string,
};
export type NotificationListData = {
items: App.Data.Notifications.NotificationItemData[],
nextCursor: string | null,
unreadCount: number,
filter: App.Data.Notifications.NotificationFilterData | null,
};
export type NotificationPreferenceData = {
type: App.Enums.NotificationType,
label: string,
group: string,
description: string,
icon: string,
channels: App.Data.Notifications.NotificationChannelPreferenceData[],
};
export type SendingHealthData = {
days: number,
sent: number,
contentScore: string | null,
contentBand: App.Data.Shared.BadgeData | null,
contentWarning: boolean,
minSendsForScore: number,
bounced: number,
bouncedPercent: string,
bouncedWarning: boolean,
complaints: number,
complaintsWarning: boolean,
promotions: {
email: string,
label: string,
count: number,
}[],
bounceDomains: {
domain: string,
count: number,
}[],
};
}
namespace Onboarding {
export type GoLiveCheckData = {
key: string,
label: string,
done: boolean,
};
export type GoLiveRequestData = {
sentOn: string,
note: string | null,
reviewedOn: string | null,
};
export type GoLiveReviewData = {
phases: App.Data.Onboarding.GoLiveReviewPhaseData[],
warnings: App.Data.Onboarding.GoLiveWarningData[],
ready: boolean,
missing: string[],
signInCount: number,
firstBusinessDate: string,
};
export type GoLiveReviewPhaseData = {
value: string,
label: string,
rows: App.Data.Onboarding.GoLiveReviewRowData[],
};
export type GoLiveReviewRowData = {
value: string,
label: string,
state: App.Enums.StepState,
isRequired: boolean,
skipped: boolean,
summary: string,
actionLabel: string,
actionUrl: string,
flagged: boolean,
details: string[],
};
export type GoLiveWarningData = {
step: string,
stepLabel: string,
message: string,
url: string,
};
export type NewOwnerPropertyData = {
propertyName: string,
type: App.Enums.PropertyType,
ownerName: string,
ownerEmail: string,
setupMethod: App.Enums.OwnerSetupMethod,
password: string | null,
verifyOwnerEmail: boolean,
countryCode: string,
unitOwners: boolean,
};
export type NewPropertyOwnerData = {
name: string,
email: string,
password: string,
propertyName: string,
};
export type OnboardingBasicRatePreviewData = {
roomTypeId: number,
adults: number,
weekdayTotal: string | null,
weekendTotal: string | null,
};
export type OnboardingBasicRateRowData = {
roomTypeId: number,
name: string,
priceBy: App.Enums.PricingBasis,
weekday: string | null,
weekend: string | null,
hasSavedPrices: boolean,
baseOccupancy: number,
};
export type OnboardingChargeItemData = {
id: number,
name: string,
code: string,
category: App.Enums.TransactionCategory,
isStarter: boolean,
defaultAmount: string | null,
chargingUnit: App.Enums.ChargingUnit,
allowOverride: boolean,
active: boolean,
taxIds: number[],
};
export type OnboardingCompanyData = {
id: number,
name: string,
type: App.Enums.CompanyType,
contactEmail: string | null,
contactPhone: string | null,
creditLimit: string | null,
paymentTermsDays: number | null,
directBillEnabled: boolean,
brn: string | null,
tin: string | null,
sstRegistrationNumber: string | null,
portalEmail: string | null,
portalCancelDays: number | null,
isEditable: boolean,
isRemovable: boolean,
statusLabel: string,
};
export type OnboardingDiscountData = {
id: number,
name: string,
code: string,
isStarter: boolean,
type: App.Enums.DiscountType,
value: string | null,
allowOverride: boolean,
scope: App.Enums.DiscountScope,
active: boolean,
roomCharges: boolean,
transactionCodeIds: number[],
};
export type OnboardingMoreRateData = {
key: string,
planIds: number[],
name: string,
mode: string,
parentBasis: App.Enums.PricingBasis | null,
direction: string,
unit: string,
amount: string | null,
roomTypeIds: number[],
prices: App.Data.Onboarding.OnboardingBasicRateRowData[],
};
export type OnboardingMoreRateExampleData = {
key: string,
parentAmount: string | null,
result: string | null,
};
export type OnboardingOtaChannelData = {
id: number,
name: string,
isOther: boolean,
};
export type OnboardingOtaCredentialData = {
otaChannelId: number,
channelName: string | null,
propertyCode: string,
username: string,
password: string,
marketManagerName: string | null,
marketManagerPhone: string | null,
marketManagerEmail: string | null,
};
export type OnboardingOtaCredentialRowData = {
id: number,
channelLabel: string,
};
export type OnboardingPaymentMethodData = {
id: number,
name: string,
type: App.Enums.PaymentMethodType,
typeLabel: string,
active: boolean,
requiresReference: boolean,
isEditable: boolean,
};
export type OnboardingPhaseData = {
value: string,
label: string,
state: App.Enums.StepState,
steps: App.Data.Onboarding.OnboardingStepData[],
};
export type OnboardingProgressData = {
phases: App.Data.Onboarding.OnboardingPhaseData[],
requiredDone: number,
requiredTotal: number,
remainingMinutes: number,
awaitingApproval: boolean,
};
export type OnboardingRoleData = {
value: string,
label: string,
description: string,
};
export type OnboardingRoomData = {
number: string,
roomTypeId: number,
beds: number,
};
export type OnboardingRoomGroupRowData = {
key: string,
id: number | null,
name: string,
numbers: string,
};
export type OnboardingRoomTypeData = {
id: number,
name: string,
sellUnit: App.Enums.SellUnit,
maxAdults: number,
maxChildren: number,
hasRooms: boolean,
};
export type OnboardingRoomTypeTileData = {
id: number,
name: string,
sellUnit: App.Enums.SellUnit,
bedsPerRoom: number,
};
export type OnboardingStaffData = {
id: number,
name: string,
email: string,
roleName: string,
};
export type OnboardingStepData = {
value: string,
label: string,
number: number,
state: App.Enums.StepState,
isRequired: boolean,
isSkippable: boolean,
url: string | null,
blockedBy: string | null,
blockedByUrl: string | null,
flagged: boolean,
};
export type OnboardingTaxData = {
id: number,
name: string,
rateType: App.Enums.TaxRateType,
rate: string,
isInclusive: boolean,
foreignGuestsOnly: boolean,
collectAtCheckIn: boolean,
registrationNumber: string | null,
enabled: boolean,
isPreset: boolean,
appliesToRooms: boolean,
};
export type OwnerSetupData = {
name: string,
email: string,
propertyName: string,
};
export type RecommendedChecklistData = {
done: number,
total: number,
items: App.Data.Onboarding.RecommendedItemData[],
};
export type RecommendedItemData = {
key: string,
label: string,
summary: string,
done: boolean,
actionLabel: string,
actionUrl: string,
dismissible: boolean,
};
export type YoureLiveData = {
propertyName: string,
firstBusinessDate: string | null,
pendingCount: number,
notSharedCount: number,
expiresOn: string | null,
userIds: number[],
exportFormats: {
value: string,
label: string,
}[],
migrationWindowDays: number,
};
}
namespace OwnerStatements {
export type CostCategoryRowData = {
id: number,
name: string,
costs: number,
};
export type MonthOptionData = {
value: string,
label: string,
inProgress: boolean,
};
export type OtaCommissionRowData = {
id: number,
name: string,
percent: string,
};
export type OwnerBankAccountData = {
bankName: string,
accountName: string,
accountNumber: string,
swiftCode: string | null,
updatedAt: string,
};
export type OwnerBankChangeData = {
at: string,
by: 'owner' | 'operator',
userName: string | null,
changes: {
field: string,
from: string | null,
to: string | null,
}[],
};
export type OwnerForecastMonthData = {
month: string,
label: string,
nights: number,
revenue: string,
costs: string,
ownerAmount: string,
};
export type OwnerPaymentData = {
status: App.Enums.OwnerPaymentStatus,
badge: App.Data.Shared.BadgeData,
amount: string | null,
paidOn: string | null,
method: App.Enums.OwnerPaymentMethod | null,
methodLabel: string | null,
reference: string | null,
note: string | null,
bank: {
bank_name: string,
account_name: string,
account_number: string | null,
} | null,
recordedBy: string | null,
};
export type OwnerStatementData = {
propertyName: string,
ownerName: string,
month: string,
monthLabel: string,
revenueBaseLabel: string,
lines: App.Data.OwnerStatements.OwnerStatementOwnerLineData[],
totals: {
revenue: string,
costs: string,
net: string,
ownerAmount: string,
ownerRevenue: string,
ownerCosts: string,
hostCosts: string,
},
issuedAt: string,
revised: boolean,
expenses: {
category: string,
label: string,
amount: string,
}[],
perUnitNet: string | null,
reservations: number | null,
};
export type OwnerStatementDetailData = {
owner: {
id: number,
name: string,
kind: App.Enums.UnitOwnerKind,
},
month: string,
status: App.Enums.OwnerStatementRowStatus,
revenueBase: App.Enums.OwnerRevenueBase,
lines: App.Data.OwnerStatements.OwnerStatementLineData[],
totals: {
revenue: string,
costs: string,
net: string,
ownerAmount: string,
},
operatorAmount: string,
revisions: App.Data.OwnerStatements.OwnerStatementRevisionData[],
isDraft: boolean,
outOfDate: boolean,
differences: {
revenue: string,
costs: string,
ownerAmount: string,
} | null,
};
export type OwnerStatementItemData = {
month: string,
label: string,
ownerAmount: string,
units: string[],
issuedAt: string,
revised: boolean,
payment: App.Data.OwnerStatements.OwnerPaymentData | null,
};
export type OwnerStatementLineData = {
roomNumber: string,
roomTypeName: string,
ownedFrom: string,
ownedTo: string,
nights: number,
revenue: string,
costs: {
name: string,
category: string,
amount: string,
}[],
costsTotal: string,
net: string,
sharePercent: string,
ownerAmount: string,
operatorAmount: string,
};
export type OwnerStatementOwnerLineData = {
roomNumber: string,
roomTypeName: string,
ownedFrom: string,
ownedTo: string,
nights: number,
revenue: string,
costs: {
name: string,
category: string,
amount: string,
}[],
costsTotal: string,
net: string,
sharePercent: string,
ownerAmount: string,
bookings: {
arrival: string,
departure: string,
guests: number,
amount: string,
}[] | null,
};
export type OwnerStatementRevisionData = {
revision: number,
status: App.Enums.OwnerStatementStatus,
issuedAt: string,
issuedBy: string | null,
};
export type OwnerStatementRoomOptionData = {
id: number,
number: string,
roomTypeName: string,
};
export type OwnerStatementRowData = {
unitOwnerId: number,
ownerName: string,
kind: App.Enums.UnitOwnerKind,
units: string[],
revenue: string,
costs: string,
ownerAmount: string,
operatorAmount: string,
status: App.Enums.OwnerStatementRowStatus,
payment: App.Data.Shared.BadgeData | null,
revision: number | null,
issuedAt: string | null,
};
export type OwnerStatementTotalsData = {
revenue: string,
costs: string,
net: string,
ownerAmount: string,
operatorAmount: string,
};
export type PropertyCostCategoryTotalData = {
category: string,
label: string,
amount: string,
};
export type PropertyCostRowData = {
id: number,
name: string,
category: string,
amount: string,
recurrence: App.Enums.CostRecurrence,
startsOn: string,
endsOn: string | null,
scope: App.Enums.CostScope,
roomIds: number[],
roomNumbers: string[],
allocation: App.Enums.CostAllocation,
notes: string | null,
archived: boolean,
};
export type PropertyCostSummaryData = {
month: string,
total: string,
previousTotal: string,
recurring: string,
oneOff: string,
categories: App.Data.OwnerStatements.PropertyCostCategoryTotalData[],
trend: App.Data.OwnerStatements.PropertyCostTrendPointData[],
units: App.Data.OwnerStatements.PropertyCostUnitTotalData[],
};
export type PropertyCostTrendPointData = {
month: string,
label: string,
recurring: string,
oneOff: string,
};
export type PropertyCostUnitTotalData = {
roomId: number,
number: string,
amount: string,
};
export type StatementExampleData = {
roomRevenue: string,
sourceName: string | null,
commissionPercent: string,
commission: string,
costs: string,
net: string,
ownerAmount: string,
operatorAmount: string,
};
export type StatementSettingsData = {
revenueBase: App.Enums.OwnerRevenueBase,
defaultSharePercent: string,
otaSources: App.Data.OwnerStatements.OtaCommissionRowData[],
example: App.Data.OwnerStatements.StatementExampleData,
};
}
namespace Packages {
export type AddDayTripOptionsData = {
lodges: App.Data.Packages.DayTripLodgeData[],
adults: number,
childAges: number[],
defaultDate: string,
};
export type AddTripStayData = {
propertyId: number,
ratePlanId: number,
roomTypeId: number,
arrivalDate: string,
departureDate: string,
};
export type AddTripStayOptionsData = {
lodges: App.Data.Packages.TripLodgeOptionData[],
rooms: {
adults: number,
childAges: number[],
}[],
stays: {
name: string,
arrival: string,
departure: string,
}[],
today: string,
};
export type DayTripInputData = {
propertyId: number,
tour: App.Data.Facilities.TourInputData,
};
export type DayTripLodgeData = {
id: number,
code: string,
name: string,
tours: App.Data.Facilities.TourOptionData[],
};
export type PackageBookingData = {
ratePlanId: number | null,
bookingSource: { id: number, name: string },
legs: App.Data.Packages.PackageLegInputData[],
guests: App.Data.Reservations.NewBookingGuestData[],
overrideTotal: string | null,
overrideReason: string | null,
remarks: Record<string, string>,
notes: string | null,
externalReference: string | null,
companyId: number | null,
creditOverrideReason: string | null,
billingMode: App.Enums.BillingMode,
collectedTaxesPayer: App.Enums.CollectedTaxesPayer | null,
salesPersonId: number | null,
marketSegmentId: number | null,
dayTrips: App.Data.Packages.DayTripInputData[],
};
export type PackageBookingLegOptionData = {
propertyId: number | null,
name: string,
isSeller: boolean,
defaultNights: number,
ratePlanId: number | null,
roomTypes: {
value: string,
label: string,
}[],
};
export type PackageBookingOptionData = {
id: number,
name: string,
fixedNights: number,
legs: App.Data.Packages.PackageBookingLegOptionData[],
access: App.Data.Reservations.RatePlanOptionData,
lodgeId: number,
lodgeCode: string,
lodgeName: string,
};
export type PackageLegInputData = {
propertyId: number | null,
arrivalDate: string,
departureDate: string,
lines: App.Data.Packages.PackageLineInputData[],
activities: App.Data.Reservations.PackageActivityPickData[],
hotelName: string | null,
confirmationNumber: string | null,
notes: string | null,
ratePlanId: number | null,
overrideTotal: string | null,
overrideReason: string | null,
};
export type PackageLineInputData = {
roomTypeId: number,
adults: number,
childAges: number[],
beds: number,
};
export type PackageQuoteData = {
total: string | null,
error: string | null,
rooms: App.Data.Packages.PackageQuoteRoomData[],
payingPax: number | null,
minPax: number | null,
maxPax: number | null,
};
export type PackageQuotePartData = {
label: string,
quantity: number,
unitAmount: string,
amount: string,
};
export type PackageQuoteRoomData = {
roomType: string,
adults: number,
children: number,
beds: number,
parts: App.Data.Packages.PackageQuotePartData[],
total: string,
};
export type PayTripData = {
paymentMethodId: number,
amount: string,
reference: string | null,
idempotencyKey: string,
notes: string | null,
receivedOn: string | null,
};
export type PricePartsUpdatePreviewData = {
rows: App.Data.Packages.PricePartsUpdateRowData[],
difference: string | null,
};
export type PricePartsUpdateRowData = {
label: string,
note: string | null,
refused: boolean,
charged: boolean,
parts: Record<string, string>,
oldTotal: string | null,
newTotal: string | null,
};
export type ReservationPackageData = {
role: App.Data.Shared.BadgeData,
isSeller: boolean,
sellerReference: string,
sellerPropertyName: string,
stays: App.Data.Packages.ReservationPackageStayData[],
};
export type ReservationPackageStayData = {
legOrder: number,
name: string,
arrival: string | null,
departure: string | null,
reference: string | null,
href: string | null,
isThis: boolean,
isSeller: boolean,
isThirdParty: boolean,
confirmationNumber: string | null,
isCancelled: boolean,
reservationId: number | null,
canCancel: boolean,
overlaps: boolean,
tourName: string | null,
eventId: number | null,
};
export type ReservationPackageTagData = {
name: string,
detail: string | null,
};
export type TripCreditData = {
name: string,
reference: string,
amount: string,
isRefund: boolean,
};
export type TripLodgeOptionData = {
id: number,
code: string,
name: string,
isThis: boolean,
roomTypes: App.Data.Reservations.RoomTypeOptionData[],
ratePlans: App.Data.Reservations.RatePlanOptionData[],
};
export type TripMoneyData = {
total: string,
paid: string,
balanceDue: string,
amountToPay: string,
invoiceNumber: string | null,
invoiced: boolean,
openFolios: number,
billsAgent: boolean,
arInvoiceId: number | null,
arInvoiceNumber: string | null,
credits: App.Data.Packages.TripCreditData[],
};
export type TripPaymentQuoteData = {
shares: App.Data.Packages.TripPaymentShareData[],
amount: string | null,
surcharge: string | null,
surchargeTax: string | null,
total: string | null,
extra: string | null,
extraPropertyName: string | null,
error: string | null,
};
export type TripPaymentShareData = {
propertyName: string,
reference: string,
owes: string,
amount: string,
};
export type TripRefundData = {
amount: string,
left: string,
startsOn: App.Enums.TripPaymentScope,
shares: App.Data.Packages.TripRefundShareData[],
};
export type TripRefundQuoteData = {
shares: App.Data.Packages.TripRefundShareData[],
total: string | null,
error: string | null,
};
export type TripRefundShareData = {
propertyName: string,
reference: string,
left: string,
amount: string,
};
}
namespace Payments {
export type NewPaymentData = {
paymentMethodId: number,
purpose: App.Enums.PaymentPurpose,
amount: string,
reference: string | null,
idempotencyKey: string,
serviceDate: string | null,
manualBatchId: number | null,
migrated: boolean,
lineKey: string | null,
allowOtaCollected: boolean,
issueReceipt: boolean,
guestPaysTaxes: boolean,
paysUnitFolioCharges: boolean,
allowOnline: boolean,
receivedOn: string | null,
notes: string | null,
tripId: string | null,
receiptNumber: string | null,
chargeFixedFee: boolean,
};
export type PaymentFormOptionsData = {
methods: App.Data.Payments.PaymentMethodOptionData[],
businessDate: string | null,
};
export type PaymentMethodOptionData = {
id: number,
name: string,
requiresReference: boolean,
isOldSystem: boolean,
type: string | null,
isOtaCollected: boolean,
};
export type PaymentProofData = {
id: number,
amount: string,
reference: string | null,
paidInto: string | null,
status: App.Enums.PaymentProofStatus,
badge: App.Data.Shared.BadgeData,
uploadedAt: string,
uploadedBy: string,
rejectReason: string | null,
fileUrl: string,
invoiceNumber: string | null,
};
export type PaymentQuoteData = {
amount: string | null,
surcharge: string | null,
surchargeTax: string | null,
total: string | null,
error: string | null,
};
}
namespace Platform {
export type AcceptPartnerInvitationData = {
name: string,
password: string,
};
export type AdminBlogCategoryData = {
id: number,
name: string,
slug: string,
description: string | null,
postsCount: number,
slugLocked: boolean,
};
export type AdminBlogPostData = {
id: number,
title: string,
slug: string,
slugLocked: boolean,
excerpt: string,
blogCategoryId: number | null,
bodyMarkdown: string,
bodyHtml: string,
seoTitle: string | null,
seoDescription: string | null,
keywords: string[],
status: App.Data.Shared.BadgeData,
published: boolean,
wasLive: boolean,
publishedAt: string | null,
scheduledFor: string | null,
coverUrl: string | null,
coverOriginalUrl: string | null,
updatedAt: string,
};
export type AdminBlogPostRowData = {
id: number,
title: string,
slug: string,
category: string | null,
status: App.Data.Shared.BadgeData,
live: boolean,
wasLive: boolean,
publishedAt: string | null,
scheduledFor: string | null,
updatedAt: string,
};
export type AdminContactEnquiryRowData = {
id: number,
receivedAt: string,
hotelName: string,
location: string | null,
name: string,
email: string,
phone: string,
roomCount: number,
message: string | null,
status: App.Data.Shared.BadgeData,
source: App.Data.Shared.BadgeData,
department: string | null,
jobTitle: string | null,
propertyType: string | null,
locationCount: number | null,
country: string | null,
timeline: string | null,
currentSystem: string | null,
interests: string[],
};
export type AdminDashboardMonthData = {
month: string,
signUps: number,
goLives: number,
bookingEngine: string,
channelManager: string,
};
export type AdminDashboardSummaryData = {
live: number,
onboarding: number,
pendingApproval: number,
suspended: number,
commissions: App.Data.Commissions.CommissionTotalsData,
months: App.Data.Platform.AdminDashboardMonthData[],
recent: App.Data.Platform.AdminRecentPropertyData[],
};
export type AdminDashboardTodoData = {
total: number,
rows: App.Data.Platform.AdminDashboardTodoRowData[],
};
export type AdminDashboardTodoRowData = {
key: string,
count: number,
label: string,
detail: string | null,
href: string,
tone: App.Enums.Tone,
};
export type AdminEmailHealthData = {
sent: number,
bouncedPercent: string,
bouncedWarning: boolean,
contentScore: string | null,
contentWarning: boolean,
};
export type AdminGoLiveReviewData = {
code: string,
name: string,
partnerName: string | null,
submittedBy: string,
sentOn: string,
today: string,
review: App.Data.Onboarding.GoLiveReviewData,
};
export type AdminGuestEmailCountsData = {
months: App.Data.Platform.AdminGuestEmailMonthData[],
deliveryDays: number,
};
export type AdminGuestEmailMonthData = {
month: string,
label: string,
sent: number,
delivered: number,
bounced: number,
contentScore: string | null,
emails: App.Data.Platform.AdminGuestEmailTypeData[],
};
export type AdminGuestEmailTypeData = {
email: string,
label: string,
sent: number,
delivered: number,
bounced: number,
contentScore: string | null,
};
export type AdminMailEventRowData = {
id: number,
sentAt: string,
triggeredByTitle: string | null,
triggeredByDetail: string | null,
recipient: string,
recipientCount: number,
subject: string,
notificationType: string | null,
status: App.Data.Shared.BadgeData,
providerMessageId: string | null,
error: string | null,
propertyName: string | null,
};
export type AdminOtaListRowData = {
id: number,
channel: string,
propertyCode: string,
username: string,
marketManagerName: string | null,
marketManagerPhone: string | null,
marketManagerEmail: string | null,
status: App.Data.Shared.BadgeData,
canMarkProcessed: boolean,
updatedAt: string,
};
export type AdminPartnerInvitationRowData = {
id: number,
partnerName: string,
codePrefix: string,
email: string,
invitedBy: string | null,
lastSentAt: string,
expiresAt: string,
expired: boolean,
};
export type AdminPartnerRowData = {
id: number,
name: string,
codePrefix: string,
userId: number,
email: string | null,
propertiesCount: number,
canCreateProperties: boolean,
signupUrl: string,
status: App.Data.Shared.BadgeData,
temporaryPasswordExpiresAt: string | null,
suspendedAt: string | null,
createdAt: string,
};
export type AdminPropertyBookingWebsiteData = {
mode: App.Enums.BookingEngineMode,
published: boolean,
webAddress: string | null,
};
export type AdminPropertyData = {
code: string,
documentPrefix: string | null,
name: string,
status: App.Data.Shared.BadgeData,
type: string | null,
addressLine1: string | null,
addressLine2: string | null,
city: string | null,
stateCode: string | null,
postalCode: string | null,
countryCode: string | null,
countryName: string | null,
contactEmail: string | null,
contactPhone: string | null,
registrationNumber: string | null,
tin: string | null,
createdAt: string,
wentLiveAt: string | null,
suspendedAt: string | null,
staffCount: number,
ownerName: string | null,
ownerEmail: string | null,
partnerId: number | null,
partnerName: string | null,
};
export type AdminPropertyOverviewData = {
rooms: number,
roomTypes: number,
ratePlans: number,
bookingsLast30Days: number,
staffVerified: number,
featuresOn: number,
featuresTotal: number,
bookingWebsite: App.Data.Platform.AdminPropertyBookingWebsiteData | null,
};
export type AdminPropertyRowData = {
code: string,
name: string,
status: App.Data.Shared.BadgeData,
type: string | null,
roomCount: number,
city: string | null,
ownerName: string | null,
ownerEmail: string | null,
partnerName: string | null,
createdAt: string,
};
export type AdminPropertyStaffData = {
id: number,
name: string,
email: string,
role: string | null,
verified: boolean,
deactivated: boolean,
canSendSetupLink: boolean,
createdAt: string,
};
export type AdminRecentPropertyData = {
code: string,
name: string,
status: App.Data.Shared.BadgeData,
event: string,
at: string,
};
export type AdminSignInEventRowData = {
id: number,
occurredAt: string,
userName: string | null,
userEmail: string | null,
userWhere: string | null,
result: App.Data.Shared.BadgeData,
ipAddress: string,
countryCode: string | null,
city: string | null,
region: string | null,
network: string | null,
os: string | null,
browser: string | null,
session: App.Data.Shared.BadgeData | null,
lastActiveAt: string | null,
};
export type AdminWaitingPropertyData = {
sentOn: string,
warningsCount: number,
};
export type BlogCategoryLinkData = {
name: string,
slug: string,
};
export type BlogCategoryOptionData = {
id: number,
name: string,
};
export type BlogCategoryPageData = {
name: string,
slug: string,
description: string,
};
export type BlogHeadingData = {
id: string,
text: string,
level: number,
};
export type BlogPostCardData = {
title: string,
slug: string,
excerpt: string,
publishedOn: string,
coverUrl: string | null,
category: App.Data.Platform.BlogCategoryLinkData | null,
};
export type BlogPostPageData = {
title: string,
slug: string,
excerpt: string,
bodyHtml: string,
searchTitle: string,
searchDescription: string,
keywords: string[],
publishedOn: string,
publishedAt: string,
updatedAt: string,
coverUrl: string | null,
headings: App.Data.Platform.BlogHeadingData[],
category: App.Data.Platform.BlogCategoryLinkData | null,
};
export type BookingEngineModeData = {
mode: App.Enums.BookingEngineMode,
options: {
value: string,
label: string,
}[],
};
export type DemoAccessData = {
url: string,
logins: App.Data.Platform.DemoLoginData[],
password: string,
};
export type DemoLoginData = {
property: string,
email: string,
};
export type GuestEmailTeamData = {
reachable: boolean,
score: string | null,
band: App.Data.Shared.BadgeData | null,
contentScore: string | null,
outcomeScore: string | null,
guardrail: App.Data.Shared.BadgeData | null,
emailsSent: number,
windowDays: number,
checkedAt: string | null,
};
export type ImpersonationData = {
supportUserName: string,
partnerName: string | null,
userName: string,
userRole: string | null,
propertyName: string,
propertyCode: string,
minutes: number,
stopUrl: string,
canCorrectMoney: boolean,
canAddStaff: boolean,
};
export type MailTeamPauseData = {
team: App.Enums.MailTeam,
label: string,
effect: string,
pausedAt: string,
};
export type NewPartnerData = {
partnerName: string,
codePrefix: string,
name: string,
email: string,
};
export type OnboardingBoardRowData = {
currentStep: string,
percent: number,
lastActivity: string,
};
export type OtaCredentialLoginData = {
propertyCode: string,
username: string,
password: string | null,
marketManagerName: string | null,
marketManagerPhone: string | null,
marketManagerEmail: string | null,
};
export type PartnerInvitationPreviewData = {
email: string,
partnerName: string,
};
export type PartnerPropertyRowData = {
code: string,
name: string,
status: App.Data.Shared.BadgeData,
createdAt: string,
};
export type PlatformSettingsData = {
requireGoLiveApproval: boolean,
defaultDormStrategy: App.Enums.DormStrategy,
mediaDisk: App.Enums.MediaDisk,
aiBookingWebsiteEnabled: boolean,
aiStaffHelperEnabled: boolean,
};
export type PlatformSettingsInputData = {
requireGoLiveApproval: boolean | null,
defaultDormStrategy: App.Enums.DormStrategy | null,
mediaDisk: App.Enums.MediaDisk | null,
aiBookingWebsiteEnabled: boolean | null,
aiStaffHelperEnabled: boolean | null,
};
export type PropertyFeatureData = {
feature: App.Enums.PlatformFeature,
label: string,
description: string,
active: boolean,
providers: string[] | null,
providerOptions: {
value: string,
label: string,
}[] | null,
};
export type PropertyGroupData = {
id: number,
name: string,
properties: {
code: string,
name: string,
city: string | null,
status: App.Data.Shared.BadgeData,
}[],
shareGuestProfiles: boolean,
};
export type ViewAsStaffData = {
id: number,
name: string,
role: string | null,
isOwner: boolean,
};
}
namespace Portal {
export type NewPortalBookingData = {
arrivalDate: string,
departureDate: string,
lines: App.Data.Portal.NewPortalLineData[],
guests: App.Data.Portal.NewPortalGuestData[],
groupName: string | null,
externalReference: string | null,
expectedTotal: string,
legs: App.Data.Transportation.TransportLegData[],
};
export type NewPortalGuestData = {
fullName: string | null,
phone: string | null,
idType: App.Enums.IdentityDocumentType | null,
idNumber: string | null,
profile: Record<string, string>,
};
export type NewPortalLineData = {
ratePlanId: number | null,
roomTypeId: number | null,
adults: number,
childAges: number[],
beds: number,
rooms: number,
};
export type PortalAccountSummaryData = {
asOf: string,
balance: string,
overdue: string,
credit: string,
};
export type PortalArrivalData = {
reservationId: number,
propertyName: string,
propertyCode: string,
reference: string,
externalReference: string | null,
title: string,
arrivalDate: string,
};
export type PortalBookingAddOnData = {
name: string,
quantity: number,
unitAmount: string,
total: string,
serviceDate: string | null,
};
export type PortalBookingData = {
id: number,
reference: string,
externalReference: string | null,
title: string,
bookerName: string,
firstArrival: string,
lastDeparture: string,
total: string,
status: App.Data.Shared.BadgeData,
units: App.Data.Portal.PortalBookingUnitData[],
guests: App.Data.Portal.PortalGuestData[],
canEditGuests: boolean,
cancelMode: App.Enums.PortalCancelMode,
freeUntil: string | null,
cancellationRequested: boolean,
cancellationRequestedAt: string | null,
};
export type PortalBookingRowData = {
id: number,
reference: string,
externalReference: string | null,
title: string,
firstArrival: string,
lastDeparture: string,
rooms: number,
total: string,
status: App.Data.Shared.BadgeData,
};
export type PortalBookingUnitData = {
id: number,
roomType: string,
ratePlan: string,
arrivalDate: string,
departureDate: string,
nights: number,
adults: number,
children: number,
status: App.Data.Shared.BadgeData,
guestNames: string[],
guestIds: number[],
addOns: App.Data.Portal.PortalBookingAddOnData[],
total: string,
canAddGuest: boolean,
};
export type PortalCompanyData = {
name: string,
typeLabel: string,
status: App.Data.Shared.BadgeData,
profileManagedByCompany: boolean,
contactEmail: string | null,
contactPhone: string | null,
brn: string | null,
tin: string | null,
sstRegistrationNumber: string | null,
billingAddressLine1: string | null,
billingAddressLine2: string | null,
billingCity: string | null,
billingStateCode: string | null,
billingPostalCode: string | null,
billingCountryCode: string | null,
};
export type PortalDashboardStatsData = {
openBalance: string,
openInvoices: number,
overdue: string,
overdueInvoices: number,
arrivals: number,
inHouse: number,
creditLimit: string | null,
creditAvailable: string | null,
};
export type PortalGuestData = {
guestId: number,
fullName: string,
phone: string | null,
idType: string | null,
idTypeLabel: string | null,
nationalityCode: string | null,
email: string | null,
dateOfBirth: string | null,
gender: string | null,
preferredLocale: string | null,
addressLine1: string | null,
addressLine2: string | null,
city: string | null,
state: string | null,
postalCode: string | null,
countryCode: string | null,
};
export type PortalHowToPayData = {
billedLater: boolean,
paid: string,
leftToPay: string,
bankAccounts: App.Data.Catalogues.BankAccountData[],
canSendProof: boolean,
contactPhone: string | null,
contactEmail: string | null,
invoiceNumber: string | null,
invoiceDueOn: string | null,
};
export type PortalInvitationData = {
linkId: number,
propertyName: string,
companyName: string,
};
export type PortalLineOffersData = {
offers: App.Data.Portal.PortalOfferData[],
lineError: string | null,
};
export type PortalOfferData = {
roomTypeId: number,
quote: App.Data.Reservations.BookingQuoteData | null,
left: number,
reason: string | null,
};
export type PortalPaymentRowData = {
id: number,
receiptNumber: string,
hasReceipt: boolean,
receivedOn: string,
methodName: string,
reference: string | null,
amount: string,
};
export type PortalPropertyData = {
linkId: number,
propertyName: string,
propertyCode: string,
companyName: string,
state: string,
stateLabel: string,
openBalance: string,
currency: App.Data.Property.CurrencyData | null,
arrivals: number,
};
export type PortalRatePlanData = {
id: number,
name: string,
summary: string,
roomTypeIds: number[],
minRooms: number | null,
maxRooms: number | null,
groupRatePlanId: number | null,
};
export type PortalRecentBookingData = {
reservationId: number,
propertyName: string,
propertyCode: string,
reference: string,
externalReference: string | null,
title: string,
firstArrival: string,
lastDeparture: string,
status: App.Data.Shared.BadgeData,
};
export type PortalRoomTypeData = {
id: number,
name: string,
description: string | null,
sellUnit: App.Enums.SellUnit,
maxAdults: number,
maxChildren: number,
smokingAllowed: boolean,
petsAllowed: boolean,
};
export type PortalSwitcherData = {
propertyName: string,
propertyCode: string,
companyName: string,
logoUrl: string | null,
};
}
namespace Pos {
export type MealCheckInListData = {
totalEntitled: number,
checkedIn: number,
remaining: number,
rows: App.Data.Pos.MealCheckInRow[],
};
export type MealCheckInRow = {
reservationUnitId: number,
roomNumber: string,
guestName: string,
reservationReference: string,
entitledGuests: number,
redeemedGuests: number,
remainingGuests: number,
status: string,
redemptionIds: number[],
};
export type PosApiClientRowData = {
id: number,
name: string,
lastUsedAt: string | null,
revokedAt: string | null,
canRevoke: boolean,
};
export type PosCategoryInputData = {
name: string,
transactionCodeId: number,
internalName: string | null,
colorToken: string,
sortOrder: number,
active: boolean,
translations: Record<string, {
name?: string | null,
}> | null,
};
export type PosChargeData = {
externalReceiptId: string,
externalReceiptNumber: string,
amount: string,
reservationUnitId: number | null,
rawPayload: Record<string, any>,
serviceDate: string | null,
failureHint: string | null,
};
export type PosDiningOptionInputData = {
name: string,
kind: App.Enums.PosDiningKind,
applyServiceCharge: boolean,
serviceChargeRate: string,
serviceChargeTaxable: boolean,
packagingFee: string,
isDefault: boolean,
active: boolean,
};
export type PosItemInputData = {
name: string,
posCategoryId: number,
variants: App.Data.Pos.PosItemVariantInputData[],
transactionCodeId: number | null,
mealPeriodId: number | null,
internalName: string | null,
description: string | null,
skuPrefix: string | null,
priceIncludesTax: boolean,
serviceChargeExempt: boolean,
cookingGuide: string | null,
sortOrder: number,
active: boolean,
soldByWeight: boolean,
weightUnit: string | null,
weightUnitDivisor: string | null,
translations: Record<string, {
name?: string | null,
description?: string | null,
}> | null,
};
export type PosItemVariantInputData = {
price: string,
name: string,
id: number | null,
pricingType: App.Enums.PosPricingType,
sku: string | null,
barcode: string | null,
cost: string | null,
sortOrder: number,
active: boolean,
};
export type PosMenuScheduleInputData = {
name: string,
daysOfWeek: number,
startTime: string,
endTime: string,
categoryIds: number[],
itemIds: number[],
effectiveFrom: string | null,
effectiveUntil: string | null,
mealPeriodId: number | null,
active: boolean,
};
export type PosModifierGroupInputData = {
name: string,
options: App.Data.Pos.PosModifierOptionInputData[],
itemIds: number[],
minSelect: number,
maxSelect: number | null,
maxPerOption: number,
freeIncludedCount: number,
sortOrder: number,
active: boolean,
translations: Record<string, {
name?: string | null,
}> | null,
};
export type PosModifierOptionInputData = {
name: string,
id: number | null,
internalName: string | null,
priceDelta: string,
availability: App.Enums.PosAvailability,
sortOrder: number,
active: boolean,
translations: Record<string, {
name?: string | null,
}> | null,
};
export type PosOrderData = {
id: number,
orderNumber: string | null,
orderType: string,
status: string,
statusLabel: string,
outletName: string,
registerName: string | null,
businessDate: string | null,
diningOptionId: number,
diningOptionName: string,
guestCount: number,
reservationUnitId: number | null,
roomLabel: string | null,
subtotal: string,
discountTotal: string,
serviceChargeTotal: string,
taxTotal: string,
roundingAdjustment: string,
grandTotal: string,
folioPostedAmount: string,
prebillPrintCount: number,
orderNote: string | null,
refundForOrderId: number | null,
refundForOrderNumber: string | null,
cashier: string | null,
openedAt: string | null,
settledAt: string | null,
eInvoiceSubmissionId: number | null,
tableId: number | null,
tableCode: string | null,
parentOrderId: number | null,
claimUrl: string | null,
claimQrSvg: string | null,
lines: App.Data.Pos.PosOrderLineData[],
payments: {
id: number,
tender: string,
tenderType: string,
direction: string,
amount: string,
tendered: string | null,
change: string | null,
reference: string | null,
status: string,
paidAt: string,
}[],
discounts: {
name: string,
amount: string,
reason: string | null,
}[],
tipAmount: string,
promoCode: string | null,
};
export type PosOrderLineData = {
id: number,
itemName: string,
variantName: string,
quantity: string,
unitPrice: string,
modifiers: string[],
note: string | null,
lineGross: string,
discountAmount: string,
netAmount: string,
serviceChargeAmount: string,
taxAmount: string,
lineTotal: string,
kitchenStatus: string,
isDraft: boolean,
isVoided: boolean,
isEntitlementCovered: boolean,
isPackagingFee: boolean,
refundableQuantity: string,
courseNumber: number,
seatNumber: number | null,
isWeighed: boolean,
isComboPart: boolean,
weightUnit: string | null,
weightUnitDivisor: string | null,
};
export type PosOrderLineInputData = {
variantId: number,
quantity: number,
modifierOptionIds: number[],
note: string | null,
unitPrice: string | null,
coverWithEntitlement: boolean,
courseNumber: number,
seatNumber: number | null,
weight: string | null,
comboSelections: number[][],
snapshotPrice: string | null,
};
export type PosOrderRowData = {
id: number,
orderNumber: string | null,
orderType: string,
status: string,
statusLabel: string,
outletName: string,
businessDate: string | null,
grandTotal: string,
folioPostedAmount: string,
onEInvoice: boolean,
settledAt: string | null,
};
export type PosOutletData = {
name: string,
code: string,
defaultChargeItemId: number | null,
active: boolean,
posEnabled: boolean,
};
export type PosOutletRowData = {
id: number,
name: string,
code: string,
defaultChargeItemId: number | null,
chargeItemName: string | null,
active: boolean,
posEnabled: boolean,
};
export type PosPostingDetailData = {
row: App.Data.Pos.PosPostingRowData,
rawPayload: Record<string, any>,
folioLine: string | null,
resolutionNote: string | null,
resolvedBy: string | null,
resolvedAt: string | null,
canAttach: boolean,
};
export type PosPostingRowData = {
id: number,
outletName: string,
receiptNumber: string,
type: string,
status: App.Data.Shared.BadgeData,
amount: string,
failureReason: string | null,
reference: string | null,
createdAt: string,
};
export type PosRefundLineInputData = {
orderLineId: number,
quantity: number,
returnStock: boolean,
restoreMealEntitlement: boolean,
};
export type PosRefundPayoutInputData = {
paymentId: number,
amount: string,
};
export type PosShiftData = {
id: number,
shiftNumber: string,
status: string,
statusLabel: string,
outletName: string,
registerName: string,
openedBy: string,
openedAt: string,
closedAt: string | null,
openingCash: string,
expectedCash: string | null,
countedCash: string | null,
cashVariance: string | null,
recountCount: number,
zReport: Record<string, any> | null,
};
export type PosTableInputData = {
readonly code: string,
readonly label: string | null,
readonly seats: number,
readonly shape: App.Enums.PosTableShape,
readonly x: number,
readonly y: number,
readonly width: number,
readonly height: number,
readonly active: boolean,
};
export type PosTenderInputData = {
tenderType: App.Enums.PosTenderType,
amount: string,
paymentMethodId: number | null,
tenderedAmount: string | null,
reservationUnitId: number | null,
reference: string | null,
tipAmount: string | null,
};
export type PosVoidData = {
externalReceiptId: string,
originalExternalReceiptId: string,
amount: string | null,
reason: string | null,
rawPayload: Record<string, any>,
};
export type ResolvePosPostingData = {
action: string,
reservationUnitId: number | null,
folioId: number | null,
note: string | null,
};
}
namespace Property {
export type BookingSummarySettingsData = {
title: App.Enums.BookingSummaryTitle,
showUnitOnLines: boolean,
detailLevel: App.Enums.DocumentDetailLevel,
taxBreakdown: boolean,
showTaxColumns: boolean,
showAmountInWords: boolean,
showCancellationPolicy: boolean,
showPaymentDetails: boolean,
showBillToAddress: boolean,
showCompanyTaxNumbers: boolean,
};
export type ConfirmationLetterBlockData = {
block: App.Enums.ConfirmationLetterBlock,
label: string,
description: string,
section: App.Enums.ConfirmationLetterSection,
sectionLabel: string,
parent: App.Enums.ConfirmationLetterBlock | null,
visible: boolean,
locked: boolean,
price: boolean,
};
export type CountryChangeCountsData = {
taxes: number,
paymentMethods: number,
chargeItems: number,
discounts: number,
prices: number,
inclusions: number,
termsDocuments: number,
confirmationLetters: number,
skippedSteps: number,
};
export type CountryProfileData = {
registrationNumberLabel: string,
tinLabel: string,
notice: string,
fixedRegion: boolean,
};
export type CurrencyData = {
code: string,
name: string,
decimals: number,
};
export type PrintHeaderData = {
showLogo: boolean,
showAddress: boolean,
showContact: boolean,
showRegistrationNumber: boolean,
showTin: boolean,
};
export type PrintLookData = {
headingFamily: string,
bodyFamily: string,
fontSize: App.Enums.PdfFontSize,
legalName: string | null,
addressLines: string[],
contactLines: string[],
registrationLines: string[],
footerText: string | null,
logoUrl: string | null,
};
export type PrintSettingsData = {
font: App.Enums.PdfFont,
fontSize: App.Enums.PdfFontSize,
tableStyle: App.Enums.PdfTableStyle,
footerText: string | null,
showLogo: boolean,
showAddress: boolean,
showContact: boolean,
showRegistrationNumber: boolean,
showTin: boolean,
showUnitOnLines: boolean,
nightlyBreakdown: boolean,
taxBreakdown: boolean,
showAmountInWords: boolean,
showSignatureLines: boolean,
combinePriceParts: boolean,
bankDetails: string | null,
taxIds: number[],
};
export type PrintTaxData = {
id: number,
name: string,
code: string,
registrationNumber: string | null,
enabled: boolean,
};
export type PropertyAgeGroupData = {
id: number,
label: string,
minAge: number,
maxAge: number,
};
export type PropertyBasicsData = {
name: string,
type: App.Enums.PropertyType | null,
addressLine1: string | null,
addressLine2: string | null,
city: string | null,
stateCode: string | null,
postalCode: string | null,
countryCode: string,
countryName: string | null,
currency: string,
timeZone: string,
locked: boolean,
canChangeCountry: boolean,
countryChange: App.Data.Property.CountryChangeCountsData | null,
legalName: string | null,
registrationNumber: string | null,
tin: string | null,
licences: App.Data.Property.PropertyLicenceData[],
};
export type PropertyBusinessData = {
legalName: string | null,
registrationNumber: string | null,
registrationNumberLabel: string,
tin: string | null,
tinLabel: string,
licences: App.Data.Property.PropertyLicenceData[],
};
export type PropertyLicenceData = {
id: number,
issuer: string,
number: string,
expiresOn: string | null,
showOnDocuments: boolean,
};
export type PropertyPhotoData = {
id: number,
name: string,
url: string,
thumbUrl: string,
};
export type PropertyProfileData = {
name: string,
legalName: string | null,
typeLabel: string | null,
countryName: string | null,
addressLine1: string | null,
addressLine2: string | null,
city: string | null,
stateCode: string | null,
postalCode: string | null,
contactPhone: string | null,
contactEmail: string | null,
about: string | null,
googleMapsUrl: string | null,
coordinates: string | null,
registrationNumber: string | null,
registrationNumberLabel: string,
tin: string | null,
tinLabel: string,
logoUrl: string | null,
printedLicences: string[],
};
export type PropertySettingsData = {
currency: App.Data.Property.CurrencyData,
timeZone: string,
defaultLocale: App.Enums.Locale,
checkInTime: string,
checkOutTime: string,
arrivalGraceMinutes: number,
autoAssignRooms: boolean,
auditTime: string,
autoAuditEnabled: boolean,
autoCleanOnCheckOut: boolean,
missedArrivalPolicy: App.Enums.MissedArrivalPolicy,
overdueDeparturePolicy: App.Enums.OverdueDeparturePolicy,
weekendNights: App.Enums.WeekendNights,
registrationCardScope: App.Enums.RegistrationCardScope,
cardRequiredForCheckIn: boolean,
idDocumentRetentionDays: number | null,
securityDepositAmount: string,
allowSupportAccess: boolean,
allowSupportMoneyCorrections: boolean,
migrationWindowDays: number,
currencyAndTimeZoneLocked: boolean,
};
export type PropertySummaryData = {
code: string,
name: string,
status: App.Enums.PropertyStatus,
logoUrl: string | null,
countryCode: string | null,
themePackage: App.Data.Property.ThemePackageData | null,
};
export type ThemePackageData = {
value: App.Enums.ThemePackage,
label: string,
description: string,
baseColor: string,
themeColor: string,
highContrast: boolean,
};
export type WeekendNightsOptionData = {
value: string,
label: string,
isoWeekdays: number[],
};
}
namespace Rates {
export type DynamicRateCalendarData = {
id: number,
name: string,
dates: App.Data.Rates.DynamicRateDateData[],
};
export type DynamicRateChoiceData = {
id: number,
label: string,
};
export type DynamicRateDateData = {
id: number,
name: string,
startsOn: string,
endsOn: string,
};
export type DynamicRateHolidayData = {
calendarId: number,
dateId: number | null,
percent: string,
};
export type DynamicRateNightData = {
date: string,
occupancy: Record<number, number>,
};
export type DynamicRatePricesData = {
ratePlanId: number,
roomTypeId: number,
label: string,
amounts: Record<string, string>,
};
export type DynamicRateTierData = {
occupancyFrom: number,
percent: string,
};
export type DynamicRatesData = {
enabled: boolean,
tiers: App.Data.Rates.DynamicRateTierData[],
holidays: App.Data.Rates.DynamicRateHolidayData[],
ratePlanIds: number[],
roomTypeIds: number[],
};
export type MarketCalendarData = {
id: number,
name: string,
synced: boolean,
remindsHotels: boolean,
syncedAt: string | null,
datesCount: number,
ownedByProperty: boolean,
takesDates: boolean,
shown: boolean,
deletable: boolean,
};
export type MarketDateData = {
id: number,
calendarId: number,
calendar: string,
source: App.Enums.HolidaySource | null,
name: string,
startsOn: string,
endsOn: string,
city: string | null,
mayChange: boolean,
states: string[],
ownedByProperty: boolean,
};
export type MarketHistoryRowData = {
id: number,
createdAt: string,
causerName: string,
causerEmail: string | null,
property: string | null,
propertyCode: string | null,
action: string,
isCalendar: boolean,
name: string,
details: {
label: string,
from: string | null,
to: string,
}[],
};
export type NewRatePlanRoomTypeData = {
id: number,
name: string,
sellUnit: App.Enums.SellUnit,
sellUnitLabel: string,
fitsBases: App.Enums.PricingBasis[],
};
export type PackageLodgeOptionData = {
id: number,
name: string,
isSeller: boolean,
plans: {
value: string,
label: string,
}[],
};
export type PackagePriceData = {
id: number,
roomTypeId: number | null,
arrivalFrom: string,
arrivalTo: string,
minPax: number | null,
maxPax: number | null,
minGuests: number | null,
amount: string,
childAmounts: Record<number, string>,
partAmounts: App.Data.Rates.PackagePricePartAmountData[],
};
export type PackagePricePartAmountData = {
partId: number,
ageGroupId: number | null,
amount: string,
};
export type PackagePriceRoomTypeData = {
id: number,
name: string,
sellUnit: App.Enums.SellUnit,
sellUnitLabel: string,
};
export type PricePartChargeItemData = {
id: number,
name: string,
active: boolean,
taxes: string,
};
export type PricePartsPreviewData = {
own: string,
tax: string,
total: string,
};
export type RateBulkPlanData = {
id: number,
name: string,
pricingBasis: App.Enums.PricingBasis,
derived: boolean,
followsName: string | null,
hasOwnPrices: boolean,
roomTypes: App.Data.Rates.RateBulkRoomTypeData[],
};
export type RateBulkRoomTypeData = {
id: number,
name: string,
baseOccupancy: number,
maxAdults: number,
};
export type RateCalendarAvailabilityData = {
date: string,
units: number,
sold: number,
open: number,
};
export type RateCalendarCellData = {
date: string,
amount: string | null,
minStay: number | null,
maxStay: number | null,
closedToArrival: boolean,
closedToDeparture: boolean,
stopSell: boolean,
occupancy: App.Data.Rates.RateCalendarOccupancyData[],
arrivalNotAllowed: boolean,
hours: App.Data.Rates.RateCalendarHourData[],
dynamicAmount: string | null,
guestPrices: App.Data.Rates.RateCalendarGuestPriceData[],
};
export type RateCalendarData = {
from: string,
to: string,
dates: string[],
roomTypes: App.Data.Rates.RateCalendarRoomTypeData[],
ending: App.Data.Rates.RateCalendarEndingData[],
marketDates: App.Data.Rates.MarketDateData[],
};
export type RateCalendarEndingData = {
ratePlanId: number,
ratePlanName: string,
roomTypeNames: string[],
};
export type RateCalendarGuestPriceData = {
minPax: number | null,
maxPax: number | null,
amount: string,
arrivalFrom: string,
arrivalTo: string,
};
export type RateCalendarHourData = {
hours: number,
amount: string,
};
export type RateCalendarInclusionData = {
name: string,
quantity: number,
chargingUnit: string,
};
export type RateCalendarOccupancyData = {
adults: number,
amount: string,
};
export type RateCalendarPlanData = {
id: number,
name: string,
pricingBasis: App.Enums.PricingBasis,
derived: boolean,
followsId: number | null,
followsName: string | null,
derivation: App.Enums.RateDerivation | null,
derivationValue: string | null,
fixedNights: number | null,
packageUnit: App.Enums.PackageUnit | null,
inclusions: App.Data.Rates.RateCalendarInclusionData[],
cells: App.Data.Rates.RateCalendarCellData[],
};
export type RateCalendarRoomTypeData = {
id: number,
name: string,
baseOccupancy: number,
maxAdults: number,
plans: App.Data.Rates.RateCalendarPlanData[],
availability: App.Data.Rates.RateCalendarAvailabilityData[],
};
export type RatePlanActivityData = {
id: number,
facilityId: number,
facilitySessionId: number | null,
dayOffset: number,
isDefaultSelected: boolean,
};
export type RatePlanActivityFacilityData = {
id: number,
name: string,
active: boolean,
sessions: App.Data.Facilities.FacilitySessionData[],
};
export type RatePlanChildPriceData = {
ageGroupId: number,
label: string,
minAge: number,
maxAge: number,
pricing: App.Enums.AgeBandPricing,
value: string | null,
};
export type RatePlanCompaniesData = {
companyAccess: App.Enums.CompanyAccess,
isDerived: boolean,
atDesk: boolean,
inPortal: boolean,
companyMarket: App.Enums.CompanyRateMarket,
companies: App.Data.Rates.RatePlanCompanyRowData[],
};
export type RatePlanCompanyCandidateData = {
id: number,
name: string,
type: string,
};
export type RatePlanCompanyRowData = {
id: number,
name: string,
login: App.Data.Shared.BadgeData | null,
hasActiveLogin: boolean,
atDesk: boolean,
inPortal: boolean,
};
export type RatePlanData = {
id: number,
name: string,
description: string | null,
pricingBasis: App.Enums.PricingBasis,
fixedNights: number | null,
packageUnit: App.Enums.PackageUnit | null,
extraNightRatePlanId: number | null,
extraBedNightRatePlanId: number | null,
tourFacilityId: number | null,
dropOutPricing: App.Enums.PackageDropOutPricing,
dayUseMinHours: number | null,
dayUseMaxHours: number | null,
dayUseFrom: string | null,
dayUseUntil: string | null,
minRooms: number | null,
maxRooms: number | null,
groupRatePlanId: number | null,
usesChildPrices: boolean,
family: string,
pricingLabel: string,
familyTone: App.Enums.Tone,
pricingTone: App.Enums.Tone,
extraAdultAmount: string,
extraChildAmount: string,
singleSupplement: string,
singleSupplementPercent: string | null,
bedSingleSupplementPercent: string | null,
childWithOneAdultPaysAdult: boolean,
archived: boolean,
status: App.Data.Shared.BadgeData,
isDerived: boolean,
checkChildPrices: boolean,
bookableOnline: boolean,
isComplimentary: boolean,
offerableOnline: boolean,
roomTypeIds: number[],
roomTypeNames: string[],
};
export type RatePlanDerivationData = {
parentRatePlanId: number | null,
derivation: App.Enums.RateDerivation | null,
direction: string | null,
value: string | null,
parents: App.Data.Rates.RatePlanParentOptionData[],
cannotFollowReason: string | null,
};
export type RatePlanDerivationPreviewRowData = {
roomTypeId: number,
name: string,
parentAmount: string | null,
derivedAmount: string | null,
};
export type RatePlanInclusionChargeItemData = {
id: number,
name: string,
active: boolean,
chargingUnit: App.Enums.ChargingUnit,
defaultAmount: string | null,
};
export type RatePlanInclusionData = {
id: number,
chargeItemId: number,
mealPeriodId: number | null,
chargingUnit: App.Enums.ChargingUnit,
quantity: number,
allocatedAmount: string,
startsOn: App.Enums.InclusionStart,
endsOn: App.Enums.InclusionEnd,
};
export type RatePlanInclusionMealPeriodData = {
id: number,
name: string,
active: boolean,
defaultStartsOn: App.Enums.InclusionStart,
defaultEndsOn: App.Enums.InclusionEnd,
};
export type RatePlanPackageLegData = {
propertyId: number | null,
partnerRatePlanId: number | null,
defaultNights: number,
thirdPartyName: string | null,
};
export type RatePlanParentDiscountsData = {
parentName: string,
};
export type RatePlanParentOptionData = {
id: number,
name: string,
};
export type RatePlanPartData = {
id: number,
name: string,
chargeItemId: number,
singleSupplementAmount: string,
};
export type RatePlanPricingTypeData = {
label: string,
lockedReason: string | null,
options: {
value: string,
label: string,
refusal: string | null,
}[],
packageUnits: {
value: string,
label: string,
}[],
};
export type RatePlanRoomTypeChoiceData = {
id: number,
name: string,
sellUnit: App.Enums.SellUnit,
fits: boolean,
};
export type RatePlanSavedPricesData = {
from: string,
to: string,
dates: string[],
roomTypes: App.Data.Rates.RateCalendarRoomTypeData[],
};
export type RatePlanStayDiscountData = {
minNights: number,
discountType: App.Enums.StayDiscountType,
value: string,
perRoom: boolean,
fromNight: number,
};
export type RatePlanSwitchData = {
id: number,
name: string,
pricingBasis: App.Enums.PricingBasis,
usesChildPrices: boolean,
};
export type RatePricingRoomTypeData = {
id: number,
name: string,
baseOccupancy: number,
maxAdults: number,
pricedUntil: string | null,
ending: boolean,
};
export type RateRestrictionsData = {
minStay?: number | null,
maxStay?: number | null,
closedToArrival?: boolean,
closedToDeparture?: boolean,
stopSell?: boolean,
};
export type StayDiscountPreviewByNightData = {
nights: App.Data.Rates.StayDiscountPreviewNightData[],
total: string,
discount: string,
};
export type StayDiscountPreviewData = {
arrival: string,
nights: number,
stayLengths: number[],
ignoredRules: number,
rows: App.Data.Rates.StayDiscountPreviewRowData[],
};
export type StayDiscountPreviewNightData = {
amount: string,
discount: string,
unitAmount: string,
};
export type StayDiscountPreviewRowData = {
roomTypeId: number,
name: string,
adults: number,
children: number,
unit: string,
refusal: string | null,
stays: App.Data.Rates.StayDiscountPreviewStayData[],
byNight: App.Data.Rates.StayDiscountPreviewByNightData | null,
};
export type StayDiscountPreviewStayData = {
nights: number,
total: string,
discount: string,
nightAmounts: string[],
};
}
namespace Registration {
export type RegistrationCardDoneData = {
unitGuestId: number,
nextUnitGuestId: number | null,
nextGuestName: string | null,
nextPosition: number | null,
total: number,
locale: string,
labels: Record<string, string>,
};
export type RegistrationCardDraftData = {
identity: App.Data.Guests.IdentityDocumentInputData | null,
identityDocumentId: number | null,
vehiclePlate: string | null,
remarks: string | null,
showPrices: boolean | null,
};
export type RegistrationCardFieldData = {
field: string,
label: string,
group: string,
groupLabel: string,
visibility: string,
displayOnly: boolean,
canHide: boolean,
canRequire: boolean,
note: string | null,
};
export type RegistrationCardGuestData = {
value: string,
label: string,
group: string,
description: string,
};
export type RegistrationCardPageData = {
unitGuestId: number,
reservationId: number,
guestName: string,
unitLabel: string,
cardId: number,
number: string | null,
status: App.Data.Shared.BadgeData,
signedAt: string | null,
signerName: string | null,
voidReason: string | null,
locale: string,
localeOptions: {
value: string,
label: string,
}[],
fields: {
field: string,
label: string,
group: string,
visibility: string,
value: string | null,
}[],
values: Record<string, string | boolean | null>,
documents: {
id: number,
label: string,
}[],
termsText: string,
checklist: {
position: number,
text: string,
}[],
labels: Record<string, string>,
canVoid: boolean,
signedFields: {
field: string,
group: string,
label: string,
value: string | null,
}[] | null,
signedTicks: number[] | null,
draftFields: {
field: string,
group: string,
label: string,
value: string | null,
}[] | null,
cardDocumentId: number | null,
walkPosition: number | null,
walkTotal: number,
};
export type RegistrationCardPriceSourceData = {
value: string,
label: string,
isActive: boolean,
hidesPrices: boolean,
};
export type RegistrationCardPricesData = {
choice: boolean | null,
sourceShows: boolean,
lines: {
field: string,
label: string,
value: string,
}[],
};
export type RegistrationCardSheetData = {
card: App.Data.Registration.RegistrationCardPageData | null,
prices: App.Data.Registration.RegistrationCardPricesData | null,
problem: string | null,
propertyName: string,
look: App.Data.Property.PrintLookData | null,
header: App.Enums.RegistrationCardHeader,
identityTypes: {
value: string,
label: string,
}[],
countries: {
value: string,
label: string,
}[],
guests: App.Data.Registration.RegistrationCardGuestData[],
};
export type SignRegistrationCardData = {
profile: Record<string, any>,
identity: App.Data.Guests.IdentityDocumentInputData | null,
identityDocumentId: number | null,
vehiclePlate: string | null,
remarks: string | null,
marketingConsent: boolean,
locale: App.Enums.Locale,
ticks: number[],
signature: string,
signerName: string,
seenPrices: Record<string, string> | null,
};
export type TermsDocumentData = {
id: number,
kind: App.Enums.TermsDocumentKind,
name: string,
isDefault: boolean,
canDelete: boolean,
roomTypeCount: number,
languages: {
locale: string,
label: string,
version: number | null,
}[],
lastPublishedAt: string | null,
};
export type TermsEditorData = {
documentId: number,
kind: App.Enums.TermsDocumentKind,
locale: string,
localeOptions: {
value: string,
label: string,
published: boolean,
}[],
version: number | null,
body: string,
isDraft: boolean,
publishedAt: string | null,
publishedBy: string | null,
presetLabel: string | null,
newerTemplateBody: string | null,
placeholderValues: Record<string, string>,
history: App.Data.Registration.TermsVersionData[],
};
export type TermsVersionData = {
version: number,
body: string,
publishedAt: string,
publishedBy: string | null,
isTemplate: boolean,
};
}
namespace Reports {
export type ActivityLogRowData = {
id: number,
description: string,
event: string | null,
subject: string | null,
causerName: string,
createdAt: string,
};
export type AgentPaymentDueRow = {
key: number,
reservation_id: number,
reservation: string,
company: string,
arrival: string,
stage: string,
amount_due: string,
due_at: string,
status: string,
time_zone: string,
overdue: boolean,
stay_ended: boolean,
};
export type ArrivalRow = {
key: number,
reservation: string,
guest: string,
phone: string | null,
arrival: string,
arrival_time: string,
boat: string | null,
nights: number,
stay_label: string | null,
unit: string,
room_type: string,
room: string | null,
guests: string,
adults: number,
children: number,
company: string | null,
status: App.Data.Shared.BadgeData,
total: string,
paid: string,
billed: string,
balance: string,
departure: string,
departure_time: string,
rate: string,
rate_plan: string,
meal_plan: string | null,
source: string,
market_segment: string | null,
sales_person: string | null,
booked_by: string | null,
housekeeping_remarks: string | null,
dietary_remarks: string | null,
package_remarks: string | null,
payment_remarks: string | null,
pick_up: string | null,
drop_off: string | null,
};
export type BoatManifestRow = {
key: number,
departure: string,
unit: string,
lead_guest: string,
agent: string,
phone: string | null,
adults: number,
children: number,
total: number,
reservation: string,
note: string | null,
boat_departure_id: number | null,
seats: number | null,
direction: string,
not_set: boolean,
boat: string | null,
crew: string | null,
ticked: boolean,
mode: string | null,
sailing_key: string | null,
sailing_title: string | null,
reservation_id: number | null,
reservation_unit_id: number | null,
unit_time: string | null,
};
export type BookingChangeRow = {
key: string,
kind: App.Data.Shared.BadgeData,
changed_at: string,
reservation: string,
reservation_id: number,
guest: string,
room: string,
previous_arrival: string | null,
previous_departure: string | null,
arrival: string,
departure: string,
nights: number,
rate: string,
revenue: string,
nights_change: number,
revenue_change: string,
rate_plan: string,
complimentary: boolean,
group: string | null,
source: string,
booked_by: string | null,
reason: string | null,
};
export type BookingPerformanceRow = {
key: string,
grouping: App.Enums.ReportGroup,
group: string,
bookings: number,
room_nights: number,
revenue: string,
adr: string | null,
lead_time: number | null,
source: App.Data.Reservations.BookingSourceBadgeData | null,
status: App.Data.Shared.BadgeData | null,
};
export type CheckedOutRow = {
key: number,
reservation: string,
guest: string,
phone: string | null,
departure: string,
checked_out_at: string,
nights: number,
stay_label: string | null,
unit: string,
room_type: string,
room: string | null,
guests: string,
adults: number,
children: number,
company: string | null,
total: string,
paid: string,
billed: string,
balance: string,
};
export type DailyChargeRow = {
key: number,
date: string,
charge: string,
booking: string,
guest: string,
base: string,
discount: string,
taxes: Record<string, string>,
total: string,
bucket: string,
folio: string,
room: string,
code: string,
status: App.Data.Shared.BadgeData,
staff: string | null,
};
export type DailyOverviewData = {
bookings: number,
totalCharges: string,
adjustments: string,
netRevenue: string,
movements: number,
collected: string,
refunded: string,
netAtDesk: string,
};
export type DailyRevenueReportRow = {
key: string,
group: App.Enums.ReportGroup,
period: string,
bookings: number,
accommodation: string,
day_use: string,
fees: string,
extras: string,
taxes: Record<string, string>,
adjustments: string,
total: string,
from: string,
to: string,
};
export type DepartureRow = {
key: number,
reservation: string,
guest: string,
phone: string | null,
departure: string,
departure_time: string,
boat: string | null,
nights: number,
stay_label: string | null,
unit: string,
room_type: string,
room: string | null,
guests: string,
adults: number,
children: number,
company: string | null,
status: App.Data.Shared.BadgeData,
total: string,
paid: string,
billed: string,
balance: string,
};
export type DepositLiabilityRow = {
key: number,
folio: string,
reservation: string,
payer: string,
arrival: string | null,
departure: string | null,
status: App.Data.Shared.BadgeData,
received: string,
refunded: string,
charged: string,
deposit: string,
held: string,
};
export type FacilityBookingRow = {
key: number,
date: string,
time: string,
facility: string,
owner: string,
ref: string,
quantity: number,
status: App.Data.Shared.BadgeData,
phone: string | null,
folio: string,
amount: string | null,
notes: string | null,
dietary: string | null,
section: string,
capacity: number,
unit: string,
counts: boolean,
crew: string | null,
party: string | null,
package: string | null,
reservationId: number | null,
eventId: number | null,
reference: string,
rooms: string | null,
children: number,
private: boolean,
bookingNotes: string | null,
stayFrom: string | null,
stayTo: string | null,
inHouse: boolean,
eventNotes: string | null,
guide: string | null,
boatman: string | null,
boat: string | null,
sessionBooked: number | null,
facilityId: number | null,
};
export type FolioLedgerRow = {
key: number,
date: string,
serviceDate: string,
folio: string,
reservation: string,
guest: string,
code: string,
description: string,
kind: string,
staff: string | null,
amount: string,
};
export type HistoryForecastRow = {
key: string,
date: string,
basis: App.Data.Shared.BadgeData,
available: number,
sold: number,
complimentary: number,
occupancy: string,
adr: string,
revpar: string,
pax: number,
room_charges: string,
extra_charges: string,
tax: string,
receipts: string | null,
arrivals: number,
departures: number,
day_use: number,
no_shows: number | null,
house_use: number,
out_of_order: number,
food_revenue: string,
other_revenue: string,
private_occupancy: string | null,
dorm_occupancy: string | null,
dorm_available: number,
dorm_sold: number,
};
export type HouseStatusRow = {
key: string,
group: string,
room: string,
label: string,
pax: number,
flags: string[],
remark: string | null,
kind: string,
group_key: string,
group_order: (number| string)[],
checked_out: boolean,
warning: boolean,
cleaning: App.Data.Housekeeping.RoomCleaningStateData | null,
};
export type HousekeepingItemRow = {
key: string,
room: string,
guest: string,
pax: number,
item: string,
quantity: number,
action: string,
arrival: string,
departure: string,
};
export type HousekeepingLogRow = {
key: number,
date: string,
room: string,
room_type: string,
housekeeper: string,
in: string,
out: string | null,
minutes: number | null,
};
export type HousekeepingTaskRow = {
key: number,
due: number,
room: string,
room_group: string | null,
unit: string,
room_type: string,
status: string,
assigned: string | null,
guest: string | null,
stay: string | null,
adults: number | null,
children: number | null,
arrival: string | null,
arrival_date: string | null,
arrival_time: string | null,
departure: string | null,
departure_date: string | null,
departure_time: string | null,
flags: string,
priority: boolean,
do_not_disturb: boolean,
needs_maintenance: boolean,
remarks: string,
remark: string | null,
system_reason: string | null,
};
export type InHouseRow = {
key: number,
reservation: string,
guest: string,
room: string | null,
arrival: string,
arrival_time: string,
departure: string,
departure_time: string,
stay: string | null,
guests: string,
adults: number,
children: number,
company: string | null,
meal_plan: string | null,
dietary_remarks: string | null,
total: string,
paid: string,
billed: string,
balance: string,
};
export type InvoiceSummaryRow = {
key: string,
invoice: string,
date: string,
kind: string,
folio: string,
reservation: string,
billTo: string,
staff: string | null,
charges: string,
tax: string,
total: string,
paid: string,
cityLedger: string,
balance: string,
};
export type MealCountRow = {
key: string,
date: string,
meal: string,
adults: number,
children: number,
total: number,
};
export type NightAuditHistoryRow = {
key: string,
date: string,
status: App.Data.Shared.BadgeData,
trigger: string,
run_by: string,
started: string,
started_date: string,
started_time: string,
completed: string,
completed_date: string,
completed_time: string,
forced: boolean,
forceReason: string | null,
exceptions: string,
exceptions_open: number,
exceptions_total: number,
occupancy: string | null,
revenue: string | null,
packet: boolean,
};
export type NonNationalGuestRow = {
key: number,
reservation: string,
guest: string,
nationality: string,
identity: string,
id_type: string,
id_number: string,
room: string | null,
arrival: string,
arrival_time: string,
departure: string,
departure_time: string,
nights: number,
guests: string,
adults: number,
children: number,
tourism_tax: string,
paid_elsewhere: string,
};
export type OccupancyRoomTypeRow = {
key: string | number,
room_type: string,
available: number,
sold: number,
pax: number,
occupancy: string | null,
};
export type OccupancyRow = {
key: string,
date: string,
live: boolean,
available: number,
sold: number,
occupancy: string,
adr: string,
revpar: string,
revenue: string,
day_use_sold: number,
day_use_revenue: string,
arrivals: number,
departures: number,
noshows: number,
guests: number,
private_occupancy: string | null,
dorm_occupancy: string | null,
checkin_rooms: number,
checkin_pax: number,
checkout_rooms: number,
checkout_pax: number,
staying_rooms: number,
staying_pax: number,
pax: number,
private_rooms: number,
private_pax: number,
dorm_beds: number,
breakfast_pax: number,
no_breakfast_pax: number,
lunch_pax: number,
dinner_pax: number,
};
export type OutstandingBalanceRow = {
key: number,
folio: string,
reservation: string,
payer: string,
arrival: string | null,
departure: string | null,
status: App.Data.Shared.BadgeData,
charges: string,
payments: string,
balance: string,
days: number | null,
};
export type PaymentRow = {
key: string,
date: string,
receipt: string,
payer: string,
method: string,
status: App.Data.Shared.BadgeData,
staff: string,
amount: string,
reference: string | null,
refund_of: string | null,
staff_id: number,
received_on: string,
room: string | null,
guest: string,
notes: string | null,
folio: string | null,
invoice: string | null,
refund_reason: string | null,
};
export type PoliceReportRow = {
key: string,
guest: string,
reservation: string,
room: string | null,
nationality: string,
gender: string,
date_of_birth: string | null,
identity: string,
id_type: string,
id_number: string,
address: string,
phone: string,
arrival: string,
arrival_time: string,
checked_in_at: string,
checked_in_date: string,
checked_in_time: string,
departure: string,
departure_time: string,
checked_out_at: string,
checked_out_date: string,
checked_out_time: string,
status: App.Data.Shared.BadgeData,
};
export type ReportBreakdown = {
title: string,
headings: string[],
rows: string[][],
total: string[],
subtotalRows: number[],
};
export type ReportColumn = {
key: string,
label: string,
align: App.Enums.ColumnAlign,
defaultVisible: boolean,
feature: string | null,
money: boolean,
transportMode: App.Enums.TransportMode | null,
joinsSavedLayouts: boolean,
splitsSellUnits: boolean,
activityCrew: boolean,
};
export type ReportFilters = {
from: string,
to: string,
group: App.Enums.ReportGroup | null,
code: string | null,
staff: number | null,
refundsOnly: boolean,
foreignOnly: boolean,
direction: App.Enums.TransportDirection | null,
bucket: App.Enums.ChargeBucket | null,
search: string | null,
bothDirections: boolean,
boatNotSet: boolean,
dateBasis: App.Enums.PaymentDateBasis,
boatGroup: string | null,
facilityIds: number[],
facilityStatuses: string[],
facilityKind: App.Enums.FacilityKind | null,
facilityBookingOwner: App.Enums.FacilityBookingOwner | null,
reservationList: App.Data.Reservations.ReservationListFiltersData | null,
};
export type ReportLayoutColumnData = {
key: string,
label: string,
align: App.Enums.ColumnAlign,
visible: boolean,
defaultAlign: App.Enums.ColumnAlign,
money: boolean,
};
export type ReportLayoutData = {
orientation: App.Enums.PageOrientation,
columns: App.Data.Reports.ReportLayoutColumnData[],
};
export type ReportSection = {
title: string,
rowKeys: (number| string)[],
subtotal: string | null,
tone: App.Enums.Tone | null,
printedByDefault: boolean,
totals: App.Data.Reports.ReportTotals | null,
};
export type ReportTotals = {
figures: Record<string, number | string | null>,
label: string | null,
};
export type ReservationRow = {
key: string | number,
reference: string,
booker: string,
arrival: string | null,
departure: string | null,
nights: number,
stay_label: string | null,
units: string,
rooms: string,
source: string,
status: string,
total: string,
paid: string,
billed: string,
balance: string,
market_segment: string | null,
sales_person: string | null,
company: string | null,
meal_plan: string | null,
housekeeping_remarks: string | null,
dietary_remarks: string | null,
package_remarks: string | null,
payment_remarks: string | null,
group: string | null,
group_title: string | null,
billed_to: string | null,
property_id: number | null,
property: string | null,
currency: string | null,
};
export type RevenueChartCodeData = {
code: string,
description: string,
amount: string,
};
export type RevenueChartData = {
group: App.Enums.ReportGroup,
codes: App.Data.Reports.RevenueChartCodeData[],
periods: App.Data.Reports.RevenueChartPeriodData[],
};
export type RevenueChartPeriodData = {
period: string,
amount: string,
};
export type RevenueRow = {
key: string,
group: App.Enums.ReportGroup,
period: string,
code: string,
description: string,
lines: number,
quantity: number,
amount: string,
from: string,
to: string,
};
export type RoomStatsChartData = {
step: App.Enums.ReportGroup,
points: App.Data.Reports.RoomStatsChartPointData[],
};
export type RoomStatsChartPointData = {
date: string,
basis: App.Enums.ForecastBasis,
occupancy: string,
adr: string,
revpar: string,
revenue: string,
};
export type RoomsOnBooksImpactData = {
kind: string | null,
label: string,
rooms: number,
nights: number,
revenue: string,
arr: string,
};
export type RoomsOnBooksLengthOfStayData = {
label: string,
rooms: number,
nights: number,
rate: string,
revenue: string,
};
export type RoomsOnBooksOverviewData = {
asOf: string,
impact: App.Data.Reports.RoomsOnBooksImpactData[],
pace: App.Data.Reports.RoomsOnBooksPaceData[],
recent: App.Data.Reports.RoomsOnBooksRecentDayData[],
lengthOfStay: App.Data.Reports.RoomsOnBooksLengthOfStayData[],
};
export type RoomsOnBooksPaceData = {
label: string,
from: string,
to: string,
nights: number,
rpd: string,
occupancy: string,
};
export type RoomsOnBooksRecentDayData = {
date: string,
sold: number,
occupancy: string,
};
export type RoomsOnBooksRow = {
key: string,
date: string,
in_house: number,
arrivals: number,
departures: number,
group_arrivals: number,
rooms_on_books: number,
complimentary: number,
available: number,
occupancy: string,
arr: string,
room_revenue: string,
};
export type TaxRow = {
key: string,
group: App.Enums.ReportGroup,
period: string,
tax: string,
registration: string | null,
lines: number,
base: string | null,
amount: string,
};
export type TransferManifestRow = {
key: string | number,
pickup: string,
direction: string,
route: string,
place: string,
unit: string,
lead_guest: string | null,
phone: string | null,
party: string | null,
adults: number,
children: number,
total: number,
bags: number | null,
flight: string | null,
mode: string,
vehicle: string | null,
driver: string | null,
reservation: string,
note: string | null,
vehicle_id: number | null,
driver_id: number | null,
part: string | null,
handover: string | null,
date: string | null,
};
}
namespace Reservations {
export type AddUnitOptionsData = {
roomTypes: App.Data.Reservations.RoomTypeOptionData[],
ratePlans: App.Data.Reservations.RatePlanOptionData[],
};
export type AgentBillData = {
agentLines: {
label: string,
quantity: number,
amount: string,
}[],
agentTotal: string,
guestLines: {
label: string,
quantity: number,
amount: string,
}[],
guestTotal: string,
total: string,
taxesLeftOut: string[],
};
export type ArrivalImportRowData = {
line: number,
resNo: string,
groupNo: string,
guest: string,
room: string | null,
roomType: string | null,
arrival: string | null,
arrivalTime: string | null,
departure: string | null,
departureTime: string | null,
adults: number,
children: number,
total: string | null,
deposit: string | null,
company: string | null,
source: string | null,
boatIn: string | null,
boatOut: string | null,
notes: string | null,
outcome: App.Enums.ArrivalImportOutcome,
outcomeBadge: App.Data.Shared.BadgeData,
problems: string[],
roomTypeId: number | null,
roomId: number | null,
ratePlanId: number | null,
companyId: number | null,
bookingSourceId: number | null,
boatInDepartureId: number | null,
boatOutDepartureId: number | null,
};
export type BookingBackData = {
href: string,
label: string,
query: Record<string, string>,
};
export type BookingDetailsOptionsData = {
sources: App.Data.Reservations.BookingSourceOptionData[],
sourceLocked: boolean,
referenceLocked: boolean,
};
export type BookingQuoteData = {
nights: App.Data.Reservations.BookingQuoteNightData[],
unitTotal: string | null,
lineTotal: string | null,
addOnsTotal: string,
isOverridden: boolean,
beds: number,
violations: string[],
available: number,
errors: Record<string, string>,
};
export type BookingQuoteNightData = {
date: string,
base: string,
extra: string,
supplement: string,
discount: string,
amount: string,
};
export type BookingSourceBadgeData = {
name: string,
type: App.Enums.BookingSourceType,
icon: App.Enums.BookingSourceIcon | null,
letters: string | null,
color: App.Enums.SwatchColor,
logoUrl: string | null,
};
export type BookingSourceChannelOptionData = {
id: number,
code: string,
name: string,
isOther: boolean,
defaultColor: App.Enums.SwatchColor,
logoUrl: string | null,
};
export type BookingSourceOptionData = {
id: number,
name: string,
type: App.Enums.BookingSourceType,
typeLabel: string,
isActive: boolean,
};
export type BookingSourceRowData = {
id: number,
badge: App.Data.Reservations.BookingSourceBadgeData,
typeLabel: string,
otaChannelId: number | null,
otaChannelName: string | null,
isSystem: boolean,
isActive: boolean,
usedCount: number,
openCount: number,
logoOriginalUrl: string | null,
canUseChannelLogo: boolean,
usesChannelLogo: boolean,
channelLogoUrl: string | null,
};
export type CancelAllPreviewData = {
rows: {
unitId: number,
label: string,
guest: string | null,
arrival: string,
departure: string,
stayLabel: string | null,
canCancel: boolean,
fee: string | null,
feeTotal: string | null,
withinFreeWindow: boolean,
unpostedAddOns: number,
onlineRefund: string,
onlineRefundWaived: string,
note: string | null,
}[],
freeUntilDays: number | null,
paid: string,
request: {
by: string,
at: string,
} | null,
error: string | null,
facilityBookings: number,
liveUnitIds: number[],
otaNotice: App.Data.Reservations.OtaCancelNoticeData | null,
};
export type ChargeCodeOptionData = {
id: number,
code: string,
name: string,
};
export type ChargeItemOptionData = {
id: number,
name: string,
chargingUnit: string,
chargingUnitLabel: string,
defaultAmount: string | null,
allowOverride: boolean,
autoAdd: boolean,
};
export type CheckInAllEndedStayData = {
stayDates: string,
oneNight: boolean,
lastNight: string,
today: string,
tomorrow: string,
arrivingTodayBlocked: string | null,
};
export type CheckInAllPreviewData = {
rows: {
unitId: number,
label: string,
guest: string | null,
room: string | null,
cardsMissing: number,
ready: boolean,
note: string | null,
endedStay: boolean,
moveTotal: string | null,
needsNationality: boolean,
collection: App.Data.Reservations.CheckInCollectionData | null,
}[],
canCheckInWithoutCard: boolean,
error: string | null,
endedStay: App.Data.Reservations.CheckInAllEndedStayData | null,
};
export type CheckInCollectionData = {
taxes: {
taxId: number,
name: string,
amount: string,
exempt: boolean,
waivedBy: string | null,
chargedTo: string | null,
payableOnMaster: boolean,
waivable: boolean,
}[],
taxesTotal: string,
taxesHidden: boolean,
deposit: string | null,
billTotal: string,
billHidden: boolean,
billPaid: string,
charges: {
codeId: number,
name: string,
count: number,
perNight: boolean,
label: string,
amount: string,
isStay: boolean,
holdsTaxes: boolean,
folio: string,
chargedTo: string | null,
payable: boolean,
}[],
chargesPaid: string,
masterOwed: string | null,
masterPaid: string,
masterRounding: string,
};
export type CheckOutAsDayUseData = {
refusal: string | null,
date: string | null,
start: string | null,
end: string | null,
blockEnd: string | null,
hours: number | null,
ratePlanId: number | null,
planPrice: string | null,
amount: string | null,
overrideAmount: string | null,
midnightLimited: boolean,
settlement: App.Data.Reservations.UnitCheckOutPreviewData | null,
lines: App.Data.Reservations.UnitPendingLineData[],
folioLines: App.Data.Reservations.UnitPendingLineData[],
ratePlanName: string | null,
perNightPlanName: string | null,
planNote: string | null,
planOptions: App.Data.Reservations.DayUsePlanOptionData[],
checkedInTime: string | null,
noTaxes: boolean,
droppedAddOns: string[],
errors: Record<string, string>,
};
export type CheckOutCollectData = {
paymentMethodId: number,
amount: string,
reference: string | null,
idempotencyKey: string,
};
export type CheckOutDamageData = {
amount: string,
note: string | null,
};
export type CheckOutDamageItemData = {
id: number,
name: string,
defaultAmount: string | null,
allowOverride: boolean,
};
export type CheckOutRefundPartData = {
purpose: string,
method: string,
reference: string | null,
amount: string,
};
export type CheckOutRoomShareData = {
name: string,
amount: string,
own: boolean,
};
export type CollectNowData = {
taxes: boolean,
deposit: boolean,
paymentMethodId: number,
reference: string | null,
idempotencyKey: string,
roomCharges: boolean,
taxIds: number[] | null,
chargeCodeIds: number[],
masterTaxIds: number[],
};
export type CollectedTaxesData = {
companyPays: boolean,
companyName: string | null,
taxes: string[],
companyDefaultPays: boolean,
bookingPayer: string | null,
};
export type ConfirmationLetterSheetData = {
locale: string,
locales: {
value: string,
label: string,
}[],
title: string,
reference: string,
date: string,
propertyName: string,
look: App.Data.Property.PrintLookData,
recipient: string[],
body: string,
placeholderValues: Record<string, string>,
bookingHeading: string,
bookingRows: {
block: string,
label: string,
lines: string[],
}[],
footer: {
block: string,
heading: string,
lines: string[],
}[],
edited: boolean,
sourceName: string | null,
showRecipient: boolean,
showPrices: boolean,
showCancellationPolicy: boolean,
showPaymentDetails: boolean,
offersRecipientSwitch: boolean,
offersPricesSwitch: boolean,
offersCancellationPolicySwitch: boolean,
offersPaymentDetailsSwitch: boolean,
priceBlocks: string[],
canEdit: boolean,
canSaveAsTemplate: boolean,
};
export type DayUseOfferData = {
hours: number,
amount: string,
endsAt: string,
};
export type DayUsePlanOptionData = {
id: number,
name: string,
price: string | null,
disabledReason: string | null,
};
export type DiscountOptionData = {
id: number,
name: string,
};
export type EndedStayCheckInData = {
arrival: string,
departure: string,
lastNight: string,
today: string,
tomorrow: string,
newTotal: string | null,
arrivingTodayBlocked: string | null,
};
export type FreeUnitData = {
id: number,
label: string,
reason: string | null,
};
export type GroupAddOnPreviewData = {
lines: App.Data.Reservations.GroupAddOnPreviewLineData[],
total: string,
};
export type GroupAddOnPreviewLineData = {
unitId: number,
label: string,
guests: number,
nights: number | null,
total: string | null,
note: string | null,
};
export type GroupCheckOutDoneData = {
checkedOut: number,
settled: number,
collected: string,
refunded: string,
movedToMaster: string,
invoiceNumber: string | null,
invoiceId: number | null,
paymentIds: number[],
masterUrl: string | null,
canSettleMaster: boolean,
};
export type GroupCheckOutFolioData = {
key: string,
name: string,
balance: string,
payerCompanyName: string | null,
canRecordPayment: boolean,
canSettleToCityLedger: boolean,
paymentUnitId: number | null,
paymentPurposes: {
value: string,
label: string,
}[],
defaultPaymentPurpose: string | null,
settleCreditWarning: string | null,
url: string,
};
export type GroupCheckOutMasterData = {
folioId: number,
label: string,
balance: string,
name: string,
payerCompany: string | null,
canSettle: boolean,
};
export type GroupCheckOutPageData = {
reservationId: number,
reference: string,
title: string,
currency: App.Data.Property.CurrencyData | null,
preview: App.Data.Reservations.GroupCheckOutPreviewData,
cancelUrl: string,
};
export type GroupCheckOutPreviewData = {
rows: App.Data.Reservations.GroupCheckOutRowData[],
checkedOutNothing: string[],
cancelledNothing: string[],
master: App.Data.Reservations.GroupCheckOutMasterData | null,
summary: App.Data.Reservations.GroupCheckOutSummaryData,
methods: App.Data.Payments.PaymentMethodOptionData[],
error: string | null,
auditPending: App.Data.Reservations.UnitAuditPendingData | null,
openFolios: App.Data.Reservations.GroupCheckOutFolioData[],
};
export type GroupCheckOutRowData = {
unitId: number,
label: string,
guest: string | null,
status: string,
group: string,
ticked: boolean,
selectable: boolean,
note: string | null,
departure: string,
checkedOutOn: string | null,
balance: string,
collectAmount: string,
refundAmount: string,
moveAmount: string,
refundOnMove: string,
moveNote: string | null,
choices: string[],
defaultChoice: string | null,
methodId: number | null,
incoming: string[],
folioClosed: boolean,
folioId: number | null,
canReopen: boolean,
canMoveCharges: boolean,
unit: App.Data.Reservations.ReservationUnitData | null,
pendingLines: App.Data.Reservations.UnitPendingLineData[],
pendingTotal: string,
checkOutAction: App.Data.Reservations.UnitActionData | null,
};
export type GroupCheckOutSummaryData = {
collect: string,
refund: string,
moveToMaster: string,
roomsOut: number,
roomsSettled: number,
settleMaster: boolean,
masterAfter: string | null,
onePayment: string | null,
};
export type GroupDatesPreviewData = {
lines: App.Data.Reservations.GroupDatesPreviewLineData[],
nights: number | null,
previousTotal: string | null,
newTotal: string | null,
difference: string | null,
restricted: boolean,
error: string | null,
stayEffects: App.Data.Reservations.StayEffectData[],
};
export type GroupDatesPreviewLineData = {
unitId: number,
label: string,
unchanged: boolean,
restricted: boolean,
needsRoom: boolean,
error: string | null,
};
export type GroupNightPricePreviewData = {
lines: App.Data.Reservations.GroupNightPricePreviewLineData[],
difference: string | null,
hadDiscount: boolean,
};
export type GroupNightPricePreviewLineData = {
unitId: number,
label: string,
nights: number,
was: string | null,
wasHigh: string | null,
charged: number,
difference: string | null,
error: string | null,
};
export type MarketSegmentData = {
id: number,
name: string,
active: boolean,
openBookings: number,
};
export type MoveTargetData = {
rowKey: string,
roomTypeId: number,
freeFrom: string,
};
export type NewAddOnData = {
chargeItemId: number,
quantity: number | null,
unitAmount: string | null,
serviceDate: string | null,
};
export type NewBookingData = {
bookingSource: { id: number, name: string },
units: App.Data.Reservations.NewUnitData[],
guests: App.Data.Reservations.NewBookingGuestData[],
picks: App.Data.Reservations.UnitPickData[],
billingMode: App.Enums.BillingMode,
collectedTaxesPayer: App.Enums.CollectedTaxesPayer | null,
externalReference: string | null,
groupName: string | null,
notes: string | null,
companyId: number | null,
creditOverrideReason: string | null,
salesPersonId: number | null,
marketSegmentId: number | null,
remarks: Partial<Record<App.Enums.RemarkKind, string>>,
activities: App.Data.Reservations.PackageActivityPickData[],
};
export type NewBookingGuestData = {
guestId: number | null,
profile: Record<string, any>,
updateProfile: boolean,
unitIndex: number | null,
identity: App.Data.Guests.IdentityDocumentInputData | null,
tripGuestId: number | null,
};
export type NewReservationData = {
bookerGuestId: number,
bookingSource: { id: number, name: string },
units: App.Data.Reservations.NewUnitData[],
billingMode: App.Enums.BillingMode,
collectedTaxesPayer: App.Enums.CollectedTaxesPayer | null,
externalReference: string | null,
otaCommission: string | null,
companyId: number | null,
groupName: string | null,
notes: string | null,
creditOverrideReason: string | null,
salesPersonId: number | null,
marketSegmentId: number | null,
remarks: Partial<Record<App.Enums.RemarkKind, string>>,
};
export type NewUnitData = {
roomTypeId: number,
ratePlanId: number,
arrivalDate: string,
departureDate: string,
adults: number,
childAges: number[],
beds: number,
discountId: number | null,
lateArrivalExpected: boolean,
overrideTotal: string | null,
overrideReason: string | null,
restrictionOverrideReason: string | null,
addOns: App.Data.Reservations.NewAddOnData[],
arrivalTime: string | null,
departureTime: string | null,
stayType: App.Enums.StayType,
startTime: string | null,
hours: number | null,
roomId: number | null,
declinedAutoAddOns: number[],
legs: App.Data.Transportation.TransportLegData[],
wholeRoomId: number | null,
packageLeg: boolean,
packageParts: {
of: string,
parts: string[],
} | null,
rateCompanyId: number | null,
};
export type NightPriceChangePreviewData = {
nights: App.Data.Reservations.NightPriceNightData[],
was: string | null,
wasHigh: string | null,
hadDiscount: boolean,
correctedDates: string[],
scheduledDates: string[],
difference: string | null,
error: string | null,
};
export type NightPriceNightData = {
id: number,
date: string,
amount: string,
charged: boolean,
};
export type OtaCancelNoticeData = {
otaName: string,
bookingNumber: string | null,
propertyId: string | null,
isLinked: boolean,
};
export type PackageActivityOptionData = {
id: number,
ratePlanId: number,
facilityId: number,
facilityName: string,
dayOffset: number,
isDefaultSelected: boolean,
sessionId: number | null,
perPerson: boolean,
sessions: App.Data.Facilities.FacilitySessionData[],
};
export type PackageActivityPickData = {
facilityId: number,
bookingDate: string,
startsAt: string,
endsAt: string,
quantity: number,
};
export type PaymentScheduleData = {
stages: {
label: string,
amount: string,
dueAt: string,
status: string,
}[],
depositPercent: number,
paid: string,
left: string,
};
export type RatePlanOptionData = {
id: number,
name: string,
roomTypeIds: number[],
fixedNights: number | null,
companyAccess: App.Enums.CompanyAccess,
companyAtDesk: boolean,
companyIds: number[],
companyMarket: App.Enums.CompanyRateMarket,
marketCompanyIds: number[],
isDayUse: boolean,
dayUseMinHours: number | null,
dayUseMaxHours: number | null,
dayUseFrom: string | null,
dayUseUntil: string | null,
minRooms: number | null,
maxRooms: number | null,
groupRatePlanId: number | null,
};
export type ReservationActivityData = {
id: number,
kind: string | null,
text: string,
reason: string | null,
causerName: string | null,
createdAt: string,
};
export type ReservationAddOnData = {
id: number,
unitId: number,
unitLabel: string,
chargeItem: string,
quantity: number,
serviceDate: string | null,
unitAmount: string,
total: string,
posted: boolean,
folioId: number | null,
folioLabel: string | null,
postedOn: string | null,
routedTo: string | null,
isExtraBed: boolean,
};
export type ReservationBookerData = {
id: number | null,
name: string,
isVip: boolean,
isBlacklisted: boolean,
phone: string | null,
email: string | null,
};
export type ReservationData = {
id: number,
reference: string,
shortCode: string,
title: string,
groupName: string | null,
isGroup: boolean,
isClosed: boolean,
status: App.Data.Shared.BadgeData,
firstArrival: string | null,
lastDeparture: string | null,
unitCount: number,
roomNights: number,
stayType: App.Enums.StayType,
stayLabel: string | null,
stayTotal: string,
balance: string | null,
billingMode: string,
billingModeLabel: string,
bookingSourceId: number,
sourceName: string,
source: App.Data.Reservations.BookingSourceBadgeData,
externalReference: string | null,
otaCommission: string | null,
notes: string | null,
companyId: number | null,
companyName: string | null,
bookedOn: string,
createdBy: string | null,
salesPersonId: number | null,
salesPersonName: string | null,
marketSegmentId: number | null,
marketSegmentName: string | null,
remarks: App.Data.Reservations.ReservationRemarkData[],
booker: App.Data.Reservations.ReservationBookerData,
collectedTaxes: App.Data.Reservations.CollectedTaxesData | null,
};
export type ReservationGroupData = {
key: string,
label: string,
reservations: number | null,
rooms: App.Data.Reservations.ReservationGroupRoomsData | null,
isContinued: boolean,
rowKeys: string[],
};
export type ReservationGroupRoomsData = {
rooms: number,
beds: number,
adults: number,
children: number,
};
export type ReservationGuestData = {
guestId: number | null,
name: string | null,
phone: string | null,
unitId: number | null,
unitLabel: string | null,
unitStatus: App.Data.Shared.BadgeData | null,
roles: string[],
cardUnitGuestId: number | null,
billing: string | null,
canBill: boolean,
guest: App.Data.Guests.GuestOptionData | null,
documents: App.Data.Guests.GuestIdentityDocumentData[],
};
export type ReservationListFiltersData = {
rule: App.Enums.ReservationViewRule,
statuses: App.Enums.ReservationStatus[],
sources: number[],
companies: number[],
salesPeople: number[],
marketSegments: number[],
search: string | null,
remarks: App.Enums.RemarkKind[],
stayMode: string,
stayFrom: string | null,
stayTo: string | null,
everyone: boolean,
sort: string,
groupBy: App.Enums.ReservationGrouping,
};
export type ReservationListItemData = {
rowKey: string,
id: number,
reference: string,
title: string,
bookerName: string,
bookerId: number | null,
isGroup: boolean,
isVip: boolean,
isBlacklisted: boolean,
isRepeat: boolean,
isCancelled: boolean,
status: App.Data.Shared.BadgeData,
source: App.Data.Reservations.BookingSourceBadgeData,
externalReference: string | null,
unitCount: number,
adults: number,
children: number,
firstArrival: string | null,
lastDeparture: string | null,
nights: number,
stayType: App.Enums.StayType,
stayLabel: string | null,
roomTypes: string[],
bookedOn: string,
total: string,
paid: string,
billedToCompany: string,
balance: string,
billedTo: string | null,
depositHeld: App.Data.Shared.BadgeData | null,
roomBox: App.Data.Reservations.ReservationRoomBoxData,
boatIn: string | null,
boatOut: string | null,
dietary: string | null,
package: App.Data.Packages.ReservationPackageTagData | null,
marketSegment: string | null,
salesPerson: string | null,
company: string | null,
mealPlan: string | null,
meals: string[],
housekeepingRemarks: string | null,
packageRemarks: string | null,
paymentRemarks: string | null,
propertyCode: string | null,
propertyName: string | null,
currency: App.Data.Property.CurrencyData | null,
};
export type ReservationMoneyData = {
total: string,
paid: string,
billedToCompany: string,
stillToPay: string,
isCredit: boolean,
};
export type ReservationNightData = {
id: number,
date: string,
assigned: string | null,
ratePlan: string,
amount: string,
isOverridden: boolean,
isCharged: boolean,
excluding: string | null,
including: string | null,
};
export type ReservationRemarkData = {
kind: App.Enums.RemarkKind,
label: string,
body: string,
};
export type ReservationRoomBoxData = {
state: App.Enums.ReservationRoomBoxState,
label: string,
tone: App.Enums.Tone,
tooltip: string | null,
numbers: string[],
more: number,
count: number,
isBed: boolean,
units: App.Data.Reservations.ReservationRoomBoxUnitData[],
};
export type ReservationRoomBoxUnitData = {
roomType: string,
assigned: string | null,
status: App.Data.Shared.BadgeData,
arrivalDate: string,
departureDate: string,
};
export type ReservationStatusCountData = {
value: string,
label: string,
count: number,
};
export type ReservationUnitData = {
id: number,
roomType: string,
ratePlan: string,
status: App.Data.Shared.BadgeData,
arrival: string,
departure: string,
arrivalTime: string,
departureTime: string,
stayType: App.Enums.StayType,
stayLabel: string | null,
nightCount: number,
adults: number,
children: number,
childAges: number[],
assigned: string[],
allNightsAssigned: boolean,
primaryGuest: string | null,
primaryGuestId: number | null,
total: string,
nights: App.Data.Reservations.ReservationNightData[],
priceOverrideReason: string | null,
priceOverrideBy: string | null,
actions: App.Data.Reservations.UnitActionData[],
canChangePrice: boolean,
boatIn: App.Data.Boats.UnitBoatTripData | null,
boatOut: App.Data.Boats.UnitBoatTripData | null,
canSetBoatIn: boolean,
canSetBoatOut: boolean,
transferIn: string | null,
transferOut: string | null,
hasPriceOverride: boolean,
canChangeGuests: boolean,
taxWaivers: App.Data.Reservations.UnitTaxWaiverData[],
taxWaiverForm: App.Data.Reservations.UnitTaxWaiverFormData | null,
notes: string | null,
remarks: App.Data.Reservations.ReservationRemarkData[],
canEditRemarks: boolean,
taxAmounts: App.Data.Reservations.UnitTaxAmountsData | null,
};
export type ReservationUnitOptionData = {
id: number,
roomType: string,
isBed: boolean,
capacity: number,
assigned: string | null,
primaryGuest: string | null,
label: string,
status: App.Data.Shared.BadgeData,
arrival: string,
departure: string,
occupancy: string,
};
export type ReservationUnitRowData = {
id: number,
roomType: string,
assigned: string | null,
primaryGuest: string | null,
adults: number,
children: number,
arrival: string,
departure: string,
nightCount: number,
stayLabel: string | null,
ratePlan: string,
total: string,
status: App.Data.Shared.BadgeData,
boatIn: string | null,
boatOut: string | null,
notes: string | null,
ownNotes: string | null,
remarks: App.Data.Reservations.ReservationRemarkData[],
};
export type ReservationViewData = {
key: string,
name: string,
icon: App.Enums.ReservationViewIcon,
rule: App.Enums.ReservationViewRule,
isBuiltin: boolean,
isHidden: boolean,
isChanged: boolean,
count: number | null,
statuses: string[],
sources: string[],
companies: string[],
salesPeople: string[],
marketSegments: string[],
remarks: string[],
movement: string,
sort: string,
groupBy: App.Enums.ReservationGrouping,
dateOffsetDays: number | null,
dateSpanDays: number | null,
};
export type RoomTypeOptionData = {
id: number,
name: string,
isBed: boolean,
maxAdults: number,
maxChildren: number,
enteredPlanId: number | null,
};
export type SalesPersonOptionData = {
id: number,
name: string,
};
export type StayEffectData = {
kind: string,
id: number,
label: string,
date: string,
outcome: string,
to: string | null,
line: string,
editable: boolean,
earliest: string | null,
latest: string | null,
};
export type UnitActionData = {
key: App.Enums.UnitAction,
label: string,
disabled: boolean,
note: string | null,
};
export type UnitAuditPendingData = {
businessDate: string,
today: string,
running: boolean,
notice: string | null,
};
export type UnitCheckInPreviewData = {
room: string | null,
roomState: App.Enums.CheckInRoomState,
cardsMissing: number,
cardRequired: boolean,
canCheckInWithoutCard: boolean,
needsNationality: boolean,
countries: {
value: string,
label: string,
}[],
creditExceeded: boolean,
canOverrideCredit: boolean,
collection: App.Data.Reservations.CheckInCollectionData | null,
error: string | null,
auditPending: App.Data.Reservations.UnitAuditPendingData | null,
endedStay: App.Data.Reservations.EndedStayCheckInData | null,
};
export type UnitCheckOutPreviewData = {
balance: string,
owing: string,
depositHeld: string,
refundDefault: string,
depositMethod: string | null,
canRefund: boolean,
folioKey: string | null,
error: string | null,
canCollect: boolean,
early: App.Data.Reservations.UnitEarlyDepartureData | null,
rooms: App.Data.Reservations.CheckOutRoomShareData[],
otherLineIds: number[],
receivesScheduled: boolean,
canMoveCharges: boolean,
refundable: string,
refundParts: App.Data.Reservations.CheckOutRefundPartData[],
charges: string,
paid: string,
pendingLines: App.Data.Reservations.UnitPendingLineData[],
pendingTotal: string,
overdue: App.Data.Reservations.UnitOverdueData | null,
auditPending: App.Data.Reservations.UnitAuditPendingData | null,
damageItem: App.Data.Reservations.CheckOutDamageItemData | null,
damageTotal: string | null,
leftYesterdayChoice: boolean,
leftYesterdayBlocked: string | null,
};
export type UnitDatesPreviewData = {
previousTotal: string | null,
newTotal: string | null,
difference: string | null,
nights: number,
isEarlyDeparture: boolean,
fee: string | null,
restricted: boolean,
error: string | null,
arrivedEarlier: boolean,
stayEffects: App.Data.Reservations.StayEffectData[],
};
export type UnitEarlyDepartureData = {
departure: string,
nightsRemoved: number,
fee: string,
feeTotal: string,
withinFreeWindow: boolean,
newDeparture: string | null,
leftYesterdayAvailable: boolean,
};
export type UnitFeePreviewData = {
fee: string | null,
withinFreeWindow: boolean,
freeUntilDays: number | null,
daysBeforeArrival: number | null,
unpostedAddOns: number,
error: string | null,
onlineRefund: string,
onlineRefundWaived: string,
facilityBookingsToCancel: number,
otaNotice: App.Data.Reservations.OtaCancelNoticeData | null,
isLastLiveUnit: boolean,
};
export type UnitLateCheckOutPreviewData = {
fee: string | null,
departureTime: string,
standardTime: string,
error: string | null,
};
export type UnitMovePreviewData = {
current: string | null,
roomTypes: {
id: number,
name: string,
}[],
roomTypeId: number | null,
sellsBeds: boolean,
reasonRequired: boolean,
units: App.Data.Reservations.FreeUnitData[],
error: string | null,
isDayUse: boolean,
hoursLabel: string | null,
targets: App.Data.Reservations.MoveTargetData[],
};
export type UnitMoveStayPreviewData = {
dates: App.Data.Reservations.UnitDatesPreviewData | null,
targetFree: boolean,
firstTakenNight: string | null,
roomTypeAllowed: boolean,
reasonRequired: boolean,
error: string | null,
};
export type UnitOverdueData = {
nightDate: string,
nightTotal: string,
lines: App.Data.Reservations.UnitPendingLineData[],
balanceIfStayed: string,
stayed: boolean,
};
export type UnitPartyAddOnData = {
key: string,
name: string,
summary: string,
reverseAmount: string,
chargeAmount: string,
needsReversal: boolean,
canApply: boolean,
};
export type UnitPartyNightData = {
date: string,
was: string,
will: string,
charged: boolean,
overridden: boolean,
changes: boolean,
};
export type UnitPartyPreviewData = {
nights: App.Data.Reservations.UnitPartyNightData[],
before: string,
after: string,
difference: string,
fromChannel: boolean,
hasCharged: boolean,
error: string | null,
addOns: App.Data.Reservations.UnitPartyAddOnData[],
};
export type UnitPendingLineData = {
description: string,
amount: string,
level: number,
};
export type UnitPickData = {
unitIndex: number,
roomId: number | null,
bedId: number | null,
};
export type UnitReinstatePreviewData = {
previousTotal: string | null,
newTotal: string | null,
error: string | null,
};
export type UnitSwapOptionData = {
id: number,
room: string,
roomType: string,
guest: string,
status: string,
arrival: string,
departure: string,
sameDates: boolean,
reason: string | null,
};
export type UnitSwapPreviewData = {
current: string | null,
sellsBeds: boolean,
options: App.Data.Reservations.UnitSwapOptionData[],
error: string | null,
pickError: string | null,
};
export type UnitTaxAmountsData = {
excludingLabel: string,
includingLabel: string,
excluding: string,
including: string | null,
};
export type UnitTaxWaiverData = {
taxId: number,
taxName: string,
summary: string,
};
export type UnitTaxWaiverFormData = {
taxes: {
value: string,
label: string,
}[],
reasons: {
value: string,
label: string,
description: string,
}[],
paidTo: string | null,
reference: string | null,
};
export type UnitUndoPreviewData = {
charges: {
description: string,
amount: string,
}[],
paid: string,
reopens: string[],
error: string | null,
};
export type WalkInCollectData = {
roomCharges: boolean,
deposit: boolean,
paymentMethodId: number,
reference: string | null,
expectedTotal: string,
};
export type WalkInPaymentData = {
roomCharges: string,
roomChargesHidden: boolean,
taxes: {
name: string,
amount: string,
exempt: boolean,
}[],
taxesTotal: string,
deposit: {
amount: string,
units: number,
total: string,
} | null,
totalWithRoomCharges: string,
totalWithoutRoomCharges: string,
errors: Record<string, string>,
};
export type WholeRoomData = {
id: number,
label: string,
bedIds: number[],
};
}
namespace Rooms {
export type BedData = {
id: number,
roomId: number,
label: string,
archived: boolean,
};
export type GeneratedRoomData = {
number: string,
group: string | null,
taken: boolean,
};
export type RoomBlockData = {
id: number,
roomId: number,
roomNumber: string,
roomTypeName: string,
roomGroupId: number | null,
bedId: number | null,
bedLabel: string | null,
reason: App.Enums.RoomBlockReason,
startsOn: string,
endsOn: string,
notes: string | null,
completedOn: string | null,
};
export type RoomBlockInputData = {
reason: App.Enums.RoomBlockReason,
startsOn: string,
endsOn: string,
notes: string | null,
};
export type RoomBlockRoomData = {
id: number,
number: string,
roomTypeName: string,
roomGroupId: number | null,
sellsBeds: boolean,
beds: App.Data.Rooms.BedData[],
};
export type RoomBulkResultData = {
done: number,
refused: string[],
};
export type RoomData = {
id: number,
number: string,
printLabel: string | null,
roomTypeId: number,
roomGroupId: number | null,
archived: boolean,
};
export type RoomGroupData = {
id: number,
name: string,
};
export type RoomTypeData = {
id: number,
name: string,
printLabel: string | null,
description: string | null,
sellUnit: App.Enums.SellUnit,
maxAdults: number,
maxChildren: number,
baseOccupancy: number,
smokingAllowed: boolean,
petsAllowed: boolean,
termsDocumentId: number | null,
letterDocumentId: number | null,
archived: boolean,
};
export type RoomTypePhotoData = {
id: number,
name: string,
url: string,
thumbUrl: string,
};
export type RoomTypeRoomChoiceData = {
id: number,
number: string,
roomGroupId: number | null,
roomTypeName: string,
};
export type RoomTypeSwitchData = {
id: number,
name: string,
};
}
namespace Shared {
export type BadgeData = {
value: string,
label: string,
tone: App.Enums.Tone,
};
}
namespace Staff {
export type AcceptStaffInvitationData = {
name: string,
password: string,
};
export type GroupColleagueData = {
id: number,
name: string,
email: string,
homeProperty: string,
};
export type InvitationPreviewData = {
email: string,
propertyName: string,
role: string,
};
export type PermissionOptionData = {
value: string,
label: string,
group: string,
};
export type RoleOptionData = {
value: string,
label: string,
};
export type RoleRowData = {
id: number,
name: string,
isDefault: boolean,
isLocked: boolean,
staffCount: number,
permissions: string[],
};
export type StaffInvitationData = {
id: number,
email: string,
role: string,
invitedBy: string | null,
lastSentAt: string,
expiresAt: string,
expired: boolean,
};
export type StaffMemberData = {
id: number,
name: string,
email: string,
roleId: number | null,
role: string | null,
isOwner: boolean,
isYou: boolean,
joinedAt: string,
deactivatedAt: string | null,
temporaryPasswordExpiresAt: string | null,
homeProperty: string | null,
canResetPassword: boolean,
};
export type TemporaryPasswordMessageData = {
text: string,
count: number,
skipped: number,
};
export type TemporaryPasswordSlipData = {
property: string,
name: string,
email: string,
role: string | null,
temporaryPassword: string,
expiresOn: string,
loginUrl: string,
};
}
namespace StayView {
export type BlockData = {
id: number,
roomId: number,
bedId: number | null,
firstNight: string,
lastNight: string,
reason: string,
reasonLabel: string,
notes: string | null,
};
export type DateRateData = {
date: string,
amount: string | null,
closed: boolean,
dynamicAmount: string | null,
};
export type DayUseData = {
unitId: number,
reservationId: number,
reference: string,
guestLabel: string | null,
source: App.Data.Reservations.BookingSourceBadgeData,
status: App.Data.Shared.BadgeData,
roomId: number,
date: string,
startsAt: string,
endsAt: string,
hours: number,
};
export type RatePriceRowData = {
roomTypeId: number,
roomTypeName: string,
ratePlanId: number,
ratePlanName: string,
pricingBasis: App.Enums.PricingBasis,
derived: boolean,
followsId: number | null,
followsName: string | null,
derivation: App.Enums.RateDerivation | null,
derivationValue: string | null,
days: App.Data.StayView.DateRateData[],
};
export type RoomRowData = {
key: string,
roomId: number,
bedId: number | null,
roomNumber: string,
label: string,
roomGroupId: number | null,
roomGroupName: string | null,
roomTypeId: number,
roomTypeName: string,
sellUnit: App.Enums.SellUnit,
housekeepingStatus: App.Enums.HousekeepingStatus,
isPriority: boolean,
doNotDisturb: boolean,
};
export type StayData = {
unitId: number,
reservationId: number,
roomTypeId: number,
reference: string,
guestLabel: string | null,
groupName: string | null,
unitCount: number,
source: App.Data.Reservations.BookingSourceBadgeData,
adults: number,
children: number,
status: App.Data.Shared.BadgeData,
bookedOn: string,
balanceDue: boolean,
isPackagePlan: boolean,
arrivalDate: string,
departureDate: string,
arrivalTime: string,
departureTime: string,
segments: App.Data.StayView.StaySegmentData[],
};
export type StayFolioData = {
total: string,
paid: string,
billedToCompany: string,
balance: string,
depositHeld: App.Data.Shared.BadgeData | null,
};
export type StaySegmentData = {
rowKey: string,
firstNight: string,
lastNight: string,
};
export type StayViewFiltersData = {
roomGroupIds: number[],
roomTypeIds: number[],
statuses: string[],
search: string,
groupBy: App.Enums.StayViewGrouping,
show: string[],
};
export type StayViewWindowData = {
from: string,
to: string,
today: string,
businessDate: string,
};
export type TimelineSettingsData = {
occupancyPosition: App.Enums.OccupancyPosition,
occupancyRows: App.Enums.TimelineOccupancyRows,
defaultRatePlanId: number | null,
};
}
namespace Transfers {
export type ActivityTripData = {
key: string,
facilityId: number,
activity: string,
date: string,
startsAt: string,
endsAt: string,
leavesAt: string,
minutes: number | null,
runId: number | null,
vehicleId: number | null,
driverId: number | null,
guideId: number | null,
activityGuide: string | null,
pax: number,
bookings: App.Data.Facilities.ActivityVanBookingData[],
};
export type TransferDriverData = {
id: number,
name: string,
label: string,
phone: string | null,
subcontractor: string | null,
active: boolean,
deleted: boolean,
};
export type TransferRouteData = {
id: number,
mode: App.Enums.TransportMode,
name: string,
place: string,
minutes: number | null,
sharedChargeItemId: number | null,
sharedChargeItemName: string | null,
sharedAmount: string | null,
privateChargeItemId: number | null,
privateChargeItemName: string | null,
privateAmount: string | null,
active: boolean,
};
export type TransferRunRowData = {
id: number,
reservationId: number,
unitId: number,
reference: string,
guest: string | null,
direction: App.Enums.TransportDirection,
directionLabel: string,
mode: App.Enums.TransportChargeType,
modeLabel: string,
routeName: string,
place: string,
minutes: number | null,
pickupTime: string,
unit: string,
adults: number,
children: number,
pax: number,
bags: number | null,
ticked: boolean,
flightNumber: string | null,
note: string | null,
runId: number | null,
vehicleId: number | null,
driverId: number | null,
guideId: number | null,
part: number,
partCount: number,
handoverNote: string | null,
date: string,
destination: string,
};
export type TransferVehicleData = {
id: number,
name: string,
plate: string | null,
seats: number | null,
active: boolean,
};
export type VanJobData = {
id: number,
leavesAt: string,
jobType: string,
jobLabel: string,
vehicleId: number | null,
vehicle: string | null,
driverId: number | null,
driver: string | null,
note: string | null,
done: boolean,
date: string,
};
export type VanRunData = {
vehicleId: number | null,
driverId: number | null,
guideId: number | null,
pickupTime: string | null,
vehicleName: string | null,
driverName: string | null,
guideName: string | null,
vehicleRegistration: string | null,
vehicleSeats: number | null,
driverPhone: string | null,
guidePhone: string | null,
};
}
namespace Transportation {
export type TransportCrewMemberData = {
id: number,
name: string,
phone: string | null,
worksFor: string | null,
active: boolean,
upcomingTrips: number,
};
export type TransportFareAgeGroupData = {
ageGroupId: number,
label: string,
minAge: number,
maxAge: number,
};
export type TransportFareRowData = {
id: number,
name: string,
code: string,
amount: string | null,
allowOverride: boolean,
active: boolean,
chargingUnit: App.Enums.ChargingUnit,
usedByDepartures: number,
usedByRoutes: number,
childrenSummary: string,
taxes: App.Data.Catalogues.ChargeItemTaxData[],
childPrices: App.Data.Catalogues.ChargeItemChildPriceData[],
codeHistory: App.Data.Catalogues.TransactionCodeVersionData[],
};
export type TransportLegData = {
mode: App.Enums.TransportMode,
direction: App.Enums.TransportDirection,
chargeType: App.Enums.TransportChargeType,
routeId: number | null,
departureId: number | null,
time: string | null,
flightNumber: string | null,
bags: number | null,
note: string | null,
sailingId: number | null,
pickedSailing: boolean,
part: number,
handoverNote: string | null,
};
export type TransportLegRowData = {
unitId: number,
unitLabel: string,
mode: App.Enums.TransportMode,
direction: App.Enums.TransportDirection,
directionLabel: string,
date: string,
chargeType: App.Enums.TransportChargeType | null,
chargeTypeLabel: string | null,
routeId: number | null,
routeName: string | null,
departureId: number | null,
departureLabel: string | null,
departureAvailable: boolean,
time: string | null,
flightNumber: string | null,
bags: number | null,
note: string | null,
run: string | null,
price: string | null,
needsRoute: boolean,
canEdit: boolean,
part: number,
partCount: number,
handoverNote: string | null,
canAddPart: boolean,
};
export type TransportRouteData = {
id: number,
mode: App.Enums.TransportMode,
modeLabel: string,
modeBadge: App.Data.Shared.BadgeData,
name: string,
place: string,
minutes: number | null,
seats: number | null,
perPersonChargeItemId: number | null,
perPersonChargeItemName: string | null,
perPersonAmount: string | null,
perPersonNotFare: string | null,
privateChargeItemId: number | null,
privateChargeItemName: string | null,
privateAmount: string | null,
privateNotFare: string | null,
defaultVehicleId: number | null,
defaultVehicleName: string | null,
departureCount: number,
active: boolean,
activeDepartures: number,
openBookings: number,
};
export type TransportRouteSwitchData = {
id: number,
name: string,
mode: App.Enums.TransportMode,
};
export type TransportVehicleData = {
id: number,
mode: App.Enums.TransportMode,
modeLabel: string,
name: string,
registration: string | null,
seats: number | null,
active: boolean,
};
}
namespace UnitOwners {
export type OwnerCalendarCellData = {
date: string,
state: App.Enums.OwnerNightState,
};
export type OwnerCalendarRowData = {
roomId: number,
roomNumber: string,
roomTypeName: string,
cells: App.Data.UnitOwners.OwnerCalendarCellData[],
};
export type OwnerDashboardStatsData = {
nightsBookedThisMonth: number,
occupancyPercentThisMonth: number | null,
arrivalsNext7Days: number,
amountThisMonth: string | null,
};
export type OwnerInvitationData = {
linkId: number,
propertyName: string,
unitOwnerName: string,
};
export type OwnerMonthSummaryData = {
month: string,
nightsOwned: number,
nightsBlocked: number,
nightsBooked: number,
occupancyPercent: number | null,
amount: string | null,
};
export type OwnerPropertyData = {
code: string,
name: string,
logoUrl: string | null,
unitCount: number,
nightsBookedThisMonth: number,
};
export type OwnerStayRowData = {
roomNumber: string,
roomTypeName: string,
firstNight: string,
lastNight: string,
nights: number,
guests: string,
status: App.Data.Shared.BadgeData,
source: string | null,
amount: string | null,
};
export type OwnerSwitcherData = {
code: string,
name: string,
logoUrl: string | null,
};
export type OwnerUnitData = {
roomId: number,
roomNumber: string,
roomTypeName: string,
since: string,
until: string | null,
current: boolean,
};
export type UnitOwnerRoomOptionData = {
id: number,
number: string,
roomTypeName: string,
};
export type UnitOwnerRowData = {
id: number,
kind: App.Enums.UnitOwnerKind,
name: string,
identityNumber: string | null,
gender: App.Enums.Gender | null,
phone: string | null,
email: string | null,
address: string | null,
registrationNumber: string | null,
picName: string | null,
picIdentityNumber: string | null,
picGender: App.Enums.Gender | null,
picPhone: string | null,
picEmail: string | null,
notes: string | null,
loginEmail: string | null,
loginStatus: App.Data.Shared.BadgeData | null,
canCopyMessage: boolean,
canResend: boolean,
canReset: boolean,
units: App.Data.UnitOwners.UnitOwnerUnitData[],
bank: App.Data.OwnerStatements.OwnerBankAccountData | null,
bankHistory: App.Data.OwnerStatements.OwnerBankChangeData[],
};
export type UnitOwnerUnitData = {
contractId: number,
roomId: number,
roomNumber: string,
roomTypeName: string,
startsOn: string,
endsOn: string | null,
sharePercent: string,
};
}
namespace Webhooks {
export type WebhookDeliveryData = {
row: App.Data.Webhooks.WebhookDeliveryRowData,
eventId: string,
error: string | null,
nextAttemptAt: string | null,
deliveredAt: string | null,
tries: {
attempt: number,
responseStatus: number | null,
error: string | null,
durationMs: number,
attemptedAt: string,
}[],
payload: string,
};
export type WebhookDeliveryRowData = {
id: number,
endpointId: number,
endpointName: string,
event: string,
eventLabel: string,
status: App.Data.Shared.BadgeData,
attempts: number,
responseStatus: number | null,
isTest: boolean,
canRetry: boolean,
createdAt: string,
};
export type WebhookEndpointData = {
id: number,
name: string,
url: string,
propertyId: number | null,
propertyName: string | null,
events: string[],
isActive: boolean,
failingSince: string | null,
disabledAt: string | null,
disabledReason: string | null,
};
export type WebhookEndpointInputData = {
name: string,
url: string,
propertyId: number | null,
events: App.Enums.WebhookEvent[],
isActive: boolean,
};
}
}
namespace Enums {
export type AccountingDocumentKind = 'invoice' | 'credit_note' | 'receipt';
export type AccountingDocumentStatus = 'pending' | 'pushed' | 'failed' | 'voided';
export type AccountingProvider = 'qne' | 'bukku';
export type AccountingSetupStatus = 'not-connected' | 'needs-attention' | 'ready' | 'live';
export type AccountingSyncStatus = 'pending' | 'pushed' | 'failed' | 'skipped';
export type AgeBandPricing = 'free' | 'percent' | 'fixed';
export type AiChannel = 'whatsapp' | 'instagram' | 'messenger' | 'telegram' | 'other';
export type AiKeyStatus = 'working' | 'failing';
export type AiOutcome = 'answered' | 'quote-sent' | 'booked' | 'escalated' | 'refused' | 'failed' | 'cap-reached';
export type AiPlace = 'concierge-lobby' | 'concierge-stay' | 'booking-engine' | 'staff' | 'api';
export type AiRuleBlockKind = 'step' | 'need' | 'if' | 'tool' | 'merge';
export type AiRuleSource = 'from_template' | 'property_copy' | 'property_only';
export type AiRuleTrigger = 'always' | 'when';
export type AiRuleUpdateKind = 'new' | 'changed' | 'changed_here_too' | 'removed' | 'now_unlocked' | 'now_locked';
export type AiScope = 'concierge' | 'booking-engine' | 'staff' | 'api' | 'room-quotes' | 'stay-details' | 'guest-requests' | 'daily-numbers' | 'how-to';
export type AiScopeKind = 'place' | 'capability';
export type AiTemplateStatus = 'draft' | 'available' | 'retired';
export type AiTestCheckKind = 'must-use-tool' | 'must-not-use-tool' | 'says-one-of' | 'never-says';
export type AiTestLineKind = 'guest' | 'tool' | 'reply' | 'check';
export type AiTestResultStatus = 'queued' | 'running' | 'passed' | 'failed' | 'could-not-run';
export type AiTestRunStatus = 'running' | 'finished';
export type AiThreadStatus = 'open' | 'escalated' | 'closed';
export type AiTool = 'PropertyFacts' | 'CheckRoomsAndPrices' | 'SendQuoteLink' | 'ReadMyStay' | 'MakeGuestRequest' | 'HandOver' | 'DailyNumbers' | 'HowTo';
export type AmenityType = 'property' | 'room';
export type ArInvoiceStatus = 'open' | 'settled' | 'void';
export type ArInvoiceType = 'invoice' | 'credit_note';
export type AriChangeKind = 'availability' | 'rates' | 'restrictions';
export type ArrivalImportOutcome = 'booking' | 'hold' | 'past_in_house' | 'past_checked_out' | 'skipped' | 'already_imported';
export type AuditCheck = 'in_house_without_room' | 'arrival_not_checked_in' | 'departure_not_checked_out' | 'folio_open_after_check_out' | 'master_not_billed' | 'money_held_on_closed_booking' | 'carried_exception';
export type AuditExceptionType = 'missed_arrival' | 'overdue_departure' | 'room_charge' | 'add_on' | 'facility' | 'unexpected_error';
export type AuditFix = 'assign' | 'no-show' | 'extend';
export type AuditStatus = 'running' | 'completed' | 'failed';
export type AuditStep = 'claim_business_date' | 'resolve_missed_arrivals' | 'resolve_overdue_departures' | 'post_room_charges' | 'post_scheduled_add_ons' | 'post_facility_charges' | 'update_room_statuses' | 'snapshot_statistics' | 'close_and_open_next';
export type AuditStepStatus = 'running' | 'completed' | 'failed';
export type AuditTrigger = 'scheduled' | 'manual';
export type BillingMode = 'master_pays' | 'master_pays_all' | 'each_pays';
export type BlogPostPublishRefusal = 'already_published' | 'no_text' | 'too_soon' | 'was_live';
export type BlogPostStatus = 'draft' | 'published';
export type BookableOnlineResult = 'saved' | 'not-available' | 'last-plan';
export type BookingChangeKind = 'new' | 'cancellation' | 'amendment' | 'no-show';
export type BookingClientType = 'microsite' | 'api-only' | 'demo';
export type BookingEngineMode = 'microsite' | 'api-only';
export type BookingHoldStatus = 'held' | 'paid' | 'confirmed' | 'expired';
export type BookingSourceIcon = 'phone' | 'message-circle' | 'mail' | 'globe' | 'users' | 'handshake' | 'briefcase-business' | 'building-2' | 'footprints' | 'ticket' | 'megaphone' | 'star';
export type BookingSourceType = 'direct' | 'ota' | 'company' | 'walk_in' | 'booking_engine';
export type BookingSummaryTitle = 'proforma_invoice' | 'booking_summary' | 'reservation_summary';
export type BuiltinReservationView = 'all' | 'arrivals' | 'departures' | 'in_house' | 'diet';
export type BusinessDateStatus = 'open' | 'auditing' | 'closed';
export type ChannelAlertEvent = 'non_acked_booking' | 'booking_unmapped_room' | 'booking_unmapped_rate' | 'sync_error' | 'rate_error' | 'channel_removal_warning' | 'property_removal_warning' | 'connection_changed' | 'structure_sync_failed' | 'removal_blocked' | 'cancellation_not_applied' | 'ota_payment_not_posted';
export type ChannelBookingDate = 'arrival' | 'booked';
export type ChannelConnectionStatus = 'draft' | 'mapped' | 'active' | 'paused' | 'error';
export type ChannelDashboardPeriod = '7d' | '14d' | '30d' | '90d' | 'q1' | 'q2' | 'q3' | 'q4' | 'year';
export type ChannelMessageSender = 'guest' | 'property' | 'system';
export type ChannelOwnerStatus = 'being_connected' | 'live' | 'paused';
export type ChannelPropertyStatus = 'not_synced' | 'synced' | 'paused' | 'error';
export type ChannelProvider = 'channex';
export type ChannelRemovalKind = 'rate_plan' | 'room_type' | 'unlink';
export type ChannelRemovalState = 'pending' | 'done' | 'blocked';
export type ChannelReviewCategory = 'clean' | 'comfort' | 'facilities' | 'location' | 'staff' | 'value' | 'accuracy' | 'checkin' | 'communication';
export type ChannelSellMode = 'per_room' | 'per_person';
export type ChannelSupport = 'full' | 'flattened' | 'unsupported';
export type ChannelSyncState = 'idle' | 'queued' | 'running' | 'done' | 'failed';
export type ChargeBucket = 'accommodation' | 'day-use' | 'fees' | 'extras' | 'adjustments';
export type ChargeStatus = 'posted' | 'reversal' | 'moved';
export type ChargingUnit = 'per_item' | 'per_night' | 'per_stay' | 'per_guest_night' | 'per_guest';
export type CheckInRoomState = 'assigned' | 'auto' | 'none';
export type CollectedTaxesPayer = 'company' | 'guest';
export type ColumnAlign = 'left' | 'center' | 'right';
export type CommissionEntryType = 'collected' | 'refunded' | 'refund_fee' | 'commission' | 'adjustment' | 'carried_forward' | 'plan_fee';
export type CommissionPeriod = 'day' | 'week' | 'month' | 'quarter' | 'year';
export type CommissionRateStatus = 'scheduled' | 'current' | 'past';
export type CommissionService = 'booking_engine' | 'channel_manager';
export type CompanyAccess = 'everyone' | 'all' | 'selected';
export type CompanyImportMode = 'simple' | 'detailed';
export type CompanyLinkRefusal = 'not_pending' | 'company_suspended' | 'property_not_live' | 'login_not_available' | 'already_linked';
export type CompanyMarket = 'local' | 'international';
export type CompanyRateMarket = 'all' | 'local' | 'international';
export type CompanyStatus = 'active' | 'suspended';
export type CompanyType = 'corporate' | 'travel_agent' | 'government';
export type CompanyUserStatus = 'pending' | 'active' | 'revoked';
export type ConciergeEInvoiceState = 'after_check_out' | 'unavailable' | 'window_closed' | 'in_summary' | 'open' | 'processing' | 'valid';
export type ConciergeStep = 'identity' | 'card' | 'payment' | 'check_in' | 'key' | 'home' | 'checked_out' | 'not_open' | 'hold_expired' | 'desk';
export type ConfirmationLetterBlock = 'recipient' | 'stay_dates' | 'check_in_out_times' | 'rooms' | 'main_guest' | 'rate_plan' | 'inclusions' | 'external_reference' | 'itinerary' | 'total_price' | 'deposit_paid' | 'balance_due' | 'cancellation_policy' | 'payment_details';
export type ConfirmationLetterSection = 'recipient' | 'booking' | 'footer';
export type ConfirmationLetterTitle = 'confirmation_letter' | 'booking_confirmation' | 'reservation_confirmation';
export type ContactEnquiryDepartment = 'management' | 'operations' | 'front_office' | 'sales_marketing' | 'finance' | 'it' | 'other';
export type ContactEnquiryInterest = 'pms' | 'channel_manager' | 'website_design' | 'payment_gateway' | 'smart_locks' | 'self_check_in_kiosk' | 'self_check_in_system' | 'operations_consulting';
export type ContactEnquiryPropertyType = 'homestay' | 'apartment' | 'villa' | 'guesthouse' | 'serviced_apartment' | 'hotel' | 'resort' | 'hostel' | 'other';
export type ContactEnquirySource = 'estatell' | 'noddinggate';
export type ContactEnquiryStatus = 'new' | 'contacted' | 'closed';
export type ContactEnquiryTimeline = 'asap' | 'one_to_three_months' | 'three_to_six_months' | 'later' | 'exploring';
export type ContentScoreBand = 'excellent' | 'good' | 'needs_attention' | 'at_risk';
export type CostAllocation = 'equally' | 'by_nights';
export type CostRecurrence = 'once' | 'monthly';
export type CostScope = 'all_units' | 'chosen_units';
export type DashboardTab = 'performance' | 'today';
export type DefaultMealPeriod = 'breakfast' | 'lunch' | 'dinner';
export type DefaultRoleEnum = 'owner' | 'manager' | 'front_desk' | 'housekeeping' | 'finance';
export type DiscountScope = 'room_only' | 'all_charges' | 'selected';
export type DiscountType = 'percent' | 'fixed' | 'open';
export type DocumentDetailLevel = 'summary' | 'standard' | 'detailed';
export type DocumentType = 'reservation' | 'folio' | 'invoice' | 'credit_note' | 'receipt' | 'registration_card' | 'event' | 'pos_order' | 'pos_shift';
export type DormStrategy = 'bed_as_unit' | 'native_dorm';
export type EInvoiceDocumentType = '01' | '02' | '03' | '04' | '11';
export type EInvoiceEnvironment = 'mock' | 'sandbox' | 'production';
export type EInvoiceScenario = 'folio' | 'ar_invoice' | 'consolidation' | 'pos_order';
export type EInvoiceStatus = 'draft' | 'pending' | 'submitted' | 'valid' | 'invalid' | 'cancelled';
export type EarlyDeparturePolicy = 'charge_full' | 'charge_used_nights';
export type EndedStayChoice = 'arrived_last_night' | 'arriving_today';
export type EventStatus = 'tentative' | 'confirmed' | 'completed' | 'cancelled';
export type FacilityBookedBy = 'item' | 'person';
export type FacilityBookingOwner = 'room' | 'event';
export type FacilityBookingStatus = 'tentative' | 'confirmed' | 'cancelled';
export type FacilityBookingsTab = 'all' | 'activities' | 'facilities';
export type FacilityKind = 'activity' | 'facility';
export type FacilityRateBasis = 'day' | 'session' | 'hour' | 'each';
export type FacilitySessionLength = 'whole' | '30' | '60' | '90' | '120' | '180' | '240';
export type FieldVisibility = 'hidden' | 'optional' | 'required';
export type FolioRowTag = 'scheduled' | 'overridden' | 'reversed' | 'reversal' | 'refund' | 'manual';
export type FolioStatus = 'open' | 'closed' | 'voided';
export type FolioType = 'master' | 'unit' | 'third_party' | 'event';
export type ForecastBasis = 'actual' | 'today' | 'forecast';
export type GatewayPaymentStatus = 'created' | 'paid' | 'failed';
export type GatewayRefundStatus = 'pending' | 'processed' | 'failed';
export type Gender = 'male' | 'female';
export type GoLiveDecision = 'approved' | 'rejected' | 'withdrawn';
export type GroupReportTab = 'by-property' | 'by-date' | 'bookings';
export type GuestBulkAction = 'mark-vip' | 'unmark-vip' | 'blacklist' | 'unblacklist' | 'anonymize';
export type GuestEmail = 'booking_confirmation' | 'booking_cancelled' | 'late_payment_refunded' | 'walk_in_confirmed' | 'concierge_stay_link' | 'thank_you' | 'e_invoice' | 'payment_reminder' | 'pre_arrival';
export type GuestEmailReminderOutcome = 'sent' | 'skipped';
export type GuestEmailSendError = 'address_refused' | 'sending_paused' | 'send_failed';
export type GuestEmailSendStatus = 'queued' | 'skipped' | 'failed' | 'sent';
export type GuestEmailSkipReason = 'cancelled' | 'paid' | 'no_email' | 'turned_off' | 'too_late' | 'address_refused';
export type GuestMatchReason = 'phone' | 'email' | 'id_number' | 'name_and_birth_date' | 'name';
export type GuestRequestRefusal = 'invalid_transition' | 'stay_not_in_house' | 'room_mismatch' | 'resolved_on_closed_date' | 'note_required' | 'no_target' | 'too_many_open' | 'assignee_not_allowed';
export type GuestRequestSource = 'in_person' | 'phone' | 'message' | 'concierge';
export type GuestRequestStatus = 'open' | 'in_progress' | 'resolved' | 'cancelled';
export type GuestRequestType = 'housekeeping' | 'maintenance' | 'complaint' | 'other' | 'refund';
export type HolidaySource = 'malaysia_public_holidays' | 'malaysia_school_holidays';
export type HousekeepingBulkAction = 'assign' | 'mark_clean' | 'mark_inspected' | 'set_priority' | 'clear_priority' | 'add_remark' | 'needs_maintenance';
export type HousekeepingReason = 'departed' | 'stay_over';
export type HousekeepingRefusal = 'out_of_service' | 'invalid_transition' | 'cleaning_in_progress' | 'cleaning_not_started';
export type HousekeepingStatus = 'clean' | 'dirty' | 'inspected';
export type HousekeepingStay = 'due_out' | 'in_house' | 'checked_out' | 'arriving';
export type IdentityDocumentType = 'mykad' | 'passport' | 'other';
export type ImpersonationReason = 'onboarding_help' | 'support' | 'setup_check';
export type InclusionEnd = 'departure_day' | 'night_before_departure';
export type InclusionStart = 'arrival_day' | 'day_after_arrival';
export type InvoiceKind = 'folio' | 'trip';
export type KeyportApiError = 'invalid_pairing_code' | 'pairing_code_expired' | 'pairing_code_used' | 'unauthorized' | 'door_locks_disabled' | 'upgrade_required' | 'job_not_found' | 'job_already_finished' | 'invalid_request';
export type KeyportDeviceStatus = 'online' | 'offline' | 'revoked';
export type KeyportJobStatus = 'pending' | 'claimed' | 'succeeded' | 'failed' | 'uncertain' | 'cancelled' | 'expired';
export type KeyportJobType = 'guest_card.issue' | 'guest_card.rewrite' | 'guest_card.erase' | 'guest_card.read';
export type KioskKeyMode = 'pin' | 'card' | 'both';
export type KioskStatus = 'awaiting_pairing' | 'paired' | 'code_expired' | 'revoked';
export type Locale = 'en' | 'ms';
export type LockProvider = 'ttlock' | 'elock';
export type MailActorType = 'system' | 'property' | 'partner' | 'admin' | 'guest' | 'company';
export type MailBounceType = 'permanent' | 'transient' | 'undetermined';
export type MailDeliverabilityEvent = 'deliverability.warning' | 'deliverability.paused';
export type MailGuardrailStatus = 'ok' | 'warning' | 'paused';
export type MailStatus = 'sent' | 'delivered' | 'bounced' | 'complained' | 'failed' | 'suppressed';
export type MailTeam = 'app' | 'guests';
export type ManualFolioReason = 'paper_folio' | 'missed_charge' | 'missed_payment' | 'old_system' | 'fix_mistake' | 'other';
export type ManualRowType = 'charge' | 'payment' | 'refund';
export type MealType = 'breakfast' | 'lunch' | 'dinner' | 'other';
export type MediaDisk = 'local' | 'r2';
export type MissedArrivalPolicy = 'mark_no_show' | 'keep_as_late_arrival';
export type NavigationContext = 'front-desk' | 'products' | 'pos' | 'unit-owners' | 'finance' | 'reports' | 'activity-log' | 'settings' | 'group-front-desk' | 'group-reports';
export type NearbyPlaceStatus = 'pending' | 'approved' | 'rejected';
export type NotificationChannel = 'mail' | 'database';
export type NotificationFeature = 'night_audit' | 'channel_manager' | 'booking_website' | 'company_portal' | 'guest_requests' | 'self_check_in' | 'housekeeping' | 'ai_assistant' | 'pos' | 'finance' | 'door_locks' | 'account_and_setup';
export type NotificationInboxTab = 'all' | 'unread' | 'archived';
export type NotificationType = 'night_audit_completed' | 'night_audit_exceptions' | 'night_audit_failed' | 'channel_booking_received' | 'channel_booking_cancelled' | 'channel_removal_blocked' | 'channel_booking_not_matched' | 'channel_guest_message' | 'channel_cancellation_not_applied' | 'online_booking_received' | 'online_booking_cancelled' | 'online_refund_needs_attention' | 'portal_booking_created' | 'portal_booking_cancelled' | 'portal_cancellation_requested' | 'payment_slip_received' | 'guest_request_received' | 'guest_request_assigned' | 'check_out_requested' | 'refund_requested' | 'self_checked_in' | 'walk_in_booked' | 'room_assigned' | 'room_needs_maintenance' | 'registration_card_link' | 'ai_thread_escalated' | 'ai_cap_nearly_reached' | 'ai_key_failing' | 'einvoice_rejected' | 'accounting_sync_failed' | 'door_key_failed' | 'onboarding_reminder' | 'go_live_approved' | 'go_live_rejected' | 'support_access_used' | 'dorm_strategy_changed' | 'nearby_place_removed' | 'email_health_warning' | 'local_event_coming';
export type OccupancyPosition = 'top' | 'bottom';
export type OldFolioMode = 'one_amount' | 'copy_line_by_line';
export type OldFolioRowKind = 'room' | 'charge' | 'tax' | 'payment';
export type OnboardingPhase = 'property' | 'rooms' | 'finance' | 'prices' | 'channels' | 'review';
export type OnboardingStep = 'basics' | 'check_in_essentials' | 'team' | 'room_types' | 'rooms' | 'taxes' | 'payment_methods' | 'companies' | 'basic_rate' | 'charge_items' | 'discounts' | 'channel_manager' | 'review';
export type OtaCredentialStatus = 'pending' | 'processed';
export type OverdueDeparturePolicy = 'extend_one_night' | 'block';
export type OwnerNightState = 'booked' | 'free' | 'owner_stay' | 'blocked' | 'not_owned';
export type OwnerPaymentMethod = 'bank_transfer' | 'cash' | 'cheque' | 'other';
export type OwnerPaymentStatus = 'pending' | 'processing' | 'partial' | 'reported' | 'paid' | 'on_hold' | 'failed';
export type OwnerRevenueBase = 'before_ota' | 'after_ota';
export type OwnerSetupMethod = 'email_link' | 'initial_password';
export type OwnerStatementRowStatus = 'not_issued' | 'issued' | 'out_of_date' | 'in_progress';
export type OwnerStatementStatus = 'issued' | 'superseded';
export type PackageDropOutPricing = 'keep_price' | 'reprice';
export type PackagePriceSource = 'row_price' | 'child' | 'single_supplement' | 'bed_supplement' | 'extra_guest';
export type PackageStayRole = 'seller' | 'partner' | 'stay';
export type PackageUnit = 'per_guest' | 'per_room';
export type PageOrientation = 'portrait' | 'landscape';
export type ParkingAvailability = 'none' | 'on_site' | 'nearby';
export type ParkingPriceUnit = 'free' | 'hour' | 'night' | 'entry';
export type ParkingType = 'self' | 'valet' | 'both';
export type PartnerStatus = 'invited' | 'active' | 'suspended';
export type PasscodeKind = 'generated' | 'custom';
export type PasscodeMode = 'generated' | 'custom';
export type PasscodeStatus = 'pending' | 'active' | 'failed' | 'revoked' | 'expired';
export type PaymentDateBasis = 'posted' | 'received';
export type PaymentMethodType = 'cash' | 'card' | 'bank_transfer' | 'e_wallet' | 'ota_collected' | 'direct_bill' | 'old_system' | 'online';
export type PaymentMode = 'test' | 'live';
export type PaymentProofStatus = 'submitted' | 'accepted' | 'rejected';
export type PaymentPurpose = 'advance' | 'settlement' | 'security_deposit';
export type PaymentReportStatus = 'pending' | 'completed' | 'failed' | 'voided';
export type PaymentStage = 'before_arrival' | 'in_house' | 'departed';
export type PaymentStatus = 'pending' | 'completed' | 'failed';
export type PayoutVoucherStatus = 'draft' | 'approved' | 'paid' | 'carried_forward';
export type PdfFont = 'office' | 'modern' | 'fancy' | 'handwritten';
export type PdfFontSize = 'small' | 'medium' | 'large';
export type PdfTableStyle = 'minimal' | 'lined' | 'shaded';
export type PerformancePreset = '7d' | '30d' | 'month' | 'last-month' | '12m';
export type PermissionEnum = 'front-desk.view' | 'front-desk.check-in' | 'front-desk.check-out' | 'front-desk.check-in-without-card' | 'front-desk.waive-fees' | 'front-desk.undo-check-in' | 'front-desk.undo-check-out' | 'registration-card.sign' | 'registration-card.send-link' | 'registration-card.void' | 'reservations.view' | 'reservations.manage' | 'reservations.change-price' | 'events.view' | 'events.manage' | 'facilities.book' | 'rates.view' | 'rates.manage' | 'rates.override-restrictions' | 'channel.view' | 'channel.reply' | 'guests.view' | 'guests.manage' | 'guests.blacklist' | 'guests.view-documents' | 'guests.merge' | 'guests.anonymize' | 'guest-requests.view' | 'guest-requests.manage' | 'guest-requests.resolve' | 'ai-chats.close' | 'folio.post-charge' | 'folio.reverse' | 'folio.transfer' | 'folio.discount' | 'folio.discount-open' | 'folio.close' | 'folio.reopen' | 'folio.print-voucher' | 'folio.manual' | 'folio.view-manual-entries' | 'folio.waive-tax' | 'payment.record' | 'payment.refund' | 'payment.refund-other-method' | 'rooms.view' | 'rooms.manage' | 'rooms.block' | 'housekeeping.view' | 'housekeeping.update' | 'housekeeping.inspect' | 'housekeeping.edit-times' | 'night-audit.run' | 'night-audit.force' | 'night-audit.receive-report' | 'reports.view' | 'company.view' | 'company.manage' | 'company.credit-override' | 'city-ledger.invoice' | 'city-ledger.credit-note' | 'city-ledger.payment' | 'city-ledger.allocate' | 'einvoice.view' | 'einvoice.manage' | 'payouts.view' | 'owner_statements.view' | 'owner_statements.manage' | 'pos.view' | 'pos.manage' | 'pos.resolve' | 'meals.redeem' | 'pos.sell' | 'pos.shift' | 'pos.void' | 'pos.discount' | 'pos.refund' | 'pos.kds' | 'pos.menu' | 'pos.inventory' | 'pos.hardware' | 'pos.reports' | 'settings.manage' | 'notification.manage' | 'registration-card.manage-terms' | 'booking-website.manage' | 'booking-website.publish' | 'booking-website.api' | 'booking-website.payment-mode' | 'staff.view' | 'staff.manage' | 'roles.manage';
export type PlaceDistanceKind = 'walk' | 'road' | 'straight_line';
export type PlatformFeature = 'channel-manager' | 'transportation' | 'accounting-integration' | 'door-locks' | 'e-invoicing' | 'kiosks' | 'booking-engine' | 'concierge' | 'bed-room-types' | 'pos' | 'facilities' | 'ai-assistant' | 'unit-owners' | 'mykad-reader' | 'market-calendar' | 'dynamic-rates' | 'extra-beds';
export type PolicyChargeMode = 'free' | 'fixed_amount' | 'percentage';
export type PolicyRateBasis = 'booked_rate' | 'current_rate';
export type PolicyScope = 'first_night' | 'whole_stay' | 'unused_nights' | 'one_charge' | 'nightly';
export type PolicyTab = 'no-show' | 'cancellation' | 'early-departure' | 'late-checkout';
export type PortalCancelMode = 'free' | 'request' | 'closed';
export type PortalLoginOutcome = 'unchanged' | 'removed' | 'created' | 'invited' | 'refused';
export type PortalLoginRefusal = 'other_kind_of_account' | 'taken_by_other_company' | 'not_available' | 'company_suspended';
export type PosAvailability = 'all' | 'pos_only' | 'none';
export type PosCashMovementKind = 'float_in' | 'safe_drop' | 'payout' | 'no_sale_open';
export type PosDiningKind = 'dine_in' | 'takeaway' | 'room_service' | 'poolside' | 'minibar' | 'delivery';
export type PosDiscountType = 'fixed_percent' | 'fixed_amount' | 'variable_percent' | 'variable_amount' | 'fixed_price' | 'foc';
export type PosDynamicQrStatus = 'pending' | 'paid' | 'expired' | 'cancelled' | 'resolved';
export type PosKitchenStatus = 'draft' | 'held' | 'fired' | 'preparing' | 'ready' | 'served' | 'voided';
export type PosOnlinePaymentStatus = 'pending' | 'paid' | 'failed' | 'expired' | 'unapplied' | 'resolved';
export type PosOperationMode = 'pay_first' | 'pay_later';
export type PosOrderLineKind = 'item' | 'combo_component' | 'packaging_fee';
export type PosOrderSource = 'terminal' | 'table_qr' | 'room_qr';
export type PosOrderStatus = 'open' | 'settled' | 'voided' | 'merged';
export type PosOrderType = 'sale' | 'refund';
export type PosPaymentDirection = 'in' | 'out';
export type PosPaymentStatus = 'captured' | 'replaced' | 'voided';
export type PosPinOutcome = 'verified' | 'invalid_pin' | 'pin_locked' | 'no_pin' | 'pin_upgrade_required' | 'self_approval_not_allowed' | 'approver_lacks_permission' | 'terminal_mode_required';
export type PosPostingStatus = 'posted' | 'reversed' | 'pending_review' | 'ignored';
export type PosPostingType = 'charge' | 'void';
export type PosPricingType = 'fixed' | 'variable';
export type PosPromotionKind = 'happy_hour' | 'bogo' | 'spend_threshold' | 'promo_code';
export type PosPurchaseOrderStatus = 'draft' | 'ordered' | 'received' | 'cancelled';
export type PosQrSessionKind = 'table' | 'room';
export type PosReconciliationStatus = 'verified' | 'pending_verification';
export type PosRoundingMode = 'none' | 'five_sen' | 'ten_sen';
export type PosRoundingPolicy = 'cash_leg_only' | 'whole_bill_when_cash_present';
export type PosShiftStatus = 'open' | 'closing_control' | 'closed';
export type PosStationMode = 'kds' | 'browser_print' | 'posport_printer' | 'both';
export type PosStockMovementKind = 'sale' | 'void_return' | 'refund_return' | 'purchase_receive' | 'transfer_in' | 'transfer_out' | 'waste' | 'stocktake_adjustment';
export type PosStocktakeStatus = 'draft' | 'closed';
export type PosTableShape = 'square' | 'round' | 'rect';
export type PosTenderType = 'cash' | 'card' | 'e_wallet' | 'duitnow_qr' | 'payment_voucher' | 'room_charge';
export type PricingBasis = 'per_room' | 'per_guest' | 'per_bed' | 'package' | 'day_use';
export type PropertyCostCategory = 'cleaning' | 'laundry' | 'electricity' | 'water' | 'internet' | 'service' | 'check_in' | 'check_out' | 'utilities' | 'maintenance' | 'supplies' | 'insurance' | 'management' | 'other';
export type PropertyProduct = 'full_pms' | 'channel_manager_only';
export type PropertyStatus = 'onboarding' | 'pending_approval' | 'live' | 'suspended';
export type PropertyType = 'hotel' | 'hostel' | 'resort' | 'serviced_apartment' | 'homestay';
export type RateDerivation = 'percent' | 'amount';
export type RatePlanStatus = 'active' | 'archived';
export type RegistrationCardField = 'full_name' | 'nationality' | 'identity_document' | 'date_of_birth' | 'gender' | 'address' | 'phone' | 'email' | 'vehicle_plate' | 'remarks' | 'marketing_consent' | 'booking_number' | 'check_in' | 'check_out' | 'nights' | 'guest_count' | 'room' | 'rate_per_night' | 'total_charges';
export type RegistrationCardFieldGroup = 'guest' | 'stay' | 'prices';
export type RegistrationCardHeader = 'compact' | 'normal';
export type RegistrationCardScope = 'primary_only' | 'every_adult';
export type RegistrationCardStatus = 'draft' | 'signed' | 'void';
export type RemarkKind = 'housekeeping' | 'dietary' | 'package' | 'payment';
export type ReportCategory = 'front-desk' | 'revenue' | 'finance' | 'kitchen' | 'audit';
export type ReportDatePreset = 'today' | 'yesterday' | 'tomorrow' | 'next-7-days' | 'this-week' | 'last-week' | 'next-week' | 'this-month' | 'last-month' | 'this-year' | 'last-30-days' | 'next-3-months' | 'next-6-months' | 'next-12-months';
export type ReportGroup = 'day' | 'month' | 'method' | 'staff' | 'room_type' | 'source' | 'rate_plan' | 'status' | 'sales_person' | 'market_segment' | 'company';
export type ReportKey = 'arrivals' | 'departures' | 'in-house' | 'occupancy' | 'history-forecast' | 'occupancy-by-room-type' | 'on-the-books' | 'booking-changes' | 'revenue' | 'payments' | 'folio-ledger' | 'tax' | 'meal-counts' | 'night-audit-history' | 'outstanding-balance' | 'deposit-liability' | 'invoice-summary' | 'non-national-guests' | 'police-report' | 'housekeeping-tasks' | 'housekeeping-items' | 'housekeeping-log' | 'house-status' | 'agent-payments' | 'boat-manifest' | 'checked-out' | 'daily-revenue' | 'daily-charges' | 'guests' | 'ai-chats' | 'booking-performance' | 'facility-bookings' | 'transfer-manifest' | 'reservations';
export type ReservationGrouping = 'none' | 'property' | 'status' | 'source' | 'company' | 'market_segment' | 'sales_person' | 'arrival_date' | 'balance' | 'room_type' | 'room_group' | 'housekeeping_status' | 'meal_time';
export type ReservationRoomBoxState = 'assigned' | 'unassigned' | 'auto_assign' | 'cancelled' | 'no_show';
export type ReservationStatus = 'confirmed' | 'in_house' | 'completed' | 'cancelled';
export type ReservationViewIcon = 'calendar-days' | 'log-in' | 'log-out' | 'concierge-bell' | 'utensils' | 'star' | 'users' | 'briefcase' | 'clock' | 'bed-double' | 'wallet' | 'tag' | 'flag';
export type ReservationViewRule = 'all' | 'arrivals' | 'departures' | 'in_house';
export type RevisionKind = 'new' | 'modified' | 'cancelled';
export type RoomBlockReason = 'maintenance' | 'owner_use' | 'out_of_order' | 'other';
export type RoomBlockRefusal = 'unavailable' | 'ended' | 'blocked' | 'has_stay';
export type RoomDayState = 'arriving' | 'in_house' | 'departing' | 'vacant' | 'blocked';
export type RoutingRuleSource = 'billing_mode' | 'manual';
export type RunJobType = 'diesel' | 'linen' | 'supplies' | 'staff' | 'maintenance' | 'other';
export type RunKind = 'guests' | 'job' | 'activity';
export type SellUnit = 'room' | 'bed';
export type SignInResult = 'succeeded' | 'failed' | 'two_factor_failed' | 'locked_out';
export type SignInSessionStatus = 'active' | 'idle' | 'signed_out' | 'ended';
export type SiteTemplateStatus = 'draft' | 'available' | 'retired';
export type SiteTemplateType = 'standard' | 'custom';
export type SpreadsheetFormat = 'csv' | 'xlsx';
export type StayDiscountType = 'percent' | 'amount';
export type StayType = 'overnight' | 'day_use';
export type StayViewGrouping = 'none' | 'room_group' | 'room_type';
export type StepState = 'locked' | 'not_started' | 'in_progress' | 'done' | 'needs_attention';
export type SurchargeType = 'none' | 'fixed' | 'percent';
export type SwatchColor = 'gray' | 'red' | 'orange' | 'amber' | 'green' | 'teal' | 'blue' | 'indigo' | 'violet' | 'pink';
export type SystemTransactionCode = 'room_revenue' | 'no_show_revenue' | 'cancellation_revenue' | 'late_checkout_revenue' | 'early_departure_revenue' | 'day_use_revenue' | 'food_and_beverage_revenue' | 'laundry_revenue' | 'minibar_revenue' | 'fee_revenue' | 'damage_revenue' | 'sst_tax' | 'tourism_tax' | 'cash_payment' | 'card_payment' | 'bank_transfer_payment' | 'ewallet_payment' | 'ota_collected_payment' | 'direct_bill_payment' | 'security_deposit' | 'refund' | 'adjustment' | 'discount' | 'opening_balance' | 'old_system_payment' | 'online_payment' | 'folio_transfer' | 'trip_settlement' | 'rounding';
export type TabbedReport = 'guest-list' | 'daily-report' | 'housekeeping' | 'rooms-on-books' | 'occupancy';
export type TaxRateType = 'percent' | 'flat';
export type TaxWaiverReason = 'paid_elsewhere' | 'guest_receipt';
export type TemporaryPasswordExportFormat = 'message' | 'csv' | 'xlsx' | 'pdf';
export type TermsDocumentKind = 'registration_terms' | 'confirmation_letter';
export type TermsPlaceholder = 'property_name' | 'check_in_time' | 'check_out_time' | 'security_deposit' | 'tourism_tax_rate' | 'guest_name' | 'reference' | 'arrival_date' | 'departure_date' | 'nights' | 'booking_details';
export type TermsPreset = 'standard_hotel' | 'hostel' | 'resort' | 'serviced_apartment' | 'homestay';
export type ThemePackage = 'estatell' | 'ocean' | 'dusk' | 'sand' | 'mist' | 'graphite' | 'rose' | 'high_contrast';
export type TimelineOccupancyRows = 'total' | 'split' | 'both';
export type Tone = 'neutral' | 'info' | 'success' | 'warning' | 'danger';
export type TransactionCategory = 'room' | 'food_and_beverage' | 'laundry' | 'minibar' | 'transport' | 'facility' | 'fee' | 'tax' | 'discount' | 'cash' | 'card' | 'bank_transfer' | 'e_wallet' | 'ota_collected' | 'direct_bill' | 'deposit' | 'refund' | 'adjustment' | 'opening_balance' | 'old_system' | 'online' | 'other';
export type TransactionKind = 'charge' | 'payment' | 'adjustment' | 'tax';
export type TransportChargeType = 'per_person' | 'private' | 'included' | 'own';
export type TransportDirection = 'in' | 'out';
export type TransportMode = 'boat' | 'road';
export type TripPaymentScope = 'whole_trip' | 'this_stay';
export type UnitAction = 'check-in' | 'check-out' | 'check-out-as-day-use' | 'late-check-out' | 'change-dates' | 'cancel' | 'no-show' | 'reinstate' | 'move-room' | 'swap-room' | 'undo-check-in' | 'undo-check-out' | 'waive-tax';
export type UnitMovement = 'arrivals' | 'departures';
export type UnitOwnerKind = 'individual' | 'company';
export type UnitOwnerLinkStatus = 'pending' | 'active' | 'revoked';
export type UnitOwnerLoginOutcome = 'unchanged' | 'removed' | 'created' | 'invited' | 'refused';
export type UnitOwnerLoginRefusal = 'other_kind_of_account' | 'taken_by_other_owner' | 'not_available' | 'owner_archived';
export type UnitStatus = 'confirmed' | 'checked_in' | 'checked_out' | 'cancelled' | 'no_show';
export type WastaysEventType = 'create' | 'check_in' | 'charge' | 'adjustment' | 'repair' | 'payment' | 'deposit' | 'refund' | 'reversal' | 'folio_movement' | 'stay_change' | 'early_departure' | 'check_out';
export type WebhookDeliveryStatus = 'pending' | 'retrying' | 'delivered' | 'refused' | 'failed';
export type WebhookEvent = 'booking.created' | 'booking.updated' | 'booking.cancelled' | 'booking.no_show' | 'stay.checked_in' | 'stay.checked_out' | 'stay.welcome_ready' | 'payment.received' | 'payment.refunded' | 'folio.closed' | 'guest.created' | 'guest.updated' | 'guest.merged' | 'guest.anonymized' | 'room.cleaned' | 'room.maintenance_flagged' | 'night_audit.completed' | 'channel.alert' | 'ai.escalated';
export type Weekday = 'monday' | 'tuesday' | 'wednesday' | 'thursday' | 'friday' | 'saturday' | 'sunday';
export type WeekendNights = 'fri_sat' | 'sat_sun';
}
}
declare namespace Illuminate {
export type CursorPaginator<TKey, TValue> = {
data: TKey extends string ? Record<TKey, TValue> : TValue[],
links: {
url: string | null,
label: string,
active: boolean,
}[],
meta: {
path: string,
per_page: number,
next_cursor: string | null,
next_page_url: string | null,
prev_cursor: string | null,
prev_page_url: string | null,
},
};
export type CursorPaginatorInterface<TKey, TValue> = Illuminate.CursorPaginator<TKey, TValue>;
export type LengthAwarePaginator<TKey, TValue> = {
data: TKey extends string ? Record<TKey, TValue> : TValue[],
links: {
url: string | null,
label: string,
active: boolean,
}[],
meta: {
total: number,
current_page: number,
first_page_url: string,
from: number | null,
last_page: number,
last_page_url: string,
next_page_url: string | null,
path: string,
per_page: number,
prev_page_url: string | null,
to: number | null,
},
};
export type LengthAwarePaginatorInterface<TKey, TValue> = Illuminate.LengthAwarePaginator<TKey, TValue>;
}
declare namespace Spatie {
namespace LaravelData {
export type CursorPaginatedDataCollection<TKey, TValue> = Illuminate.CursorPaginator<TKey, TValue>;
export type PaginatedDataCollection<TKey, TValue> = Illuminate.LengthAwarePaginator<TKey, TValue>;
}
}
