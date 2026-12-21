/** A crop area in the image's natural pixels. It can reach past the image edges when the image is zoomed out. */
export type CropArea = { x: number; y: number; width: number; height: number };

/** Where the whole image lands on a canvas of `width` × `height` pixels, the shape of the crop area. */
export type CropPlan = {
    width: number;
    height: number;
    dx: number;
    dy: number;
    dw: number;
    dh: number;
};

/** The file types the cropper reads and writes. */
export type CropImageType = 'image/png' | 'image/jpeg' | 'image/webp';

/** The width of a saved logo, in pixels. */
export const LOGO_MAX_SIZE = 512;

/**
 * Plans the canvas for a crop. The canvas keeps the crop area's shape, at most `maxWidth` wide. It draws the whole
 * image, offset and scaled, so a crop area past the image edges leaves empty space instead of stretching the image.
 */
export function cropPlan(
    area: CropArea,
    natural: { width: number; height: number },
    maxWidth: number = LOGO_MAX_SIZE,
): CropPlan {
    const width = Math.max(1, Math.round(Math.min(area.width, maxWidth)));
    const scale = width / area.width;

    return {
        width,
        height: Math.max(1, Math.round(area.height * scale)),
        dx: -area.x * scale,
        dy: -area.y * scale,
        dw: natural.width * scale,
        dh: natural.height * scale,
    };
}

function loadImage(src: string): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve(image);
        image.onerror = () => reject(new Error('The image could not be read.'));
        image.src = src;
    });
}

/**
 * Crops an image to a file of the crop area's shape. PNG and WebP keep their transparency. A JPEG gets a white
 * background where the crop reaches past the image.
 */
export async function cropImage(
    src: string,
    area: CropArea,
    type: CropImageType,
    maxWidth: number = LOGO_MAX_SIZE,
): Promise<Blob> {
    const image = await loadImage(src);
    const plan = cropPlan(
        area,
        { width: image.naturalWidth, height: image.naturalHeight },
        maxWidth,
    );

    const canvas = document.createElement('canvas');
    canvas.width = plan.width;
    canvas.height = plan.height;

    const context = canvas.getContext('2d');

    if (!context) {
        throw new Error('The image could not be cropped.');
    }

    if (type === 'image/jpeg') {
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, plan.width, plan.height);
    }

    context.imageSmoothingQuality = 'high';
    context.drawImage(image, plan.dx, plan.dy, plan.dw, plan.dh);

    return new Promise((resolve, reject) => {
        canvas.toBlob(
            (blob) =>
                blob
                    ? resolve(blob)
                    : reject(new Error('The image could not be cropped.')),
            type,
            0.9,
        );
    });
}

const EXTENSIONS: Record<CropImageType, string> = {
    'image/png': 'png',
    'image/jpeg': 'jpg',
    'image/webp': 'webp',
};

/** Crops an image to a file ready to upload, named `name` with the extension of its type. */
export async function cropImageFile(
    source: { url: string; type: CropImageType },
    area: CropArea,
    name: string,
    maxWidth: number = LOGO_MAX_SIZE,
): Promise<File> {
    const blob = await cropImage(source.url, area, source.type, maxWidth);

    return new File([blob], `${name}.${EXTENSIONS[source.type]}`, {
        type: source.type,
    });
}
