import { useT } from '@/lib/i18n';
import { cn } from '../cn';
import type { LandingPhoto } from './photos';

const WIDTHS = [640, 1280, 1920, 2560] as const;
const srcSet = (name: string, ext: 'avif' | 'webp' | 'jpg') => WIDTHS.map((w) => `/images/landing/${name}-${w}.${ext} ${w}w`).join(', ');

/**
 * Responsive foto: AVIF → WebP → JPG, srcset + sizes, width/height (CLS yo'q).
 * priority — faqat birinchi ekrandagi (LCP) rasm uchun: eager + fetchpriority="high".
 */
export function Photo({
    photo,
    sizes,
    priority = false,
    className,
    imgClassName,
    alt,
}: {
    photo: LandingPhoto;
    sizes: string;
    priority?: boolean;
    className?: string;
    imgClassName?: string;
    alt?: string;
}) {
    const { t } = useT();
    return (
        <picture className={cn('block', className)}>
            <source type="image/avif" srcSet={srcSet(photo.name, 'avif')} sizes={sizes} />
            <source type="image/webp" srcSet={srcSet(photo.name, 'webp')} sizes={sizes} />
            <img
                src={`/images/landing/${photo.name}-1280.jpg`}
                srcSet={srcSet(photo.name, 'jpg')}
                sizes={sizes}
                width={photo.width}
                height={photo.height}
                alt={alt ?? t(photo.alt)}
                loading={priority ? 'eager' : 'lazy'}
                decoding={priority ? 'auto' : 'async'}
                fetchPriority={priority ? 'high' : 'auto'}
                className={cn('size-full object-cover', imgClassName)}
            />
        </picture>
    );
}

export default Photo;
