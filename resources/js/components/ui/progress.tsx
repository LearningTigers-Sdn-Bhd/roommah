import * as React from "react"
import { cn } from "@/lib/utils"

function Progress({
  className,
  value,
  ...props
}: React.ComponentProps<"progress">) {
  return (
    <progress data-slot="progress" max={100} value={value} className={cn("h-2 w-full overflow-hidden rounded-full bg-primary/20 accent-primary [&::-webkit-progress-value]:bg-primary [&::-webkit-progress-bar]:bg-transparent",className)} {...props}/>
  )
}

export { Progress }
