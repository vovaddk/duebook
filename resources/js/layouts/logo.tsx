/** Three lines of ledger paper, the last one short: a debt that is not paid in full. */
export function Logo() {
    return (
        <span className="flex items-center gap-2.5 text-lg font-bold tracking-tight">
            <svg aria-hidden viewBox="0 0 20 20" className="size-6">
                <path fill="currentColor" d="M2 3h16v3H2zM2 8.5h16v3H2z" />
                <path fill="var(--color-age-2)" d="M2 14h8v3H2z" />
            </svg>
            Duebook
        </span>
    );
}
