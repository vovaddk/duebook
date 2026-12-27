import { useHttp, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { Company } from '@/types';

/** The company in the address. Pages under /c/{company} always have one. */
export function useCompany(): Company {
    const { company } = usePage().props;

    if (company === null) {
        throw new Error('This page is used outside a company.');
    }

    return company;
}

/** crypto.randomUUID exists only over HTTPS and on localhost; this works on a local network too. */
export function newKey(): string {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6]! & 0x0f) | 0x40;
    bytes[8] = (bytes[8]! & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}

interface Preview<Result> {
    result: Result | null;
    /** True while the shown result belongs to an earlier version of the form. */
    stale: boolean;
    error: string | null;
}

/** Asks the server for totals a moment after the last change. The browser never computes money. */
export function usePreview<Result>(url: string, payload: Record<string, unknown>): Preview<Result> {
    const { post, transform, cancel } = useHttp<Record<string, never>, Result>({});
    const body = JSON.stringify(payload);
    const [answer, setAnswer] = useState<{ body: string; result: Result | null; error: string | null }>({
        body: '',
        result: null,
        error: null,
    });

    useEffect(() => {
        const timer = setTimeout(() => {
            transform(() => JSON.parse(body) as Record<string, never>);
            post(url, {
                onSuccess: (result) => setAnswer({ body, result, error: null }),
                // Unfinished fields are expected while typing, so only a broken rule is worth showing.
                onError: (errors) =>
                    setAnswer({ body, result: null, error: (errors as Record<string, string>).rule ?? null }),
            }).catch(() => {
                // Cancelled by the next change, or offline. The old totals stay, marked as stale.
            });
        }, 300);

        return () => {
            clearTimeout(timer);
            cancel();
        };
    }, [url, body, post, transform, cancel]);

    return { result: answer.result, stale: answer.body !== body, error: answer.error };
}
