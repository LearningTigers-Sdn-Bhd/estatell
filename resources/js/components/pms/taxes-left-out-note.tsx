import { joinNames } from '@/lib/join-names';

/** Names the foreign-guest taxes a bill leaves out while a guest has no nationality. Shows nothing without any. */
export function TaxesLeftOutNote({ taxes }: { taxes: string[] }) {
    if (taxes.length === 0) {
        return null;
    }

    const one = taxes.length === 1;

    return (
        <p className="rounded-md bg-muted px-3 py-2 text-sm">
            A guest has no nationality yet, so {joinNames(taxes)}{' '}
            {one ? 'is' : 'are'} not included. Foreign guests pay{' '}
            {one ? 'it' : 'them'}.
        </p>
    );
}
