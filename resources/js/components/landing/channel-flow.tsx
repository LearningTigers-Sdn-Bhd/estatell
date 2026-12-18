import { useEffect, useId, useRef } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { prefersReducedMotion } from './use-reveal';

/**
 * The Channel Manager flow drawn in isometric line art: a hotel sends rates to Estatell (a laptop), which keeps every
 * channel (three standing screens) in two-way sync. Desktop lays the figures side by side on a floor grid with dashed
 * leaders down to the labels; phones stack them on one centre line with bent callouts to the labels.
 */

type Point = [x: number, y: number, z?: number];

type Iso = {
    s: number;
    P: (x: number, y: number, z?: number) => [number, number];
    pts: (points: Point[]) => string;
    path: (points: Point[]) => string;
};

const COS30 = Math.cos(Math.PI / 6);
const HOTEL = { w: 3.6, d: 2.2, h: 5.6 };
const SCREENS = [12, 14.8, 17.6].map((cx, i) => ({
    cx,
    cy: -13,
    exitY: -7 + i,
}));

function makeIso(ox: number, oy: number, s: number): Iso {
    const P = (x: number, y: number, z = 0): [number, number] => [
        ox + (x - y) * COS30 * s,
        oy + (x + y) * 0.5 * s - z * s,
    ];
    const fmt = ([x, y, z]: Point) =>
        P(x, y, z)
            .map((n) => n.toFixed(1))
            .join(' ');

    return {
        s,
        P,
        pts: (points) => points.map((p) => fmt(p).replace(' ', ',')).join(' '),
        path: (points) => 'M' + points.map(fmt).join(' L'),
    };
}

/** A dashed floor circle seen in isometric: an ellipse with the 30° projection ratios. */
function ringOf(iso: Iso, x: number, y: number, r: number) {
    const [cx, cy] = iso.P(x, y);

    return { cx, cy, rx: r * iso.s * 1.2247, ry: r * iso.s * 0.7071 };
}

const RINGS = {
    hotel: [1.8, 1.1, 2.7],
    laptop: [7.5, -6, 3],
    screens: [14.8, -12.9, 4.6],
} as const;

function Box({
    iso,
    at: [x, y, z],
    size: [w, d, h],
    accent = false,
}: {
    iso: Iso;
    at: [number, number, number];
    size: [number, number, number];
    accent?: boolean;
}) {
    const { pts } = iso;

    return (
        <g className={accent ? 'cf-accent' : 'cf-plain'}>
            <polygon
                className="cf-r"
                points={pts([
                    [x + w, y, z],
                    [x + w, y + d, z],
                    [x + w, y + d, z + h],
                    [x + w, y, z + h],
                ])}
            />
            <polygon
                className="cf-l"
                points={pts([
                    [x, y + d, z],
                    [x + w, y + d, z],
                    [x + w, y + d, z + h],
                    [x, y + d, z + h],
                ])}
            />
            <polygon
                className="cf-t"
                points={pts([
                    [x, y, z + h],
                    [x + w, y, z + h],
                    [x + w, y + d, z + h],
                    [x, y + d, z + h],
                ])}
            />
        </g>
    );
}

/** A flat rectangle on the plane y = const, from (x, z) to (x + w, z + h). */
function FrontRect({
    iso,
    x,
    y,
    z,
    w,
    h,
    className = 'cf-win',
}: {
    iso: Iso;
    x: number;
    y: number;
    z: number;
    w: number;
    h: number;
    className?: string;
}) {
    return (
        <polygon
            className={className}
            points={iso.pts([
                [x, y, z],
                [x + w, y, z],
                [x + w, y, z + h],
                [x, y, z + h],
            ])}
        />
    );
}

function Ring({
    iso,
    at,
}: {
    iso: Iso;
    at: readonly [number, number, number];
}) {
    const ring = ringOf(iso, ...at);

    return (
        <ellipse
            className="cf-ring"
            cx={ring.cx}
            cy={ring.cy}
            rx={ring.rx}
            ry={ring.ry}
        />
    );
}

