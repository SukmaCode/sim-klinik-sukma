import { LucideIcon } from 'lucide-react';

export interface ClinicSummary {
    id: string | null;
    clinic_code: string;
    name: string;
    timezone: string;
}

export interface RoleSummary {
    id: string;
    slug: string;
    name: string;
    description?: string | null;
}

export interface User {
    id: string;
    clinic_id: string;
    name: string;
    username: string | null;
    email: string | null;
    phone: string | null;
    avatar?: string;
    status: 'active' | 'inactive' | 'suspended';
    mfa_enabled: boolean;
    email_verified_at?: string | null;
    role: RoleSummary | null;
}

export interface MenuItem {
    key: string;
    label: string;
    route: string;
    href: string;
    icon: string;
    order: number;
    mobilePrimary: boolean;
}

export interface Auth {
    user: User | null;
    permissions: string[];
    menus: MenuItem[];
}

export interface SystemStatusItem {
    status: string;
    label: string;
}

export interface SystemStatus {
    localServer: SystemStatusItem;
    cloudSync: SystemStatusItem;
}

export interface SharedData {
    name: string;
    clinic: ClinicSummary;
    auth: Auth;
    systemStatus: SystemStatus;
    flash: {
        success?: string | null;
        error?: string | null;
    };
    [key: string]: unknown;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}
