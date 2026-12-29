import { usePage } from '@inertiajs/react';

/**
 * All the properties that change when a guest is saved, this one first. Empty when the guest is not linked, so the edit
 * stays here. `alsoUpdates` comes from the server.
 */
export function useUpdatedProperties(alsoUpdates: string[]): string[] {
    const { property } = usePage().props;

    return alsoUpdates.length > 0 && property
        ? [property.name, ...alsoUpdates]
        : [];
}