function Hotel({ iso }: { iso: Iso }) {
    const { w, d, h } = HOTEL;
    const { P, s, path } = iso;
    const [signX, signY] = P(1.8, 1.65, h + 0.775);
    const live: Record<string, string> = {
        '2-3': 'cf-live',
        '4-0': 'cf-live cf-d2',
    };
    const frontWindows = Array.from(
        { length: 20 },
        (_, i) => [Math.floor(i / 4), i % 4] as const,
    ).filter(([row, col]) => !(row === 0 && (col === 1 || col === 2)));
    const sideWindows = Array.from(
        { length: 10 },
        (_, i) => [Math.floor(i / 2), i % 2] as const,
    );

    return (
        <g>
            <Ring iso={iso} at={RINGS.hotel} />
            <Box iso={iso} at={[0, 0, 0]} size={[w, d, h]} />
            {frontWindows.map(([row, col]) => (
                <FrontRect
                    key={`f${row}-${col}`}
                    iso={iso}
                    x={0.3 + col * 0.82}
                    y={d}
                    z={0.45 + row}
                    w={0.5}
                    h={0.6}
                    className={`cf-win ${live[`${row}-${col}`] ?? ''}`}
                />
            ))}
            <FrontRect iso={iso} x={1.2} y={d} z={0} w={1.2} h={0.95} />
            <path
                className="cf-thin"
                d={path([
                    [1.8, d, 0],
                    [1.8, d, 0.95],
                ])}
            />
            <Box iso={iso} at={[1, d, 0.95]} size={[1.6, 0.35, 0.1]} />
            {sideWindows.map(([row, col]) => (
                <polygon
                    key={`s${row}-${col}`}
                    className={`cf-win ${row === 1 && col === 0 ? 'cf-live cf-d3' : ''}`}
                    points={iso.pts([
                        [w, 0.3 + col, 0.45 + row],
                        [w, 0.9 + col, 0.45 + row],
                        [w, 0.9 + col, 1.05 + row],
                        [w, 0.3 + col, 1.05 + row],
                    ])}
                />
            ))}
            <Box iso={iso} at={[0.75, 1.55, h]} size={[0.1, 0.1, 0.35]} />
            <Box iso={iso} at={[2.75, 1.55, h]} size={[0.1, 0.1, 0.35]} />
            <Box
                iso={iso}
                at={[0.3, 1.5, h + 0.35]}
                size={[3, 0.15, 0.85]}
                accent
            />
            <text
                className="cf-sign"
                transform={`matrix(${COS30},0.5,0,1,${signX},${signY})`}
                textAnchor="middle"
                dominantBaseline="central"
                fontSize={(14 * s) / 28}
                letterSpacing={(3 * s) / 28}
            >
                HOTEL
            </text>
        </g>
    );
}

function Laptop({ iso }: { iso: Iso }) {
    const { P, s, path } = iso;
    const lid = { x: 5.7, w: 3.6, y: -7.6, t: 0.14, h: 2.45 };
    const face = lid.y + lid.t;
    const logoW = 2.7;
    const logoH = (logoW * 159) / 809;
    const [logoX, logoY] = P(7.5 - logoW / 2, face, 1.6 + logoH / 2);

    return (
        <g>
            <Ring iso={iso} at={RINGS.laptop} />
            <Box
                iso={iso}
                at={[lid.x, lid.y, 0.06]}
                size={[lid.w, lid.t, lid.h]}
            />
            <FrontRect
                iso={iso}
                x={lid.x + 0.14}
                y={face}
                z={0.24}
                w={lid.w - 0.28}
                h={lid.h - 0.32}
            />
            <image
                href="/images/landing/estatell-logo.webp"
                width={logoW * s}
                height={logoH * s}
                transform={`matrix(${COS30},0.5,0,1,${logoX.toFixed(1)},${logoY.toFixed(1)})`}
            />
            <FrontRect
                iso={iso}
                x={6.9}
                y={face}
                z={0.78}
                w={1.2}
                h={0.16}
                className="cf-win cf-live"
            />
            <Box iso={iso} at={[lid.x, face, 0]} size={[lid.w, 2.9, 0.16]} />
            {Array.from({ length: 5 }, (_, r) => (
                <path
                    key={`r${r}`}
                    className="cf-key"
                    d={path([
                        [6, -7.2 + r * 0.3, 0.16],
                        [9, -7.2 + r * 0.3, 0.16],
                    ])}
                />
            ))}
            {Array.from({ length: 11 }, (_, c) => (
                <path
                    key={`c${c}`}
                    className="cf-key"
                    d={path([
                        [6 + c * 0.3, -7.2, 0.16],
                        [6 + c * 0.3, -6, 0.16],
                    ])}
                />
            ))}
            <polygon
                className="cf-win"
                points={iso.pts([
                    [6.95, -5.65, 0.16],
                    [8.05, -5.65, 0.16],
                    [8.05, -4.95, 0.16],
                    [6.95, -4.95, 0.16],
                ])}
            />
        </g>
    );
}

