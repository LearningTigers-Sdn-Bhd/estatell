import { useForm } from '@inertiajs/react';
import { ImagePlus, Lock } from 'lucide-react';
import { useState } from 'react';
import {
    BookingSourceBadge,
    firstBadgeLetter,
} from '@/components/pms/booking-source-badge';
import { EnumSelect } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { ImageCropArea } from '@/components/pms/image-crop-area';
import { LogoTile } from '@/components/pms/logo-tile';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { useLogoCropStep } from '@/components/pms/use-logo-crop-step';
import { useRetainedValue } from '@/components/pms/use-retained-value';
import { BookingSourceBadgeFields } from '@/components/pms/settings/booking-source-badge-fields';
import type { BadgeMode } from '@/components/pms/settings/booking-source-badge-fields';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { store, update } from '@/routes/settings/booking-sources';

type Source = App.Data.Reservations.BookingSourceRowData;
type Channel = App.Data.Reservations.BookingSourceChannelOptionData;
type Option = { value: string; label: string };

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The row to edit, or null for a new booking source. */
    source: Source | null;
    types: Option[];
    channels: Channel[];
    icons: Option[];
    colors: Option[];
    /** Closes this Dialog and asks the page to confirm the delete, so only one overlay is open at a time. */
};

/**
 * The logo of the chosen OTA channel, or null when the source has no real channel. The row knows its own channel, which
 * may be turned off and so missing from the options.
 */
function channelLogoOf(
    source: Source | null,
    channel: Channel | undefined,
    channelId: string,
): { url: string | null } | null {
    if (source && String(source.otaChannelId) === channelId) {
        return source.canUseChannelLogo ? { url: source.channelLogoUrl } : null;
    }

    return channel && !channel.isOther ? { url: channel.logoUrl } : null;
}

