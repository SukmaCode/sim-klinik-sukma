import * as React from 'react';

import { cn } from '@/lib/utils';

const Input = React.forwardRef<HTMLInputElement, React.ComponentProps<'input'>>(({ className, type, ...props }, ref) => {
    return (
        <input
            type={type}
            className={cn(
                'flex h-12 w-full rounded-[8px] border border-[#9FB2AE] bg-white px-3.5 py-2.5 text-base leading-6 text-[#162220] placeholder:text-[#5B6E6A] focus-visible:border-[#0F5C58] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0F5C58] disabled:cursor-not-allowed disabled:bg-[#F1F5F3] disabled:opacity-70',
                className,
            )}
            ref={ref}
            {...props}
        />
    );
});

Input.displayName = 'Input';

export { Input };
