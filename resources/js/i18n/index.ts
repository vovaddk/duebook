import { usePage } from '@inertiajs/react';
import type { Locale } from '@/types';
import { en } from './en';
import { uk } from './uk';

/** The English dictionary sets the shape. A missing or extra Ukrainian text does not compile. */
export type Dictionary = typeof en;

const dictionaries: Record<Locale, Dictionary> = { en, uk };

export function useText(): Dictionary {
    return dictionaries[usePage().props.locale];
}