function BookingSourceForm({
    open,
    onOpenChange,
    source,
    types,
    channels,
    icons,
    colors,
}: Props) {
    const locked = source !== null && (source.isSystem || source.usedCount > 0);
    const form = useForm({
        name: source?.badge.name ?? '',
        type: source?.badge.type ?? 'direct',
        ota_channel_id: source?.otaChannelId ? String(source.otaChannelId) : '',
        channel_name: '',
        badge_icon: source?.badge.icon ?? 'globe',
        badge_letters: source?.badge.letters ?? '',
        badge_color: source?.badge.color ?? 'gray',
        is_active: source?.isActive ?? true,
        badge_logo: null as File | null,
    });
    /** The icon or the letters. It stays saved under a logo, and shows again when the logo is deleted. */
    const [plainMode, setPlainMode] = useState<'icon' | 'letters'>(
        source && !source.badge.icon ? 'letters' : 'icon',
    );
    /** What covers the icon or the letters. A new source starts with its channel's logo, once it has a real channel. */
    const [cover, setCover] = useState<'channel' | 'logo' | null>(
        source === null || source.usesChannelLogo
            ? 'channel'
            : source.logoOriginalUrl
              ? 'logo'
              : null,
    );
    const savedLogoUrl = source?.logoOriginalUrl ?? null;
    const logo = useLogoCropStep({
        savedUrl: savedLogoUrl,
        onChange: (file) => {
            form.setData('badge_logo', file);
            form.clearErrors('badge_logo');
        },
    });

    const [badgeTouched, setBadgeTouched] = useState(source !== null);

    const channel = channels.find(
        (option) => String(option.id) === form.data.ota_channel_id,
    );
    const isOtherChannel = source === null && !!channel?.isOther;
    const isOta = form.data.type === 'ota';
    const channelLogo = isOta
        ? channelLogoOf(source, channel, form.data.ota_channel_id)
        : null;
    const mode: BadgeMode =
        cover === 'logo'
            ? 'logo'
            : cover === 'channel' && channelLogo
              ? 'channel'
              : plainMode;
    const previewName =
        (isOtherChannel ? form.data.channel_name : form.data.name).trim() ||
        'New booking source';

    /** A new source's badge follows its type, channel and name until the badge is edited by hand. */
    const change = (data: typeof form.data, name: string) => {
        if (badgeTouched || source !== null) {
            form.setData(data);

            return;
        }

        const picked = channels.find(
            (option) => String(option.id) === data.ota_channel_id,
        );

        if (data.type === 'ota') {
            setPlainMode('letters');
            form.setData({
                ...data,
                badge_letters: firstBadgeLetter(
                    picked && !picked.isOther ? picked.name : name,
                ),
                badge_color: picked?.defaultColor ?? 'gray',
            });

            return;
        }

        setPlainMode('icon');
        form.setData({ ...data, badge_icon: 'globe', badge_color: 'gray' });
    };

    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        form.transform((data) => ({
            ...data,
            badge_icon: plainMode === 'icon' ? data.badge_icon : null,
            uses_channel_logo: mode === 'channel',
            // A logo can hide an empty letter, so it falls back to "O", as the server does for a name with no letter.
            badge_letters:
                plainMode === 'letters'
                    ? data.badge_letters || (mode === 'letters' ? '' : 'O')
                    : null,
            badge_logo: mode === 'logo' ? data.badge_logo : null,
            // PHP reads an uploaded file only from a POST, so an edit is a POST that Laravel handles as a PUT.
            ...(source && {
                _method: 'put',
                remove_badge_logo:
                    savedLogoUrl !== null &&
                    (mode !== 'logo' || logo.logoUrl === null),
            }),
        }));

        if (source) {
            form.post(update.url({ bookingSource: source.id }), options);
        } else {
            form.post(store.url(), options);
        }
    };

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={(next) => {
                // Closing the crop step goes back to the form, so what was typed is kept.
                if (!next && logo.cropping) {
                    logo.cancelCrop();
                } else {
                    onOpenChange(next);
                }
            }}
            title={
                logo.cropping
                    ? 'Crop logo'
                    : source
                      ? 'Edit booking source'
                      : 'New booking source'
            }
            description={
                logo.cropping
                    ? 'Drag to move. Zoom to fit.'
                    : source
                      ? undefined
                      : 'Where a booking came from. Staff pick one on every booking.'
            }
            errors={form.errors}
            processing={form.processing}
            submitLabel={source ? 'Save changes' : 'Create booking source'}
            onSubmit={logo.cropping ? logo.applyCrop : submit}
            footerStart={
                logo.cropping && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={logo.picker.pickFile}
                    >
                        <ImagePlus data-icon="inline-start" />
                        Choose another image
                    </Button>
                )
            }
            footer={
                logo.cropping ? (
                    <>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={logo.cancelCrop}
                        >
                            Back
                        </Button>
                        <Button
                            type="submit"
                            disabled={!logo.canApply}
                            focusableWhenDisabled
                        >
                            Use logo
                        </Button>
                    </>
                ) : undefined
            }
        >
            <input {...logo.picker.inputProps} />
            {logo.cropping && logo.picker.source ? (
                <>
                    <ImageCropArea
                        key={logo.picker.source.url}
                        url={logo.picker.source.url}
                        aspect={1}
                        cropAreaClassName="rounded-2xl"
                        onAreaChange={logo.setArea}
                    />
                    <FieldError>
                        {logo.cropError ?? logo.picker.error}
                    </FieldError>
                </>
            ) : (
                <>
                    {!isOtherChannel && (
                        <Field data-invalid={!!form.errors.name}>
                            <FieldLabel htmlFor="booking-source-name">
                                Name
                            </FieldLabel>
                            {source?.isSystem ? (
                                <p className="flex items-center gap-2 text-sm">
                                    {source.badge.name}
                                    <Lock
                                        aria-label="Locked"
                                        className="size-3.5 text-muted-foreground"
                                    />
                                </p>
                            ) : (
                                <Input
                                    id="booking-source-name"
                                    name="name"
                                    placeholder="e.g. WhatsApp"
                                    maxLength={60}
                                    value={form.data.name}
                                    onChange={(event) => {
                                        const name = event.target.value;

                                        change({ ...form.data, name }, name);
                                    }}
                                    aria-invalid={!!form.errors.name}
                                    autoFocus
                                />
                            )}
                            <FieldError>{form.errors.name}</FieldError>
                        </Field>
                    )}

                    {source?.isSystem ? (
                        <Field>
                            <FieldLabel>Type</FieldLabel>
                            <p className="flex items-center gap-2 text-sm">
                                {source.typeLabel}
                                <Lock
                                    aria-label="Locked"
                                    className="size-3.5 text-muted-foreground"
                                />
                            </p>
                        </Field>
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field data-invalid={!!form.errors.type}>
                                <FieldLabel htmlFor="booking-source-type">
                                    Type
                                </FieldLabel>
                                {locked ? (
                                    <p className="flex items-center gap-2 text-sm">
                                        {source?.typeLabel}
                                        <Lock
                                            aria-label="Locked"
                                            className="size-3.5 text-muted-foreground"
                                        />
                                    </p>
                                ) : (
                                    <EnumSelect
                                        id="booking-source-type"
                                        name="type"
                                        options={types}
                                        value={form.data.type}
                                        onValueChange={(type) =>
                                            change(
                                                {
                                                    ...form.data,
                                                    type: type as typeof form.data.type,
                                                    ota_channel_id: '',
                                                },
                                                form.data.name,
                                            )
                                        }
                                        aria-invalid={!!form.errors.type}
                                    />
                                )}
                                <FieldError>{form.errors.type}</FieldError>
                            </Field>
                            {isOta && (
                                <Field
                                    data-invalid={!!form.errors.ota_channel_id}
                                >
                                    <FieldLabel htmlFor="booking-source-channel">
                                        OTA channel
                                    </FieldLabel>
                                    {locked ? (
                                        <p className="flex items-center gap-2 text-sm">
                                            {source?.otaChannelName}
                                            <Lock
                                                aria-label="Locked"
                                                className="size-3.5 text-muted-foreground"
                                            />
                                        </p>
                                    ) : (
                                        <SearchableSelect
                                            id="booking-source-channel"
                                            name="ota_channel_id"
                                            placeholder="e.g. Booking.com"
                                            options={channels.map((option) => ({
                                                value: String(option.id),
                                                label: option.name,
                                            }))}
                                            value={form.data.ota_channel_id}
                                            onValueChange={(id) =>
                                                change(
                                                    {
                                                        ...form.data,
                                                        ota_channel_id: id,
                                                    },
                                                    form.data.channel_name ||
                                                        form.data.name,
                                                )
                                            }
                                            invalid={
                                                !!form.errors.ota_channel_id
                                            }
                                            clearable={false}
                                        />
                                    )}
                                    <FieldError>
                                        {form.errors.ota_channel_id}
                                    </FieldError>
                                </Field>
                            )}
                        </div>
                    )}

                    {isOtherChannel && (
                        <Field
                            data-invalid={
                                !!(form.errors.channel_name || form.errors.name)
                            }
                        >
                            <FieldLabel htmlFor="booking-source-channel-name">
                                Channel name
                            </FieldLabel>
                            <Input
                                id="booking-source-channel-name"
                                name="channel_name"
                                placeholder="e.g. Traveloka"
                                maxLength={60}
                                value={form.data.channel_name}
                                onChange={(event) => {
                                    const channelName = event.target.value;

                                    change(
                                        {
                                            ...form.data,
                                            channel_name: channelName,
                                        },
                                        channelName,
                                    );
                                }}
                                aria-invalid={
                                    !!(
                                        form.errors.channel_name ||
                                        form.errors.name
                                    )
                                }
                                autoFocus
                            />
                            <FieldError>
                                {form.errors.channel_name ?? form.errors.name}
                            </FieldError>
                        </Field>
                    )}

                    <BookingSourceBadgeFields
                        mode={mode}
                        onModeChange={(next) => {
                            if (next === 'logo' || next === 'channel') {
                                setCover(next);

                                return;
                            }

                            setBadgeTouched(true);
                            setCover(null);
                            setPlainMode(next);
                        }}
                        icon={form.data.badge_icon}
                        onIconChange={(icon) => {
                            setBadgeTouched(true);
                            form.setData(
                                'badge_icon',
                                icon as typeof form.data.badge_icon,
                            );
                        }}
                        letters={form.data.badge_letters}
                        onLettersChange={(letters) => {
                            setBadgeTouched(true);
                            form.setData('badge_letters', letters);
                        }}
                        color={form.data.badge_color}
                        onColorChange={(color) => {
                            setBadgeTouched(true);
                            form.setData(
                                'badge_color',
                                color as typeof form.data.badge_color,
                            );
                        }}
                        icons={icons}
                        colors={colors}
                        channelLogo={channelLogo}
                        plainMode={plainMode}
                        logoInput={
                            <>
                                {/* Field stretches its direct children to full width, so the tile sits in a div to stay square. */}
                                <div>
                                    <LogoTile
                                        url={logo.logoUrl}
                                        alt="Booking source logo"
                                        className="border shadow-none ring-0"
                                        loading={logo.picker.loadingCurrent}
                                        onPick={logo.picker.pickFile}
                                        onEdit={logo.picker.editCurrent}
                                        onDelete={logo.remove}
                                    />
                                </div>
                                <FieldDescription>
                                    PNG or JPEG, up to 10 MB. You crop it to a
                                    square.
                                </FieldDescription>
                                <FieldError>{logo.picker.error}</FieldError>
                            </>
                        }
                        errors={form.errors}
                    />

                    <div className="flex items-center gap-3">
                        <span className="text-sm font-medium">Preview</span>
                        <BookingSourceBadge
                            source={{
                                name: previewName,
                                icon:
                                    plainMode === 'icon'
                                        ? form.data.badge_icon
                                        : null,
                                letters:
                                    plainMode === 'letters'
                                        ? form.data.badge_letters
                                        : null,
                                color: form.data.badge_color,
                                logoUrl:
                                    mode === 'logo'
                                        ? logo.logoUrl
                                        : mode === 'channel'
                                          ? (channelLogo?.url ?? null)
                                          : null,
                            }}
                        />
                        <span className="text-sm">{previewName}</span>
                    </div>

                    {source && source.isSystem && source.usedCount > 0 && (
                        <p className="text-sm text-muted-foreground">
                            {`Used by ${bookings(source.usedCount)}.`}
                        </p>
                    )}
                    {source && !source.isSystem && source.openCount > 0 && (
                        <p className="text-sm text-muted-foreground">
                            {`${bookings(source.openCount, 'open')} ${source.openCount === 1 ? 'uses' : 'use'} this source. Turn it off with Available.`}
                        </p>
                    )}
                </>
            )}
        </FormOverlay>
    );
}

/** "1 booking", "3 open bookings". */
function bookings(count: number, kind?: string): string {
    const noun = count === 1 ? 'booking' : 'bookings';

    return kind ? `${count} ${kind} ${noun}` : `${count} ${noun}`;
}

/**
 * Create or edit a booking source. The inner form is remounted each time the Dialog opens, and keeps the last row while
 * the Dialog closes.
 */
export function BookingSourceDialog(props: Props) {
    const key = useFreshOnOpen(props.open);
    const source = useRetainedValue(props.source);

    return (
        <BookingSourceForm
            key={`${key}-${source?.id ?? 'new'}`}
            {...props}
            source={props.open || props.source !== null ? props.source : source}
        />
    );
}
