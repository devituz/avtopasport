import type { ComponentProps } from 'react';
import { Dialog } from './Dialog';

/** Mobilda pastdan chiqadigan panel (Dialog'ning `sheet` varianti). */
export function Sheet(props: Omit<ComponentProps<typeof Dialog>, 'variant'>) {
    return <Dialog {...props} variant="sheet" />;
}
