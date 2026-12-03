import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';

export function OwnerPropertyLogo({
    name,
    logoUrl,
}: {
    name: string;
    logoUrl: string | null;
}) {
    const getInitials = useInitials();

    return (
        <Avatar className="overflow-hidden rounded-md after:rounded-md">
            <AvatarImage
                src={logoUrl ?? undefined}
                alt=""
                className="rounded-md object-contain"
            />
            <AvatarFallback className="rounded-md bg-primary text-xs font-semibold text-primary-foreground">
                {getInitials(name)}
            </AvatarFallback>
        </Avatar>
    );
}
