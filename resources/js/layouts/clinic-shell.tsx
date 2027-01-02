import { AlertBanner } from '@/components/clinic/AlertBanner';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { type MenuItem, type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import {
    BarChart3,
    Building2,
    Calendar,
    ClipboardList,
    FileText,
    FlaskConical,
    Home,
    LogOut,
    Menu,
    Pill,
    Receipt,
    Server,
    Settings,
    ShieldCheck,
    Stethoscope,
    UserRound,
    Users,
    Wallet,
    X,
} from 'lucide-react';
import { ReactNode, useEffect, useState } from 'react';

interface ClinicShellProps {
    title: string;
    subtitle?: string;
    actions?: ReactNode;
    children: ReactNode;
}

function renderMenuIcon(icon: string, className: string) {
    switch (icon) {
        case 'home':
            return <Home className={className} aria-hidden="true" />;
        case 'building':
            return <Building2 className={className} aria-hidden="true" />;
        case 'user-round':
            return <UserRound className={className} aria-hidden="true" />;
        case 'clipboard-list':
            return <ClipboardList className={className} aria-hidden="true" />;
        case 'calendar':
            return <Calendar className={className} aria-hidden="true" />;
        case 'stethoscope':
            return <Stethoscope className={className} aria-hidden="true" />;
        case 'pill':
            return <Pill className={className} aria-hidden="true" />;
        case 'receipt':
            return <Receipt className={className} aria-hidden="true" />;
        case 'flask-conical':
            return <FlaskConical className={className} aria-hidden="true" />;
        case 'bar-chart-3':
            return <BarChart3 className={className} aria-hidden="true" />;
        case 'shield-check':
            return <ShieldCheck className={className} aria-hidden="true" />;
        case 'file-text':
            return <FileText className={className} aria-hidden="true" />;
        case 'wallet':
            return <Wallet className={className} aria-hidden="true" />;
        case 'users':
            return <Users className={className} aria-hidden="true" />;
        case 'settings':
            return <Settings className={className} aria-hidden="true" />;
        default:
            return <Server className={className} aria-hidden="true" />;
    }
}

function shortMobileLabel(item: MenuItem): string {
    switch (item.key) {
        case 'auth.users':
            return 'Pengguna';
        case 'visits.index':
            return 'Antrean';
        case 'patients.index':
            return 'Pasien';
        case 'clinic.schedules':
            return 'Jadwal';
        case 'medical-records.index':
            return 'RME';
        case 'pharmacy.index':
            return 'Farmasi';
        case 'billing.index':
            return 'Kasir';
        default:
            return item.label;
    }
}

export default function ClinicShell({ title, subtitle, actions, children }: ClinicShellProps) {
    const { props, url } = usePage<SharedData>();
    const { auth, clinic, systemStatus, flash } = props;
    const getInitials = useInitials();
    const [menuOpen, setMenuOpen] = useState(false);

    useEffect(() => {
        if (!menuOpen) return;

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setMenuOpen(false);
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [menuOpen]);

    const isActive = (item: MenuItem) => {
        const cleanUrl = url.split('?')[0];
        return cleanUrl === item.href || cleanUrl.startsWith(`${item.href}/`);
    };

    const handleLogout = () => {
        setMenuOpen(false);
        router.post(route('logout'));
    };

    const mobilePrimaryItems = auth.menus.filter((item) => item.mobilePrimary).slice(0, 3);
    const localHealthy = systemStatus.localServer.status === 'active';

    return (
        <div className="min-h-dvh bg-[#F8F9F7] text-[#162220]">
            {/* Desktop fixed left rail (> 1024px) */}
            <aside
                aria-label="Navigasi utama"
                className="fixed inset-y-0 left-0 z-30 hidden w-[240px] flex-col border-r border-[#D5DFDC] bg-white lg:flex"
            >
                <div className="border-b border-[#D5DFDC] px-5 py-5">
                    <div className="flex items-center gap-3">
                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-[8px] border border-[#D5DFDC] bg-[#E7F1EF] text-xs font-bold text-[#0F5C58]">
                            [logo]
                        </div>
                        <div className="min-w-0">
                            <p className="truncate text-sm leading-tight font-bold text-[#162220]">{clinic.name}</p>
                            <p className="truncate text-xs leading-tight text-[#465753]">SIM Klinik Lokal</p>
                        </div>
                    </div>
                </div>

                <nav className="flex-1 space-y-1.5 overflow-y-auto px-3 py-4">
                    {auth.menus.map((item) => {
                        const active = isActive(item);
                        return (
                            <Link
                                key={item.key}
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex min-h-[44px] items-center gap-3 rounded-[8px] px-3 py-2.5 text-[15px] font-medium transition-colors',
                                    active
                                        ? 'bg-[#E7F1EF] font-semibold text-[#0F5C58]'
                                        : 'text-[#162220] hover:bg-[#F1F5F3]',
                                )}
                            >
                                {renderMenuIcon(item.icon, cn('size-4 shrink-0 stroke-[2]', active ? 'text-[#0F5C58]' : 'text-[#465753]'))}
                                <span className="truncate text-sm">{item.label}</span>
                            </Link>
                        );
                    })}
                </nav>

                <div className="space-y-4 border-t border-[#D5DFDC] px-4 py-4">
                    <div className="space-y-1.5 text-[13px]">
                        <div className="flex items-center gap-2 font-semibold text-[#162220] text-xs">
                            <span
                                className={cn('inline-block h-2.5 w-2.5 shrink-0 rounded-full', localHealthy ? ' server-on' : 'server-off')}
                                aria-hidden="true"
                            />
                            <span>Server Lokal: {systemStatus.localServer.label}</span>
                        </div>
                        <p className="pl-[18px] text-[#465753] text-xs">Sinkronisasi Cloud: {systemStatus.cloudSync.label}</p>
                    </div>

                    {auth.user && (
                        <Link
                            href={route('profile.edit')}
                            className="flex items-center gap-3 rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] p-2.5 transition-colors hover:bg-[#E7F1EF]"
                        >
                            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[#E7F1EF] text-sm font-bold text-[#0F5C58]">
                                {getInitials(auth.user.name)}
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-semibold text-[#162220]">{auth.user.name}</p>
                                <p className="truncate text-xs text-[#465753]">{auth.user.role?.name ?? 'Tanpa Peran'}</p>
                            </div>
                        </Link>
                    )}

                    <Button type="button" variant="outline" className="w-full justify-start" onClick={handleLogout}>
                        <LogOut className="size-4 stroke-[2]" aria-hidden="true" />
                        <span className='text-sm'>Keluar</span>
                    </Button>
                </div>
            </aside>

            {/* Mobile & Tablet sticky header (< 1024px) */}
            <header className="sticky top-0 z-30 flex h-14 items-center justify-between gap-3 border-b border-[#D5DFDC] bg-white px-4 lg:hidden">
                <div className="flex min-w-0 items-center gap-2.5">
                    <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-[6px] border border-[#D5DFDC] bg-[#E7F1EF] text-[10px] font-bold text-[#0F5C58]">
                        [LOGO]
                    </div>
                    <div className="min-w-0">
                        <p className="truncate text-[15px] leading-tight font-bold text-[#162220]">{clinic.name}</p>
                        <p className="flex items-center gap-1.5 text-[12px] leading-tight text-[#465753]">
                            <span
                                className={cn('inline-block h-2 w-2 shrink-0 rounded-full', localHealthy ? 'bg-[#1B6B46]' : 'bg-[#C25E28]')}
                                aria-hidden="true"
                            />
                            <span className="truncate">Server Lokal: {systemStatus.localServer.label}</span>
                        </p>
                    </div>
                </div>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setMenuOpen(true)}
                    aria-expanded={menuOpen}
                    aria-controls="clinic-nav-drawer"
                    className="shrink-0"
                >
                    <Menu className="size-4 stroke-[2]" aria-hidden="true" />
                    <span>Menu</span>
                </Button>
            </header>

            {/* Tablet & Mobile navigation drawer */}
            {menuOpen && (
                <div className="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="Menu navigasi klinik" id="clinic-nav-drawer">
                    <div className="fixed inset-0 bg-[#162220]/40" onClick={() => setMenuOpen(false)} />
                    <div className="fixed inset-y-0 right-0 flex w-full max-w-[320px] flex-col border-l border-[#D5DFDC] bg-white shadow-lg">
                        <div className="flex items-center justify-between border-b border-[#D5DFDC] px-4 py-3.5">
                            <p className="text-base font-bold text-[#162220]">Menu Navigasi</p>
                            <Button type="button" variant="outline" size="sm" onClick={() => setMenuOpen(false)}>
                                <X className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Tutup</span>
                            </Button>
                        </div>

                        <nav className="flex-1 space-y-2 overflow-y-auto p-4">
                            {auth.menus.map((item) => {
                                const active = isActive(item);
                                return (
                                    <Link
                                        key={item.key}
                                        href={item.href}
                                        onClick={() => setMenuOpen(false)}
                                        aria-current={active ? 'page' : undefined}
                                        className={cn(
                                            'flex min-h-[48px] items-center gap-3 rounded-[8px] px-3.5 py-3 text-base font-medium',
                                            active ? 'bg-[#E7F1EF] font-semibold text-[#0F5C58]' : 'text-[#162220] hover:bg-[#F1F5F3]',
                                        )}
                                    >
                                        {renderMenuIcon(item.icon, cn('size-5 shrink-0 stroke-[2]', active ? 'text-[#0F5C58]' : 'text-[#465753]'))}
                                        <span>{item.label}</span>
                                    </Link>
                                );
                            })}
                        </nav>

                        <div className="space-y-3 border-t border-[#D5DFDC] p-4">
                            <div className="space-y-1 text-[13px] text-[#465753]">
                                <p className="font-semibold text-[#162220]">Server Lokal: {systemStatus.localServer.label}</p>
                                <p>Sinkronisasi Cloud: {systemStatus.cloudSync.label}</p>
                            </div>
                            {auth.user && (
                                <Link
                                    href={route('profile.edit')}
                                    onClick={() => setMenuOpen(false)}
                                    className="block rounded-[8px] border border-[#D5DFDC] bg-[#F8F9F7] px-3 py-2.5 text-[14px] hover:bg-[#E7F1EF]"
                                >
                                    <p className="font-semibold text-[#162220]">{auth.user.name}</p>
                                    <p className="text-[#465753]">{auth.user.role?.name ?? 'Tanpa Peran'} (Profil &amp; MFA)</p>
                                </Link>
                            )}
                            <Button type="button" variant="outline" className="w-full justify-center" onClick={handleLogout}>
                                <LogOut className="size-4 stroke-[2]" aria-hidden="true" />
                                <span>Keluar</span>
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            {/* Main Workspace */}
            <main className="min-w-0 px-4 pt-5 pb-24 sm:px-6 sm:pt-6 lg:ml-[240px] lg:px-8 lg:pt-8 lg:pb-10">
                <div className="mx-auto w-full max-w-[1280px] space-y-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div className="min-w-0">
                            <h1 className="text-xl leading-tight font-bold text-[#162220] ">{title}</h1>
                            {subtitle && <p className="mt-1 text-sm text-[#465753]">{subtitle}</p>}
                        </div>
                        {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                    </div>

                    {flash?.success && <AlertBanner tone="success">{flash.success}</AlertBanner>}
                    {flash?.error && <AlertBanner tone="danger">{flash.error}</AlertBanner>}

                    {children}
                </div>
            </main>

            {/* Mobile bottom navigation (< 640px, max 4 labeled destinations) */}
            <nav
                aria-label="Navigasi bawah"
                className="fixed inset-x-0 bottom-0 z-30 border-t border-[#D5DFDC] bg-white px-2 pt-1.5 pb-[calc(env(safe-area-inset-bottom)+0.375rem)] sm:hidden"
            >
                <div className="flex items-stretch justify-around gap-2">
                    {mobilePrimaryItems.map((item) => {
                        const active = isActive(item);
                        return (
                            <Link
                                key={item.key}
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex min-h-[44px] flex-1 flex-col items-center justify-center gap-1 rounded-[8px] px-2 py-1 text-[12px] leading-none font-medium',
                                    active ? 'bg-[#E7F1EF] font-semibold text-[#0F5C58]' : 'text-[#465753]',
                                )}
                            >
                                {renderMenuIcon(item.icon, 'size-5 shrink-0 stroke-[2]')}
                                <span className="truncate">{shortMobileLabel(item)}</span>
                            </Link>
                        );
                    })}

                    <button
                        type="button"
                        onClick={() => setMenuOpen(true)}
                        aria-expanded={menuOpen}
                        aria-controls="clinic-nav-drawer"
                        className="flex min-h-[44px] flex-1 flex-col items-center justify-center gap-1 rounded-[8px] px-2 py-1 text-[12px] leading-none font-medium text-[#465753] active:bg-[#E7F1EF]"
                    >
                        <Menu className="size-5 shrink-0 stroke-[2]" aria-hidden="true" />
                        <span>Menu</span>
                    </button>
                </div>
            </nav>
        </div>
    );
}
