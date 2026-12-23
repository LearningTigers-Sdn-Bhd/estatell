import {
    CircleHelp,
    MousePointer2,
    Pause,
    Play,
    RotateCcw,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

export type DemoStep<Target extends string = string> = {
    /** The `data-demo` part of the drawing the cursor goes to. */
    target: Target;
    title: string;
    text: string;
    /** Moves on right after the click, for a step that only opens the next one. */
    quick?: boolean;
};

export type DemoPosition = {
    step: number;
    /** The cursor has arrived and clicked. */
    clicked: boolean;
    /** Reduced motion: nothing moves or types. */
    still: boolean;
    /** The last step is done. */
    ended: boolean;
};

/** How long the cursor travels before it clicks, and how long a step stays after that. */
const TRAVEL_MS = 900;
const STAY_MS = 2800;

/** Text that appears letter by letter. */
export function TypedText({ text }: { text: string }) {
    const [length, setLength] = useState(0);

    useEffect(() => {
        if (length === text.length) {
            return;
        }

        const timeout = setTimeout(() => setLength(length + 1), 70);

        return () => clearTimeout(timeout);
    }, [length, text]);

    return text.slice(0, length);
}

/**
 * Plays the steps with a moving cursor. Picking a step or pausing stops it there. With reduced motion nothing plays or
 * moves by itself: each step shows its result at once.
 */
function DemoPlayer({
    steps,
    drawing,
    onTry,
}: {
    steps: DemoStep[];
    drawing: (position: DemoPosition) => ReactNode;
    onTry: () => void;
}) {
    const lastStep = steps.length - 1;
    const [still] = useState(
        () => window.matchMedia('(prefers-reduced-motion: reduce)').matches,
    );
    const [{ step, clicked }, setPosition] = useState({
        step: 0,
        clicked: still,
    });
    const [playing, setPlaying] = useState(!still);
    const stage = useRef<HTMLDivElement>(null);
    const cursor = useRef<HTMLSpanElement>(null);
    const ended = step === lastStep && clicked;

    const goTo = (next: number) => setPosition({ step: next, clicked: still });

    // The cursor clicks once it has arrived, also on a step the user picked.
    useEffect(() => {
        if (clicked) {
            return;
        }

        const timeout = setTimeout(
            () => setPosition({ step, clicked: true }),
            TRAVEL_MS,
        );

        return () => clearTimeout(timeout);
    }, [step, clicked]);

    useEffect(() => {
        if (!playing || !clicked || step === lastStep) {
            return;
        }

        const timeout = setTimeout(
            () => setPosition({ step: step + 1, clicked: false }),
            steps[step].quick ? TRAVEL_MS : STAY_MS,
        );

        return () => clearTimeout(timeout);
    }, [playing, step, clicked, lastStep, steps]);

    // Offsets, not client rects: those are wrong while the dialog zooms in.
    useEffect(() => {
        const area = stage.current;

        if (!area) {
            return;
        }

        const place = () => {
            const target = area.querySelector<HTMLElement>(
                `[data-demo="${steps[step].target}"]`,
            );

            if (target && cursor.current) {
                // Right of the middle, so the cursor does not cover the text it types.
                const x = target.offsetLeft + target.offsetWidth * 0.8;
                const y = target.offsetTop + target.offsetHeight / 2;
                cursor.current.style.transform = `translate(${x}px, ${y}px)`;
            }
        };
        const observer = new ResizeObserver(place);
        observer.observe(area);

        return () => observer.disconnect();
    }, [step, steps]);

    return (
        <>
            <div className="grid gap-4 md:grid-cols-5">
                <div
                    ref={stage}
                    aria-hidden
                    className="relative h-80 overflow-hidden rounded-xl border bg-muted/50 select-none md:col-span-3"
                >
                    {drawing({ step, clicked, still, ended })}
                    <span
                        ref={cursor}
                        className={cn(
                            'pointer-events-none absolute top-0 left-0 transition-[transform,opacity] duration-700 ease-in-out motion-reduce:transition-none',
                            ended && 'opacity-0',
                        )}
                    >
                        {clicked && !still && (
                            <span
                                key={step}
                                className="absolute -top-4 -left-4 size-8 animate-ping rounded-full bg-primary/40 fill-mode-forwards [animation-iteration-count:1]"
                            />
                        )}
                        <MousePointer2 className="relative size-6 fill-foreground text-background drop-shadow-md" />
                    </span>
                </div>
                <ol className="flex flex-col gap-1 md:col-span-2">
                    {steps.map((item, position) => (
                        <li key={item.target}>
                            <button
                                type="button"
                                aria-current={
                                    position === step ? 'step' : undefined
                                }
                                onClick={() => {
                                    setPlaying(false);
                                    goTo(position);
                                }}
                                className={cn(
                                    'flex w-full gap-2.5 rounded-lg p-2 text-left text-sm outline-none hover:bg-muted focus-visible:ring-3 focus-visible:ring-ring/50',
                                    position === step && 'bg-muted',
                                )}
                            >
                                <span
                                    className={cn(
                                        'flex size-5 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-medium tabular-nums',
                                        position <= step &&
                                            'bg-primary text-primary-foreground',
                                    )}
                                >
                                    {position + 1}
                                </span>
                                <span className="flex flex-col gap-0.5">
                                    <span className="font-medium">
                                        {item.title}
                                    </span>
                                    {position === step && (
                                        <span className="text-xs text-muted-foreground">
                                            {item.text}
                                        </span>
                                    )}
                                </span>
                            </button>
                        </li>
                    ))}
                </ol>
            </div>
            <DialogFooter>
                {ended ? (
                    <Button
                        variant="outline"
                        onClick={() => {
                            setPlaying(!still);
                            goTo(0);
                        }}
                    >
                        <RotateCcw data-icon="inline-start" />
                        Start again
                    </Button>
                ) : still ? (
                    <Button variant="outline" onClick={() => goTo(step + 1)}>
                        Next step
                    </Button>
                ) : (
                    <Button
                        variant="outline"
                        onClick={() => setPlaying(!playing)}
                    >
                        {playing ? (
                            <Pause data-icon="inline-start" />
                        ) : (
                            <Play data-icon="inline-start" />
                        )}
                        {playing ? 'Pause' : 'Play'}
                    </Button>
                )}
                <Button onClick={onTry}>Try it yourself</Button>
            </DialogFooter>
        </>
    );
}

/**
 * The "?" beside a page title. It shows a first-time user how the page works: a drawing that a cursor fills in, with
 * the steps beside it. Nothing is saved. `onTry` runs after the dialog closes, for example to open the real form.
 */
export function DemoDialog({
    title,
    steps,
    drawing,
    onTry,
}: {
    title: string;
    /** Keep it the same array between renders, or the cursor starts its step again. */
    steps: DemoStep[];
    /** The page at a position. Mark each part the cursor goes to with `data-demo`. */
    drawing: (position: DemoPosition) => ReactNode;
    onTry?: () => void;
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger
                render={
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label={title}
                        title={title}
                    />
                }
            >
                <CircleHelp />
            </DialogTrigger>
            <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>
                        Watch the example, or pick a step. Nothing is saved
                        here.
                    </DialogDescription>
                </DialogHeader>
                <DemoPlayer
                    steps={steps}
                    drawing={drawing}
                    onTry={() => {
                        setOpen(false);
                        onTry?.();
                    }}
                />
            </DialogContent>
        </Dialog>
    );
}