function Screens({ iso }: { iso: Iso }) {
    const { P, s, path } = iso;

    return (
        <g>
            <Ring iso={iso} at={RINGS.screens} />
            {SCREENS.map(({ cx, cy }) => {
                const x = cx - 1.2;
                const y = cy - 0.1;
                const face = y + 0.2;

                return (
                    <g key={cx}>
                        <Box
                            iso={iso}
                            at={[x - 0.1, y - 0.2, 0]}
                            size={[2.6, 0.7, 0.15]}
                        />
                        <Box
                            iso={iso}
                            at={[x, y, 0.15]}
                            size={[2.4, 0.2, 1.75]}
                        />
                        <path
                            className="cf-thin"
                            d={path([
                                [x, face, 1.62],
                                [x + 2.4, face, 1.62],
                            ])}
                        />
                        {[0.15, 0.32, 0.49].map((dx) => {
                            const [dotX, dotY] = P(x + dx, face, 1.76);

                            return (
                                <circle
                                    key={dx}
                                    className="cf-ink"
                                    cx={dotX}
                                    cy={dotY}
                                    r={(1.6 * s) / 28}
                                />
                            );
                        })}
                        <FrontRect
                            iso={iso}
                            x={x + 0.25}
                            y={face}
                            z={0.95}
                            w={1}
                            h={0.45}
                        />
                        <path
                            className="cf-thin"
                            d={path([
                                [x + 0.25, face, 0.65],
                                [x + 2.1, face, 0.65],
                            ])}
                        />
                        <path
                            className="cf-thin"
                            d={path([
                                [x + 0.25, face, 0.42],
                                [x + 1.6, face, 0.42],
                            ])}
                        />
                        <FrontRect
                            iso={iso}
                            x={x + 1.45}
                            y={face}
                            z={0.95}
                            w={0.7}
                            h={0.45}
                            className="cf-sold"
                        />
                    </g>
                );
            })}
        </g>
    );
}

/** SMIL motion along a path, limited to a part of it so packets skip the stretches hidden behind the figures. */
function Motion({
    pathId,
    dur,
    begin,
    reverse = false,
    range = [0, 1],
}: {
    pathId: string;
    dur: number;
    begin: number;
    reverse?: boolean;
    range?: [number, number];
}) {
    const [from, to] = reverse ? [range[1], range[0]] : range;

    return (
        <animateMotion
            dur={`${dur}s`}
            begin={`${begin}s`}
            repeatCount="indefinite"
            keyPoints={`${from};${to}`}
            keyTimes="0;1"
            calcMode="linear"
        >
            <mpath href={`#${pathId}`} />
        </animateMotion>
    );
}

