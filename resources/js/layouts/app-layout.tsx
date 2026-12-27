import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Bell,
    Building2,
    FileText,
    History,
    Landmark,
    LogOut,
    Menu,
    Plus,
    Scale,
    Settings,
    UserRound,
    Users,
    UsersRound,
} from 'lucide-react';
import type { MouseEvent, ReactNode } from 'react';
import { RuleError } from '@/components/ui';
import { useText } from '@/i18n';
import { activity, dashboard, home, logout } from '@/routes';
import { index as bank } from '@/routes/bank';
import { create as createCompany } from '@/routes/companies';
import { index as customers } from '@/routes/customers';
import { index as invoices } from '@/routes/invoices';
import { index as payments } from '@/routes/payments';
import { edit as profile } from '@/routes/profile';
import { index as reminders } from '@/routes/reminders';
import { edit as settings } from '@/routes/settings';
import { index as team } from '@/routes/team';
import { LocaleSwitch } from './locale-switch';
import { Logo } from './logo';

/** The header outlives page changes, so a menu has to be closed when one of its links is used. */
function closeMenu(event: MouseEvent<HTMLElement>) {
    if ((event.target as HTMLElement).closest('a, button') !== null) {
        event.currentTarget.closest<HTMLElement>('[popover]')?.hidePopover();
    }
}

function Navigation({ slug }: { slug: string }) {
    const t = useText();
    const path = usePage().url.split('?')[0]!;
    const start = dashboard(slug).url;
    const links = [
        { href: start, label: t.nav.debts, icon: Scale },
        { href: invoices(slug).url, label: t.nav.invoices, icon: FileText },
        { href: customers(slug).url, label: t.nav.customers, icon: Users },
        { href: payments(slug).url, label: t.nav.payments, icon: ArrowLeftRight },
        { href: bank(slug).url, label: t.nav.bank, icon: Landmark },
        { href: reminders(slug).url, label: t.nav.reminders, icon: Bell },
        { href: activity(slug).url, label: t.nav.activity, icon: History },
    ];

    return (
        <nav aria-label={t.nav.label} className="flex self-stretch">
            <button
                type="button"
                popoverTarget="site-menu"
                className="flex min-h-11 items-center gap-2 self-center px-3 min-[72rem]:hidden"
            >
                <Menu aria-hidden className="size-5" />
                <span className="max-[26rem]:sr-only">{t.nav.menu}</span>
            </button>
            {/* eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-noninteractive-element-interactions -- the links inside handle the keys */}
            <ul id="site-menu" popover="auto" className="menu site-nav" onClick={closeMenu}>
                {links.map(({ href, label, icon: Icon }) => {
                    const current = href === start ? path === start : path === href || path.startsWith(`${href}/`);

                    return (
                        <li key={href}>
                            <Link href={href} aria-current={current ? 'page' : undefined} className="menu-item">
                                <Icon aria-hidden className="size-5" />
                                {label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

function AccountMenu() {
    const t = useText();
    const { user, company, companies } = usePage().props;

    return (
        <>
            <button
                type="button"
                popoverTarget="account-menu"
                className="flex min-h-11 min-w-0 items-center gap-2 px-2 sm:px-3"
                aria-label={`${t.nav.account}: ${company?.name ?? user?.name}`}
            >
                <Building2 aria-hidden className="size-5 shrink-0" />
                <span className="max-w-20 truncate min-[26rem]:max-w-32 sm:max-w-44">
                    {company?.name ?? user?.name}
                </span>
            </button>
            {/* eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions -- the links inside handle the keys */}
            <div id="account-menu" popover="auto" className="menu" onClick={closeMenu}>
                <p className="px-3 pt-1 pb-2 text-sm text-soft">
                    {user?.name}
                    {company !== null && `, ${t.roles[company.role].toLowerCase()}`}
                </p>
                <ul aria-label={t.nav.companies} className="border-y border-line py-1">
                    {companies.map((item) => (
                        <li key={item.slug}>
                            <Link
                                href={dashboard(item.slug)}
                                aria-current={item.slug === company?.slug ? 'true' : undefined}
                                className="menu-item"
                            >
                                <Building2 aria-hidden className="size-5 shrink-0" />
                                {item.name}
                            </Link>
                        </li>
                    ))}
                    <li>
                        <Link href={createCompany()} className="menu-item">
                            <Plus aria-hidden className="size-5" />
                            {t.nav.newCompany}
                        </Link>
                    </li>
                </ul>
                <ul className="border-b border-line py-1">
                    {company?.can.administer && (
                        <>
                            <li>
                                <Link href={settings(company.slug)} className="menu-item">
                                    <Settings aria-hidden className="size-5" />
                                    {t.nav.settings}
                                </Link>
                            </li>
                            <li>
                                <Link href={team(company.slug)} className="menu-item">
                                    <UsersRound aria-hidden className="size-5" />
                                    {t.nav.team}
                                </Link>
                            </li>
                        </>
                    )}
                    <li>
                        <Link href={profile()} className="menu-item">
                            <UserRound aria-hidden className="size-5" />
                            {t.nav.profile}
                        </Link>
                    </li>
                    <li>
                        <button type="button" className="menu-item" onClick={() => router.post(logout().url)}>
                            <LogOut aria-hidden className="size-5" />
                            {t.nav.logout}
                        </button>
                    </li>
                </ul>
                <LocaleSwitch className="pt-1" />
            </div>
        </>
    );
}

export function AppLayout({ children }: { children: ReactNode }) {
    const t = useText();
    const { props, flash } = usePage();

    return (
        <>
            <a
                href="#content"
                className="absolute top-2 left-2 z-10 -translate-y-20 bg-sheet px-4 py-2 focus:translate-y-0"
            >
                {t.common.skip}
            </a>
            <header className="bg-deep text-white [&_:focus-visible]:outline-mint">
                <div className="mx-auto flex min-h-14 max-w-7xl items-center gap-2 px-4 sm:px-6">
                    <Link
                        href={props.company === null ? home() : dashboard(props.company.slug)}
                        className="mr-auto py-2 sm:mr-6"
                    >
                        <Logo />
                    </Link>
                    {props.company !== null && <Navigation slug={props.company.slug} />}
                    <div className="min-[72rem]:ml-auto">
                        <AccountMenu />
                    </div>
                </div>
            </header>
            <main id="content" tabIndex={-1} className="mx-auto max-w-7xl px-4 py-8 outline-none sm:px-6">
                <div role="status">
                    {flash.notice !== undefined && (
                        <p className="mb-5 border border-green bg-mint px-4 py-3">{t.notices[flash.notice]}</p>
                    )}
                </div>
                <RuleError />
                {children}
            </main>
        </>
    );
}
