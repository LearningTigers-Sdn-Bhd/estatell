import { ZoomIn, ZoomOut } from 'lucide-react';
import { useState } from 'react';
import Cropper from 'react-easy-crop';
import type { Area } from 'react-easy-crop';
import { Slider } from '@/components/ui/slider';

const MIN_ZOOM = 1;
const MAX_ZOOM = 4;

/**
 * The crop frame and its zoom slider. The image always fills the frame: it cannot zoom out or move past its edges. The
 * parent keeps the area and crops with `cropImageFile`. Give it a `key` of the image URL, so a new image starts fresh.
 */
export function ImageCropArea({
    url,
    aspect,
    cropAreaClassName,
    onAreaChange,
}: {
    url: string;
    /** Width divided by height. */
    aspect: number;
    /** Rounds the crop frame to match where the image is shown. */
    cropAreaClassName?: string;
    /** The crop area in the image's natural pixels. */
    onAreaChange: (area: Area) => void;
}) {
    const [crop, setCrop] = useState({ x: 0, y: 0 });
    const [zoom, setZoom] = useState(MIN_ZOOM);

    return (
        <>
            <div className="relative h-72 overflow-hidden rounded-lg bg-muted">
                <Cropper
                    image={url}
                    crop={crop}
                    zoom={zoom}
                    minZoom={MIN_ZOOM}
                    maxZoom={MAX_ZOOM}
                    aspect={aspect}
                    classes={{ cropAreaClassName }}
                    cropperProps={{ 'aria-label': 'Crop area' }}
                    onCropChange={setCrop}
                    onZoomChange={setZoom}
                    onCropComplete={(_, pixels) => onAreaChange(pixels)}
                />
            </div>
            <div className="flex items-center gap-3">
                <ZoomOut className="size-4 shrink-0 text-muted-foreground" />
                <Slider
                    aria-label="Zoom"
                    min={MIN_ZOOM}
                    max={MAX_ZOOM}
                    step={0.01}
                    value={[zoom]}
                    onValueChange={(value) =>
                        setZoom(Array.isArray(value) ? value[0] : value)
                    }
                />
                <ZoomIn className="size-4 shrink-0 text-muted-foreground" />
            </div>
        </>
    );
}