/** A badge that rides a wire and fades in and out on each trip. */
function Badge({
    label,
    green = false,
    dx = 0,
    ...motion
}: { label: string; green?: boolean; dx?: number } & Parameters<
    typeof Motion
>[0]) {
    const width = label.length * 6.4 + 16;

    return (
        <g>
            <g
                className={green ? 'cf-chip cf-chip-green' : 'cf-chip'}
                transform={`translate(${dx},-14)`}
            >
                <rect
                    x={-width / 2}
                    y={-10}
                    width={width}
                    height={20}
                    rx={10}
                />
                <text
                    y={4}
                    textAnchor="middle"
                    fontSize={10.5}
                    fontWeight={600}
                >
                    {label}
                </text>
            </g>
            <Motion {...motion} />
            <animate
                attributeName="opacity"
                values="0;1;1;0"
                keyTimes="0;0.2;0.8;1"
                dur={`${motion.dur}s`}
                begin={`${motion.begin}s`}
                repeatCount="indefinite"
            />
        </g>
    );
}

function Packet({
    tone,
    ...motion
}: { tone: 'out' | 'back' } & Parameters<typeof Motion>[0]) {
    return (
        <circle r={3.5} className={tone === 'out' ? 'cf-packet' : 'cf-ink'}>
            <Motion {...motion} />
        </circle>
    );
}

function Label({
    step,
    title,
    body,
    className,
    style,
}: {
    step: number;
    title: string;
    body: string;
    className: string;
    style: CSSProperties;
}) {
    return (
        <div className={`absolute ${className}`} style={style}>
            <span className="inline-grid size-6 flex-none place-items-center rounded-full border border-dashed border-primary bg-muted text-xs font-semibold text-primary tabular-nums">
                0{step}
            </span>
            <div>
                <h3 className="text-base font-medium tracking-tight sm:text-lg lg:text-xl">
                    {title}
                </h3>
                <p className="mt-0.5 text-xs text-balance text-foreground/70 lg:text-sm">
                    {body}
                </p>
            </div>
        </div>
    );
}

const STEPS = [
    { title: 'Your property', body: 'Rates. Rooms. Availability.' },
    { title: 'Estatell', body: 'One place to manage it all' },
    { title: 'Every channel', body: 'Connected through two‑way sync.' },
];

