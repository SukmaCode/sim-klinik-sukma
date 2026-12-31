import { Button } from '@/components/ui/button';
import { Loader2, RefreshCw } from 'lucide-react';
import { ReactNode } from 'react';

interface DataStateProps {
    variant: 'loading' | 'empty' | 'error';
    title: string;
    description: string;
    actionLabel?: string;
    onAction?: () => void;
    extraAction?: ReactNode;
}

export function DataState({ variant, title, description, actionLabel, onAction, extraAction }: DataStateProps) {
    const isError = variant === 'error';

    return (
        <div
            role={isError ? 'alert' : 'status'}
            className={
                isError
                    ? 'flex flex-col items-start gap-3 rounded-[12px] border border-[#F3C2BE] bg-[#FEF3F2] p-6 text-[#912018]'
                    : 'flex flex-col items-start gap-3 rounded-[12px] border border-[#D5DFDC] bg-white p-6 text-[#162220]'
            }
        >
            <div className="flex items-center gap-2.5">
                {variant === 'loading' && <Loader2 className="size-5 animate-spin stroke-[2] text-[#0F5C58]" aria-hidden="true" />}
                {variant === 'error' && <RefreshCw className="size-5 stroke-[2] text-[#B42318]" aria-hidden="true" />}
                <h2 className="text-lg font-semibold">{title}</h2>
            </div>
            <p className={isError ? 'max-w-prose text-base text-[#912018]' : 'max-w-prose text-base text-[#465753]'}>{description}</p>
            {(actionLabel && onAction) || extraAction ? (
                <div className="mt-1 flex flex-wrap gap-2">
                    {actionLabel && onAction && (
                        <Button type="button" variant={isError ? 'destructive' : 'outline'} onClick={onAction}>
                            {actionLabel}
                        </Button>
                    )}
                    {extraAction}
                </div>
            ) : null}
        </div>
    );
}
