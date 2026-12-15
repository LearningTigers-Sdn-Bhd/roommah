import * as React from "react"
import { cva, type VariantProps } from "class-variance-authority"
import { cn } from "@/lib/utils"
import * as TabsPrimitive from "@radix-ui/react-toggle-group"

const TabsContext = React.createContext<{
  value: string
  id: string
  orientation: "horizontal" | "vertical"
  select: (value: string) => void
} | null>(null)

function Tabs({ value, defaultValue = "", onValueChange, orientation = "horizontal", className, children, ...props }: React.ComponentProps<"div"> & {
  value?: string; defaultValue?: string; onValueChange?: (value: string) => void; orientation?: "horizontal" | "vertical"
}) {
  const [local, setLocal] = React.useState(defaultValue)
  const id = React.useId()
  function select(next: string) { if (next) {setLocal(next); onValueChange?.(next)} }
  return <TabsContext.Provider value={{ id, value: value ?? local, select, orientation }}>
    <div data-slot="tabs" data-orientation={orientation} className={cn("group/tabs flex gap-2 data-[orientation=horizontal]:flex-col", className)} {...props}>{children}</div>
  </TabsContext.Provider>
}

const tabsListVariants = cva(
  "group/tabs-list inline-flex w-fit items-center justify-center rounded-lg p-[3px] text-muted-foreground group-data-[orientation=horizontal]/tabs:h-9 group-data-[orientation=vertical]/tabs:h-fit group-data-[orientation=vertical]/tabs:flex-col data-[variant=line]:rounded-none",
  {
    variants: {
      variant: {
        default: "bg-muted",
        line: "gap-1 bg-transparent",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  }
)

function TabsList({
  className,
  variant = "default",
  ...props
}: Omit<React.ComponentProps<"div">, "defaultValue" | "dir"> &
  VariantProps<typeof tabsListVariants>) {
  const {value, select, orientation} = React.useContext(TabsContext)!
  return (
    <TabsPrimitive.Root type="single" role="tablist" orientation={orientation} aria-orientation={orientation} value={value} onValueChange={select}
      data-slot="tabs-list"
      data-variant={variant}
      className={cn(tabsListVariants({ variant }), className)}
      {...props}
    />
  )
}

function TabsTrigger({
  value,
  className,
  ...props
}: React.ComponentProps<typeof TabsPrimitive.Item>) {
  const tabs = React.useContext(TabsContext)!
  return (
    <TabsPrimitive.Item value={value} role="tab" id={`${tabs.id}-tab-${value}`} aria-controls={`${tabs.id}-panel-${value}`} aria-selected={tabs.value === value}
      data-slot="tabs-trigger"
      className={cn(
        "relative inline-flex h-[calc(100%-1px)] flex-1 items-center justify-center gap-1.5 rounded-md border border-transparent px-2 py-1 text-sm font-medium whitespace-nowrap text-foreground/60 transition-all group-data-[orientation=vertical]/tabs:w-full group-data-[orientation=vertical]/tabs:justify-start hover:text-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-1 focus-visible:outline-ring disabled:pointer-events-none disabled:opacity-50 group-data-[variant=default]/tabs-list:data-[state=on]:shadow-sm group-data-[variant=line]/tabs-list:data-[state=on]:shadow-none dark:text-muted-foreground dark:hover:text-foreground [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
        "group-data-[variant=line]/tabs-list:bg-transparent group-data-[variant=line]/tabs-list:data-[state=on]:bg-transparent dark:group-data-[variant=line]/tabs-list:data-[state=on]:border-transparent dark:group-data-[variant=line]/tabs-list:data-[state=on]:bg-transparent",
        "data-[state=on]:bg-background data-[state=on]:text-foreground dark:data-[state=on]:border-input dark:data-[state=on]:bg-input/30 dark:data-[state=on]:text-foreground",
        "after:absolute after:bg-foreground after:opacity-0 after:transition-opacity group-data-[orientation=horizontal]/tabs:after:inset-x-0 group-data-[orientation=horizontal]/tabs:after:bottom-[-5px] group-data-[orientation=horizontal]/tabs:after:h-0.5 group-data-[orientation=vertical]/tabs:after:inset-y-0 group-data-[orientation=vertical]/tabs:after:-right-1 group-data-[orientation=vertical]/tabs:after:w-0.5 group-data-[variant=line]/tabs-list:data-[state=on]:after:opacity-100",
        className
      )}
      {...props}
    />
  )
}

function TabsContent({
  value,
  className,
  ...props
}: React.ComponentProps<"div"> & {value:string}) {
  const tabs = React.useContext(TabsContext)!
  return (
    <div role="tabpanel" tabIndex={0} hidden={tabs.value !== value} id={`${tabs.id}-panel-${value}`} aria-labelledby={`${tabs.id}-tab-${value}`}
      data-slot="tabs-content"
      className={cn("flex-1 outline-none", className)}
      {...props}
    />
  )
}

export { Tabs, TabsList, TabsTrigger, TabsContent, tabsListVariants }
