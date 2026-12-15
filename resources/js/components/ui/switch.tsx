"use client"

import * as React from "react"
import { cn } from "@/lib/utils"
import * as SwitchPrimitive from "@radix-ui/react-checkbox"

function Switch({
  className,
  size = "default",
  onCheckedChange,
  ...props
}: Omit<React.ComponentProps<typeof SwitchPrimitive.Root>, "onCheckedChange"> & {
  onCheckedChange?: (checked: boolean) => void
  size?: "sm" | "default"
}) {
  return (
    <SwitchPrimitive.Root role="switch" onCheckedChange={checked => onCheckedChange?.(checked === true)}
      data-slot="switch"
      data-size={size}
      className={cn(
        "peer group/switch inline-flex shrink-0 items-center rounded-full border border-transparent shadow-xs transition-all outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 data-[size=default]:h-[1.15rem] data-[size=default]:w-8 data-[size=sm]:h-3.5 data-[size=sm]:w-6 data-[state=checked]:bg-primary data-[state=unchecked]:bg-input dark:data-[state=unchecked]:bg-input/80",
        className
      )}
      {...props}
    >
      <span
        data-slot="switch-thumb"
        className={cn(
          "pointer-events-none block rounded-full bg-background ring-0 transition-transform group-data-[size=default]/switch:size-4 group-data-[size=sm]/switch:size-3 group-data-[state=checked]/switch:translate-x-[calc(100%-2px)] group-data-[state=unchecked]/switch:translate-x-0 dark:group-data-[state=checked]/switch:bg-primary-foreground dark:group-data-[state=unchecked]/switch:bg-foreground"
        )}
      />
    </SwitchPrimitive.Root>
  )
}

export { Switch }