function DesktopFlow({ id }: { id: string }) {
    const iso = makeIso(170, 215, 28);
    const { P, path } = iso;
    const height = 420;
    const rings = [
        ringOf(iso, ...RINGS.hotel),
        ringOf(iso, ...RINGS.laptop),
        ringOf(iso, ...RINGS.screens),
    ];
    const floorText = (
        text: string,
        [x, y]: [number, number],
        alongY = false,
    ) => {
        const [sx, sy] = P(x, y);
        const matrix = alongY
            ? `matrix(${COS30},-0.5,${COS30},0.5,${sx},${sy})`
            : `matrix(${COS30},0.5,${-COS30},0.5,${sx},${sy})`;

        return (
            <text
                className="cf-floor-text"
                transform={matrix}
                fontSize={10.5}
                letterSpacing={1.5}
            >
                {text}
            </text>
        );
    };

    return (
        <div className="hidden sm:block">
            <svg
                viewBox={`0 0 1120 ${height}`}
                className="block h-auto w-full overflow-visible"
                aria-hidden="true"
            >
                <defs>
                    <radialGradient id={`${id}-fade`}>
                        <stop offset="0" stopColor="#fff" />
                        <stop offset=".75" stopColor="#fff" stopOpacity=".6" />
                        <stop offset="1" stopColor="#fff" stopOpacity="0" />
                    </radialGradient>
                    <mask id={`${id}-mask`}>
                        <rect
                            width="1120"
                            height={height}
                            fill={`url(#${id}-fade)`}
                        />
                    </mask>
                    <marker
                        id={`${id}-arrow`}
                        viewBox="0 0 10 10"
                        refX="8"
                        refY="5"
                        markerWidth="8"
                        markerHeight="8"
                        orient="auto"
                    >
                        <path className="cf-arrowhead" d="M1 1 L9 5 L1 9" />
                    </marker>
                </defs>
                <g className="cf-grid" mask={`url(#${id}-mask)`}>
                    {Array.from({ length: 25 }, (_, i) => (
                        <path
                            key={`x${i}`}
                            d={path([
                                [i - 3, -19],
                                [i - 3, 5],
                            ])}
                        />
                    ))}
                    {Array.from({ length: 25 }, (_, j) => (
                        <path
                            key={`y${j}`}
                            d={path([
                                [-3, j - 19],
                                [21, j - 19],
                            ])}
                        />
                    ))}
                </g>

                <path
                    id={`${id}-w1`}
                    className="cf-wire"
                    markerEnd={`url(#${id}-arrow)`}
                    d={path([
                        [3.6, 0.4],
                        [4.8, 0.4],
                        [4.8, -6],
                        [5.7, -6],
                    ])}
                />
                {SCREENS.map((c, i) => (
                    <path
                        key={c.cx}
                        id={`${id}-w${i + 2}`}
                        className="cf-wire cf-sync"
                        d={path([
                            [9.3, c.exitY],
                            [c.cx, c.exitY],
                            [c.cx, c.cy + 0.6],
                        ])}
                    />
                ))}
                {floorText('RATES · ROOMS', [5.15, -0.4], true)}
                {floorText('TWO-WAY SYNC', [10.2, -4.2])}

                <Hotel iso={iso} />
                <Laptop iso={iso} />
                <Screens iso={iso} />

                {rings.map((ring) => (
                    <g key={ring.cx}>
                        <line
                            className="cf-leader"
                            x1={ring.cx}
                            y1={ring.cy + ring.ry}
                            x2={ring.cx}
                            y2={height}
                        />
                        <line
                            className="cf-tick"
                            x1={ring.cx - 6}
                            y1={height}
                            x2={ring.cx + 6}
                            y2={height}
                        />
                        <circle
                            className="cf-leader-dot"
                            cx={ring.cx}
                            cy={ring.cy + ring.ry}
                            r={3.5}
                        />
                    </g>
                ))}

                <Badge
                    label="RM 280 · 4 rooms"
                    pathId={`${id}-w1`}
                    dur={3.2}
                    begin={-1}
                />
                {SCREENS.map((c, i) => (
                    <g key={c.cx}>
                        <Packet
                            tone="out"
                            pathId={`${id}-w${i + 2}`}
                            dur={2.4}
                            begin={-i * 0.7}
                        />
                        <Packet
                            tone="back"
                            pathId={`${id}-w${i + 2}`}
                            dur={2.4}
                            begin={-1.2 - i * 0.7}
                            reverse
                        />
                    </g>
                ))}
                <Badge
                    label="New booking"
                    green
                    pathId={`${id}-w3`}
                    dur={4.8}
                    begin={-2}
                    reverse
                />
            </svg>
            <div className="relative h-23">
                {STEPS.map((step, i) => (
                    <Label
                        key={step.title}
                        step={i + 1}
                        {...step}
                        className="top-0 -translate-x-1/2 pt-2 text-center whitespace-nowrap"
                        style={{ left: `${(rings[i].cx / 1120) * 100}%` }}
                    />
                ))}
            </div>
        </div>
    );
}

