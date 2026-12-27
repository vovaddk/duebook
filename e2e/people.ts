export const people = ['owner', 'accountant', 'viewer'] as const;
export type Person = (typeof people)[number];

const folder = `storage/framework/testing/e2e/${process.env.E2E_PORT ?? '4317'}`;

/** Saved sign-ins. Signing in once per person keeps clear of the login rate limit. */
export const session = (person: Person) => `${folder}/${person}.json`;

export const print = '/c/kestrel-print';
