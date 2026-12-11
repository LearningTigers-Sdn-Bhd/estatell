import { Check, Info, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';

function TipList({
    icon: Icon,
    title,
    items,
}: {
    icon: typeof Check;
    title: string;
    items: ReactNode[];
}) {
    return (
        <section className="flex flex-col gap-2">
            <h3 className="flex items-center gap-2 font-medium">
                <Icon aria-hidden className="size-4 text-muted-foreground" />
                {title}
            </h3>
            <ul className="flex list-disc flex-col gap-1 ps-5 text-muted-foreground">
                {items.map((item, index) => (
                    <li key={index}>{item}</li>
                ))}
            </ul>
        </section>
    );
}

function Paragraph({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="flex flex-col gap-2">
            <h3 className="font-medium">{title}</h3>
            <p className="text-muted-foreground">{children}</p>
        </section>
    );
}

/**
 * Read-only tips for wording guest emails so they stay out of spam. The same text for every property. Opens from the
 * header of the email editor and from Sending health. See docs/38-guest-emails/02-emails.md#writing-tips.
 */
export function GuestEmailWritingTips({
    variant = 'ghost',
}: {
    variant?: 'ghost' | 'outline';
}) {
    return (
        <Sheet>
            <SheetTrigger render={<Button type="button" variant={variant} />}>
                <Info data-icon="inline-start" />
                Writing tips
            </SheetTrigger>
            <SheetContent className="gap-0">
                <SheetHeader className="border-b pr-12">
                    <SheetTitle>Writing tips</SheetTitle>
                    <SheetDescription>
                        Keep your emails out of spam.
                    </SheetDescription>
                </SheetHeader>
                <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-4">
                    <p className="text-muted-foreground">
                        Guest emails from every property share one sending
                        address. Your wording is scored. If guests mark emails
                        as spam, delivery gets worse for everyone, including
                        your booking confirmations.
                    </p>
                    <TipList
                        icon={Check}
                        title="Do"
                        items={[
                            'Write like you would to one guest: short and friendly.',
                            'Keep to what this email is for: the booking, the payment, the stay.',
                            'Use placeholders like {guest_name} so each email is personal.',
                            'Check the preview before you save.',
                        ]}
                    />
                    <TipList
                        icon={X}
                        title="Avoid"
                        items={[
                            'Promotions and offers ("20% OFF spa!"). Guests report these as spam.',
                            'ALL CAPS, lots of "!!!", and words like FREE or WIN.',
                            'Short links (bit.ly, tinyurl). They are refused on save.',
                            'More than 2 links.',
                        ]}
                    />
                    <Paragraph title="What we always add">
                        The booking details, amounts and buttons (Manage
                        booking, View e-invoice, the door PIN) are added below
                        your message, so you cannot remove them by mistake.
                    </Paragraph>
                    <Paragraph title="Bounces">
                        An email bounces when the address is wrong. Check guest
                        emails when you add a booking; Estatell suggests fixes
                        for typos like gmial.com.
                    </Paragraph>
                </div>
                <SheetFooter className="flex-row justify-end border-t bg-muted/50">
                    <SheetClose render={<Button variant="outline" />}>
                        Close
                    </SheetClose>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