function PhoneFlow({ id }: { id: string }) {
    const s = 16;
    const k = COS30 * s;
    const width = 360;
    const height = 560;
    // All three floor rings share one centre line (x = X); the wires run ring centre to ring centre behind the figures.
    const X = 96;
    const hotel = makeIso(X - 0.7 * k, 130, s);
    const laptop = makeIso(X - 13.5 * k, 318, s);
    const screens = makeIso(X - 27.7 * k, 485, s);
    const rings = [
        ringOf(hotel, ...RINGS.hotel),
        ringOf(laptop, ...RINGS.laptop),
        ringOf(screens, ...RINGS.screens),
    ];
    const arrowTip = 248;
    // Bent callout: out from the ring, up at 45°, then a shelf to the right edge that the label sits on.
    const rise = 22;
    const shelfEnd = 354;

    return (
        <div className="relative -mx-1 sm:hidden">
            <svg
                viewBox={`0 0 ${width} ${height}`}
                className="block h-auto w-full overflow-visible"
                aria-hidden="true"
            >
                <path
                    id={`${id}-m1`}
                    className="cf-wire"
                    d={`M${X} ${rings[0].cy} L${X} ${arrowTip - 1}`}
                />
                <path
                    id={`${id}-m2`}
                    className="cf-wire cf-sync"
                    d={`M${X} ${rings[1].cy} L${X} ${rings[2].cy}`}
                />
                <path
                    className="cf-arrowhead"
                    d={`M${X - 5} ${arrowTip - 7} L${X} ${arrowTip} L${X + 5} ${arrowTip - 7}`}
                />

                <Hotel iso={hotel} />
                <Laptop iso={laptop} />
                <Screens iso={screens} />

                {rings.map((ring) => {
                    const x = ring.cx + ring.rx + 4;

                    return (
                        <g key={ring.cy}>
                            <path
                                className="cf-leader"
                                d={`M${x} ${ring.cy} L${x + rise} ${ring.cy - rise} L${shelfEnd} ${ring.cy - rise}`}
                            />
                            <line
                                className="cf-tick"
                                x1={shelfEnd}
                                y1={ring.cy - rise - 6}
                                x2={shelfEnd}
                                y2={ring.cy - rise + 6}
                            />
                            <circle
                                className="cf-leader-dot"
                                cx={x}
                                cy={ring.cy}
                                r={3.5}
                            />
                        </g>
                    );
                })}

                <Badge
                    label="RM 280"
                    pathId={`${id}-m1`}
                    dur={2.6}
                    begin={-0.5}
                    dx={34}
                    range={[0.25, 0.8]}
                />
                <Packet
                    tone="out"
                    pathId={`${id}-m2`}
                    dur={2.2}
                    begin={0}
                    range={[0.18, 0.78]}
                />
                <Packet
                    tone="back"
                    pathId={`${id}-m2`}
                    dur={2.2}
                    begin={-1.1}
                    reverse
                    range={[0.18, 0.78]}
                />
                <Badge
                    label="New booking"
                    green
                    pathId={`${id}-m2`}
                    dur={4.4}
                    begin={-1.5}
                    reverse
                    dx={-46}
                    range={[0.22, 0.7]}
                />
            </svg>
            {STEPS.map((step, i) => {
                const ring = rings[i];

                return (
                    <Label
                        key={step.title}
                        step={i + 1}
                        {...step}
                        className="right-1 flex -translate-y-full items-start gap-2 pb-2"
                        style={{
                            left: `${((ring.cx + ring.rx + 4 + rise + 4) / width) * 100}%`,
                            top: `${((ring.cy - rise) / height) * 100}%`,
                        }}
                    />
                );
            })}
        </div>
    );
}

