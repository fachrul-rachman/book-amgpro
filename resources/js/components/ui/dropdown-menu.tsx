import { DropdownMenu as MenuPrimitive } from 'radix-ui';
import * as React from 'react';

import { cn } from '@/lib/utils';

function DropdownMenu(
    props: React.ComponentProps<typeof MenuPrimitive.Root>,
) {
    return <MenuPrimitive.Root data-slot="dropdown-menu" {...props} />;
}

function DropdownMenuTrigger(
    props: React.ComponentProps<typeof MenuPrimitive.Trigger>,
) {
    return (
        <MenuPrimitive.Trigger data-slot="dropdown-menu-trigger" {...props} />
    );
}

function DropdownMenuContent({
    className,
    align = 'end',
    sideOffset = 4,
    ...props
}: React.ComponentProps<typeof MenuPrimitive.Content>) {
    return (
        <MenuPrimitive.Portal>
            <MenuPrimitive.Content
                data-slot="dropdown-menu-content"
                align={align}
                sideOffset={sideOffset}
                className={cn(
                    'panel z-50 min-w-40 p-1 text-popover-foreground',
                    className,
                )}
                {...props}
            />
        </MenuPrimitive.Portal>
    );
}

function DropdownMenuItem({
    className,
    destructive = false,
    ...props
}: React.ComponentProps<typeof MenuPrimitive.Item> & {
    /** A final, harmful action: red. */
    destructive?: boolean;
}) {
    return (
        <MenuPrimitive.Item
            data-slot="dropdown-menu-item"
            className={cn(
                'flex min-h-10 cursor-pointer items-center gap-2 rounded-md px-3 text-sm outline-none select-none data-[highlighted]:bg-accent [&_svg]:size-4 [&_svg]:shrink-0',
                destructive &&
                    'text-destructive data-[highlighted]:bg-red-50 data-[highlighted]:text-red-700',
                className,
            )}
            {...props}
        />
    );
}

export {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
};
