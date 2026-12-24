import { useForm } from '@inertiajs/react';
import { ImagePlus } from 'lucide-react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { ImageCropArea } from '@/components/pms/image-crop-area';
import { LogoTile } from '@/components/pms/logo-tile';
import type { EnumOption } from '@/components/pms/enum-select';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { useLogoCropStep } from '@/components/pms/use-logo-crop-step';
import { useRetainedValue } from '@/components/pms/use-retained-value';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { store, update } from '@/routes/admin/channels';

type Channel = App.Data.Channels.OtaChannelData;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The channel to edit, or null for a new one. */
    channel: Channel | null;
    /** The OTAs the Channel Manager can connect. Undefined while they load. */
    adapters?: EnumOption[];
};

function ChannelForm({ open, onOpenChange, channel, adapters }: Props) {
    const form = useForm({
        name: channel?.name ?? '',
        adapter_code: channel?.adapterCode ?? '',
        logo: null as File | null,
    });
    // A saved connection the Channel Manager no longer lists still shows, so saving keeps it.
    const options =
        form.data.adapter_code &&
        !adapters?.some((option) => option.value === form.data.adapter_code)
            ? [
                  {
                      value: form.data.adapter_code,
                      label: form.data.adapter_code,
                  },
                  ...(adapters ?? []),
              ]
            : (adapters ?? []);
    const savedUrl = channel?.logoOriginalUrl ?? null;
    const logo = useLogoCropStep({
        savedUrl,
        onChange: (file) => {
            form.setData('logo', file);
            form.clearErrors('logo');
        },
    });

    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        form.transform((data) => ({
            ...data,
            // PHP reads an uploaded file only from a POST, so an edit is a POST that Laravel handles as a PUT.
            ...(channel && {
                _method: 'put',
                remove_logo: savedUrl !== null && logo.logoUrl === null,
            }),
        }));

        form.post(channel ? update.url(channel.id) : store.url(), options);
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
                    : channel
                      ? `Edit ${channel.name}`
                      : 'Add channel'
            }
            description={
                logo.cropping
                    ? 'Drag to move. Zoom to fit.'
                    : channel
                      ? 'The code does not change, so existing logins keep their channel.'
                      : 'The new channel goes to the end of the list. Owners can pick it once it is on.'
            }
            errors={form.errors}
            processing={form.processing}
            submitLabel={channel ? 'Save changes' : 'Add channel'}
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
                    <Field data-invalid={!!form.errors.adapter_code}>
                        <FieldLabel htmlFor="channel-adapter">
                            Connection
                        </FieldLabel>
                        <SearchableSelect
                            id="channel-adapter"
                            options={options}
                            value={form.data.adapter_code}
                            onValueChange={(value) => {
                                form.setData((data) => ({
                                    ...data,
                                    adapter_code: value,
                                    name:
                                        data.name.trim() === ''
                                            ? (options.find(
                                                  (option) =>
                                                      option.value === value,
                                              )?.label ?? '')
                                            : data.name,
                                }));
                            }}
                            invalid={!!form.errors.adapter_code}
                            placeholder="None, login only"
                            emptyText="No matching OTAs."
                        />
                        <FieldDescription>
                            {adapters === undefined
                                ? 'Loading the OTAs the Channel Manager can connect.'
                                : `Type to search ${adapters.length} OTAs. Leave it empty to keep the owner's login only.`}
                        </FieldDescription>
                        <FieldError>{form.errors.adapter_code}</FieldError>
                    </Field>
                    <Field data-invalid={!!form.errors.name}>
                        <FieldLabel htmlFor="channel-name">
                            Channel name
                        </FieldLabel>
                        <Input
                            id="channel-name"
                            name="name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            placeholder="e.g. Trip.com"
                            autoComplete="off"
                            autoFocus
                            aria-invalid={!!form.errors.name}
                        />
                        <FieldDescription>
                            Use the name the OTA shows to owners.
                        </FieldDescription>
                        <FieldError>{form.errors.name}</FieldError>
                    </Field>
                    <Field data-invalid={!!form.errors.logo}>
                        <FieldLabel>Logo</FieldLabel>
                        {/* Field stretches its direct children to full width, so the tile sits in a div to stay square. */}
                        <div>
                            <LogoTile
                                url={logo.logoUrl}
                                alt="Channel logo"
                                className="border shadow-none ring-0"
                                loading={logo.picker.loadingCurrent}
                                onPick={logo.picker.pickFile}
                                onEdit={logo.picker.editCurrent}
                                onDelete={logo.remove}
                            />
                        </div>
                        <FieldDescription>
                            PNG or JPEG, up to 10 MB. You crop it to a square.
                        </FieldDescription>
                        <FieldError>
                            {logo.picker.error ?? form.errors.logo}
                        </FieldError>
                    </Field>
                </>
            )}
        </FormOverlay>
    );
}

/**
 * Add or edit an OTA channel: its connection at the Channel Manager, its name and its logo. The code is set from the name when a channel is added and never
 * changes after that. The inner form is remounted each time the Dialog opens, and keeps the last channel while it closes.
 */
export function ChannelDialog(props: Props) {
    const key = useFreshOnOpen(props.open);
    const channel = useRetainedValue(props.channel);

    return (
        <ChannelForm
            key={`${key}-${channel?.id ?? 'new'}`}
            {...props}
            channel={
                props.open || props.channel !== null ? props.channel : channel
            }
        />
    );
}