const STYLES = `
.cf-flow { --cf-ink: var(--color-foreground); --cf-grid: .35; }
.dark .cf-flow { --cf-ink: color-mix(in oklch, var(--color-foreground) 55%, var(--color-background)); --cf-grid: .15; }
.cf-flow[data-started="false"] * { animation-play-state: paused; }
.cf-flow polygon, .cf-flow .cf-thin, .cf-flow .cf-key { stroke: var(--cf-ink); stroke-linejoin: round; }
.cf-flow polygon { stroke-width: 1.1; }
.cf-plain .cf-t { fill: var(--color-background); }
.cf-plain .cf-l { fill: color-mix(in oklch, var(--cf-ink) 5%, var(--color-background)); }
.cf-plain .cf-r { fill: color-mix(in oklch, var(--cf-ink) 13%, var(--color-background)); }
.cf-accent .cf-t { fill: var(--color-primary); }
.cf-accent .cf-l { fill: color-mix(in oklch, var(--color-primary) 88%, var(--cf-ink)); }
.cf-accent .cf-r { fill: color-mix(in oklch, var(--color-primary) 74%, var(--cf-ink)); }
.cf-flow .cf-win { fill: color-mix(in oklch, var(--cf-ink) 3%, var(--color-background)); stroke-width: .7; }
.cf-flow .cf-sold { fill: var(--color-primary); stroke-width: 1.1; opacity: 0; animation: cf-sold 6s infinite; }
.cf-live { animation: cf-light 4.5s infinite; }
.cf-d2 { animation-delay: 1.5s; }
.cf-d3 { animation-delay: 3s; }
.cf-thin { fill: none; stroke-width: .8; }
.cf-key { fill: none; stroke-width: .6; }
.cf-ink { fill: var(--cf-ink); }
.cf-packet { fill: var(--color-primary); }
.cf-sign { fill: var(--color-primary-foreground); font-weight: 700; }
.cf-grid path { fill: none; stroke: var(--cf-ink); stroke-width: .4; opacity: var(--cf-grid); }
.cf-wire { fill: none; stroke: var(--cf-ink); stroke-width: 1.1; }
.cf-sync { stroke: var(--color-primary); stroke-dasharray: 4 5; animation: cf-dash 1.2s linear infinite; }
.cf-arrowhead { fill: none; stroke: var(--cf-ink); stroke-width: 1.4; stroke-linejoin: round; }
.cf-ring { fill: none; stroke: var(--color-primary); stroke-width: 1.2; stroke-dasharray: 3 7; animation: cf-spin 6s linear infinite; }
.cf-floor-text { fill: color-mix(in oklch, var(--cf-ink) 70%, transparent); font-weight: 500; }
.cf-leader { fill: none; stroke: var(--color-primary); stroke-width: 1; stroke-dasharray: 3 4; opacity: .8; }
.cf-leader-dot { fill: var(--color-muted); stroke: var(--color-primary); stroke-width: 1.2; }
.cf-tick { stroke: var(--color-primary); stroke-width: 1; }
.cf-chip rect { fill: var(--color-background); stroke: var(--cf-ink); stroke-width: .9; }
.cf-chip text { fill: var(--color-foreground); }
.cf-chip-green rect { fill: var(--color-primary); stroke: var(--color-primary); }
.cf-chip-green text { fill: var(--color-primary-foreground); }
@keyframes cf-light { 0%, 55%, 100% { fill: color-mix(in oklch, var(--cf-ink) 3%, var(--color-background)); } 62%, 85% { fill: var(--color-primary); } }
@keyframes cf-sold { 0%, 58% { opacity: 0; } 64%, 92% { opacity: 1; } 100% { opacity: 0; } }
@keyframes cf-dash { to { stroke-dashoffset: -18; } }
@keyframes cf-spin { to { stroke-dashoffset: -100; } }
@media (prefers-reduced-motion: reduce) { .cf-flow * { animation: none !important; } }
`;

export function ChannelFlow(): ReactNode {
    const id = useId();
    const rootRef = useRef<HTMLDivElement>(null);

    // Run the drawing only while it is on screen, and never for visitors who ask for reduced motion.
    useEffect(() => {
        const root = rootRef.current;

        if (!root) {
            return;
        }

        const svgs = Array.from(root.querySelectorAll('svg'));
        const setRunning = (running: boolean) => {
            root.dataset.started = String(running);
            svgs.forEach((svg) =>
                running ? svg.unpauseAnimations() : svg.pauseAnimations(),
            );
        };

        if (prefersReducedMotion()) {
            setRunning(false);

            return;
        }

        let inView = false;
        const update = () => setRunning(inView && !document.hidden);
        const observer = new IntersectionObserver(([entry]) => {
            inView = entry.isIntersecting;
            update();
        });
        observer.observe(root);
        document.addEventListener('visibilitychange', update);

        return () => {
            observer.disconnect();
            document.removeEventListener('visibilitychange', update);
        };
    }, []);

    return (
        <div ref={rootRef} className="cf-flow" data-started="false">
            <style>{STYLES}</style>
            <DesktopFlow id={`${id}d`} />
            <PhoneFlow id={`${id}p`} />
        </div>
    );
}
