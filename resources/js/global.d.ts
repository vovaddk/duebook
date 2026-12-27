import type { SharedProps } from '@/types';
import type { Dictionary } from '@/i18n';

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
        flashDataType: { notice?: keyof Dictionary['notices']; url?: string };
    }
}
