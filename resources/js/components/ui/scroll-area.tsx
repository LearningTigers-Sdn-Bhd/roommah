import * as React from "react"
import { cn } from "@/lib/utils"

function ScrollArea({
  className,
  children,
  ...props
}: React.ComponentProps<"div">) {
  return (
    <div data-slot="scroll-area" tabIndex={0} className={cn("relative overflow-auto rounded-[inherit] focus-visible:ring-[3px] focus-visible:ring-ring/50 [scrollbar-width:thin]",className)} {...props}>{children}</div>
  )
}

export { ScrollArea }
