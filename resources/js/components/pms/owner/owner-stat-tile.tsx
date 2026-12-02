import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

export function OwnerStatTile({
    title,
    icon: Icon,
    figure,
}: {
    title: string;
    icon: LucideIcon;
    figure: ReactNode;
}) {
    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-sm">
                    <Icon
                        aria-hidden
                        className="size-4 text-muted-foreground"
                    />
                    {title}
                </CardTitle>
            </CardHeader>
            <CardContent className="text-2xl font-semibold tabular-nums">
                {figure}
            </CardContent>
        </Card>
    );
}
